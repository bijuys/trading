<?php

namespace App\Services\Market;

/**
 * Turns a normalised option chain into trader-facing numbers:
 * PCR, max pain, OI-based support / resistance and change-in-OI build-up.
 *
 * Input rows: ['strike','ce_oi','ce_oich','ce_ltp','pe_oi','pe_oich','pe_ltp']
 */
class OptionChainAnalyzer
{
    public static function fromFyers(array $data): ?array
    {
        $chain = $data['optionsChain'] ?? [];
        if (! $chain) {
            return null;
        }
        $spot = 0.0;
        $byStrike = [];
        foreach ($chain as $o) {
            $type = $o['option_type'] ?? '';
            $strike = (float) ($o['strike_price'] ?? -1);
            if ($type === '' || $strike <= 0) {
                $spot = (float) ($o['ltp'] ?? $spot);
                continue;
            }
            $k = (string) $strike;
            $byStrike[$k] ??= ['strike' => $strike, 'ce_oi' => 0, 'ce_oich' => 0, 'ce_ltp' => 0, 'pe_oi' => 0, 'pe_oich' => 0, 'pe_ltp' => 0];
            $p = $type === 'CE' ? 'ce_' : 'pe_';
            $byStrike[$k][$p.'oi'] = (float) ($o['oi'] ?? 0);
            $byStrike[$k][$p.'oich'] = (float) ($o['oich'] ?? 0);
            $byStrike[$k][$p.'ltp'] = (float) ($o['ltp'] ?? 0);
            if (! empty($o['symbol'])) {
                $byStrike[$k][$p.'symbol'] = (string) $o['symbol']; // lets the live pulse quote ATM options directly
            }
        }
        ksort($byStrike, SORT_NUMERIC);

        $expiry = $data['expiryData'][0]['date'] ?? null;

        return ['expiry' => $expiry, 'spot' => $spot, 'rows' => array_values($byStrike), 'source' => 'Fyers'];
    }

    public static function analyze(array $chain): array
    {
        $rows = collect($chain['rows'])->sortBy('strike')->values();
        $spot = (float) ($chain['spot'] ?? 0);

        $ceOi = $rows->sum('ce_oi');
        $peOi = $rows->sum('pe_oi');
        $ceCh = $rows->sum('ce_oich');
        $peCh = $rows->sum('pe_oich');

        // Max pain: expiry price at which option writers pay out the least
        $maxPain = null;
        $minPain = INF;
        foreach ($rows as $settle) {
            $s = $settle['strike'];
            $pain = 0.0;
            foreach ($rows as $r) {
                $pain += $r['ce_oi'] * max(0, $s - $r['strike']) + $r['pe_oi'] * max(0, $r['strike'] - $s);
            }
            if ($pain < $minPain) {
                $minPain = $pain;
                $maxPain = $s;
            }
        }

        $top = fn (string $key, int $n = 3) => $rows->sortByDesc($key)->take($n)
            ->map(fn ($r) => ['strike' => $r['strike'], 'oi' => $r[$key]])->values()->all();

        // ATM ± 8 strikes for the table / bars
        $atmIndex = $spot > 0 ? $rows->search(fn ($r) => $r['strike'] >= $spot) : intdiv($rows->count(), 2);
        $atmIndex = $atmIndex === false ? $rows->count() - 1 : $atmIndex;
        $window = $rows->slice(max(0, $atmIndex - 8), 17)->values();
        $atm = $rows[$atmIndex]['strike'] ?? null;

        $pcr = $ceOi > 0 ? round($peOi / $ceOi, 2) : null;
        $pcrChange = $ceCh != 0 ? round($peCh / $ceCh, 2) : null; // PCR of today's OI change

        return [
            'expiry' => $chain['expiry'] ?? null,
            'source' => $chain['source'] ?? null,
            'spot' => $spot,
            'atm' => $atm,
            'pcr' => $pcr,
            'pcr_change' => $pcrChange,
            'pcr_bias' => $pcr === null ? 'neutral' : ($pcr >= 1.2 ? 'bullish' : ($pcr <= 0.8 ? 'bearish' : 'neutral')),
            'max_pain' => $maxPain,
            'total_ce_oi' => $ceOi,
            'total_pe_oi' => $peOi,
            'total_ce_oich' => $ceCh,
            'total_pe_oich' => $peCh,
            // Highest put OI = support, highest call OI = resistance
            'support' => $top('pe_oi'),
            'resistance' => $top('ce_oi'),
            'support_buildup' => $top('pe_oich'),
            'resistance_buildup' => $top('ce_oich'),
            'strikes' => $window->all(),
        ];
    }
}
