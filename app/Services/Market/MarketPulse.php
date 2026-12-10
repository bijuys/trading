<?php

namespace App\Services\Market;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * "What is happening in Nifty right now" — turns the raw feeds into plain-language reads:
 * aggressive buying / selling, volume momentum, strength, levels, confirmation from Bank Nifty and heavyweights,
 * option premium direction, futures build-up (long / short build-up, covering, unwinding), VWAP and rejections.
 *
 * Every read is rule-based and explainable; each comes back as
 * ['state' => bull|bear|neutral|warn|na, 'headline' => …, 'detail' => …, plus numbers for the visual].
 * Today's position is always measured from today's open, never yesterday's close.
 */
class MarketPulse
{
    private const SLOT = 300; // 5-minute candles

    public function __construct(private MarketDataService $market, private FyersClient $fyers)
    {
    }

    public function build(): array
    {
        return Cache::remember('tw.pulse', 12, function () {
            $snap = $this->safe(fn () => $this->market->snapshot()) ?? [];
            $tech = $this->safe(fn () => $this->market->technicals(5)) ?? [];
            $opt = $this->safe(fn () => $this->market->options());
            $minis = $this->safe(fn () => $this->market->minis()) ?? [];

            $now = time() + 19800; // IST-shifted, same as candle times
            $premium = $this->premiums($opt);
            $hist = $this->recordSample($snap, $premium, $now);

            return self::analyse($snap, $tech, $opt, $minis, $premium, $hist, $now);
        });
    }

    /** Pure analysis — everything the dashboard shows comes from here (also used by tests). */
    public static function analyse(array $snap, array $tech, ?array $opt, array $minis, ?array $premium, array $hist, int $now): array
    {
        $candles = $tech['candles'] ?? [];
        $fut = $tech['fut_today'] ?? [];
        $vols = $minis['volumes']['nifty'] ?? null;
        $out = ['time' => gmdate('H:i:s', $now), 'source' => $tech['source'] ?? null];

        // Closed vs forming candle
        $last = $candles ? end($candles) : null;
        $forming = $last && ($last['time'] + self::SLOT > $now);
        $closed = $forming ? array_slice($candles, 0, -1) : $candles;
        $lc = $closed ? end($closed) : null;              // last closed candle
        $pc = count($closed) >= 2 ? $closed[count($closed) - 2] : null;
        $price = (float) ($snap['indices']['nifty']['lp'] ?? $last['close'] ?? 0);

        $out['aggression'] = self::aggression($fut, $vols, $snap['orderflow'] ?? null, $now);
        $out['momentum'] = self::momentum($fut, $vols, $now);
        $out['strength'] = self::strength($snap, $tech, $price);
        $levels = self::levels($tech, $opt, $snap, $price);
        $out['levels'] = self::levelRead($levels, $price, $lc, $pc);
        $out['confirmation'] = self::confirmation($snap, $minis);
        $out['premium'] = self::premiumRead($premium, $hist, $now);
        $out['buildup'] = self::buildup($hist, $now);
        $out['vwap'] = self::vwapRead($tech, $price, $lc, $pc);
        $out['rejection'] = self::rejection($closed, $levels, $tech);
        $out['verdict'] = self::verdict($out);

        return $out;
    }

    // ---------------------------------------------------------------- reads

