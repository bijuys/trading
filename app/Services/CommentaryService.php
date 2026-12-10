<?php

namespace App\Services;

use App\Models\Commentary;
use App\Services\Ai\AiClient;
use App\Services\Market\MarketDataService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes the 5-minute Nifty commentary at each candle close.
 * Rule-based by default; when AI commentary is enabled the same facts are handed to the AI to phrase.
 */
class CommentaryService
{
    public function __construct(private MarketDataService $market, private AiClient $ai) {}

    /** Compact plain-text market context, shared with the AI chat assistant. */
    public function contextText(): string
    {
        $s = $this->market->snapshot();
        $t = $this->market->technicals(5);
        $o = $this->market->options();
        $lines = [];

        $fmt = fn ($q) => $q ? number_format($q['lp'], 2).(($q['chp'] ?? null) !== null ? sprintf(' (%+.2f%% from open)', $q['chp']) : '') : 'n/a';
        $lines[] = 'Time (IST): '.now('Asia/Kolkata')->format('d M Y H:i').' — '.$s['market']['label'].($s['delayed'] ? ' — data may be delayed' : '');
        $lines[] = 'All % changes for Indian indices and stocks below are measured from today\'s opening price (not yesterday\'s close).';
        $lines[] = 'Nifty 50: '.$fmt($s['indices']['nifty'] ?? null).'; Bank Nifty: '.$fmt($s['indices']['banknifty'] ?? null).'; India VIX: '.$fmt($s['indices']['vix'] ?? null);
        if (isset($s['indices']['nifty_fut'])) {
            $lines[] = 'Nifty Futures: '.$fmt($s['indices']['nifty_fut']).', premium '.$s['futures_premium'];
        }
        foreach (['crude', 'usdinr', 'dxy'] as $k) {
            if (isset($s['macro'][$k])) {
                $lines[] = $s['macro'][$k]['label'].': '.$fmt($s['macro'][$k]);
            }
        }
        $lines[] = 'Heavyweights: '.collect($s['heavyweights'])->filter(fn ($h) => $h['chp'] !== null)
            ->map(fn ($h) => $h['symbol'].' '.sprintf('%+.2f%%', $h['chp']))->implode(', ');

        if (! empty($t['summary'])) {
            $x = $t['summary'];
            $lines[] = sprintf('5m technicals: last %s, RSI14 %s (%s), VWAP %s (%s), EMA20 %s, EMA50 %s, trend %s, day H/L %s/%s',
                $x['last'], $x['rsi'] ?? 'n/a', $x['rsi_state'] ?? '', $x['vwap'] ?? 'n/a', $x['above_vwap'] ? 'price above' : 'price below',
                $x['ema20'] ?? 'n/a', $x['ema50'] ?? 'n/a', $x['trend'], $x['day_high'], $x['day_low']);
            $lines[] = 'Chart supports: '.collect($t['levels']['support'])->pluck('price')->implode(', ')
                .'; resistances: '.collect($t['levels']['resistance'])->pluck('price')->implode(', ');
            if ($t['pivots']) {
                $lines[] = 'Pivots: '.collect($t['pivots'])->map(fn ($v, $k) => "$k $v")->implode(', ');
            }
        }
        if ($o) {
            $lines[] = sprintf('Options (expiry %s): PCR %s, max pain %s, OI support %s, OI resistance %s',
                $o['expiry'] ?? '?', $o['pcr'] ?? 'n/a', $o['max_pain'] ?? 'n/a',
                collect($o['support'])->pluck('strike')->implode('/'), collect($o['resistance'])->pluck('strike')->implode('/'));
        }

        return implode("\n", $lines);
    }

    /** Start time (IST) of the most recent 5-minute candle that has fully closed today, or null outside the session. */
    public static function lastClosedCandleStart(?Carbon $now = null): ?Carbon
    {
        $now = ($now ?? now('Asia/Kolkata'))->copy()->setTimezone('Asia/Kolkata');
        if ($now->isWeekend()) {
            return null;
        }
        $first = $now->copy()->setTime(9, 15);          // first candle 09:15-09:20
        $last = $now->copy()->setTime(15, 25);          // last candle 15:25-15:30
        $start = $now->copy()->subMinutes(5)->second(0);
        $start->minute($start->minute - $start->minute % 5);
        if ($start->lt($first)) {
            return null;
        }

        return $start->gt($last) ? $last : $start;
    }

