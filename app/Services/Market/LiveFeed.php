<?php

namespace App\Services\Market;

use App\Models\IndexConstituent;
use App\Services\TwConfig;
use Illuminate\Support\Facades\Cache;

/**
 * Ticks streamed in by the tw_feed.py collector (Fyers WebSocket). Lives in the cache:
 *   tw.live.q      symbol => quote (same shape as FyersClient::quotes) + 't' (unix time of the tick)
 *   tw.live.depth  symbol => five-level depth
 *   tw.live.hb     heartbeat from the collector
 * Order-flow samples go straight into the day's flow log used by the chart.
 */
class LiveFeed
{
    public static function isLive(): bool
    {
        $hb = Cache::get('tw.live.hb');

        return $hb && $hb['t'] >= time() - (int) config('tradingwise.feed.fresh_seconds', 15);
    }

    public static function status(): array
    {
        $hb = Cache::get('tw.live.hb');

        return [
            'live' => self::isLive(),
            'last' => $hb['t'] ?? null,
            'symbols' => $hb['symbols'] ?? 0,
            'ticks_per_min' => $hb['tpm'] ?? 0,
            'client' => $hb['client'] ?? null,
            'flow_today' => count(Cache::get('tw.flow.'.now('Asia/Kolkata')->format('Ymd'), [])),
        ];
    }

    /** Fresh quotes for the requested symbols (missing / stale ones are left out). */
    public static function quotes(array $symbols): array
    {
        if (! self::isLive()) {
            return [];
        }
        $all = Cache::get('tw.live.q', []);
        $min = time() - 120; // a symbol that hasn't ticked for 2 min is still the latest price we have (quiet stock)
        $out = [];
        foreach ($symbols as $s) {
            if (isset($all[$s]) && $all[$s]['t'] >= $min) {
                $out[$s] = $all[$s];
            }
        }

        return $out;
    }

    public static function depth(string $symbol): ?array
    {
        if (! self::isLive()) {
            return null;
        }
        $d = Cache::get('tw.live.depth', [])[$symbol] ?? null;

        return $d && $d['t'] >= time() - 60 ? $d : null;
    }

    /** What the collector should subscribe to, within the plan's symbol limit. */
    public static function subscription(): array
    {
        $fut = FyersClient::currentNiftyFuture();
        $syms = array_values(array_filter([
            TwConfig::get('symbols.nifty'), TwConfig::get('symbols.banknifty'), TwConfig::get('symbols.vix'), TwConfig::get('symbols.sensex'),
            $fut, FyersClient::currentFuture('BANKNIFTY'),
        ]));
        // ATM options from the latest option chain (needs one chain load first)
        $chain = Cache::get('tw.options') ?? Cache::get('tw.options.last');
        $n = max(0, (int) config('tradingwise.feed.option_strikes', 5));
        if ($chain && ! empty($chain['atm']) && $n) {
            $rows = collect($chain['strikes'] ?? [])->sortBy(fn ($r) => abs($r['strike'] - $chain['atm']))->take(2 * $n + 1);
            foreach ($rows as $r) {
                foreach (['ce_symbol', 'pe_symbol'] as $k) {
                    if (! empty($r[$k])) {
                        $syms[] = $r[$k];
                    }
                }
            }
        }
        // Nifty 50 stocks (heavyweights first) fill the rest
        $max = max(10, (int) config('tradingwise.feed.max_symbols', 95));
        foreach (IndexConstituent::orderByDesc('weight')->pluck('symbol') as $s) {
            $syms[] = 'NSE:'.$s.'-EQ';
        }
        $syms = array_slice(array_values(array_unique($syms)), 0, $max - 1); // −1: the depth subscription counts too

        return ['symbols' => $syms, 'depth' => [$fut], 'flow_symbol' => $fut, 'big_qty' => TwConfig::int('big_order_qty', 15000)];
    }

    /** Store one push from the collector. */
    public static function ingest(array $p): array
    {
        $now = time();
        $q = Cache::get('tw.live.q', []);
        foreach (($p['quotes'] ?? []) as $sym => $v) {
            if (! is_string($sym) || ! is_array($v) || ! isset($v['lp']) || ! is_numeric($v['lp'])) {
                continue;
            }
            $q[$sym] = [
                'symbol' => $sym,
                'lp' => (float) $v['lp'], 'ch' => (float) ($v['ch'] ?? 0), 'chp' => (float) ($v['chp'] ?? 0),
                'open' => (float) ($v['open'] ?? 0), 'high' => (float) ($v['high'] ?? 0), 'low' => (float) ($v['low'] ?? 0),
                'prev_close' => (float) ($v['prev_close'] ?? 0), 'volume' => (float) ($v['volume'] ?? 0),
                'bid' => (float) ($v['bid'] ?? 0), 'ask' => (float) ($v['ask'] ?? 0),
                'tbq' => (float) ($v['tbq'] ?? 0), 'tsq' => (float) ($v['tsq'] ?? 0),
                't' => min($now, (int) ($v['t'] ?? $now)),
            ];
        }
        Cache::put('tw.live.q', $q, now()->addHours(18));

        if (! empty($p['depth']) && is_array($p['depth'])) {
            $d = Cache::get('tw.live.depth', []);
            foreach ($p['depth'] as $sym => $v) {
                if (is_string($sym) && is_array($v)) {
                    $d[$sym] = ['bids' => array_slice($v['bids'] ?? [], 0, 5), 'asks' => array_slice($v['asks'] ?? [], 0, 5), 't' => $now];
                }
            }
            Cache::put('tw.live.depth', $d, now()->addHours(18));
        }

        // Classified trades from the futures tick stream: [unix ts, price, qty, side]
        $n = 0;
        if (! empty($p['flow']) && is_array($p['flow'])) {
            $day = now('Asia/Kolkata')->format('Ymd');
            $lot = max(1, TwConfig::int('nifty_lot_size', 75));
            $big = TwConfig::int('big_order_qty', 15000);
            $flow = Cache::get('tw.flow.'.$day, []);
            $trades = Cache::get('tw.bigtrades.'.$day, []);
            foreach (array_slice($p['flow'], 0, 2000) as $f) {
                if (! is_array($f) || count($f) < 4 || ! is_numeric($f[2]) || $f[2] <= 0) {
                    continue;
                }
                $side = (int) $f[3] <=> 0;
                $flow[] = [(int) $f[0] + 19800, round((float) $f[1], 2), (float) $f[2], $side];
                if ($f[2] >= $big) {
                    array_unshift($trades, ['time' => \Carbon\Carbon::createFromTimestamp((int) $f[0], 'Asia/Kolkata')->format('H:i:s'), 'qty' => (float) $f[2], 'lots' => (int) round($f[2] / $lot),
                        'price' => (float) $f[1], 'side' => $side > 0 ? 'buy' : ($side < 0 ? 'sell' : 'neutral')]);
                }
                $n++;
            }
            Cache::put('tw.flow.'.$day, array_slice($flow, -20000), now()->endOfDay());
            Cache::put('tw.bigtrades.'.$day, array_slice($trades, 0, 40), now()->endOfDay());
        }

        $hb = $p['hb'] ?? [];
        Cache::put('tw.live.hb', ['t' => $now, 'symbols' => (int) ($hb['symbols'] ?? count($q)), 'tpm' => (int) ($hb['tpm'] ?? 0),
            'client' => mb_substr((string) ($hb['client'] ?? ''), 0, 40)], now()->addHours(18));

        return ['ok' => true, 'flow' => $n];
    }
}