    /** Who is in control of the latest candle, and with how much volume. */
    private static function aggression(array $fut, ?array $vols, ?array $flow, int $now): array
    {
        if (! $fut) {
            return ['state' => 'na', 'headline' => 'Needs the Fyers feed', 'detail' => 'Buying / selling pressure is read from Nifty futures volume, which only comes with Fyers.'];
        }
        $c = end($fut);
        $isForming = $c[0] + self::SLOT > $now;
        $elapsed = $isForming ? max(0.2, min(1, ($now - $c[0]) / self::SLOT)) : 1;
        $avg = self::slotAvg($vols, $c[0]);
        $ratio = $avg ? round($c[5] / ($avg * $elapsed), 2) : null;
        $range = max(0.05, $c[2] - $c[3]);
        $closePos = ($c[4] - $c[3]) / $range;              // 0 = closed at low, 1 = at high
        $up = $c[4] >= $c[1];
        $buyPct = $flow['buy_pct'] ?? null;

        $heavy = $ratio !== null && $ratio >= 1.5;
        $state = 'neutral';
        if ($up && $closePos >= 0.6) {
            $state = 'bull';
            $headline = $heavy ? 'Buyers hitting hard on heavy volume' : 'Buyers in control';
        } elseif (! $up && $closePos <= 0.4) {
            $state = 'bear';
            $headline = $heavy ? 'Sellers hitting hard on heavy volume' : 'Sellers in control';
        } else {
            $headline = $heavy ? 'Heavy volume but no winner — absorption' : 'Two-way trade, no clear aggressor';
            $state = $heavy ? 'warn' : 'neutral';
        }

        return [
            'state' => $state, 'headline' => $headline,
            'detail' => sprintf('%s 5-min candle%s: %s × usual volume, closed in the %s of its range.%s',
                $isForming ? 'Current' : 'Last', $isForming ? ' (forming)' : '',
                $ratio === null ? 'n/a' : number_format($ratio, 1), $closePos >= 0.6 ? 'top' : ($closePos <= 0.4 ? 'bottom' : 'middle'),
                $buyPct !== null ? sprintf(' Order book: %s%% buy side.', $buyPct) : ''),
            'ratio' => $ratio, 'up' => $up, 'close_pos' => round($closePos, 2), 'buy_pct' => $buyPct, 'heavy' => $heavy,
        ];
    }

    /** Is volume expanding with the move (momentum) or drying up (exhaustion)? */
    private static function momentum(array $fut, ?array $vols, int $now): array
    {
        $done = array_values(array_filter($fut, fn ($c) => $c[0] + self::SLOT <= $now));
        if (count($done) < 4) {
            return ['state' => 'na', 'headline' => $fut ? 'Building data…' : 'Needs the Fyers feed', 'detail' => 'Needs at least four 5-minute futures candles.', 'bars' => []];
        }
        $last = array_slice($done, -6);
        $bars = array_map(fn ($c) => ['v' => $c[5], 'up' => $c[4] >= $c[1], 'r' => ($a = self::slotAvg($vols, $c[0])) ? round($c[5] / $a, 2) : null], $last);
        $r = array_column(array_slice($bars, -3), 'r');
        $v = array_column(array_slice($bars, -3), 'v');
        $move = end($last)[4] - $last[count($last) - 3][1];   // price change over the last 3 candles
        $rising = $v[2] > $v[1] && $v[1] >= $v[0] * 0.9;
        $falling = $v[2] < $v[1] && $v[1] <= $v[0] * 1.1;
        $avgR = array_sum(array_filter($r)) / max(1, count(array_filter($r)));
        $dir = $move >= 0 ? 'up' : 'down';
        $pts = abs(round($move));

        if ($rising && $avgR >= 1.1 && $pts >= 10) {
            [$state, $headline] = [$move >= 0 ? 'bull' : 'bear', ucfirst($dir).' move gaining momentum'];
            $detail = sprintf('Volume rising for 3 candles (%.1f× usual) while price moved %s %d pts.', $avgR, $dir, $pts);
        } elseif ($falling && $pts >= 10) {
            [$state, $headline] = ['warn', ucfirst($dir).' move losing steam'];
            $detail = sprintf('Price still moving %s (%d pts) but volume is shrinking — watch for a pause or reversal.', $dir, $pts);
        } elseif ($avgR < 0.7) {
            [$state, $headline] = ['neutral', 'Quiet — volume drying up'];
            $detail = sprintf('Last 3 candles at %.1f× usual volume. Breakouts in thin volume often fail.', $avgR);
        } else {
            [$state, $headline] = ['neutral', 'No momentum change'];
            $detail = sprintf('Volume %.1f× usual, price %s %d pts over 15 min.', $avgR, $dir, $pts);
        }

        return ['state' => $state, 'headline' => $headline, 'detail' => $detail, 'bars' => $bars];
    }

