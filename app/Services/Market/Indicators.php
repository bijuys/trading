<?php

namespace App\Services\Market;

/**
 * Pure technical-analysis helpers. Candles are [[epoch, o, h, l, c, v], ...] oldest first.
 */
class Indicators
{
    /** @return array<int,float|null> aligned with input */
    public static function sma(array $values, int $period): array
    {
        $out = [];
        $sum = 0.0;
        foreach ($values as $i => $v) {
            $sum += $v;
            if ($i >= $period) {
                $sum -= $values[$i - $period];
            }
            $out[] = $i >= $period - 1 ? $sum / $period : null;
        }

        return $out;
    }

    /** @return array<int,float|null> */
    public static function ema(array $values, int $period): array
    {
        $out = [];
        $k = 2 / ($period + 1);
        $prev = null;
        foreach ($values as $i => $v) {
            if ($i < $period - 1) {
                $out[] = null;
                continue;
            }
            if ($prev === null) {
                $prev = array_sum(array_slice($values, $i - $period + 1, $period)) / $period;
            } else {
                $prev = $v * $k + $prev * (1 - $k);
            }
            $out[] = $prev;
        }

        return $out;
    }

    /** Wilder's RSI. @return array<int,float|null> */
    public static function rsi(array $closes, int $period = 14): array
    {
        $n = count($closes);
        $out = array_fill(0, $n, null);
        if ($n <= $period) {
            return $out;
        }
        $gain = $loss = 0.0;
        for ($i = 1; $i <= $period; $i++) {
            $d = $closes[$i] - $closes[$i - 1];
            $gain += max($d, 0);
            $loss += max(-$d, 0);
        }
        $avgG = $gain / $period;
        $avgL = $loss / $period;
        $out[$period] = $avgL == 0 ? 100 : 100 - 100 / (1 + $avgG / $avgL);
        for ($i = $period + 1; $i < $n; $i++) {
            $d = $closes[$i] - $closes[$i - 1];
            $avgG = ($avgG * ($period - 1) + max($d, 0)) / $period;
            $avgL = ($avgL * ($period - 1) + max(-$d, 0)) / $period;
            $out[$i] = $avgL == 0 ? 100 : 100 - 100 / (1 + $avgG / $avgL);
        }

        return $out;
    }

    /**
     * Intraday VWAP that resets every IST trading day.
     * Index candles have zero volume, so pass futures candles (or it falls back to equal weights).
     *
     * @return array<int,float|null>
     */
    public static function vwap(array $candles): array
    {
        $out = [];
        $day = null;
        $pv = $vol = 0.0;
        foreach ($candles as $c) {
            $d = gmdate('Y-m-d', $c[0] + 19800);
            if ($d !== $day) {
                $day = $d;
                $pv = $vol = 0.0;
            }
            $typical = ($c[2] + $c[3] + $c[4]) / 3;
            $v = $c[5] > 0 ? $c[5] : 1;
            $pv += $typical * $v;
            $vol += $v;
            $out[] = $vol > 0 ? $pv / $vol : null;
        }

        return $out;
    }

    /** Classic floor pivots + CPR from the previous session's H/L/C. */
    public static function pivots(float $h, float $l, float $c): array
    {
        $p = ($h + $l + $c) / 3;
        $bc = ($h + $l) / 2;
        $tc = 2 * $p - $bc;

        return array_map(fn ($v) => round($v, 2), [
            'R3' => $h + 2 * ($p - $l),
            'R2' => $p + ($h - $l),
            'R1' => 2 * $p - $l,
            'P' => $p,
            'S1' => 2 * $p - $h,
            'S2' => $p - ($h - $l),
            'S3' => $l - 2 * ($h - $p),
            'TC' => max($tc, $bc),
            'BC' => min($tc, $bc),
        ]);
    }

