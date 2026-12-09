<?php

namespace App\Services\Brokers;

use App\Models\BrokerConnection;
use App\Models\BrokerFill;
use App\Models\JournalTrade;
use App\Services\Journal\InstrumentService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pulls fills from a broker, stores them, and turns them into round-trip journal trades:
 * a trade starts when the position in a contract leaves zero and ends when it returns to zero.
 * Entry / exit are volume-weighted averages of the opening / closing fills.
 * The user's own fields (strategy, thoughts, lessons, ratings, mistakes, screenshots) are never touched,
 * and stop-loss / target are only filled in when empty.
 */
class BrokerSync
{
    public function __construct(private InstrumentService $instruments)
    {
    }

    public static function adapter(string $broker): BrokerAdapter
    {
        return match ($broker) {
            'fyers' => app(FyersAdapter::class),
            'dhan' => app(DhanAdapter::class),
            'sahi' => app(SahiAdapter::class),
        };
    }

    /** @return array{new_fills:int, created:int, updated:int} */
    public function sync(BrokerConnection $c, ?CarbonInterface $from = null, ?CarbonInterface $to = null, ?BrokerAdapter $adapter = null): array
    {
        $adapter ??= self::adapter($c->broker);
        $to ??= now('Asia/Kolkata');
        $from ??= $c->broker === 'dhan' && ! $c->last_synced_at
            ? now('Asia/Kolkata')->subDays(config('tradingwise.brokers.sync_days_back', 7))
            : now('Asia/Kolkata')->startOfDay();

        try {
            $adapter->ensureToken($c);
            $fills = $adapter->fills($c, $from, $to);
        } catch (BrokerException $e) {
            $c->forceFill(['status' => $e->needsLogin ? 'needs_login' : 'error', 'last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            throw $e;
        }

        $newFills = $this->store($c, $fills);
        $symbols = collect($fills)->pluck('raw_symbol')->unique()->values();

        $orders = [];
        if ($symbols->isNotEmpty()) {
            try {
                $orders = collect($adapter->orders($c))->groupBy('raw_symbol')->all();
            } catch (Throwable $e) {
                Log::info('Broker order book unavailable', ['broker' => $c->broker, 'error' => $e->getMessage()]);
            }
        }

        $created = $updated = 0;
        foreach ($symbols as $raw) {
            [$cr, $up] = $this->rebuild($c, $raw, collect($orders[$raw] ?? []));
            $created += $cr;
            $updated += $up;
        }

        $c->forceFill([
            'status' => 'connected', 'last_error' => null, 'last_synced_at' => now(), 'last_imported' => $created,
        ])->save();

        return ['new_fills' => $newFills, 'created' => $created, 'updated' => $updated];
    }

    /** Save fills we haven't seen; returns how many were new. */
    private function store(BrokerConnection $c, array $fills): int
    {
        $known = BrokerFill::where('broker_connection_id', $c->id)->whereIn('fill_uid', array_column($fills, 'uid'))->pluck('fill_uid')->flip();
        $resolved = [];
        $n = 0;
        foreach ($fills as $f) {
            if (isset($known[$f['uid']])) {
                continue;
            }
            $raw = $f['raw_symbol'];
            if (! array_key_exists($raw, $resolved)) {
                $inst = null;
                try {
                    $inst = $this->instruments->resolve($f['hint']);
                    if (! $inst && ! empty($f['fallback_hint'] ?? null)) {
                        $inst = $this->instruments->resolve($f['fallback_hint']);
                    }
                } catch (Throwable $e) {
                    Log::info('Instrument lookup failed', ['symbol' => $raw, 'error' => $e->getMessage()]);
                }
                $resolved[$raw] = $inst;
            }
            $inst = $resolved[$raw];
            $p = $f['parsed'];
            $segment = $inst->segment ?? $p['segment'];
            BrokerFill::create([
                'broker_connection_id' => $c->id,
                'user_id' => $c->user_id,
                'fill_uid' => $f['uid'],
                'order_id' => $f['order_id'] ?: null,
                'raw_symbol' => $raw,
                'instrument_id' => $inst?->id,
                'symbol' => $inst->symbol ?? $raw,
                'instrument_name' => $inst->name ?? ($f['display'] ?? $this->label($p, $raw)),
                'segment' => $segment,
                'exchange' => $inst->exchange ?? $f['exchange'],
                'underlying' => $inst->underlying ?? ($p['underlying'] ?: null),
                'expiry' => $inst?->expiry?->toDateString() ?? $p['expiry'],
                'strike' => $inst->strike ?? $p['strike'],
                'option_type' => $inst->option_type ?? $p['option_type'],
                'lot_size' => $inst->lot_size ?? 1,
                'side' => $f['side'],
                'qty' => $f['qty'],
                'price' => $f['price'],
                'charges' => $f['charges'] ?? ChargesEstimator::forFill($segment, $f['product'], $f['side'], $f['qty'], $f['price'],
                    is_numeric($c->cred('brokerage')) ? (float) $c->cred('brokerage') : null),
                'product' => $f['product'] ? mb_substr((string) $f['product'], 0, 20) : null,
                'filled_at' => $f['filled_at'],
            ]);
            $n++;
        }

        return $n;
    }

    private function label(array $p, string $raw): string
    {
        if ($p['segment'] === 'options' && $p['expiry']) {
            return sprintf('%s %s %s %s', $p['underlying'], Carbon::parse($p['expiry'])->format('d M'), rtrim(rtrim(number_format($p['strike'], 2, '.', ''), '0'), '.'), $p['option_type']);
        }
        if ($p['segment'] === 'futures' && $p['expiry']) {
            return $p['underlying'].' '.Carbon::parse($p['expiry'])->format('M Y').' FUT';
        }

        return $raw;
    }

    /** Split the fills of one contract into round trips. */
    public static function roundTrips(Collection $fills): array
    {
        $trips = [];
        $pos = 0.0;
        $cur = null;
        foreach ($fills->sortBy([['filled_at', 'asc'], ['id', 'asc']]) as $f) {
            $left = $f->qty;
            while ($left > 1e-9) {
                if (abs($pos) < 1e-9) {
                    $cur = ['side' => $f->side, 'first' => $f, 'entry_qty' => 0.0, 'entry_val' => 0.0, 'exit_qty' => 0.0, 'exit_val' => 0.0,
                        'entry_at' => $f->filled_at, 'exit_at' => null, 'charges' => 0.0, 'uids' => [], 'order_ids' => [], 'fills' => []];
                }
                if ($f->side === $cur['side']) {          // adding to the position
                    $q = $left;
                    $cur['entry_qty'] += $q;
                    $cur['entry_val'] += $q * $f->price;
                    $pos += $f->side * $q;
                } else {                                   // reducing it
                    $q = min($left, abs($pos));
                    $cur['exit_qty'] += $q;
                    $cur['exit_val'] += $q * $f->price;
                    $cur['exit_at'] = $f->filled_at;
                    $pos += $f->side * $q;
                }
                $cur['charges'] += $f->charges * ($q / $f->qty); // a fill that flips the position splits its charges
                $cur['uids'][] = $f->fill_uid;
                $cur['order_ids'][] = $f->order_id;
                $cur['fills'][] = $f;
                $left -= $q;
                if (abs($pos) < 1e-9) {
                    $trips[] = $cur + ['closed' => true];
                    $cur = null;
                    $pos = 0.0;
                }
            }
        }
        if ($cur) {
            $trips[] = $cur + ['closed' => false];
        }

        return $trips;
    }

    /** @return array{0:int,1:int} created, updated */
    private function rebuild(BrokerConnection $c, string $raw, Collection $orders): array
    {
        $fills = BrokerFill::where('broker_connection_id', $c->id)->where('raw_symbol', $raw)->get();
        $trips = self::roundTrips($fills);
        $created = $updated = 0;
        $keys = [];

        DB::transaction(function () use ($c, $trips, $orders, &$created, &$updated, &$keys) {
            foreach ($trips as $t) {
                $f = $t['first'];
                $key = $c->id.':'.$f->fill_uid;
                $keys[] = $key;
                $hash = sha1(implode(',', $t['uids']));
                $trade = JournalTrade::where('user_id', $c->user_id)->where('broker_key', $key)->first();
                if ($trade && $trade->broker_hash === $hash) {
                    continue; // nothing new — leave any edits the user made alone
                }
                $isNew = ! $trade;
                $trade ??= new JournalTrade;

                $entry = $t['entry_val'] / max($t['entry_qty'], 1e-9);
                $closed = $t['closed'];
                $exit = $closed ? $t['exit_val'] / max($t['exit_qty'], 1e-9) : null;
                $sameDay = $closed && $t['exit_at']->isSameDay($t['entry_at']);
                $product = strtoupper((string) $f->product);
                $intraday = in_array($product, ['INTRADAY', 'I', 'MIS', 'CO', 'BO'], true) || $sameDay;

                $trade->forceFill([
                    'user_id' => $c->user_id,
                    'broker_connection_id' => $c->id,
                    'source' => $c->broker,
                    'broker_key' => $key,
                    'broker_hash' => $hash,
                    'imported_at' => now(),
                    'instrument_id' => $f->instrument_id,
                    'symbol' => mb_substr($f->symbol, 0, 60),
                    'instrument_name' => $f->instrument_name,
                    'segment' => $f->segment,
                    'exchange' => $f->exchange ?? 'NSE',
                    'underlying' => $f->underlying,
                    'expiry' => $f->expiry,
                    'strike' => $f->strike,
                    'option_type' => $f->option_type,
                    'lot_size' => $f->lot_size ?: 1,
                    'direction' => $t['side'] > 0 ? 'buy' : 'sell',
                    'product' => $intraday ? 'intraday' : 'positional',
                    'entry_at' => $t['entry_at'],
                    'exit_at' => $closed ? $t['exit_at'] : null,
                    'quantity' => round($t['entry_qty'], 2),
                    'entry_price' => round($entry, 4),
                    'exit_price' => $exit !== null ? round($exit, 4) : null,
                    'charges' => round($t['charges'], 2),
                ]);

                [$sl, $tg] = self::levelsFromOrders($t, $orders, $entry);
                if ($trade->stop_loss === null && $sl) {
                    $trade->stop_loss = $sl;
                }
                if ($trade->target === null && $tg) {
                    $trade->target = $tg;
                }
                $trade->save();
                $isNew ? $created++ : $updated++;
            }
        });

        $this->removeStale($c, $raw, $keys);

        return [$created, $updated];
    }

    private function removeStale(BrokerConnection $c, string $raw, array $keys): void
    {
        $uids = BrokerFill::where('broker_connection_id', $c->id)->where('raw_symbol', $raw)->pluck('fill_uid')
            ->map(fn ($u) => $c->id.':'.$u)->all();
        JournalTrade::where('user_id', $c->user_id)->whereIn('broker_key', $uids)->whereNotIn('broker_key', $keys)->get()
            ->each(function (JournalTrade $t) {
                $touched = $t->thoughts || $t->lessons || $t->strategy_id || $t->execution_rating || $t->screenshots || $t->mistakes;
                $touched ? $t->forceFill(['broker_key' => null, 'source' => 'manual'])->save() : $t->delete();
            });
    }

    /**
     * Stop-loss = trigger of a stop order on the opposite side placed during the trade (open, hit, or last one cancelled).
     * Target = an opposite-side limit order beyond the entry price placed during the trade.
     */
    public static function levelsFromOrders(array $t, Collection $orders, float $entry): array
    {
        if ($orders->isEmpty()) {
            return [null, null];
        }
        $start = $t['entry_at']->copy()->subMinute();
        $end = $t['exit_at'] ?? now('Asia/Kolkata')->endOfDay();
        $exitSide = -$t['side'];
        $during = $orders->filter(fn ($o) => $o['side'] === $exitSide
            && (! $o['placed_at'] || ($o['placed_at']->gte($start) && $o['placed_at']->lte($end))));
        $rank = ['open' => 0, 'filled' => 1, 'cancelled' => 2, 'rejected' => 9];

        $stop = $during->filter(fn ($o) => in_array($o['type'], ['sl', 'slm'], true) && $o['trigger'] > 0
                && ($t['side'] > 0 ? $o['trigger'] < $entry : $o['trigger'] > $entry))
            ->sortBy(fn ($o) => [$rank[$o['status']] ?? 9, -($o['placed_at']?->timestamp ?? 0)])->first();

        $target = $during->filter(fn ($o) => $o['type'] === 'limit' && $o['price'] > 0 && $o['status'] !== 'rejected'
                && ($t['side'] > 0 ? $o['price'] > $entry : $o['price'] < $entry))
            ->sortBy(fn ($o) => [$rank[$o['status']] ?? 9, -($o['placed_at']?->timestamp ?? 0)])->first();

        return [$stop ? round($stop['trigger'], 2) : null, $target ? round($target['price'], 2) : null];
    }
}