    /** One score from several independent checks. */
    private static function strength(array $snap, array $tech, float $price): array
    {
        $s = $tech['summary'] ?? [];
        $q = $snap['indices']['nifty'] ?? [];
        if (! $s || ! $price) {
            return ['state' => 'na', 'headline' => 'Loading…', 'detail' => '', 'score' => 0, 'checks' => []];
        }
        $checks = [];
        $add = function (string $label, ?bool $ok) use (&$checks) {
            if ($ok !== null) {
                $checks[] = ['label' => $label, 'ok' => $ok];
            }
        };
        $add('Above today\'s open', isset($q['chp']) && $q['chp'] !== null ? $q['chp'] > 0 : null);
        $add('Above VWAP', $s['above_vwap'] ?? null);
        $add('EMA trend up', ($s['trend'] ?? '') === 'sideways' ? null : ($s['trend'] === 'uptrend'));
        $add('RSI bullish', isset($s['rsi']) && ($s['rsi'] >= 55 || $s['rsi'] <= 45) ? $s['rsi'] >= 55 : null);
        $hi = $s['day_high'] ?? null;
        $lo = $s['day_low'] ?? null;
        if ($hi && $lo && $hi > $lo) {
            $pos = ($price - $lo) / ($hi - $lo);
            $add('Near day high', $pos >= 0.7 ? true : ($pos <= 0.3 ? false : null));
        }
        $score = array_sum(array_map(fn ($c) => $c['ok'] ? 1 : -1, $checks)); // -5 … +5
        $label = $score >= 4 ? 'Strong' : ($score >= 2 ? 'Mildly strong' : ($score <= -4 ? 'Weak' : ($score <= -2 ? 'Mildly weak' : 'Mixed')));

        return [
            'state' => $score >= 2 ? 'bull' : ($score <= -2 ? 'bear' : 'neutral'),
            'headline' => 'Market is '.strtolower($label === 'Mixed' ? 'mixed — no clear strength' : $label),
            'detail' => sprintf('%d of %d checks bullish.', count(array_filter($checks, fn ($c) => $c['ok'])), count($checks)),
            'score' => $score, 'checks' => $checks,
        ];
    }

    /** All the levels worth watching, with their source. */
    private static function levels(array $tech, ?array $opt, array $snap, float $price): array
    {
        $l = [];
        foreach (($tech['levels']['support'] ?? []) as $x) {
            $l[] = ['price' => $x['price'], 'kind' => 'S', 'src' => 'price support'];
        }
        foreach (($tech['levels']['resistance'] ?? []) as $x) {
            $l[] = ['price' => $x['price'], 'kind' => 'R', 'src' => 'price resistance'];
        }
        if (! empty($opt['support'][0]['strike'])) {
            $l[] = ['price' => (float) $opt['support'][0]['strike'], 'kind' => 'S', 'src' => 'highest put OI'];
        }
        if (! empty($opt['resistance'][0]['strike'])) {
            $l[] = ['price' => (float) $opt['resistance'][0]['strike'], 'kind' => 'R', 'src' => 'highest call OI'];
        }
        foreach (($tech['pivots'] ?? []) as $name => $v) {
            $l[] = ['price' => (float) $v, 'kind' => null, 'src' => 'pivot '.$name];
        }
        if (! empty($tech['summary']['day_high'])) {
            $l[] = ['price' => (float) $tech['summary']['day_high'], 'kind' => 'R', 'src' => 'day high'];
            $l[] = ['price' => (float) $tech['summary']['day_low'], 'kind' => 'S', 'src' => 'day low'];
        }
        if (! empty($snap['indices']['nifty']['open'])) {
            $l[] = ['price' => (float) $snap['indices']['nifty']['open'], 'kind' => null, 'src' => 'today\'s open'];
        }
        foreach (($tech['trendlines'] ?? []) as $t) {
            $l[] = ['price' => (float) $t['to']['value'], 'kind' => $t['type'] === 'support' ? 'S' : 'R', 'src' => $t['type'].' trendline', 'trend' => true];
        }

        return array_values(array_filter($l, fn ($x) => $x['price'] > 0 && $price > 0 && abs($x['price'] - $price) / $price < 0.03));
    }