    /**
     * Swing points: a bar whose high (low) is the highest (lowest) of $span bars on each side.
     *
     * @return array{highs: array<int,array{i:int,t:int,p:float}>, lows: array<int,array{i:int,t:int,p:float}>}
     */
    public static function swings(array $candles, int $span = 3): array
    {
        $highs = $lows = [];
        $n = count($candles);
        for ($i = $span; $i < $n - $span; $i++) {
            $isH = $isL = true;
            for ($j = $i - $span; $j <= $i + $span; $j++) {
                if ($j === $i) {
                    continue;
                }
                if ($candles[$j][2] > $candles[$i][2]) {
                    $isH = false;
                }
                if ($candles[$j][3] < $candles[$i][3]) {
                    $isL = false;
                }
            }
            if ($isH) {
                $highs[] = ['i' => $i, 't' => $candles[$i][0], 'p' => $candles[$i][2]];
            }
            if ($isL) {
                $lows[] = ['i' => $i, 't' => $candles[$i][0], 'p' => $candles[$i][3]];
            }
        }

        return ['highs' => $highs, 'lows' => $lows];
    }

    /**
     * Horizontal support / resistance by clustering swing points that sit within $tolerancePct of each other.
     * Returns the strongest levels nearest to the last price.
     *
     * @return array{support: array<int,array{price:float,touches:int}>, resistance: array<int,array{price:float,touches:int}>}
     */
    public static function supportResistance(array $candles, int $max = 3, float $tolerancePct = 0.12): array
    {
        if (count($candles) < 20) {
            return ['support' => [], 'resistance' => []];
        }
        $last = end($candles)[4];
        $sw = self::swings($candles, 3);
        $points = array_merge(array_column($sw['highs'], 'p'), array_column($sw['lows'], 'p'));
        sort($points);

        $clusters = [];
        foreach ($points as $p) {
            $placed = false;
            foreach ($clusters as &$cl) {
                if (abs($cl['price'] - $p) / $p * 100 <= $tolerancePct) {
                    $cl['sum'] += $p;
                    $cl['touches']++;
                    $cl['price'] = $cl['sum'] / $cl['touches'];
                    $placed = true;
                    break;
                }
            }
            unset($cl);
            if (! $placed) {
                $clusters[] = ['price' => $p, 'sum' => $p, 'touches' => 1];
            }
        }

        $fmt = fn ($c) => ['price' => round($c['price'], 2), 'touches' => $c['touches']];
        $support = collect($clusters)->filter(fn ($c) => $c['price'] < $last)
            ->sortByDesc(fn ($c) => $c['touches'] * 1000 - abs($last - $c['price']))
            ->take($max)->sortByDesc('price')->map($fmt)->values()->all();
        $resistance = collect($clusters)->filter(fn ($c) => $c['price'] >= $last)
            ->sortByDesc(fn ($c) => $c['touches'] * 1000 - abs($last - $c['price']))
            ->take($max)->sortBy('price')->map($fmt)->values()->all();

        return ['support' => $support, 'resistance' => $resistance];
    }

    /**
     * Auto trendlines: connects the two most recent swing lows (rising support) and the two most
     * recent swing highs (falling resistance), extended to the last bar.
     *
     * @return array<int,array{type:string,from:array{time:int,value:float},to:array{time:int,value:float}}>
     */
    public static function trendlines(array $candles): array
    {
        $n = count($candles);
        if ($n < 30) {
            return [];
        }
        $sw = self::swings($candles, 4);
        $lines = [];
        $lastT = $candles[$n - 1][0];

        $build = function (array $pts, string $type) use ($candles, $n, $lastT, &$lines) {
            if (count($pts) < 2) {
                return;
            }
            [$a, $b] = array_slice($pts, -2);
            if ($b['i'] === $a['i']) {
                return;
            }
            $slope = ($b['p'] - $a['p']) / ($b['i'] - $a['i']);
            // Rising support / falling resistance only; that is what traders draw
            if (($type === 'support' && $slope <= 0) || ($type === 'resistance' && $slope >= 0)) {
                return;
            }
            $endValue = $a['p'] + $slope * ($n - 1 - $a['i']);
            $lines[] = [
                'type' => $type,
                'from' => ['time' => $a['t'], 'value' => round($a['p'], 2)],
                'to' => ['time' => $lastT, 'value' => round($endValue, 2)],
            ];
        };

        $build($sw['lows'], 'support');
        $build($sw['highs'], 'resistance');

        return $lines;
    }

    public static function lastValue(array $series): ?float
    {
        for ($i = count($series) - 1; $i >= 0; $i--) {
            if ($series[$i] !== null) {
                return round($series[$i], 2);
            }
        }

        return null;
    }
}