    /**
     * Self-healing trigger used by the dashboard: if the latest closed candle has no commentary yet,
     * write it now. Works even when the scheduler / cron isn't running. Safe to call often.
     */
    public function ensureFresh(): ?Commentary
    {
        $expected = self::lastClosedCandleStart();
        if (! $expected || now('Asia/Kolkata')->gt($expected->copy()->setTime(15, 40))) {
            return null;
        }
        $latest = Commentary::max('candle_time');
        if ($latest && Carbon::parse($latest, 'Asia/Kolkata')->gte($expected)) {
            return null;
        }
        // At most one attempt per candle per 45s, and only one request at a time
        $tryKey = 'tw.commentary.try.'.$expected->format('Hi');
        if (Cache::has($tryKey)) {
            return null;
        }
        $lock = Cache::lock('tw.commentary.gen', 60);
        if (! $lock->get()) {
            return null;
        }
        try {
            Cache::put($tryKey, true, 45);
            Cache::forget('tw.tech.5'); // never write about a candle from data fetched before it closed

            return $this->generate();
        } catch (Throwable $e) {
            Log::warning('Commentary self-heal failed: '.$e->getMessage());
            Cache::put('tw.commentary.last_error', $e->getMessage(), 3600);

            return null;
        } finally {
            $lock->release();
        }
    }

    /**
     * Generate commentary for the most recently *closed* 5-minute candle.
     * Returns null if it already exists or no data is available.
     */
    public function generate(bool $force = false): ?Commentary
    {
        $tech = $this->market->technicals(5);
        $candles = $tech['candles'] ?? [];
        if (count($candles) < 3) {
            Cache::put('tw.commentary.last_error', 'No 5-minute candles available ('.($tech['error'] ?? 'data source returned nothing').').', 3600);

            return null;
        }
        Cache::forget('tw.commentary.last_error');

        // Candle times are IST-shifted epochs. Drop the still-forming candle.
        $nowShifted = now()->getTimestamp() + 19800;
        $closed = array_values(array_filter($candles, fn ($c) => $c['time'] + 300 <= $nowShifted));
        if (count($closed) < 3) {
            return null;
        }
        $c = end($closed);
        $prev = $closed[count($closed) - 2];
        $candleTime = Carbon::createFromTimestampUTC($c['time'])->shiftTimezone('Asia/Kolkata');

        if (! $force && Commentary::where('candle_time', $candleTime)->exists()) {
            return null;
        }

        $snap = $this->market->snapshot();
        $opt = $this->market->options();
        $sum = $tech['summary'];
        // Today's position is measured from today's open
        $dayOpen = $snap['indices']['nifty']['open'] ?? null;
        $chp = $dayOpen ? round(($c['close'] - $dayOpen) / $dayOpen * 100, 2) : ($snap['indices']['nifty']['chp'] ?? null);

        [$bias, $text] = $this->ruleBased($c, $prev, $sum, $tech, $opt, $snap);
        $source = 'rules';

        if (TwConfig::bool('ai.commentary_enabled') && $this->ai->isConfigured()) {
            try {
                $text = $this->ai->chat(
                    'You are a concise Indian index-derivatives market commentator. Write 3-4 short sentences (max 90 words) '
                    .'describing what the last 5-minute Nifty 50 candle and the indicators say: momentum, key levels to watch, '
                    .'and what would change the view. Be factual and neutral, no emojis, no buy/sell recommendations, no disclaimers.',
                    [['role' => 'user', 'content' => "Candle (IST {$candleTime->format('H:i')}-{$candleTime->copy()->addMinutes(5)->format('H:i')}): "
                        ."O {$c['open']} H {$c['high']} L {$c['low']} C {$c['close']}. Previous candle close {$prev['close']}. Day open {$dayOpen}; all % changes are measured from today's open, not yesterday's close. Rule-based draft: {$text}\n\n"
                        .$this->contextText()]],
                    300
                );
                // Commentary is shown as plain text: drop any markdown the model added
                $text = trim(preg_replace(['/[*_#`]+/', '/^\s*[-•]\s+/mu', '/\s*\n+\s*/'], ['', '', ' '], $text));
                $source = 'ai';
            } catch (Throwable $e) {
                Log::warning('AI commentary failed: '.$e->getMessage());
            }
        }

        return Commentary::updateOrCreate(['candle_time' => $candleTime], [
            'price' => $c['close'],
            'change_pct' => $chp,
            'bias' => $bias,
            'body' => $text,
            'source' => $source,
            'context' => [
                'ohlc' => [$c['open'], $c['high'], $c['low'], $c['close']],
                'rsi' => $sum['rsi'], 'vwap' => $sum['vwap'], 'trend' => $sum['trend'],
                'pcr' => $opt['pcr'] ?? null, 'max_pain' => $opt['max_pain'] ?? null,
            ],
        ]);
    }