    private static function levelRead(array $levels, float $price, ?array $lc, ?array $pc): array
    {
        if (! $levels || ! $price) {
            return ['state' => 'na', 'headline' => 'Levels loading…', 'detail' => '', 'above' => null, 'below' => null];
        }
        $above = collect($levels)->filter(fn ($x) => $x['price'] > $price)->sortBy('price')->first();
        $below = collect($levels)->filter(fn ($x) => $x['price'] <= $price)->sortByDesc('price')->first();
        $near = max(15, $price * 0.0012); // ≈ 30 pts on Nifty

        // Fresh break: the last closed candle closed beyond a level the previous one hadn't
        if ($lc && $pc) {
            foreach ($levels as $x) {
                if ($pc['close'] <= $x['price'] && $lc['close'] > $x['price'] + 2) {
                    return ['state' => 'bull', 'headline' => 'Broke above '.number_format($x['price'], 0), 'detail' => 'Closed above the '.$x['src'].' on the last 5-min candle. A retest that holds confirms the breakout.',
                        'above' => $above, 'below' => $below, 'event' => 'break_up', 'level' => $x];
                }
                if ($pc['close'] >= $x['price'] && $lc['close'] < $x['price'] - 2) {
                    return ['state' => 'bear', 'headline' => 'Broke below '.number_format($x['price'], 0), 'detail' => 'Closed below the '.$x['src'].' on the last 5-min candle. A retest that fails confirms the breakdown.',
                        'above' => $above, 'below' => $below, 'event' => 'break_down', 'level' => $x];
                }
            }
        }
        $dUp = $above ? $above['price'] - $price : INF;
        $dDn = $below ? $price - $below['price'] : INF;
        if (min($dUp, $dDn) <= $near) {
            $x = $dUp <= $dDn ? $above : $below;
            $toR = $dUp <= $dDn;

            return ['state' => 'warn', 'headline' => sprintf('Approaching %s %s', $toR ? 'resistance' : 'support', number_format($x['price'], 0)),
                'detail' => sprintf('%d pts away (%s). Watch for a break with volume or a rejection.', round(min($dUp, $dDn)), $x['src']),
                'above' => $above, 'below' => $below, 'event' => $toR ? 'near_r' : 'near_s', 'level' => $x];
        }

        return ['state' => 'neutral', 'headline' => 'Between levels',
            'detail' => sprintf('%s above · %s below.', $above ? round($dUp).' pts to '.number_format($above['price'], 0).' ('.$above['src'].')' : 'no level',
                $below ? round($dDn).' pts to '.number_format($below['price'], 0).' ('.$below['src'].')' : 'no level'),
            'above' => $above, 'below' => $below, 'event' => null];
    }

    /** Are Bank Nifty and the top heavyweights moving with Nifty? */
    private static function confirmation(array $snap, array $minis): array
    {
        $nifty = $snap['indices']['nifty'] ?? null;
        if (! $nifty || ($nifty['chp'] ?? null) === null) {
            return ['state' => 'na', 'headline' => 'Waiting for the open', 'detail' => '', 'items' => []];
        }
        $dir = $nifty['chp'] >= 0 ? 1 : -1;
        $items = [];
        foreach (($minis['items'] ?? []) as $m) {
            if ($m['key'] !== 'banknifty' && ! str_starts_with($m['key'], 'stk_')) {
                continue;
            }
            $pts = $m['points'] ?? [];
            $recent = count($pts) >= 4 ? ($pts[count($pts) - 1][1] - $pts[count($pts) - 4][1]) / max(0.01, $pts[count($pts) - 4][1]) * 100 : null;
            $items[] = ['label' => $m['label'], 'chp' => $m['chp'], 'recent' => $recent !== null ? round($recent, 2) : null,
                'agree' => $m['chp'] === null ? null : (($m['chp'] >= 0 ? 1 : -1) === $dir)];
        }
        if (! $items) {
            return ['state' => 'na', 'headline' => 'Loading…', 'detail' => '', 'items' => []];
        }
        $bn = collect($items)->firstWhere('label', 'BANK NIFTY');
        $stocks = collect($items)->reject(fn ($i) => $i['label'] === 'BANK NIFTY');
        $agree = $stocks->where('agree', true)->count();
        $n = $stocks->count();
        $bnOk = $bn['agree'] ?? null;
        $word = $dir > 0 ? 'up' : 'down';
        if ($bnOk && $agree >= max(1, $n - 1)) {
            $state = $dir > 0 ? 'bull' : 'bear';
            $headline = "Broad support — Bank Nifty and {$agree}/{$n} heavyweights {$word}";
        } elseif ($bnOk === false && $agree <= 2) {
            $state = 'warn';
            $headline = "Divergence — Nifty {$word} but Bank Nifty and most heavyweights aren't";
        } elseif ($bnOk === false) {
            $state = 'warn';
            $headline = "Bank Nifty not confirming ({$agree}/{$n} heavyweights {$word})";
        } else {
            $state = 'neutral';
            $headline = "Partial support — {$agree}/{$n} heavyweights {$word}";
        }

        return ['state' => $state, 'headline' => $headline, 'detail' => 'Compared since today\'s open; the small arrow is the last 15 minutes.', 'items' => $items, 'dir' => $dir];
    }

