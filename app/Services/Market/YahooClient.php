<?php

namespace App\Services\Market;

use App\Services\TwConfig;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Free fallback quotes and candles from Yahoo Finance's public chart endpoint.
 * Used for global data (crude, USD/INR, global indices) and for Nifty when Fyers is not connected.
 * Data can be delayed; it is labelled as such in the UI.
 */
class YahooClient
{
    private const BASE = 'https://query1.finance.yahoo.com/v8/finance/chart/';

    /** @return array{lp:float,ch:float,chp:float,prev_close:float,open:float,high:float,low:float}|null */
    public function quote(string $symbol): ?array
    {
        $data = $this->chart($symbol, '1d', '5m');
        if (! $data) {
            return null;
        }
        $meta = $data['meta'] ?? [];
        $lp = (float) ($meta['regularMarketPrice'] ?? 0);
        $prev = (float) ($meta['chartPreviousClose'] ?? $meta['previousClose'] ?? 0);
        if ($lp <= 0) {
            return null;
        }
        $ch = $prev > 0 ? $lp - $prev : 0;

        return [
            'symbol' => $symbol,
            'lp' => round($lp, 4),
            'ch' => round($ch, 4),
            'chp' => $prev > 0 ? round($ch / $prev * 100, 2) : 0,
            'prev_close' => $prev,
            'open' => (float) ($meta['regularMarketOpen'] ?? 0),
            'high' => (float) ($meta['regularMarketDayHigh'] ?? 0),
            'low' => (float) ($meta['regularMarketDayLow'] ?? 0),
            'volume' => (float) ($meta['regularMarketVolume'] ?? 0),
            'delayed' => true,
        ];
    }

    /** @return array<string,array> */
    public function quotes(array $symbols): array
    {
        $out = [];
        $responses = Http::pool(fn ($pool) => array_map(
            fn ($s) => $pool->as($s)->timeout(TwConfig::int('http_timeout', 8))
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 Tradingwise'])
                ->get(self::BASE.rawurlencode($s), ['range' => '1d', 'interval' => '5m']),
            $symbols
        ));

        foreach ($symbols as $s) {
            try {
                $res = $responses[$s] ?? null;
                if (! $res instanceof \Illuminate\Http\Client\Response || ! $res->successful()) {
                    continue;
                }
                $meta = $res->json('chart.result.0.meta') ?? [];
                $lp = (float) ($meta['regularMarketPrice'] ?? 0);
                $prev = (float) ($meta['chartPreviousClose'] ?? $meta['previousClose'] ?? 0);
                if ($lp <= 0) {
                    continue;
                }
                // Today's open: from the quote, else the first 5-minute candle of the session
                $open = (float) ($meta['regularMarketOpen'] ?? 0);
                if ($open <= 0) {
                    foreach ($res->json('chart.result.0.indicators.quote.0.open') ?? [] as $o) {
                        if ($o !== null) {
                            $open = (float) $o;
                            break;
                        }
                    }
                }
                $out[$s] = [
                    'symbol' => $s,
                    'lp' => round($lp, 4),
                    'ch' => round($lp - $prev, 4),
                    'chp' => $prev > 0 ? round(($lp - $prev) / $prev * 100, 2) : 0,
                    'prev_close' => $prev,
                    'open' => $open,
                    'high' => (float) ($meta['regularMarketDayHigh'] ?? 0),
                    'low' => (float) ($meta['regularMarketDayLow'] ?? 0),
                    'delayed' => true,
                ];
            } catch (Throwable) {
                continue;
            }
        }

        return $out;
    }

