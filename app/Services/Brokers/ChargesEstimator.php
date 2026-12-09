<?php

namespace App\Services\Brokers;

/**
 * Rough Indian statutory charges + flat brokerage for one fill, for brokers that don't report charges.
 * Rates live in config/tradingwise.php → charges, so they can be updated when the rules change.
 */
class ChargesEstimator
{
    public static function forFill(string $segment, ?string $product, int $side, float $qty, float $price, ?float $brokerage = null): float
    {
        $cfg = config('tradingwise.charges');
        $key = match ($segment) {
            'options' => 'options',
            'futures' => 'futures',
            default => in_array(strtoupper((string) $product), ['CNC', 'C', 'DELIVERY', 'D'], true) ? 'equity_delivery' : 'equity_intraday',
        };
        $r = $cfg[$key];
        $turnover = $qty * $price;
        $brokerage ??= (float) $cfg['brokerage_per_order'];
        if ($key === 'equity_delivery') {
            $brokerage = 0.0; // most discount brokers charge nothing on delivery
        }
        $stt = $turnover * (($side < 0 ? ($r['stt_sell'] ?? 0) : ($r['stt_buy'] ?? 0)) / 100);
        $txn = $turnover * ($r['txn'] / 100);
        $sebi = $turnover * ($cfg['sebi_per_crore'] / 1e7);
        $stamp = $side > 0 ? $turnover * (($r['stamp_buy'] ?? 0) / 100) : 0;
        $gst = ($brokerage + $txn + $sebi) * ($cfg['gst'] / 100);

        return round($brokerage + $stt + $txn + $sebi + $stamp + $gst, 2);
    }
}