    /** ATM call / put premium now vs a few minutes ago. */
    private static function premiumRead(?array $p, array $hist, int $now): array
    {
        if (! $p || ! $p['ce'] || ! $p['pe']) {
            return ['state' => 'na', 'headline' => 'Option prices not available', 'detail' => 'Needs the option chain (Fyers or NSE).'];
        }
        $ago = fn (int $min) => collect($hist)->filter(fn ($h) => ($h['atm'] ?? null) === $p['atm'] && $h['t'] <= $now - $min * 60 + 30)->last();
        $chg = function (?array $h, string $k) use ($p) {
            return $h && ($h[$k] ?? 0) > 0 ? round(($p[$k] - $h[$k]) / $h[$k] * 100, 1) : null;
        };
        $h5 = $ago(5);
        $h15 = $ago(15);
        $ce5 = $chg($h5, 'ce');
        $pe5 = $chg($h5, 'pe');
        $ce15 = $chg($h15, 'ce');
        $pe15 = $chg($h15, 'pe');
        $ce = $ce5 ?? $ce15;
        $pe = $pe5 ?? $pe15;
        $straddle = $p['ce'] + $p['pe'];
        $st5 = $h5 ? round(($straddle - ($h5['ce'] + $h5['pe'])) / max(0.01, $h5['ce'] + $h5['pe']) * 100, 1) : null;

        if ($ce === null) {
            $state = 'neutral';
            $headline = 'Collecting premium history…';
        } elseif ($ce > 2 && $pe < -2) {
            [$state, $headline] = ['bull', 'Call premium rising, put premium falling'];
        } elseif ($pe > 2 && $ce < -2) {
            [$state, $headline] = ['bear', 'Put premium rising, call premium falling'];
        } elseif ($ce > 2 && $pe > 2) {
            [$state, $headline] = ['warn', 'Both premiums rising — volatility expanding'];
        } elseif ($ce < -2 && $pe < -2) {
            [$state, $headline] = ['neutral', 'Both premiums falling — time decay, range-bound'];
        } else {
            [$state, $headline] = ['neutral', 'Premiums steady'];
        }

        return [
            'state' => $state, 'headline' => $headline,
            'detail' => sprintf('ATM %s · CE ₹%s, PE ₹%s, straddle ₹%s%s.', number_format($p['atm'], 0), number_format($p['ce'], 1), number_format($p['pe'], 1),
                number_format($straddle, 1), $st5 !== null ? sprintf(' (%+.1f%% in 5 min)', $st5) : ''),
            'atm' => $p['atm'], 'ce' => $p['ce'], 'pe' => $p['pe'], 'ce5' => $ce5, 'pe5' => $pe5, 'ce15' => $ce15, 'pe15' => $pe15, 'straddle5' => $st5,
        ];
    }