    private function ruleBased(array $c, array $prev, array $sum, array $tech, ?array $opt, array $snap): array
    {
        $score = 0;
        $parts = [];
        $body = $c['close'] - $c['open'];
        $range = max(0.01, $c['high'] - $c['low']);
        $move = $c['close'] - $prev['close'];

        $candle = abs($body) / $range < 0.25 ? 'an indecisive doji-like candle'
            : ($body > 0 ? 'a bullish candle' : 'a bearish candle');
        $parts[] = sprintf('Nifty closed the %s candle at %s (%+.1f pts) forming %s with a %.1f-pt range.',
            Carbon::createFromTimestampUTC($c['time'])->format('H:i'), number_format($c['close'], 2), $move, $candle, $range);
        $score += $body > 0 ? 1 : ($body < 0 ? -1 : 0);

        // Read indicator values at the closed candle (the summary may include a still-forming bar)
        $at = function (string $series) use ($tech, $c) {
            foreach (array_reverse($tech[$series] ?? []) as $pt) {
                if ($pt['time'] <= $c['time']) {
                    return $pt['value'];
                }
            }

            return null;
        };
        $vwap = $at('vwap');
        $rsi = $at('rsi_series');
        $ema20 = $at('ema20');
        $ema50 = $at('ema50');

        if ($vwap) {
            $above = $c['close'] >= $vwap;
            $parts[] = sprintf('Price is trading %s VWAP (%s)%s.', $above ? 'above' : 'below', number_format($vwap, 2),
                $above ? ', keeping intraday control with buyers' : ', so sellers have the intraday edge');
            $score += $above ? 1 : -1;
        }
        if ($rsi !== null) {
            $state = $rsi >= 70 ? 'overbought' : ($rsi <= 30 ? 'oversold' : ($rsi >= 55 ? 'bullish momentum' : ($rsi <= 45 ? 'bearish momentum' : 'neutral momentum')));
            $parts[] = sprintf('RSI(14) is %.1f — %s.', $rsi, $state);
            $score += $rsi >= 55 ? 1 : ($rsi <= 45 ? -1 : 0);
        }
        if ($ema20 && $ema50) {
            if ($c['close'] > $ema20 && $ema20 > $ema50) {
                $parts[] = sprintf('Price is above a rising EMA stack (EMA20 %s > EMA50 %s).', number_format($ema20, 0), number_format($ema50, 0));
                $score++;
            } elseif ($c['close'] < $ema20 && $ema20 < $ema50) {
                $parts[] = sprintf('Price is below a falling EMA stack (EMA20 %s < EMA50 %s).', number_format($ema20, 0), number_format($ema50, 0));
                $score--;
            }
        }

        // Nearest chart levels relative to this candle's close
        $levels = collect(array_merge($tech['levels']['support'] ?? [], $tech['levels']['resistance'] ?? []))->pluck('price');
        $sup = $levels->filter(fn ($p) => $p < $c['close'])->max();
        $res = $levels->filter(fn ($p) => $p > $c['close'])->min();
        if ($sup || $res) {
            $parts[] = 'Nearest chart support '.($sup ? number_format($sup, 0) : '—').', resistance '.($res ? number_format($res, 0) : '—').'.';
        }
        if ($opt) {
            $parts[] = sprintf('Options data: PCR %s, max pain %s, highest put OI at %s and call OI at %s.',
                $opt['pcr'] ?? 'n/a', $opt['max_pain'] ?? 'n/a', $opt['support'][0]['strike'] ?? '—', $opt['resistance'][0]['strike'] ?? '—');
            if ($opt['pcr'] !== null) {
                $score += $opt['pcr'] >= 1.2 ? 1 : ($opt['pcr'] <= 0.8 ? -1 : 0);
            }
        }
        $vix = $snap['indices']['vix'] ?? null;
        if ($vix && ($vix['chp'] ?? null) !== null && abs($vix['chp']) >= 3) {
            $parts[] = sprintf('India VIX is %s %.1f%%, expect %s swings.', $vix['chp'] > 0 ? 'up' : 'down', abs($vix['chp']), $vix['chp'] > 0 ? 'wider' : 'calmer');
        }

        $bias = $score >= 2 ? 'bullish' : ($score <= -2 ? 'bearish' : 'neutral');
        $pivot = $vwap ?: $sup;
        $parts[] = match ($bias) {
            'bullish' => 'Overall tone: bullish'.($pivot ? ' while price holds above '.number_format(min($pivot, $c['close']), 0) : '').'.',
            'bearish' => 'Overall tone: bearish'.($pivot ? ' while price stays below '.number_format(max($vwap ?: $res ?: $c['close'], $c['close']), 0) : '').'.',
            default => 'Overall tone: neutral / range-bound — wait for a break of the nearest levels.',
        };

        return [$bias, implode(' ', $parts)];
    }
}