    /**
     * Latest session's intraday closes for several symbols at once (parallel requests).
     *
     * @param  array<string,string>  $symbols  key => Yahoo symbol
     * @return array<string,array{lp:float,prev_close:float,points:array<int,array{0:int,1:float}>}>
     */
    public function intradayMany(array $symbols, string $interval = '5m'): array
    {
        $responses = Http::pool(fn ($pool) => collect($symbols)->map(
            fn ($s, $k) => $pool->as((string) $k)->timeout(TwConfig::int('http_timeout', 8))
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 Tradingwise'])
                ->get(self::BASE.rawurlencode($s), ['range' => '1d', 'interval' => $interval])
        )->values()->all());

        $out = [];
        foreach ($symbols as $k => $s) {
            $res = $responses[(string) $k] ?? null;
            if (! $res instanceof \Illuminate\Http\Client\Response || ! $res->successful()) {
                continue;
            }
            $r = $res->json('chart.result.0');
            $closes = $r['indicators']['quote'][0]['close'] ?? [];
            $opens = $r['indicators']['quote'][0]['open'] ?? [];
            $open = 0.0;
            foreach ($opens as $o) {
                if ($o !== null) {
                    $open = (float) $o; // first 5-minute candle's open = today's open
                    break;
                }
            }
            $points = [];
            foreach ($r['timestamp'] ?? [] as $i => $t) {
                if (($closes[$i] ?? null) !== null) {
                    $points[] = [(int) $t, round((float) $closes[$i], 2)];
                }
            }
            $lp = (float) ($r['meta']['regularMarketPrice'] ?? (end($points)[1] ?? 0));
            if ($lp <= 0 || ! $points) {
                continue;
            }
            $out[$k] = ['lp' => $lp, 'prev_close' => (float) ($r['meta']['chartPreviousClose'] ?? $r['meta']['previousClose'] ?? 0),
                'open' => (float) ($r['meta']['regularMarketOpen'] ?? 0) ?: $open, 'points' => $points];
        }

        return $out;
    }

    /**
     * Candles for several symbols in parallel, Fyers format.
     *
     * @param  array<string,string>  $symbols  key => Yahoo symbol
     * @return array<string,array<int,array>>
     */
    public function candlesMany(array $symbols, string $range = '5d', string $interval = '5m'): array
    {
        if (! $symbols) {
            return [];
        }
        $responses = Http::pool(fn ($pool) => collect($symbols)->map(
            fn ($s, $k) => $pool->as((string) $k)->timeout(TwConfig::int('http_timeout', 8))
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 Tradingwise'])
                ->get(self::BASE.rawurlencode($s), ['range' => $range, 'interval' => $interval])
        )->values()->all());
        $out = [];
        foreach ($symbols as $k => $s) {
            $res = $responses[(string) $k] ?? null;
            if (! $res instanceof \Illuminate\Http\Client\Response || ! $res->successful()) {
                continue;
            }
            $r = $res->json('chart.result.0') ?? [];
            $q = $r['indicators']['quote'][0] ?? [];
            foreach ($r['timestamp'] ?? [] as $i => $t) {
                if (($q['close'][$i] ?? null) === null) {
                    continue;
                }
                $out[$k][] = [(int) $t, (float) ($q['open'][$i] ?? 0), (float) ($q['high'][$i] ?? 0), (float) ($q['low'][$i] ?? 0), (float) $q['close'][$i], (float) ($q['volume'][$i] ?? 0)];
            }
        }

        return $out;
    }

    /** Candles in Fyers format: [[epoch, o, h, l, c, v], ...] */
    public function candles(string $symbol, string $range = '5d', string $interval = '5m'): array
    {
        $data = $this->chart($symbol, $range, $interval);
        if (! $data) {
            return [];
        }
        $ts = $data['timestamp'] ?? [];
        $q = $data['indicators']['quote'][0] ?? [];
        $out = [];
        foreach ($ts as $i => $t) {
            $o = $q['open'][$i] ?? null;
            $c = $q['close'][$i] ?? null;
            if ($o === null || $c === null) {
                continue;
            }
            $out[] = [(int) $t, (float) $o, (float) $q['high'][$i], (float) $q['low'][$i], (float) $c, (float) ($q['volume'][$i] ?? 0)];
        }

        return $out;
    }

    private function chart(string $symbol, string $range, string $interval): ?array
    {
        try {
            $res = Http::timeout(TwConfig::int('http_timeout', 8))
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 Tradingwise'])
                ->get(self::BASE.rawurlencode($symbol), ['range' => $range, 'interval' => $interval]);

            return $res->successful() ? $res->json('chart.result.0') : null;
        } catch (Throwable) {
            return null;
        }
    }
}