    /** Futures price × open-interest change = who is behind the move. */
    private static function buildup(array $hist, int $now): array
    {
        $withOi = array_values(array_filter($hist, fn ($h) => ($h['oi'] ?? 0) > 0 && ($h['fut'] ?? 0) > 0));
        if (count($withOi) < 2) {
            return ['state' => 'na', 'headline' => $withOi ? 'Collecting OI history…' : 'Needs the Fyers feed', 'detail' => 'Futures open interest comes from the Fyers order book.', 'quadrant' => null];
        }
        $cur = end($withOi);
        $base = collect($withOi)->filter(fn ($h) => $h['t'] <= $now - 15 * 60 + 30)->last() ?? $withOi[0];
        $first = $withOi[0];
        $dp = $cur['fut'] - $base['fut'];
        $doi = ($cur['oi'] - $base['oi']) / $base['oi'] * 100;
        $mins = max(1, round(($cur['t'] - $base['t']) / 60));
        $dayDp = $cur['fut'] - $first['fut'];
        $dayDoi = ($cur['oi'] - $first['oi']) / $first['oi'] * 100;
        $q = self::quadrant($dp, $doi);
        $map = [
            'long_buildup' => ['bull', 'Long build-up', 'Price up with rising OI — fresh buying.'],
            'short_buildup' => ['bear', 'Short build-up', 'Price down with rising OI — fresh selling.'],
            'short_covering' => ['bull', 'Short covering', 'Price up with falling OI — shorts exiting; rallies can be sharp but short-lived.'],
            'long_unwinding' => ['bear', 'Long unwinding', 'Price down with falling OI — longs exiting.'],
            'flat' => ['neutral', 'No clear build-up', 'Price and OI barely moved.'],
        ];
        [$state, $headline, $why] = $map[$q];

        return [
            'state' => $state, 'headline' => $headline,
            'detail' => sprintf('%s Last %d min: futures %+d pts, OI %+.2f%%. Since first reading today: %s.', $why, $mins, round($dp), $doi,
                str_replace('_', ' ', self::quadrant($dayDp, $dayDoi))),
            'quadrant' => $q, 'dp' => round($dp, 1), 'doi' => round($doi, 2), 'day' => self::quadrant($dayDp, $dayDoi),
        ];
    }

    public static function quadrant(float $dp, float $doiPct): string
    {
        if (abs($dp) < 5 || abs($doiPct) < 0.05) {
            return 'flat';
        }

        return $dp > 0 ? ($doiPct > 0 ? 'long_buildup' : 'short_covering') : ($doiPct > 0 ? 'short_buildup' : 'long_unwinding');
    }

    private static function vwapRead(array $tech, float $price, ?array $lc, ?array $pc): array
    {
        $vwap = (float) ($tech['summary']['vwap'] ?? 0);
        if (! $vwap || ! $price) {
            return ['state' => 'na', 'headline' => 'VWAP loading…', 'detail' => ''];
        }
        $series = collect($tech['vwap'] ?? [])->keyBy('time');
        $vAt = fn ($c) => $c ? (float) ($series[$c['time']]['value'] ?? $vwap) : $vwap;
        $d = ($price - $vwap) / $vwap * 100;
        $pts = round($price - $vwap);
        $base = ['dist' => round($d, 3), 'pts' => $pts, 'vwap' => round($vwap, 2)];

        if ($lc && $pc) {
            $v1 = $vAt($lc);
            $v0 = $vAt($pc);
            if ($pc['close'] < $v0 && $lc['close'] > $v1) {
                return $base + ['state' => 'bull', 'headline' => 'Broke above VWAP', 'detail' => 'Last candle closed back above VWAP — buyers taking control. Holding above it keeps the bias positive.', 'event' => 'break_up'];
            }
            if ($pc['close'] > $v0 && $lc['close'] < $v1) {
                return $base + ['state' => 'bear', 'headline' => 'Broke below VWAP', 'detail' => 'Last candle closed below VWAP — sellers taking control.', 'event' => 'break_down'];
            }
            $tol = $v1 * 0.0004;
            if ($lc['low'] <= $v1 + $tol && $lc['close'] > $v1 && $lc['close'] - $lc['low'] > ($lc['high'] - $lc['low']) * 0.5) {
                return $base + ['state' => 'bull', 'headline' => 'Bounced off VWAP', 'detail' => 'Dipped to VWAP and was bought back up — VWAP acting as support.', 'event' => 'reject_up'];
            }
            if ($lc['high'] >= $v1 - $tol && $lc['close'] < $v1 && $lc['high'] - $lc['close'] > ($lc['high'] - $lc['low']) * 0.5) {
                return $base + ['state' => 'bear', 'headline' => 'Rejected at VWAP', 'detail' => 'Rallied into VWAP and was sold — VWAP acting as resistance.', 'event' => 'reject_down'];
            }
        }
        if (abs($d) <= 0.08) {
            return $base + ['state' => 'warn', 'headline' => 'Testing VWAP', 'detail' => sprintf('Price is %+d pts from VWAP — decision point.', $pts), 'event' => 'near'];
        }

        return $base + ['state' => $d > 0 ? 'bull' : 'bear', 'headline' => $d > 0 ? 'Holding above VWAP' : 'Trading below VWAP',
            'detail' => sprintf('%+d pts (%+.2f%%) from VWAP %s.', $pts, $d, number_format($vwap, 0)), 'event' => null];
    }

