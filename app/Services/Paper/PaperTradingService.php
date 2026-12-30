<?php

namespace App\Services\Paper;

use App\Models\ActivityLog;
use App\Models\JournalTrade;
use App\Models\PaperAccount;
use App\Models\PaperTrade;
use App\Models\User;
use App\Services\Brokers\ChargesEstimator;
use App\Services\Market\FyersClient;
use App\Services\Market\LiveFeed;
use App\Services\Market\MarketDataService;
use App\Services\TwConfig;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class PaperTradingService
{
    public function __construct(private MarketDataService $market) {}

    public function lotSize(): int
    {
        return max(1, TwConfig::int('nifty_lot_size', 75));
    }

    /** Gather live quotes from snapshot + option chain for quick price lookups. */
    public function liveMarket(): array
    {
        $snapshot = null;
        $options = null;

        try {
            $snapshot = $this->market->snapshot();
        } catch (Throwable $e) {
            report($e);
        }

        try {
            $options = $this->market->options();
        } catch (Throwable $e) {
            report($e);
        }

        $spot = (float) ($snapshot['indices']['nifty']['lp'] ?? $options['spot'] ?? 0);
        $futPrice = (float) ($snapshot['indices']['nifty_fut']['lp'] ?? ($spot > 0 ? $spot : 0));
        $futSymbol = (string) ($snapshot['symbols']['nifty_fut'] ?? FyersClient::currentNiftyFuture());

        $prices = [];
        if ($futPrice > 0) {
            $prices[$futSymbol] = $futPrice;
            $prices['NIFTY_FUT'] = $futPrice;
        }
        if ($spot > 0) {
            $prices['NIFTY_SPOT'] = $spot;
        }

        $optionIndex = [];
        foreach ($options['strikes'] ?? [] as $row) {
            $strike = (float) ($row['strike'] ?? 0);
            if ($strike <= 0) {
                continue;
            }
            foreach (['CE' => 'ce_', 'PE' => 'pe_'] as $type => $prefix) {
                $ltp = (float) ($row[$prefix.'ltp'] ?? 0);
                $sym = (string) ($row[$prefix.'symbol'] ?? ('NSE:NIFTY_'.(int) $strike.$type));
                if ($ltp > 0) {
                    $prices[$sym] = $ltp;
                    $optionIndex[$this->optionKey($strike, $type)] = $ltp;
                }
            }
        }

        return [
            'snapshot' => $snapshot,
            'options' => $options,
            'spot' => $spot,
            'fut_price' => $futPrice,
            'fut_symbol' => $futSymbol,
            'prices' => $prices,
            'option_index' => $optionIndex,
            'source' => $snapshot['source'] ?? ($options['source'] ?? 'unavailable'),
            'delayed' => (bool) ($snapshot['delayed'] ?? true),
        ];
    }

    public function resolvePriceForTrade(PaperTrade $trade, array $live): ?float
    {
        if (isset($live['prices'][$trade->symbol]) && $live['prices'][$trade->symbol] > 0) {
            return (float) $live['prices'][$trade->symbol];
        }

        if ($trade->segment === 'options' && $trade->strike && $trade->option_type) {
            $key = $this->optionKey((float) $trade->strike, $trade->option_type);
            if (isset($live['option_index'][$key]) && $live['option_index'][$key] > 0) {
                return (float) $live['option_index'][$key];
            }
        }

        if ($trade->segment === 'futures' && ($live['fut_price'] ?? 0) > 0) {
            return (float) $live['fut_price'];
        }

        return $trade->last_ltp ?? $trade->entry_price;
    }

    /** Realistic margin estimate for simulation. */
    public function estimateMargin(string $segment, string $direction, float $qty, float $price, float $spot = 0): float
    {
        $baseSpot = $spot > 0 ? $spot : $price;

        if ($segment === 'options') {
            return $direction === 'buy'
                ? round($qty * $price, 2)
                : round($qty * $baseSpot * 0.18, 2);
        }

        // Futures margin ~12% of contract value
        return round($qty * $price * 0.12, 2);
    }

    /**
     * Evaluate open positions against live LTP and auto-exit any whose SL or Target was hit.
     * Returns array of trades that were auto-closed on this tick.
     */
    public function evaluateOpenPositions(PaperAccount $account, array $live): array
    {
        $triggered = [];
        $open = $account->openTrades()->get();

        foreach ($open as $trade) {
            $ltp = $this->resolvePriceForTrade($trade, $live);
            if ($ltp === null || $ltp <= 0) {
                continue;
            }

            $reason = null;
            if ($trade->direction === 'buy') {
                if ($trade->stop_loss !== null && $ltp <= $trade->stop_loss) {
                    $reason = 'stop_loss';
                } elseif ($trade->target !== null && $ltp >= $trade->target) {
                    $reason = 'target';
                }
            } else {
                if ($trade->stop_loss !== null && $ltp >= $trade->stop_loss) {
                    $reason = 'stop_loss';
                } elseif ($trade->target !== null && $ltp <= $trade->target) {
                    $reason = 'target';
                }
            }

            if ($reason !== null) {
                $exitPrice = $reason === 'stop_loss' ? (float) $trade->stop_loss : (float) $trade->target;
                $closed = $this->closeTrade($trade, $exitPrice, $reason);
                if ($closed) {
                    $triggered[] = [
                        'id' => $closed->id,
                        'symbol' => $closed->instrument_name,
                        'reason' => $reason,
                        'exit_price' => $closed->exit_price,
                        'net_pnl' => $closed->net_pnl,
                    ];
                }
            } else {
                $trade->forceFill([
                    'last_ltp' => $ltp,
                    'last_ltp_at' => now(),
                ])->saveQuietly();
            }
        }

        return $triggered;
    }

    /** Place a new simulated market order for Nifty Futures or Options. */
    public function placeOrder(User $user, array $input): PaperTrade
    {
        $live = $this->liveMarket();
        $segment = $input['segment'];
        $direction = $input['direction'];
        $lots = (int) $input['lots'];
        $lotSize = $this->lotSize();
        $qty = $lots * $lotSize;

        $strike = isset($input['strike']) && $input['strike'] !== '' ? (float) $input['strike'] : null;
        $optionType = $segment === 'options' ? strtoupper((string) ($input['option_type'] ?? '')) : null;
        $expiry = ! empty($input['expiry']) ? $this->parseExpiry($input['expiry']) : null;

        if ($segment === 'options') {
            if (! $strike || ! in_array($optionType, ['CE', 'PE'], true)) {
                throw ValidationException::withMessages(['strike' => 'Select a valid strike and CE/PE option.']);
            }
            $symbol = trim((string) ($input['symbol'] ?? '')) ?: ('NSE:NIFTY_'.(int) $strike.$optionType);
            $name = trim((string) ($input['instrument_name'] ?? '')) ?: ('NIFTY '.($expiry ? $expiry->format('d M').' ' : '').(int) $strike.' '.$optionType);
            $livePx = $live['prices'][$symbol]
                ?? $live['option_index'][$this->optionKey($strike, $optionType)]
                ?? null;
        } else {
            $symbol = trim((string) ($input['symbol'] ?? '')) ?: $live['fut_symbol'];
            $name = trim((string) ($input['instrument_name'] ?? '')) ?: 'NIFTY FUTURES';
            $livePx = $live['fut_price'] > 0 ? $live['fut_price'] : null;
        }

        // Prefer live feed price; allow submitted price if live price is unavailable
        $entryPrice = ($livePx !== null && $livePx > 0)
            ? (float) $livePx
            : (isset($input['entry_price']) && (float) $input['entry_price'] > 0 ? (float) $input['entry_price'] : 0.0);

        if ($entryPrice <= 0) {
            throw ValidationException::withMessages([
                'entry_price' => 'Live price is unavailable right now. Enter a simulation price to place this order.',
            ]);
        }

        $stopLoss = isset($input['stop_loss']) && $input['stop_loss'] !== null && $input['stop_loss'] !== ''
            ? round((float) $input['stop_loss'], 2) : null;
        $target = isset($input['target']) && $input['target'] !== null && $input['target'] !== ''
            ? round((float) $input['target'], 2) : null;

        $this->validateLevels($direction, $entryPrice, $stopLoss, $target);

        $sideInt = $direction === 'buy' ? 1 : -1;
        $entryCharges = ChargesEstimator::forFill($segment, 'MIS', $sideInt, $qty, $entryPrice);
        $margin = $this->estimateMargin($segment, $direction, $qty, $entryPrice, (float) $live['spot']);

        return DB::transaction(function () use ($user, $symbol, $name, $segment, $expiry, $strike, $optionType, $lotSize, $direction, $lots, $qty, $entryPrice, $stopLoss, $target, $entryCharges, $margin, $input) {
            $account = PaperAccount::where('user_id', $user->id)->lockForUpdate()->first();
            if (! $account) {
                $account = PaperAccount::forUser($user);
                $account = PaperAccount::where('id', $account->id)->lockForUpdate()->firstOrFail();
            }

            $required = round($margin + $entryCharges, 2);
            if ($account->cash_balance < $required) {
                throw ValidationException::withMessages([
                    'lots' => 'Insufficient paper margin. Need ₹'.number_format($required, 0).', available ₹'.number_format($account->cash_balance, 0).'.',
                ]);
            }

            $trade = PaperTrade::create([
                'user_id' => $user->id,
                'paper_account_id' => $account->id,
                'symbol' => $symbol,
                'instrument_name' => $name,
                'segment' => $segment,
                'exchange' => 'NSE',
                'underlying' => 'NIFTY',
                'expiry' => $expiry,
                'strike' => $strike,
                'option_type' => $optionType,
                'lot_size' => $lotSize,
                'direction' => $direction,
                'lots' => $lots,
                'quantity' => $qty,
                'entry_price' => round($entryPrice, 2),
                'stop_loss' => $stopLoss,
                'target' => $target,
                'charges' => $entryCharges,
                'margin_used' => $margin,
                'status' => 'open',
                'last_ltp' => round($entryPrice, 2),
                'last_ltp_at' => now(),
                'entry_at' => now(),
                'notes' => isset($input['notes']) ? trim((string) $input['notes']) : null,
            ]);

            $account->cash_balance = round($account->cash_balance - $margin - $entryCharges, 2);
            $account->total_charges = round($account->total_charges + $entryCharges, 2);
            $account->save();

            ActivityLog::record('paper_trade_opened', $trade->instrument_name);

            return $trade;
        });
    }

    /** Update stop loss / target on an open position. */
    public function updateLevels(PaperTrade $trade, ?float $stopLoss, ?float $target): PaperTrade
    {
        if ($trade->status !== 'open') {
            throw ValidationException::withMessages(['status' => 'Only open trades can be modified.']);
        }

        $ref = (float) ($trade->last_ltp ?? $trade->entry_price);
        $this->validateLevels($trade->direction, $ref, $stopLoss, $target, true);

        $trade->stop_loss = $stopLoss !== null ? round($stopLoss, 2) : null;
        $trade->target = $target !== null ? round($target, 2) : null;
        $trade->save();

        return $trade->fresh();
    }

    /** Exit an open paper trade and settle P&L back to the paper account. */
    public function closeTrade(PaperTrade $trade, float $exitPrice, string $reason = 'manual'): ?PaperTrade
    {
        return DB::transaction(function () use ($trade, $exitPrice, $reason) {
            $locked = PaperTrade::where('id', $trade->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'open') {
                return null;
            }

            $account = PaperAccount::where('id', $locked->paper_account_id)->lockForUpdate()->firstOrFail();

            $exitSide = $locked->direction === 'buy' ? -1 : 1;
            $exitCharges = ChargesEstimator::forFill($locked->segment, 'MIS', $exitSide, $locked->quantity, $exitPrice);
            $totalCharges = round($locked->charges + $exitCharges, 2);

            $locked->exit_price = round($exitPrice, 2);
            $locked->exit_at = now();
            $locked->exit_reason = $reason;
            $locked->charges = $totalCharges;
            $locked->status = 'closed';
            $locked->last_ltp = round($exitPrice, 2);
            $locked->last_ltp_at = now();
            $locked->save(); // triggers compute()

            // Return margin + gross P&L - exit charges
            $account->cash_balance = round($account->cash_balance + $locked->margin_used + $locked->gross_pnl - $exitCharges, 2);
            $account->realized_pnl = round($account->realized_pnl + $locked->net_pnl, 2);
            $account->total_charges = round($account->total_charges + $exitCharges, 2);
            $account->save();

            // Keep linked journal trade in sync if already added
            if ($locked->journal_trade_id) {
                $jt = JournalTrade::where('id', $locked->journal_trade_id)->where('user_id', $locked->user_id)->first();
                if ($jt && $jt->status === 'open') {
                    $jt->exit_price = $locked->exit_price;
                    $jt->exit_at = $locked->exit_at;
                    $jt->charges = $locked->charges;
                    $jt->save();
                }
            }

            ActivityLog::record('paper_trade_closed', $locked->instrument_name.' ('.$reason.')');

            return $locked->fresh();
        });
    }

    /** One-click transfer of a paper trade into the user's Trade Journal. */
    public function sendToJournal(PaperTrade $trade, ?string $notes = null): array
    {
        if ($trade->journal_trade_id) {
            $existing = JournalTrade::where('id', $trade->journal_trade_id)
                ->where('user_id', $trade->user_id)
                ->first();
            if ($existing) {
                return ['trade' => $existing, 'created' => false];
            }
        }

        $brokerKey = 'paper:'.$trade->id;
        $existing = JournalTrade::where('user_id', $trade->user_id)
            ->where('broker_key', $brokerKey)
            ->first();

        if ($existing) {
            $trade->forceFill(['journal_trade_id' => $existing->id])->saveQuietly();

            return ['trade' => $existing, 'created' => false];
        }

        return DB::transaction(function () use ($trade, $brokerKey, $notes) {
            $exitReasonLabel = $trade->exit_reason ? ' (exit: '.str_replace('_', ' ', $trade->exit_reason).')' : '';
            $thoughtParts = array_filter([
                'Paper trade'.$exitReasonLabel.'.',
                $notes ?: $trade->notes,
            ]);

            $journal = new JournalTrade([
                'symbol' => $trade->symbol,
                'instrument_name' => $trade->instrument_name,
                'segment' => $trade->segment,
                'exchange' => $trade->exchange ?? 'NSE',
                'underlying' => $trade->underlying ?? 'NIFTY',
                'expiry' => $trade->expiry,
                'strike' => $trade->strike,
                'option_type' => $trade->option_type,
                'lot_size' => $trade->lot_size,
                'direction' => $trade->direction,
                'product' => 'intraday',
                'entry_at' => $trade->entry_at,
                'exit_at' => $trade->status === 'closed' ? $trade->exit_at : null,
                'quantity' => $trade->quantity,
                'entry_price' => $trade->entry_price,
                'exit_price' => $trade->status === 'closed' ? $trade->exit_price : null,
                'stop_loss' => $trade->stop_loss,
                'target' => $trade->target,
                'charges' => $trade->charges,
                'thoughts' => implode(' ', $thoughtParts),
            ]);
            $journal->user_id = $trade->user_id;
            $journal->source = 'paper';
            $journal->broker_key = $brokerKey;
            $journal->imported_at = now();
            $journal->save();

            $trade->forceFill(['journal_trade_id' => $journal->id])->saveQuietly();
            ActivityLog::record('paper_trade_journaled', $trade->instrument_name);

            return ['trade' => $journal, 'created' => true];
        });
    }

    /** Reset paper account balance and close any open positions. */
    public function resetAccount(PaperAccount $account, float $capital = PaperAccount::DEFAULT_CAPITAL, bool $clearHistory = false): PaperAccount
    {
        return DB::transaction(function () use ($account, $capital, $clearHistory) {
            $locked = PaperAccount::where('id', $account->id)->lockForUpdate()->firstOrFail();

            if ($clearHistory) {
                $locked->trades()->delete();
            } else {
                $open = $locked->openTrades()->get();
                foreach ($open as $t) {
                    $t->status = 'closed';
                    $t->exit_price = $t->last_ltp ?? $t->entry_price;
                    $t->exit_at = now();
                    $t->exit_reason = 'reset';
                    $t->save();
                }
            }

            $locked->starting_capital = round($capital, 2);
            $locked->cash_balance = round($capital, 2);
            $locked->realized_pnl = 0;
            $locked->total_charges = 0;
            $locked->reset_count = (int) $locked->reset_count + 1;
            $locked->last_reset_at = now();
            $locked->save();

            return $locked->fresh();
        });
    }

    /** Build full JSON payload for the Paper Trading UI polling endpoint. */
    public function statePayload(User $user): array
    {
        $account = PaperAccount::forUser($user);
        $live = $this->liveMarket();

        $triggered = $this->evaluateOpenPositions($account, $live);
        $account->refresh();

        $openModels = $account->openTrades()->orderByDesc('entry_at')->get();
        $closedModels = $account->trades()->where('status', 'closed')->orderByDesc('exit_at')->limit(50)->get();

        $openTrades = [];
        $usedMargin = 0.0;
        $unrealizedPnl = 0.0;
        foreach ($openModels as $t) {
            $ltp = $this->resolvePriceForTrade($t, $live);
            $arr = $t->toApiArray($ltp);
            $openTrades[] = $arr;
            $usedMargin += (float) $t->margin_used;
            $unrealizedPnl += (float) ($arr['unrealized_pnl'] ?? 0);
        }

        $closedTrades = $closedModels->map(fn ($t) => $t->toApiArray())->all();
        $allClosed = $account->trades()->where('status', 'closed')->get(['net_pnl']);
        $wins = $allClosed->where('net_pnl', '>', 0)->count();
        $totalClosed = $allClosed->count();

        $equity = round($account->cash_balance + $usedMargin + $unrealizedPnl, 2);

        return [
            'account' => [
                'starting_capital' => $account->starting_capital,
                'cash_balance' => $account->cash_balance,
                'used_margin' => round($usedMargin, 2),
                'realized_pnl' => $account->realized_pnl,
                'unrealized_pnl' => round($unrealizedPnl, 2),
                'total_pnl' => round($account->realized_pnl + $unrealizedPnl, 2),
                'total_charges' => $account->total_charges,
                'equity' => $equity,
                'return_pct' => $account->starting_capital > 0
                    ? round(($equity - $account->starting_capital) / $account->starting_capital * 100, 2)
                    : 0,
                'win_rate' => $totalClosed > 0 ? round($wins / $totalClosed * 100, 1) : null,
                'closed_count' => $totalClosed,
                'open_count' => count($openTrades),
                'lot_size' => $this->lotSize(),
            ],
            'market' => [
                'source' => $live['source'],
                'delayed' => $live['delayed'],
                'spot' => $live['spot'],
                'fut_price' => $live['fut_price'],
                'fut_symbol' => $live['fut_symbol'],
                'fut_change' => $live['snapshot']['indices']['nifty_fut']['ch'] ?? null,
                'fut_change_pct' => $live['snapshot']['indices']['nifty_fut']['chp'] ?? null,
                'spot_change' => $live['snapshot']['indices']['nifty']['ch'] ?? null,
                'spot_change_pct' => $live['snapshot']['indices']['nifty']['chp'] ?? null,
                'vix' => $live['snapshot']['indices']['vix']['lp'] ?? null,
                'updated_at' => $live['snapshot']['updated_at'] ?? now('Asia/Kolkata')->format('H:i:s'),
                'status' => MarketDataService::marketStatus(),
            ],
            'options' => $live['options'],
            'open_trades' => $openTrades,
            'closed_trades' => $closedTrades,
            'triggered' => $triggered,
            'live_feed' => LiveFeed::isLive(),
        ];
    }

    /**
     * Ultra-light 1-second tick payload backed strictly by LiveFeed WebSocket cache.
     * Zero external REST API calls. Evaluates SL/Target hits immediately on live ticks.
     */
    public function tickPayload(User $user): array
    {
        $ms = MarketDataService::marketStatus();
        $isOpen = $ms['state'] === 'open';
        $isLive = LiveFeed::isLive();

        if (! $isLive) {
            return [
                'live' => false,
                'market_open' => $isOpen,
                'ts' => time(),
            ];
        }

        $niftySym = TwConfig::get('symbols.nifty');
        $futSym = FyersClient::currentNiftyFuture();
        $raw = \Illuminate\Support\Facades\Cache::get('tw.live.q', []);
        $minTs = time() - 120;

        $prices = [];
        foreach ($raw as $sym => $q) {
            if (isset($q['lp'], $q['t']) && $q['t'] >= $minTs && (float) $q['lp'] > 0) {
                $prices[$sym] = (float) $q['lp'];
            }
        }

        $spot = $prices[$niftySym] ?? 0.0;
        $futPrice = $prices[$futSym] ?? 0.0;

        $live = [
            'spot' => $spot,
            'fut_price' => $futPrice,
            'fut_symbol' => $futSym,
            'prices' => $prices,
            'option_index' => [],
        ];

        $account = PaperAccount::forUser($user);
        $triggered = $this->evaluateOpenPositions($account, $live);
        if ($triggered) {
            $account->refresh();
        }

        $openModels = $account->openTrades()->orderByDesc('entry_at')->get();
        $openTrades = [];
        $usedMargin = 0.0;
        $unrealizedPnl = 0.0;
        foreach ($openModels as $t) {
            $ltp = $this->resolvePriceForTrade($t, $live);
            $arr = $t->toApiArray($ltp);
            $openTrades[] = $arr;
            $usedMargin += (float) $t->margin_used;
            $unrealizedPnl += (float) ($arr['unrealized_pnl'] ?? 0);
        }

        $equity = round($account->cash_balance + $usedMargin + $unrealizedPnl, 2);

        return [
            'live' => true,
            'market_open' => $isOpen,
            'ts' => time(),
            'updated_at' => now('Asia/Kolkata')->format('H:i:s'),
            'spot' => $spot > 0 ? $spot : null,
            'fut_price' => $futPrice > 0 ? $futPrice : null,
            'fut_symbol' => $futSym,
            'quotes' => $prices,
            'open_trades' => $openTrades,
            'account' => [
                'cash_balance' => $account->cash_balance,
                'used_margin' => round($usedMargin, 2),
                'realized_pnl' => $account->realized_pnl,
                'unrealized_pnl' => round($unrealizedPnl, 2),
                'total_pnl' => round($account->realized_pnl + $unrealizedPnl, 2),
                'equity' => $equity,
                'return_pct' => $account->starting_capital > 0
                    ? round(($equity - $account->starting_capital) / $account->starting_capital * 100, 2)
                    : 0,
                'open_count' => count($openTrades),
            ],
            'triggered' => $triggered,
        ];
    }

    private function validateLevels(string $direction, float $refPrice, ?float $stopLoss, ?float $target, bool $isModify = false): void
    {
        $label = $isModify ? 'current price' : 'entry price';
        if ($stopLoss !== null) {
            if ($stopLoss <= 0) {
                throw ValidationException::withMessages(['stop_loss' => 'Stop loss must be greater than 0.']);
            }
            if ($direction === 'buy' && $stopLoss >= $refPrice) {
                throw ValidationException::withMessages(['stop_loss' => "For a BUY trade, stop loss must be below the {$label} ({$refPrice})."]);
            }
            if ($direction === 'sell' && $stopLoss <= $refPrice) {
                throw ValidationException::withMessages(['stop_loss' => "For a SELL trade, stop loss must be above the {$label} ({$refPrice})."]);
            }
        }

        if ($target !== null) {
            if ($target <= 0) {
                throw ValidationException::withMessages(['target' => 'Target must be greater than 0.']);
            }
            if ($direction === 'buy' && $target <= $refPrice) {
                throw ValidationException::withMessages(['target' => "For a BUY trade, target must be above the {$label} ({$refPrice})."]);
            }
            if ($direction === 'sell' && $target >= $refPrice) {
                throw ValidationException::withMessages(['target' => "For a SELL trade, target must be below the {$label} ({$refPrice})."]);
            }
        }
    }

    private function optionKey(float $strike, string $type): string
    {
        return number_format($strike, 2, '.', '').':'.strtoupper($type);
    }

    private function parseExpiry(string $raw): ?Carbon
    {
        try {
            return Carbon::parse($raw);
        } catch (Throwable) {
            return null;
        }
    }
}
