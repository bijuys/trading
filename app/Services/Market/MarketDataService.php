<?php

namespace App\Services\Market;

use App\Models\Heavyweight;
use App\Models\IndexConstituent;
use App\Models\OiSnapshot;
use App\Services\TwConfig;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Orchestrates every market number shown on the dashboard.
 * Primary source: Fyers (real-time). Fallbacks: Yahoo Finance (delayed) and NSE website JSON.
 * All results are cached briefly so many users share one upstream request.
 */
class MarketDataService
{
    /** Free global symbols (Yahoo) */
    public const MACRO = [
        'crude' => ['symbol' => 'CL=F', 'label' => 'Crude Oil (WTI)', 'unit' => '$'],
        'brent' => ['symbol' => 'BZ=F', 'label' => 'Brent Crude', 'unit' => '$'],
        'usdinr' => ['symbol' => 'INR=X', 'label' => 'USD / INR', 'unit' => '₹'],
        'dxy' => ['symbol' => 'DX-Y.NYB', 'label' => 'Dollar Index', 'unit' => ''],
        'gold' => ['symbol' => 'GC=F', 'label' => 'Gold', 'unit' => '$'],
        'us10y' => ['symbol' => '^TNX', 'label' => 'US 10Y Yield', 'unit' => '%'],
    ];

    public const GLOBAL = [
        'sp500fut' => ['symbol' => 'ES=F', 'label' => 'S&P 500 Fut'],
        'nasdaqfut' => ['symbol' => 'NQ=F', 'label' => 'Nasdaq Fut'],
        'dow' => ['symbol' => '^DJI', 'label' => 'Dow Jones'],
        'nikkei' => ['symbol' => '^N225', 'label' => 'Nikkei 225'],
        'hangseng' => ['symbol' => '^HSI', 'label' => 'Hang Seng'],
        'ftse' => ['symbol' => '^FTSE', 'label' => 'FTSE 100'],
    ];

    private const YAHOO_INDIA = [
        'nifty' => '^NSEI',
        'banknifty' => '^NSEBANK',
        'vix' => '^INDIAVIX',
    ];

    public function __construct(
        private FyersClient $fyers,
        private YahooClient $yahoo,
        private NseClient $nse,
    ) {}

    public function usingFyers(): bool
    {
        return $this->fyers->isConnected();
    }

    public static function marketStatus(?Carbon $now = null): array
    {
        $now = ($now ?? now('Asia/Kolkata'))->copy()->setTimezone('Asia/Kolkata');
        $open = $now->copy()->setTime(9, 15);
        $close = $now->copy()->setTime(15, 30);
        $weekday = ! $now->isWeekend();

        $state = 'closed';
        if ($weekday && $now->between($now->copy()->setTime(9, 0), $open, false)) {
            $state = 'pre-open';
        } elseif ($weekday && $now->between($open, $close)) {
            $state = 'open';
        }

        return [
            'state' => $state,
            'label' => ['open' => 'Market Open', 'pre-open' => 'Pre-open', 'closed' => 'Market Closed'][$state],
            'ist' => $now->format('d M Y, H:i:s'),
            'note' => 'Exchange holidays are not detected automatically.',
        ];
    }

    /** Everything that refreshes every few seconds. */
    public function snapshot(): array
    {
        $ttl = max(3, TwConfig::int('refresh_seconds', 10) - 2);

        return Cache::remember('tw.snapshot', $ttl, fn () => $this->buildSnapshot());
    }

    /**
     * Indian indices and stocks: today's position is measured from today's opening price, never yesterday's close.
     * Rewrites ch / chp to be relative to the open.
     */
    public static function fromOpen(?array $q): ?array
    {
        if (! $q || ! isset($q['lp'])) {
            return $q;
        }
        $open = (float) ($q['open'] ?? 0);
        // No open yet (pre-open) → no change shown, rather than falling back to yesterday's close
        $q['ch'] = $open > 0 ? round($q['lp'] - $open, 4) : null;
        $q['chp'] = $open > 0 ? round(($q['lp'] - $open) / $open * 100, 2) : null;

        return $q;
    }