    /** A long wick into a level on one of the last two closed candles. */
    private static function rejection(array $closed, array $levels, array $tech): array
    {
        if (count($closed) < 10) {
            return ['state' => 'na', 'headline' => 'Building data…', 'detail' => '', 'candle' => null];
        }
        $avgRange = array_sum(array_map(fn ($c) => $c['high'] - $c['low'], array_slice($closed, -20))) / min(20, count($closed));
        $vwap = (float) ($tech['summary']['vwap'] ?? 0);
        if ($vwap) {
            $levels[] = ['price' => $vwap, 'src' => 'VWAP'];
        }
        foreach (array_reverse(array_slice($closed, -2)) as $i => $c) {
            $range = $c['high'] - $c['low'];
            if ($range < $avgRange * 0.8 || $range <= 0) {
                continue;
            }
            $upper = $c['high'] - max($c['open'], $c['close']);
            $lower = min($c['open'], $c['close']) - $c['low'];
            $when = $i === 0 ? 'last candle' : 'candle before';
            $tol = max(5, $c['close'] * 0.0004);
            if ($upper >= $range * 0.55) {
                $lvl = collect($levels)->first(fn ($l) => $c['high'] >= $l['price'] - $tol && $c['high'] <= $l['price'] + $range);
                return ['state' => 'bear', 'headline' => 'Quick rejection from '.($lvl ? number_format($lvl['price'], 0) : 'the highs'),
                    'detail' => sprintf('Long upper wick (%d pts) on the %s%s — sellers pushed price back down.', round($upper), $when, $lvl ? ' at the '.$lvl['src'] : ''),
                    'candle' => $c, 'side' => 'top'];
            }
            if ($lower >= $range * 0.55) {
                $lvl = collect($levels)->first(fn ($l) => $c['low'] <= $l['price'] + $tol && $c['low'] >= $l['price'] - $range);
                return ['state' => 'bull', 'headline' => 'Quick rejection from '.($lvl ? number_format($lvl['price'], 0) : 'the lows'),
                    'detail' => sprintf('Long lower wick (%d pts) on the %s%s — buyers pushed price back up.', round($lower), $when, $lvl ? ' at the '.$lvl['src'] : ''),
                    'candle' => $c, 'side' => 'bottom'];
            }
        }

        return ['state' => 'neutral', 'headline' => 'No rejection', 'detail' => 'No long-wick candle in the last 10 minutes.', 'candle' => end($closed), 'side' => null];
    }

