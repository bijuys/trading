<?php

namespace App\Services\Journal;

use App\Models\JournalTrade;
use Illuminate\Support\Collection;

/**
 * Performance analytics over a set of closed trades.
 */
class JournalStats
{
    /** @param  Collection<int,JournalTrade>  $trades  closed trades, any order */
    public static function compute(Collection $trades): array
    {
        $t = $trades->where('status', 'closed')->sortBy('exit_at')->values();
        $n = $t->count();
        $wins = $t->where('net_pnl', '>', 0);
        $losses = $t->where('net_pnl', '<', 0);
        $grossWin = $wins->sum('net_pnl');
        $grossLoss = abs($losses->sum('net_pnl'));
        $net = $t->sum('net_pnl');

        // Equity curve, drawdown, streaks
        $equity = 0;
        $peak = 0;
        $maxDd = 0;
        $curve = [];
        $streak = 0;
        $bestStreak = 0;
        $worstStreak = 0;
        foreach ($t as $i => $trade) {
            $equity += $trade->net_pnl;
            $peak = max($peak, $equity);
            $maxDd = max($maxDd, $peak - $equity);
            $curve[] = ['time' => $trade->exit_at->getTimestamp() + 19800, 'value' => round($equity, 2), 'symbol' => $trade->symbol, 'pnl' => $trade->net_pnl];
            if ($trade->net_pnl > 0) {
                $streak = $streak > 0 ? $streak + 1 : 1;
            } elseif ($trade->net_pnl < 0) {
                $streak = $streak < 0 ? $streak - 1 : -1;
            }
            $bestStreak = max($bestStreak, $streak);
            $worstStreak = min($worstStreak, $streak);
        }
        // the chart needs strictly increasing times
        $last = 0;
        foreach ($curve as &$pt) {
            $pt['time'] = max($pt['time'], $last + 1);
            $last = $pt['time'];
        }
        unset($pt);

        $daily = $t->groupBy(fn ($x) => $x->exit_at->format('Y-m-d'))
            ->map(fn ($g, $d) => ['date' => $d, 'pnl' => round($g->sum('net_pnl'), 2), 'trades' => $g->count(), 'wins' => $g->where('net_pnl', '>', 0)->count()])
            ->values();

        $group = fn (callable $key, ?callable $label = null) => $t->groupBy($key)->map(function ($g, $k) use ($label) {
            $w = $g->where('net_pnl', '>', 0)->count();

            return [
                'key' => (string) $k,
                'label' => $label ? $label($k, $g) : (string) $k,
                'trades' => $g->count(),
                'pnl' => round($g->sum('net_pnl'), 2),
                'win_rate' => $g->count() ? round($w / $g->count() * 100, 1) : 0,
                'avg' => round($g->avg('net_pnl'), 2),
            ];
        })->sortByDesc('pnl')->values()->all();

        $mistakes = [];
        foreach ($t as $trade) {
            foreach ($trade->mistakes ?? [] as $m) {
                $mistakes[$m]['key'] = $m;
                $mistakes[$m]['label'] = JournalTrade::MISTAKES[$m] ?? $m;
                $mistakes[$m]['trades'] = ($mistakes[$m]['trades'] ?? 0) + 1;
                $mistakes[$m]['pnl'] = round(($mistakes[$m]['pnl'] ?? 0) + $trade->net_pnl, 2);
                $mistakes[$m]['wins'] = ($mistakes[$m]['wins'] ?? 0) + ($trade->net_pnl > 0 ? 1 : 0);
                $mistakes[$m]['win_rate'] = round($mistakes[$m]['wins'] / $mistakes[$m]['trades'] * 100, 1);
            }
        }
        usort($mistakes, fn ($a, $b) => $a['pnl'] <=> $b['pnl']);

        $days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $rTrades = $t->whereNotNull('r_multiple');

        return [
            'trades' => $n,
            'wins' => $wins->count(),
            'losses' => $losses->count(),
            'win_rate' => $n ? round($wins->count() / $n * 100, 1) : null,
            'net_pnl' => round($net, 2),
            'gross_pnl' => round($t->sum('gross_pnl'), 2),
            'charges' => round($t->sum('charges'), 2),
            'avg_win' => $wins->count() ? round($grossWin / $wins->count(), 2) : null,
            'avg_loss' => $losses->count() ? round(-$grossLoss / $losses->count(), 2) : null,
            'profit_factor' => $grossLoss > 0 ? round($grossWin / $grossLoss, 2) : null,
            'expectancy' => $n ? round($net / $n, 2) : null,
            'payoff_ratio' => ($wins->count() && $losses->count()) ? round(($grossWin / $wins->count()) / ($grossLoss / $losses->count()), 2) : null,
            'largest_win' => $n ? round($t->max('net_pnl'), 2) : null,
            'largest_loss' => $n ? round($t->min('net_pnl'), 2) : null,
            'max_drawdown' => round($maxDd, 2),
            'best_streak' => $bestStreak,
            'worst_streak' => abs($worstStreak),
            'avg_r' => $rTrades->count() ? round($rTrades->avg('r_multiple'), 2) : null,
            'r_coverage' => $n ? round($rTrades->count() / $n * 100) : 0,
            'avg_hold_minutes' => $n ? (int) round($t->avg('holding_minutes')) : null,
            'plan_followed_rate' => ($p = $t->whereNotNull('followed_plan'))->count() ? round($p->where('followed_plan', true)->count() / $p->count() * 100, 1) : null,
            'curve' => $curve,
            'daily' => $daily->all(),
            'by_strategy' => $group(fn ($x) => $x->strategy?->name ?? 'No strategy'),
            'by_segment' => $group(fn ($x) => $x->segment, fn ($k) => JournalTrade::SEGMENTS[$k] ?? ucfirst($k)),
            'by_direction' => $group(fn ($x) => $x->direction, fn ($k) => $k === 'buy' ? 'Long (buy)' : 'Short (sell)'),
            'by_underlying' => array_slice($group(fn ($x) => $x->underlying ?: $x->symbol), 0, 12),
            'by_weekday' => collect($group(fn ($x) => $x->entry_at->dayOfWeekIso, fn ($k) => $days[$k - 1]))->sortBy('key')->values()->all(),
            'by_hour' => collect($group(fn ($x) => $x->entry_at->format('H'), fn ($k) => $k.':00'))->sortBy('key')->values()->all(),
            'by_emotion' => $group(fn ($x) => $x->emotion ?: 'not set', fn ($k) => JournalTrade::EMOTIONS[$k] ?? 'Not recorded'),
            'by_plan' => $group(fn ($x) => $x->followed_plan === null ? 'unknown' : ($x->followed_plan ? 'yes' : 'no'), fn ($k) => ['yes' => 'Followed plan', 'no' => 'Broke plan', 'unknown' => 'Not recorded'][$k]),
            'mistakes' => array_values($mistakes),
        ];
    }
}
