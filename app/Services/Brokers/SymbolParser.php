<?php

namespace App\Services\Brokers;

use Carbon\Carbon;
use Throwable;

/** Turns broker trading symbols into contract fields. Used when the broker doesn't hand them over separately. */
class SymbolParser
{
    private const MONTHS = ['JAN' => 1, 'FEB' => 2, 'MAR' => 3, 'APR' => 4, 'MAY' => 5, 'JUN' => 6, 'JUL' => 7, 'AUG' => 8, 'SEP' => 9, 'OCT' => 10, 'NOV' => 11, 'DEC' => 12];

    private const WEEKLY_MONTH = ['1' => 1, '2' => 2, '3' => 3, '4' => 4, '5' => 5, '6' => 6, '7' => 7, '8' => 8, '9' => 9, 'O' => 10, 'N' => 11, 'D' => 12];

    /**
     * Recognises the common NSE styles:
     *   NIFTY26DEC24000CE  (monthly)      NIFTY2612624000CE / NIFTY26D1624000CE (weekly, YY M DD)
     *   NIFTY16DEC2624000CE (DD MON YY)   NIFTY-Dec2026-24000-CE (Dhan)   NIFTY 16 DEC 24000 CE (spaced)
     *   NIFTY26DECFUT, RELIANCE, RELIANCE-EQ
     *
     * @return array{segment:string, underlying:string, expiry:?string, strike:?float, option_type:?string, month_only:bool}
     */
    public static function parse(string $symbol): array
    {
        $s = strtoupper(trim($symbol));
        $s = preg_replace('/^(NSE|BSE|NFO|BFO|MCX):/', '', $s);
        $compact = preg_replace('/[\s\-_]+/', '', $s);

        // Dhan / spaced: NIFTY-DEC2026-24000-CE or NIFTY 16 DEC 2026 24000 CE
        if (preg_match('/^([A-Z&]+?)[\s\-]+(\d{1,2})?[\s\-]*([A-Z]{3})[\s\-]*(\d{2}|\d{4})[\s\-]+(\d+(?:\.\d+)?)[\s\-]+(CE|PE|CALL|PUT)$/', $s, $m)) {
            return self::opt($m[1], $m[4], self::MONTHS[$m[3]] ?? null, $m[2] ?: null, $m[5], $m[6]);
        }
        if (preg_match('/^([A-Z&]+?)[\s\-]+([A-Z]{3})(\d{2}|\d{4})[\s\-]+FUT$/', $s, $m) && isset(self::MONTHS[$m[2]])) {
            return self::fut($m[1], $m[3], self::MONTHS[$m[2]], null);
        }
        // Monthly NIFTY26DEC24000CE vs. DD-MON-YY NIFTY16DEC2624000CE look alike: take the one with a believable year
        $mon = '(JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)';
        $thisYear = (int) date('y');
        if (preg_match('/^([A-Z&]+?)(\d{2})'.$mon.'(\d+(?:\.\d+)?)(CE|PE)$/', $compact, $m) && abs((int) $m[2] - $thisYear) <= 2) {
            return self::opt($m[1], $m[2], self::MONTHS[$m[3]], null, $m[4], $m[5]);
        }
        if (preg_match('/^([A-Z&]+?)(\d{2})'.$mon.'(\d{2})(\d+(?:\.\d+)?)(CE|PE)$/', $compact, $m)) {
            return self::opt($m[1], $m[4], self::MONTHS[$m[3]], $m[2], $m[5], $m[6]);
        }
        // Weekly: NIFTY26D1624000CE / NIFTY2612624000CE
        if (preg_match('/^([A-Z&]+?)(\d{2})([1-9OND])(\d{2})(\d+(?:\.\d+)?)(CE|PE)$/', $compact, $m)) {
            return self::opt($m[1], $m[2], self::WEEKLY_MONTH[$m[3]], $m[4], $m[5], $m[6]);
        }
        if (preg_match('/^([A-Z&]+?)(\d{2})(JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)(\d{2})?FUT$/', $compact, $m)) {
            $yy = ($m[4] ?? '') !== '' ? $m[4] : $m[2];

            return self::fut($m[1], $yy, self::MONTHS[$m[3]], ($m[4] ?? '') !== '' ? $m[2] : null);
        }

        return ['segment' => 'equity', 'underlying' => preg_replace('/-(EQ|BE|BZ|SM|ST)$/', '', $s), 'expiry' => null, 'strike' => null, 'option_type' => null, 'month_only' => false];
    }

    private static function opt(string $und, string $yy, ?int $mon, ?string $dd, string $strike, string $type): array
    {
        $type = ['CALL' => 'CE', 'PUT' => 'PE'][$type] ?? $type;

        return ['segment' => 'options', 'underlying' => $und, 'expiry' => self::date($yy, $mon, $dd), 'strike' => (float) $strike,
            'option_type' => $type, 'month_only' => $dd === null];
    }

    private static function fut(string $und, string $yy, int $mon, ?string $dd): array
    {
        return ['segment' => 'futures', 'underlying' => $und, 'expiry' => self::date($yy, $mon, $dd), 'strike' => null, 'option_type' => null, 'month_only' => $dd === null];
    }

    /** Monthly contracts without a day: last Tuesday of the month (NSE monthly expiry since Sep 2025). */
    private static function date(string $yy, ?int $mon, ?string $dd): ?string
    {
        if (! $mon) {
            return null;
        }
        $year = strlen($yy) === 4 ? (int) $yy : 2000 + (int) $yy;
        try {
            if ($dd) {
                return Carbon::create($year, $mon, (int) $dd)->toDateString();
            }

            return Carbon::create($year, $mon, 1)->endOfMonth()->modify('last tuesday of this month')->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}