    /** One line that sums it up: the main reasons, plus the strongest warning against them. */
    private static function verdict(array $o): array
    {
        $w = ['aggression' => 2, 'strength' => 2, 'buildup' => 1.5, 'confirmation' => 1.5, 'momentum' => 1, 'premium' => 1, 'vwap' => 1, 'rejection' => 1, 'levels' => 0.5];
        $score = 0;
        $tot = 0;
        foreach ($w as $k => $weight) {
            $st = $o[$k]['state'] ?? 'na';
            if ($st === 'na') {
                continue;
            }
            $tot += $weight;
            $score += $weight * ($st === 'bull' ? 1 : ($st === 'bear' ? -1 : 0));
        }
        $n = $tot ? $score / $tot : 0; // -1 … +1
        $state = $n >= 0.15 ? 'bull' : ($n <= -0.15 ? 'bear' : 'neutral');
        $label = $n >= 0.45 ? 'Bullish' : ($n >= 0.15 ? 'Leaning bullish' : ($n <= -0.45 ? 'Bearish' : ($n <= -0.15 ? 'Leaning bearish' : 'Undecided')));

        $with = $against = [];
        foreach (array_keys($w) as $k) {
            $st = $o[$k]['state'] ?? 'na';
            if ($state !== 'neutral' && $st === $state) {
                $with[] = $o[$k]['headline'];
            } elseif ($st === 'warn' || ($state !== 'neutral' && in_array($st, ['bull', 'bear'], true) && $st !== $state)) {
                $against[] = $o[$k]['headline'];
            }
        }
        $summary = implode(' · ', array_slice($with, 0, 2));
        if ($against) {
            $summary .= ($summary ? ' — but ' : '').lcfirst($against[0]);
        }

        return ['label' => $label, 'score' => round($n, 2), 'state' => $state, 'summary' => $summary ?: 'No strong signals right now.'];
    }

    // ---------------------------------------------------------------- data helpers

    private static function slotAvg(?array $vols, int $istTs): ?float
    {
        if (! $vols) {
            return null;
        }
        $slot = intdiv(($istTs % 86400) - (9 * 3600 + 15 * 60), self::SLOT);
        foreach ($vols['bars'] ?? [] as $b) {
            if ($b[0] === $slot) {
                return $b[2] ? (float) $b[2] : null;
            }
        }

        return null;
    }

    /** Live ATM call / put prices (quoted directly from Fyers when possible, else from the cached chain). */
    private function premiums(?array $opt): ?array
    {
        if (! $opt || empty($opt['atm'])) {
            return null;
        }
        $row = collect($opt['strikes'] ?? [])->firstWhere('strike', $opt['atm']);
        if (! $row) {
            return null;
        }
        $ce = (float) ($row['ce_ltp'] ?? 0);
        $pe = (float) ($row['pe_ltp'] ?? 0);
        if ($this->fyers->isConnected() && ! empty($row['ce_symbol']) && ! empty($row['pe_symbol'])) {
            try {
                $q = $this->fyers->quotes([$row['ce_symbol'], $row['pe_symbol']]);
                $ce = (float) ($q[$row['ce_symbol']]['lp'] ?? $ce);
                $pe = (float) ($q[$row['pe_symbol']]['lp'] ?? $pe);
            } catch (Throwable) {
                // keep chain prices
            }
        }

        return ['atm' => (float) $opt['atm'], 'ce' => $ce, 'pe' => $pe];
    }

    /** Rolling samples of futures price / OI and ATM premiums, kept for today (one every ~30 s). */
    private function recordSample(array $snap, ?array $premium, int $now): array
    {
        $key = 'tw.pulse.hist.'.gmdate('Ymd', $now);
        $hist = Cache::get($key, []);
        $lastT = $hist ? end($hist)['t'] : 0;
        if ($now - $lastT >= 30) {
            $hist[] = [
                't' => $now,
                'fut' => (float) ($snap['orderflow']['ltp'] ?? $snap['indices']['nifty_fut']['lp'] ?? 0),
                'oi' => (float) ($snap['orderflow']['oi'] ?? 0),
                'atm' => $premium['atm'] ?? null, 'ce' => $premium['ce'] ?? null, 'pe' => $premium['pe'] ?? null,
            ];
            $hist = array_slice($hist, -900); // a full session at 30 s
            Cache::put($key, $hist, now()->endOfDay());
        }

        return $hist;
    }

    private function safe(callable $fn)
    {
        try {
            return $fn();
        } catch (Throwable) {
            return null;
        }
    }
}