    private function buildSnapshot(): array
    {
        $errors = [];
        $sym = [
            'nifty' => TwConfig::get('symbols.nifty'),
            'banknifty' => TwConfig::get('symbols.banknifty'),
            'vix' => TwConfig::get('symbols.vix'),
            'nifty_fut' => FyersClient::currentNiftyFuture(),
        ];
        $heavy = Heavyweight::where('is_active', true)->orderBy('sort')->orderByDesc('weight')->limit(10)->get();

        $indices = [];
        $stocks = [];
        $source = 'free';

        if ($this->fyers->isConnected()) {
            try {
                $stockSyms = $heavy->mapWithKeys(fn ($h) => [$h->symbol => 'NSE:'.$h->symbol.'-EQ'])->all();
                $q = $this->fyers->quotes(array_merge(array_values($sym), array_values($stockSyms)));
                foreach ($sym as $k => $s) {
                    if (isset($q[$s])) {
                        $indices[$k] = $q[$s];
                    }
                }
                foreach ($stockSyms as $k => $s) {
                    if (isset($q[$s])) {
                        $stocks[$k] = $q[$s];
                    }
                }
                $source = 'fyers';
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }

        // Fallback for anything Fyers did not give us
        $yahooWanted = [];
        foreach (self::YAHOO_INDIA as $k => $y) {
            if (! isset($indices[$k])) {
                $yahooWanted[$k] = $y;
            }
        }
        foreach ($heavy as $h) {
            if (! isset($stocks[$h->symbol])) {
                $yahooWanted['stk:'.$h->symbol] = $h->symbol.'.NS';
            }
        }
        foreach (self::MACRO + self::GLOBAL as $k => $m) {
            $yahooWanted['g:'.$k] = $m['symbol'];
        }

        $yq = $this->yahoo->quotes(array_values($yahooWanted));
        $global = $macro = [];
        foreach ($yahooWanted as $k => $y) {
            $quote = $yq[$y] ?? null;
            if (! $quote) {
                continue;
            }
            if (str_starts_with($k, 'stk:')) {
                $stocks[substr($k, 4)] = $quote;
            } elseif (str_starts_with($k, 'g:')) {
                $key = substr($k, 2);
                if (isset(self::MACRO[$key])) {
                    $macro[$key] = $quote + self::MACRO[$key];
                } else {
                    $global[$key] = $quote + self::GLOBAL[$key];
                }
            } else {
                $indices[$k] = $quote;
            }
        }

        // Indian instruments: change since today's open
        $indices = array_map([self::class, 'fromOpen'], $indices);
        $stocks = array_map([self::class, 'fromOpen'], $stocks);

        $nifty = $indices['nifty']['lp'] ?? null;

        $heavyweights = $heavy->map(function ($h) use ($stocks, $nifty) {
            $q = $stocks[$h->symbol] ?? null;
            $chp = $q['chp'] ?? null;

            return [
                'symbol' => $h->symbol,
                'name' => $h->name,
                'weight' => $h->weight,
                'lp' => $q['lp'] ?? null,
                'chp' => $chp,
                // Approx Nifty points contributed = index level × weight × stock % change
                'points' => ($nifty && $chp !== null) ? round($nifty * ($h->weight / 100) * ($chp / 100), 1) : null,
            ];
        })->values()->all();

        $premium = (isset($indices['nifty_fut'], $indices['nifty']))
            ? round($indices['nifty_fut']['lp'] - $indices['nifty']['lp'], 2) : null;

        $breadth = collect($heavyweights)->whereNotNull('chp');

        return [
            'source' => $source,
            'delayed' => $source !== 'fyers',
            'updated_at' => now('Asia/Kolkata')->format('H:i:s'),
            'market' => self::marketStatus(),
            'symbols' => $sym,
            'indices' => $indices,
            'futures_premium' => $premium,
            'macro' => $macro,
            'global' => $global,
            'heavyweights' => $heavyweights,
            'heavyweight_breadth' => [
                'advancing' => $breadth->where('chp', '>', 0)->count(),
                'declining' => $breadth->where('chp', '<', 0)->count(),
                'points' => round($breadth->sum('points'), 1),
            ],
            'orderflow' => $this->orderFlow($sym['nifty_fut'], $indices['nifty_fut'] ?? null, $errors),
            'errors' => array_values(array_unique($errors)),
        ];
    }

    /** Depth-based order flow + big order detection on the Nifty future (Fyers only). */
    private function orderFlow(string $futSymbol, ?array $futQuote, array &$errors): ?array
    {
        if (! $this->fyers->isConnected()) {
            return null;
        }
        try {
            $d = $this->fyers->depth($futSymbol);
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();

            return null;
        }
        if (! $d) {
            return null;
        }

        $threshold = TwConfig::int('big_order_qty', 15000);
        $lot = max(1, TwConfig::int('nifty_lot_size', 75));
        $buy = (float) ($d['totalbuyqty'] ?? 0);
        $sell = (float) ($d['totalsellqty'] ?? 0);
        $bids = collect($d['bids'] ?? [])->map(fn ($b) => ['price' => (float) $b['price'], 'qty' => (float) $b['volume'], 'orders' => (int) ($b['ord'] ?? 0)])->all();
        $asks = collect($d['ask'] ?? $d['asks'] ?? [])->map(fn ($b) => ['price' => (float) $b['price'], 'qty' => (float) $b['volume'], 'orders' => (int) ($b['ord'] ?? 0)])->all();

        // Big resting orders in the visible book
        $walls = collect($bids)->map(fn ($b) => $b + ['side' => 'bid'])
            ->merge(collect($asks)->map(fn ($a) => $a + ['side' => 'ask']))
            ->filter(fn ($l) => $l['qty'] >= $threshold)
            ->map(fn ($l) => $l + ['lots' => (int) round($l['qty'] / $lot)])
            ->values()->all();

        // Traded volume between two snapshots, classified by who crossed the spread (quote rule, then tick rule):
        // a trade at or above the previous best ask = buyer-initiated, at or below the previous best bid = seller-initiated.
        $vol = (float) ($d['v'] ?? $futQuote['volume'] ?? 0);
        $ltp = (float) ($d['ltp'] ?? $futQuote['lp'] ?? 0);
        $bestBid = (float) ($bids[0]['price'] ?? 0);
        $bestAsk = (float) ($asks[0]['price'] ?? 0);
        $prev = Cache::get('tw.fut.prev');
        $day = now('Asia/Kolkata')->format('Ymd');
        $tradesKey = 'tw.bigtrades.'.$day;
        $trades = Cache::get($tradesKey, []);
        if (! LiveFeed::isLive() && $prev && $vol > $prev['vol'] && ($prev['day'] ?? $day) === $day) {
            $dv = $vol - $prev['vol'];
            $side = self::aggressor($ltp, $prev);
            self::recordFlow($day, $ltp, $dv, $side);
            if ($dv >= $threshold) {
                array_unshift($trades, [
                    'time' => now('Asia/Kolkata')->format('H:i:s'),
                    'qty' => $dv,
                    'lots' => (int) round($dv / $lot),
                    'price' => $ltp,
                    'side' => $side > 0 ? 'buy' : ($side < 0 ? 'sell' : 'neutral'),
                ]);
                $trades = array_slice($trades, 0, 40);
                Cache::put($tradesKey, $trades, now()->endOfDay());
            }
        }
        Cache::put('tw.fut.prev', ['vol' => $vol, 'ltp' => $ltp, 'bid' => $bestBid, 'ask' => $bestAsk, 'day' => $day,
            'side' => isset($side) && $side !== 0 ? $side : ($prev['side'] ?? 0)], 600);

        $total = $buy + $sell;

        return [
            'symbol' => $futSymbol,
            'ltp' => $ltp ?: null,
            'oi' => isset($d['oi']) ? (float) $d['oi'] : null,
            'volume' => $vol ?: null,
            'total_buy_qty' => $buy,
            'total_sell_qty' => $sell,
            'buy_pct' => $total > 0 ? round($buy / $total * 100, 1) : null,
            'bids' => $bids,
            'asks' => $asks,
            'walls' => $walls,
            'big_trades' => $trades,
            'threshold' => $threshold,
        ];
    }

    /** +1 buyer-initiated, −1 seller-initiated, 0 unknown. */
    public static function aggressor(float $ltp, array $prev): int
    {
        if (($prev['ask'] ?? 0) > 0 && $ltp >= $prev['ask']) {
            return 1;
        }
        if (($prev['bid'] ?? 0) > 0 && $ltp <= $prev['bid']) {
            return -1;
        }
        if ($ltp > ($prev['ltp'] ?? $ltp)) {
            return 1;
        }
        if ($ltp < ($prev['ltp'] ?? $ltp)) {
            return -1;
        }

        return (int) ($prev['side'] ?? 0); // unchanged price: same side as the last move
    }

    /** One classified flow sample: [IST-shifted epoch, price, volume, side]. Kept for the day. */
    private static function recordFlow(string $day, float $price, float $dv, int $side): void
    {
        $key = 'tw.flow.'.$day;
        $flow = Cache::get($key, []);
        $flow[] = [time() + 19800, round($price, 2), $dv, $side];
        Cache::put($key, array_slice($flow, -5000), now()->endOfDay());
    }

    /**
     * Per-candle buying vs selling for the chart, plus "power trades".
     * Candles covered by live order-book samples use the classified flow ('feed');
     * other candles fall back to an estimate from the futures candle itself ('est': where it closed in its range).
     */
    public function flowFor(array $candles, array $todayFut, int $tf): array
    {
        $samples = Cache::get('tw.flow.'.now('Asia/Kolkata')->format('Ymd'), []);
        $threshold = TwConfig::int('big_order_qty', 15000);
        $lot = max(1, TwConfig::int('nifty_lot_size', 75));
        $times = array_column($candles, 'time');
        $find = function (int $t) use ($times) { // candle that contains time t (binary search)
            $lo = 0;
            $hi = count($times) - 1;
            if ($hi < 0 || $t < $times[0]) {
                return null;
            }
            while ($lo < $hi) {
                $mid = intdiv($lo + $hi + 1, 2);
                $times[$mid] <= $t ? $lo = $mid : $hi = $mid - 1;
            }

            return $times[$lo];
        };

        $bars = [];
        $power = [];
        foreach ($samples as [$t, $price, $dv, $side]) {
            $ct = $find((int) $t);
            if ($ct === null || $t >= $ct + $tf * 60 + 60) {
                continue;
            }
            $bars[$ct] ??= ['time' => $ct, 'buy' => 0.0, 'sell' => 0.0, 'src' => 'feed'];
            if ($side > 0) {
                $bars[$ct]['buy'] += $dv;
            } elseif ($side < 0) {
                $bars[$ct]['sell'] += $dv;
            } else {
                $bars[$ct]['buy'] += $dv / 2;
                $bars[$ct]['sell'] += $dv / 2;
            }
            if ($dv >= $threshold) {
                $power[] = ['time' => $ct, 'at' => gmdate('H:i:s', $t), 'price' => $price, 'qty' => $dv, 'lots' => (int) round($dv / $lot), 'side' => $side];
            }
        }
        // Estimate for today's candles the live feed didn't see
        foreach ($todayFut as $f) {
            $ct = $f[0] + 19800;
            if (isset($bars[$ct]) || ! in_array($ct, $times, true)) {
                continue;
            }
            $range = $f[2] - $f[3];
            $b = $range > 0 ? ($f[4] - $f[3]) / $range : 0.5;
            $bars[$ct] = ['time' => $ct, 'buy' => $f[5] * $b, 'sell' => $f[5] * (1 - $b), 'src' => 'est'];
        }
        ksort($bars);

        // Who is in control right now: classified volume in the last 2 and 5 minutes
        $now = time() + 19800;
        $window = function (int $sec) use ($samples, $now) {
            $b = $s = 0.0;
            foreach ($samples as [$t, , $dv, $side]) {
                if ($t >= $now - $sec) {
                    $side > 0 ? $b += $dv : ($side < 0 ? $s += $dv : null);
                }
            }

            return $b + $s > 0 ? ['buy_pct' => round($b / ($b + $s) * 100, 1), 'buy' => $b, 'sell' => $s] : null;
        };

        return [
            'bars' => array_map(fn ($x) => $x + ['delta' => round($x['buy'] - $x['sell']), 'vol' => round($x['buy'] + $x['sell'])], array_values($bars)),
            'power' => array_slice($power, -60),
            'live' => ['m2' => $window(120), 'm5' => $window(300)],
            'samples' => count($samples),
            'threshold_lots' => (int) round($threshold / $lot),
        ];
    }

    /**
     * Small intraday line charts: Bank Nifty, Sensex and the first 5 heavyweights.
     * Latest session's 5-minute closes, cached 60s.
     */
    /**
     * Volume picture for the dashboard: today's volume, the current 5-minute candle and how both compare
     * with the same time of day over the previous sessions (relative volume).
     * Nifty / Bank Nifty use their current-month futures (indices have no traded volume of their own);
     * without Fyers, Yahoo's index volume is used instead. Cached 60 s.
     */
    public function volumes(): array
    {
        return Cache::remember('tw.volumes', 300, function () { // 5-min: averages barely move, and Fyers' data budget is small
            $niftyFut = FyersClient::currentNiftyFuture();
            $items = [
                'nifty' => ['fyers' => $niftyFut, 'yahoo' => '^NSEI', 'basis' => 'futures'],
                'banknifty' => ['fyers' => FyersClient::currentFuture('BANKNIFTY'), 'yahoo' => '^NSEBANK', 'basis' => 'futures'],
            ];
            foreach (Heavyweight::where('is_active', true)->orderBy('sort')->orderByDesc('weight')->limit(10)->get() as $h) {
                $items['stk_'.$h->symbol] = ['fyers' => 'NSE:'.$h->symbol.'-EQ', 'yahoo' => $h->symbol.'.NS', 'basis' => 'stock'];
            }

            $candles = [];
            $source = [];
            if ($this->fyers->isConnected()) {
                $from = now('Asia/Kolkata')->subDays(8);
                foreach ($items as $k => $it) {
                    try {
                        $c = $this->fyers->history($it['fyers'], '5', $from, now('Asia/Kolkata'));
                        if ($c && array_sum(array_column($c, 5)) > 0) {
                            $candles[$k] = $c;
                            $source[$k] = $it['basis'] === 'futures' ? 'futures' : 'fyers';
                        }
                    } catch (Throwable) {
                        // fall back below
                    }
                }
            }
            $missing = array_diff_key($items, $candles);
            if ($missing) {
                foreach ($this->yahoo->candlesMany(array_map(fn ($it) => $it['yahoo'], $missing), '5d', '5m') as $k => $c) {
                    if (array_sum(array_column($c, 5)) > 0) {
                        $candles[$k] = $c;
                        $source[$k] = $items[$k]['basis'] === 'futures' ? 'index' : 'yahoo';
                    }
                }
            }

            $out = [];
            foreach ($candles as $k => $c) {
                if ($v = self::volumeStats($c)) {
                    $out[$k] = $v + ['basis' => $source[$k]];
                }
            }
            $out['nifty_fut'] = ($out['nifty']['basis'] ?? null) === 'futures' ? $out['nifty'] : null;

            return $out;
        });
    }

    /**
     * @param  array<int,array>  $candles  5-minute [epoch, o, h, l, c, v], several sessions
     */
    public static function volumeStats(array $candles, ?int $nowTs = null): ?array
    {
        $days = [];
        foreach ($candles as $c) {
            $ist = (int) $c[0] + 19800;
            $slot = intdiv(($ist % 86400) - (9 * 3600 + 15 * 60), 300);
            if ($slot < 0 || $slot > 75) {
                continue;
            }
            $days[gmdate('Y-m-d', $ist)][$slot] = ($days[gmdate('Y-m-d', $ist)][$slot] ?? 0) + (float) $c[5];
        }
        if (! $days) {
            return null;
        }
        ksort($days);
        $todayKey = array_key_last($days);
        $today = $days[$todayKey];
        ksort($today);
        $prior = array_slice(array_diff_key($days, [$todayKey => 1]), -5, null, true);
        $lastSlot = array_key_last($today);
        $total = array_sum($today);

        // The newest candle may still be forming: compare it pro-rata with the time elapsed
        $nowTs ??= time();
        $lastStart = strtotime($todayKey.' 00:00:00 UTC') - 19800 + 9 * 3600 + 15 * 60 + $lastSlot * 300;
        $elapsed = max(0.15, min(1, ($nowTs - $lastStart) / 300));

        $slotAvg = fn (int $s) => ($vals = array_values(array_filter(array_map(fn ($d) => $d[$s] ?? null, $prior), fn ($v) => $v !== null && $v > 0)))
            ? array_sum($vals) / count($vals) : null;
        $cumAvg = $prior ? array_sum(array_map(fn ($d) => array_sum(array_filter($d, fn ($s) => $s <= $lastSlot, ARRAY_FILTER_USE_KEY)), $prior)) / count($prior) : null;
        $avgCur = $slotAvg($lastSlot);
        $cur = (float) $today[$lastSlot];
        $rvol = $cumAvg ? round($total / $cumAvg, 2) : null;
        $r5 = $avgCur ? round($cur / ($avgCur * $elapsed), 2) : null;

        $bars = [];
        foreach (array_slice($today, -24, null, true) as $s => $v) {
            $bars[] = [$s, round($v), $slotAvg($s) ? round($slotAvg($s)) : null];
        }
        $series = [];
        foreach ($today as $s => $v) {
            $series[] = [strtotime($todayKey.' 00:00:00 UTC') + 9 * 3600 + 15 * 60 + $s * 300, round($v)]; // IST-shifted epoch, like minis points
        }

        return [
            'today' => round($total),
            'cur5' => round($cur),
            'cur5_avg' => $avgCur ? round($avgCur) : null,
            'cur5_ratio' => $r5,
            'forming' => $elapsed < 1,
            'rvol' => $rvol,
            'level' => $rvol === null ? null : ($rvol >= 1.5 ? 'very high' : ($rvol >= 1.1 ? 'high' : ($rvol >= 0.8 ? 'normal' : ($rvol >= 0.5 ? 'low' : 'very low')))),
            'avg_day' => $prior ? round(array_sum(array_map('array_sum', $prior)) / count($prior)) : null,
            'sessions' => count($prior),
            'bars' => $bars,
            'series' => $series,
            'date' => $todayKey,
        ];
    }

    public function minis(): array
    {
        return Cache::remember('tw.minis', 120, function () {
            $items = [
                'banknifty' => ['label' => 'BANK NIFTY', 'fyers' => TwConfig::get('symbols.banknifty'), 'yahoo' => '^NSEBANK'],
                'sensex' => ['label' => 'SENSEX', 'fyers' => TwConfig::get('symbols.sensex'), 'yahoo' => '^BSESN'],
            ];
            foreach (Heavyweight::where('is_active', true)->orderBy('sort')->orderByDesc('weight')->limit(5)->get() as $h) {
                $items['stk_'.$h->symbol] = ['label' => $h->symbol, 'name' => $h->name, 'fyers' => 'NSE:'.$h->symbol.'-EQ', 'yahoo' => $h->symbol.'.NS'];
            }

            $data = [];
            $source = 'free';
            if ($this->fyers->isConnected()) {
                try {
                    $q = $this->fyers->quotes(array_column($items, 'fyers'));
                    $from = now('Asia/Kolkata')->subDays(6);
                    foreach ($items as $k => $it) {
                        $quote = $q[$it['fyers']] ?? null;
                        $candles = $this->fyers->history($it['fyers'], '5', $from, now('Asia/Kolkata'));
                        if (! $quote || ! $candles) {
                            continue;
                        }
                        // keep only the latest trading session
                        $lastDay = gmdate('Y-m-d', end($candles)[0] + 19800);
                        $session = array_values(array_filter($candles, fn ($c) => gmdate('Y-m-d', $c[0] + 19800) === $lastDay));
                        $points = array_map(fn ($c) => [(int) $c[0], round((float) $c[4], 2)], $session);
                        $open = ($quote['open'] ?? 0) > 0 ? $quote['open'] : (float) ($session[0][1] ?? 0);
                        $data[$k] = ['lp' => $quote['lp'], 'prev_close' => $quote['prev_close'], 'open' => $open, 'points' => $points];
                    }
                    $source = 'fyers';
                } catch (Throwable) {
                    $data = [];
                }
            }
            $missing = array_diff_key($items, $data);
            if ($missing) {
                $data += $this->yahoo->intradayMany(array_map(fn ($it) => $it['yahoo'], $missing));
            }

            $out = [];
            foreach ($items as $k => $it) {
                $d = $data[$k] ?? null;
                $prev = $d['prev_close'] ?? 0;
                $out[] = [
                    'key' => $k,
                    'label' => $it['label'],
                    'name' => $it['name'] ?? null,
                    'lp' => $d['lp'] ?? null,
                    // change since today's open (Indian indices / stocks are never compared with yesterday's close)
                    'chp' => ($d && ($o = ($d['open'] ?? 0) > 0 ? $d['open'] : ($d['points'][0][1] ?? 0)) > 0) ? round(($d['lp'] - $o) / $o * 100, 2) : null,
                    'prev_close' => $prev ?: null,
                    'open' => ($d['open'] ?? 0) > 0 ? round($d['open'], 2) : ($d['points'][0][1] ?? null),
                    // IST-shifted epoch seconds for display
                    'points' => $d ? array_map(fn ($p) => [$p[0] + 19800, $p[1]], $d['points']) : [],
                ];
            }

            return ['source' => $source, 'items' => $out];
        }) + ['volumes' => $this->safeVolumes()];
    }

    private function safeVolumes(): array
    {
        try {
            return $this->volumes();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Nifty 50 market breadth + sector heatmap data. One quotes call for all 50 (Fyers) or a parallel
     * free fallback; cached for the dashboard refresh interval (min 15s).
     */
    public function breadth(): ?array
    {
        $ttl = max(15, TwConfig::int('refresh_seconds', 10));

        return Cache::remember('tw.breadth', $ttl, function () {
            $members = IndexConstituent::where('is_active', true)->get();
            if ($members->isEmpty()) {
                return null;
            }
            $quotes = [];
            $source = 'free';
            if ($this->fyers->isConnected()) {
                try {
                    $q = $this->fyers->quotes($members->map(fn ($m) => 'NSE:'.$m->symbol.'-EQ')->all());
                    foreach ($members as $m) {
                        if (isset($q['NSE:'.$m->symbol.'-EQ'])) {
                            $quotes[$m->symbol] = $q['NSE:'.$m->symbol.'-EQ'];
                        }
                    }
                    $source = 'fyers';
                } catch (Throwable) {
                    $quotes = [];
                }
            }
            $missing = $members->reject(fn ($m) => isset($quotes[$m->symbol]));
            if ($missing->isNotEmpty()) {
                $yq = $this->yahoo->quotes($missing->map(fn ($m) => $m->symbol.'.NS')->values()->all());
                foreach ($missing as $m) {
                    if (isset($yq[$m->symbol.'.NS'])) {
                        $quotes[$m->symbol] = $yq[$m->symbol.'.NS'];
                    }
                }
            }
            if (! $quotes) {
                return null;
            }

            $nifty = $this->snapshot()['indices']['nifty']['lp'] ?? null;
            $totalW = max(0.01, $members->whereIn('symbol', array_keys($quotes))->sum('weight'));
            $stocks = [];
            foreach ($members as $m) {
                $q = self::fromOpen($quotes[$m->symbol] ?? null);
                if (! $q || $q['chp'] === null) {
                    continue;
                }
                $w = $m->weight / $totalW * 100; // normalised to the stocks we have prices for
                $nearHigh = ($q['high'] ?? 0) > 0 && $q['lp'] >= $q['high'] * 0.998;
                $nearLow = ($q['low'] ?? 0) > 0 && $q['lp'] <= $q['low'] * 1.002;
                $stocks[] = [
                    'symbol' => $m->symbol, 'name' => $m->name, 'sector' => $m->sector, 'weight' => round($w, 2),
                    'lp' => $q['lp'], 'chp' => round($q['chp'], 2),
                    'points' => $nifty ? round($nifty * $w / 100 * $q['chp'] / 100, 1) : null,
                    'near_high' => $nearHigh, 'near_low' => $nearLow,
                ];
            }
            $c = collect($stocks);
            $adv = $c->where('chp', '>', 0)->count();
            $dec = $c->where('chp', '<', 0)->count();

            $buckets = [['label' => '≤ −2%', 'min' => -INF, 'max' => -2], ['label' => '−2 to −1%', 'min' => -2, 'max' => -1], ['label' => '−1 to 0%', 'min' => -1, 'max' => 0],
                ['label' => '0 to +1%', 'min' => 0, 'max' => 1], ['label' => '+1 to +2%', 'min' => 1, 'max' => 2], ['label' => '≥ +2%', 'min' => 2, 'max' => INF]];
            $dist = array_map(fn ($b) => ['label' => $b['label'], 'side' => $b['max'] <= 0 ? 'down' : 'up',
                'count' => $c->filter(fn ($s) => $b['max'] <= 0 ? ($s['chp'] > $b['min'] && $s['chp'] <= $b['max'] && $s['chp'] < 0) : ($s['chp'] >= $b['min'] && $s['chp'] < $b['max'] && $s['chp'] > 0))->count()], $buckets);

            $sectors = $c->groupBy('sector')->map(function ($g, $name) {
                $w = $g->sum('weight');

                return [
                    'sector' => $name, 'weight' => round($w, 2), 'stocks' => $g->count(),
                    'chp' => $w > 0 ? round($g->sum(fn ($s) => $s['chp'] * $s['weight']) / $w, 2) : 0,
                    'points' => round($g->sum('points'), 1),
                    'adv' => $g->where('chp', '>', 0)->count(), 'dec' => $g->where('chp', '<', 0)->count(),
                ];
            })->sortByDesc('weight')->values();

            return [
                'source' => $source,
                'updated_at' => now('Asia/Kolkata')->format('H:i:s'),
                'count' => $c->count(),
                'advances' => $adv,
                'declines' => $dec,
                'unchanged' => $c->count() - $adv - $dec,
                'ad_ratio' => $dec ? round($adv / $dec, 2) : null,
                'near_high' => $c->where('near_high', true)->count(),
                'near_low' => $c->where('near_low', true)->count(),
                'weighted_chp' => round($c->sum(fn ($s) => $s['chp'] * $s['weight']) / 100, 2),
                'distribution' => $dist,
                'top_contributors' => $c->sortByDesc('points')->take(5)->values()->all(),
                'top_draggers' => $c->sortBy('points')->take(5)->values()->all(),
                'sectors' => $sectors->all(),
                'stocks' => $c->sortByDesc('weight')->values()->all(),
            ];
        });
    }

    /** Option-chain analytics (PCR, max pain, OI levels). Cached 60s. */
    public function options(): ?array
    {
        $data = Cache::remember('tw.options', 60, function () {
            $chain = null;
            if ($this->fyers->isConnected()) {
                try {
                    $chain = OptionChainAnalyzer::fromFyers($this->fyers->optionChain(TwConfig::get('symbols.nifty'), 25) ?? []);
                } catch (Throwable) {
                    $chain = null;
                }
            }
            $chain ??= $this->nse->niftyOptionChain();
            if (! $chain || ! $chain['rows']) {
                return null;
            }
            $a = OptionChainAnalyzer::analyze($chain);
            $this->recordOiSnapshot($a);

            return $a + ['hour' => $this->oiChangeOverLastHour($a)];
        });
        if ($data) {
            Cache::put('tw.options.last', $data, now()->addDay()); // the live feed picks its ATM options from this
        }

        return $data;
    }

    /** Store a total-OI reading during market hours (at most one every 2 minutes). */
    private function recordOiSnapshot(array $a): void
    {
        if (self::marketStatus()['state'] !== 'open' || ! $a['total_ce_oi'] || ! $a['total_pe_oi']) {
            return;
        }
        $last = OiSnapshot::latest('taken_at')->value('taken_at');
        if ($last && now()->diffInSeconds($last, true) < 110) {
            return;
        }
        OiSnapshot::create([
            'taken_at' => now(),
            'expiry' => $a['expiry'],
            'spot' => $a['spot'] ?: null,
            'total_ce_oi' => (int) $a['total_ce_oi'],
            'total_pe_oi' => (int) $a['total_pe_oi'],
            'ce_oi_change' => (int) $a['total_ce_oich'],
            'pe_oi_change' => (int) $a['total_pe_oich'],
            'pcr' => $a['pcr'],
            'source' => $a['source'],
        ]);
    }

    /**
     * Change in total call / put OI versus the reading ~60 minutes ago (same expiry, same day).
     * Early in the session it falls back to the first reading of the day and says so.
     */
    private function oiChangeOverLastHour(array $a): ?array
    {
        $today = OiSnapshot::where('taken_at', '>=', today())->where('expiry', $a['expiry']);
        $base = (clone $today)->where('taken_at', '<=', now()->subMinutes(60))->latest('taken_at')->first();
        $partial = false;
        if (! $base || now()->diffInMinutes($base->taken_at, true) > 75) {
            $base = (clone $today)->oldest('taken_at')->first();
            $partial = true;
        }
        if (! $base || now()->diffInMinutes($base->taken_at, true) < 10) {
            return null; // not enough history yet
        }
        $ce = (int) $a['total_ce_oi'] - $base->total_ce_oi;
        $pe = (int) $a['total_pe_oi'] - $base->total_pe_oi;

        return [
            'since' => $base->taken_at->timezone('Asia/Kolkata')->format('H:i'),
            'minutes' => (int) round(now()->diffInMinutes($base->taken_at, true)),
            'partial' => $partial,
            'ce_change' => $ce,
            'pe_change' => $pe,
            'pcr_change' => $ce != 0 ? round($pe / $ce, 2) : null,
            'pcr_then' => $base->pcr,
            'spot_then' => $base->spot,
        ];
    }

    /**
     * Candles + indicators + auto levels for the chart and technical panel.
     * $tf in minutes: 1, 3, 5, 15, 60.
     * $symbol: optional ('nifty', 'banknifty', 'nifty_fut', or a Fyers symbol like 'NSE:NIFTY2610724000CE').
     */
    public function technicals(int $tf = 5, ?string $symbol = null): array
    {
        $tf = in_array($tf, [1, 3, 5, 15, 60], true) ? $tf : 5;
        $requested = $symbol ? trim($symbol) : 'nifty';
        $isDefaultNifty = strtolower($requested) === 'nifty';

        if (! $isDefaultNifty) {
            return $this->technicalsForSymbol($tf, $requested);
        }

        $data = Cache::remember("tw.tech.$tf", $tf === 1 ? 8 : 15, function () use ($tf) {
            $candles = [];
            $futCandles = [];
            $source = 'free';
            $days = match ($tf) { 1 => 2, 3 => 4, 5 => 6, 15 => 15, 60 => 45 };

            if ($this->fyers->isConnected()) {
                try {
                    $from = now('Asia/Kolkata')->subDays($days);
                    $candles = $this->fyers->history(TwConfig::get('symbols.nifty'), (string) $tf, $from, now('Asia/Kolkata'));
                    $futCandles = $this->fyers->history(FyersClient::currentNiftyFuture(), (string) $tf, $from, now('Asia/Kolkata'));
                    $source = 'fyers';
                } catch (Throwable) {
                    $candles = [];
                }
            }
            if (! $candles) {
                [$range, $interval] = match ($tf) {
                    1 => ['1d', '1m'], 3 => ['5d', '2m'], 5 => ['5d', '5m'], 15 => ['1mo', '15m'], 60 => ['3mo', '60m'],
                };
                $candles = $this->yahoo->candles('^NSEI', $range, $interval);
            }

            return $this->computeTechnicals($candles, $futCandles, $tf, $source);
        });

        // With the live feed, the forming candle follows every tick (history is only re-read once a minute)
        if (! empty($data['candles']) && ($q = LiveFeed::quotes([TwConfig::get('symbols.nifty')])[TwConfig::get('symbols.nifty')] ?? null)) {
            $n = count($data['candles']);
            $last = $data['candles'][$n - 1];
            $now = time() + 19800;
            $period = $tf * 60;
            if ($now < $last['time'] + $period) {
                $data['candles'][$n - 1] = ['time' => $last['time'], 'open' => $last['open'], 'high' => max($last['high'], $q['lp']), 'low' => min($last['low'], $q['lp']), 'close' => $q['lp']];
            } elseif ($now - $last['time'] < 2 * $period + 600 && gmdate('Y-m-d', $now) === gmdate('Y-m-d', $last['time'])) {
                $t = $last['time'] + intdiv($now - $last['time'], $period) * $period;
                $data['candles'][] = ['time' => $t, 'open' => $last['close'], 'high' => max($last['close'], $q['lp']), 'low' => min($last['close'], $q['lp']), 'close' => $q['lp']];
            }
            $data['live'] = true;
        }

        // Order flow changes every few seconds, so it is added fresh on every call (it only reads the cache)
        if (! empty($data['candles'])) {
            try {
                $data['flow'] = $this->flowFor($data['candles'], array_map(fn ($f) => [$f[0] - 19800, $f[1], $f[2], $f[3], $f[4], $f[5]], $data['fut_today'] ?? []), $tf);
            } catch (Throwable) {
                $data['flow'] = null;
            }
        }

        return $data;
    }

    /**
     * Technicals for secondary instruments (Bank Nifty, Nifty Futures, or a specific option strike).
     */
    private function technicalsForSymbol(int $tf, string $requested): array
    {
        $lower = strtolower($requested);
        $yahooSym = null;
        $label = $requested;

        if ($lower === 'banknifty') {
            $fyersSym = TwConfig::get('symbols.banknifty');
            $yahooSym = '^NSEBANK';
            $label = 'Bank Nifty';
        } elseif ($lower === 'nifty_fut') {
            $fyersSym = FyersClient::currentNiftyFuture();
            $label = 'Nifty Futures';
        } elseif (preg_match('/^[A-Z]+:[A-Z0-9._-]+$/i', $requested)) {
            $fyersSym = strtoupper($requested);
            $label = preg_replace('/^[A-Z]+:/', '', $fyersSym);
        } else {
            return ['tf' => $tf, 'source' => 'none', 'candles' => [], 'error' => 'Invalid chart symbol.'];
        }

        $cacheKey = 'tw.tech.'.$tf.'.'.md5($fyersSym);
        $data = Cache::remember($cacheKey, $tf === 1 ? 8 : 15, function () use ($tf, $fyersSym, $yahooSym, $label) {
            $candles = [];
            $source = 'free';
            $days = match ($tf) { 1 => 2, 3 => 4, 5 => 6, 15 => 15, 60 => 45 };

            if ($this->fyers->isConnected()) {
                try {
                    $from = now('Asia/Kolkata')->subDays($days);
                    $candles = $this->fyers->history($fyersSym, (string) $tf, $from, now('Asia/Kolkata'));
                    if ($candles) {
                        $source = 'fyers';
                    }
                } catch (Throwable) {
                    $candles = [];
                }
            }
            if (! $candles && $yahooSym) {
                [$range, $interval] = match ($tf) {
                    1 => ['1d', '1m'], 3 => ['5d', '2m'], 5 => ['5d', '5m'], 15 => ['1mo', '15m'], 60 => ['3mo', '60m'],
                };
                $candles = $this->yahoo->candles($yahooSym, $range, $interval);
            }

            $res = $this->computeTechnicals($candles, [], $tf, $source);
            $res['symbol'] = $fyersSym;
            $res['label'] = $label;
            if (! $candles && ! $this->fyers->isConnected()) {
                $res['error'] = 'Connect the live Fyers feed to view '.$label.' chart data.';
            }

            return $res;
        });

        // Update the forming candle from LiveFeed cache when available
        if (! empty($data['candles']) && ($q = LiveFeed::quotes([$fyersSym])[$fyersSym] ?? null)) {
            $n = count($data['candles']);
            $last = $data['candles'][$n - 1];
            $now = time() + 19800;
            $period = $tf * 60;
            if ($now < $last['time'] + $period) {
                $data['candles'][$n - 1] = ['time' => $last['time'], 'open' => $last['open'], 'high' => max($last['high'], $q['lp']), 'low' => min($last['low'], $q['lp']), 'close' => $q['lp']];
            } elseif ($now - $last['time'] < 2 * $period + 600 && gmdate('Y-m-d', $now) === gmdate('Y-m-d', $last['time'])) {
                $t = $last['time'] + intdiv($now - $last['time'], $period) * $period;
                $data['candles'][] = ['time' => $t, 'open' => $last['close'], 'high' => max($last['close'], $q['lp']), 'low' => min($last['close'], $q['lp']), 'close' => $q['lp']];
            }
            $data['live'] = true;
        }

        return $data;
    }

    public function computeTechnicals(array $candles, array $futCandles, int $tf, string $source): array
    {
        if (count($candles) < 2) {
            return ['tf' => $tf, 'source' => $source, 'candles' => [], 'error' => 'No candle data available right now.'];
        }

        $closes = array_column($candles, 4);
        $ema9 = Indicators::ema($closes, 9);
        $ema20 = Indicators::ema($closes, 20);
        $ema50 = Indicators::ema($closes, 50);
        $sma200 = Indicators::sma($closes, 200);
        $rsi = Indicators::rsi($closes, 14);

        // VWAP needs volume: use futures volume mapped by timestamp when available
        $volByT = [];
        foreach ($futCandles as $f) {
            $volByT[$f[0]] = $f[5];
        }
        $withVol = array_map(fn ($c) => [$c[0], $c[1], $c[2], $c[3], $c[4], $volByT[$c[0]] ?? $c[5]], $candles);
        $vwap = Indicators::vwap($withVol);

        // Previous day H/L/C for pivots
        $byDay = [];
        foreach ($candles as $c) {
            $byDay[gmdate('Y-m-d', $c[0] + 19800)][] = $c;
        }
        $days = array_keys($byDay);
        $pivots = null;
        $today = end($days);
        if (count($days) >= 2) {
            $prevDay = $byDay[$days[count($days) - 2]];
            $pivots = Indicators::pivots(max(array_column($prevDay, 2)), min(array_column($prevDay, 3)), end($prevDay)[4]);
        }
        $todayCandles = $byDay[$today];

        // Order-flow estimate from futures candles: up-candle volume = buying, down-candle = selling
        $delta = null;
        $todayFut = array_values(array_filter($futCandles, fn ($f) => gmdate('Y-m-d', $f[0] + 19800) === $today));
        if ($todayFut) {
            $buyV = $sellV = 0;
            foreach ($todayFut as $f) {
                if ($f[4] >= $f[1]) {
                    $buyV += $f[5];
                } else {
                    $sellV += $f[5];
                }
            }
            $delta = ['buy' => $buyV, 'sell' => $sellV, 'net' => $buyV - $sellV,
                'series' => array_map(fn ($f) => ['time' => $f[0] + 19800, 'value' => $f[4] >= $f[1] ? $f[5] : -$f[5]], array_slice($todayFut, -40))];
        }

        // Levels are computed on the most recent ~150 bars so they stay relevant
        $recent = array_slice($candles, -150);
        $last = end($candles);
        $lastRsi = Indicators::lastValue($rsi);
        $lastVwap = Indicators::lastValue($vwap);
        $e20 = Indicators::lastValue($ema20);
        $e50 = Indicators::lastValue($ema50);

        $toSeries = fn (array $vals) => array_values(array_filter(array_map(
            fn ($c, $v) => $v === null ? null : ['time' => $c[0] + 19800, 'value' => round($v, 2)],
            $candles, $vals
        )));

        $trend = 'sideways';
        if ($e20 && $e50) {
            if ($last[4] > $e20 && $e20 > $e50) {
                $trend = 'uptrend';
            } elseif ($last[4] < $e20 && $e20 < $e50) {
                $trend = 'downtrend';
            }
        }

        return [
            'tf' => $tf,
            'source' => $source,
            // +19800s shifts UTC epochs so the chart's axis shows IST
            'candles' => array_map(fn ($c) => ['time' => $c[0] + 19800, 'open' => round($c[1], 2), 'high' => round($c[2], 2), 'low' => round($c[3], 2), 'close' => round($c[4], 2)], $candles),
            'ema9' => $toSeries($ema9),
            'ema20' => $toSeries($ema20),
            'ema50' => $toSeries($ema50),
            'sma200' => $toSeries($sma200),
            'vwap' => $toSeries($vwap),
            'rsi_series' => array_slice($toSeries($rsi), -120),
            'levels' => Indicators::supportResistance($recent),
            'trendlines' => array_map(function ($l) {
                $l['from']['time'] += 19800;
                $l['to']['time'] += 19800;

                return $l;
            }, Indicators::trendlines($recent)),
            'pivots' => $pivots,
            // today's Nifty futures 5-minute candles (IST-shifted) — real volume for the live pulse
            'fut_today' => array_map(fn ($f) => [$f[0] + 19800, round($f[1], 2), round($f[2], 2), round($f[3], 2), round($f[4], 2), (float) $f[5]], $todayFut),
            'summary' => [
                'last' => round($last[4], 2),
                'rsi' => $lastRsi,
                'rsi_state' => $lastRsi === null ? null : ($lastRsi >= 70 ? 'Overbought' : ($lastRsi <= 30 ? 'Oversold' : ($lastRsi >= 55 ? 'Bullish' : ($lastRsi <= 45 ? 'Bearish' : 'Neutral')))),
                'vwap' => $lastVwap,
                'vwap_basis' => $futCandles ? 'futures volume' : 'equal-weight (no volume)',
                'above_vwap' => $lastVwap ? $last[4] >= $lastVwap : null,
                'ema9' => Indicators::lastValue($ema9),
                'ema20' => $e20,
                'ema50' => $e50,
                'sma200' => Indicators::lastValue($sma200),
                'trend' => $trend,
                'day_high' => round(max(array_column($todayCandles, 2)), 2),
                'day_low' => round(min(array_column($todayCandles, 3)), 2),
                'day_open' => round($todayCandles[0][1], 2),
            ],
            'delta' => $delta,
        ];
    }

    public function fiiDii(): ?array
    {
        $cached = Cache::get('tw.fiidii');
        if ($cached) {
            return $cached;
        }
        $rows = $this->nse->fiiDii();
        if ($rows) {
            Cache::put('tw.fiidii', $rows, 1800);
            Cache::forever('tw.fiidii.last', $rows);

            return $rows;
        }

        return Cache::get('tw.fiidii.last'); // last good value (may be stale)
    }
}
