@extends('layouts.app')
@section('title', 'Performance')
@section('content')
@php
    $s = $stats;
    $money = fn ($v) => $v === null ? '—' : (($v > 0 ? '+' : ($v < 0 ? '−' : '')).'₹'.number_format(abs((float) $v), 0));
    $tone = fn ($v) => $v > 0 ? 't-up' : ($v < 0 ? 't-down' : '');
    $hold = fn ($m) => $m === null ? '—' : ($m < 60 ? $m.' min' : ($m < 1440 ? round($m / 60, 1).' h' : round($m / 1440, 1).' d'));
    $ranges = ['today' => 'Today', '7d' => '7D', '30d' => '30D', '90d' => '90D', 'ytd' => 'YTD', '1y' => '1Y', 'all' => 'All'];
@endphp
<div class="space-y-6" x-data="journalCharts(@js(['curve' => $s['curve'], 'daily' => $s['daily']]))">

    {{-- Range filter: one row, above everything --}}
    <div class="flex flex-wrap items-center gap-2">
        <div class="inline-flex rounded-xl bg-white p-1 shadow-card dark:bg-ink-800">
            @foreach ($ranges as $k => $l)
                <a href="{{ route('journal.reports', ['range' => $k]) }}" class="rounded-lg px-3 py-1.5 text-sm font-semibold {{ $range === $k ? 'bg-brand-600 text-white' : 't-muted hover:bg-slate-100 dark:hover:bg-white/5' }}">{{ $l }}</a>
            @endforeach
        </div>
        <form method="GET" class="flex items-center gap-1">
            <input type="hidden" name="range" value="custom">
            <input type="date" name="from" value="{{ $range === 'custom' ? $from?->toDateString() : '' }}" class="input w-auto py-1.5 text-xs" aria-label="From">
            <span class="t-muted">–</span>
            <input type="date" name="to" value="{{ $range === 'custom' ? $to->toDateString() : '' }}" class="input w-auto py-1.5 text-xs" aria-label="To">
            <button class="btn-ghost btn-sm">Apply</button>
        </form>
        <span class="ml-auto text-xs t-muted">{{ $from ? $from->format('d M Y') : 'All time' }} – {{ $to->format('d M Y') }} · closed trades only</span>
    </div>

    @if (! $s['trades'])
        <div class="card p-12 text-center">
            <p class="text-lg font-semibold">No closed trades in this period</p>
            <p class="mt-1 text-sm t-muted">Log trades in the journal and your performance report builds itself.</p>
            <a href="{{ route('journal.index') }}" class="btn-primary mt-4">Go to journal</a>
        </div>
    @else

    {{-- Headline numbers --}}
    <section class="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-6">
        @foreach ([
            ['Net P&L', $money($s['net_pnl']), $tone($s['net_pnl']), 'after ₹'.number_format($s['charges'], 0).' charges'],
            ['Win rate', $s['win_rate'].'%', '', $s['wins'].' W · '.$s['losses'].' L of '.$s['trades']],
            ['Profit factor', $s['profit_factor'] ?? '∞', '', 'gross wins ÷ gross losses'],
            ['Expectancy', $money($s['expectancy']), $tone($s['expectancy']), 'average net per trade'],
            ['Avg win / loss', $money($s['avg_win']).' / '.$money($s['avg_loss']), '', 'payoff '.($s['payoff_ratio'] ?? '—').'×'],
            ['Max drawdown', $s['max_drawdown'] ? '−₹'.number_format($s['max_drawdown'], 0) : '₹0', $s['max_drawdown'] ? 't-down' : '', 'peak-to-trough on closed P&L'],
            ['Average R', $s['avg_r'] !== null ? ($s['avg_r'] > 0 ? '+' : '').$s['avg_r'].'R' : '—', $tone($s['avg_r']), $s['r_coverage'].'% of trades had a stop-loss'],
            ['Largest win', $money($s['largest_win']), $tone($s['largest_win']), ''],
            ['Largest loss', $money($s['largest_loss']), $tone($s['largest_loss']), ''],
            ['Streaks', $s['best_streak'].'W / '.$s['worst_streak'].'L', '', 'longest winning / losing run'],
            ['Plan followed', $s['plan_followed_rate'] !== null ? $s['plan_followed_rate'].'%' : '—', '', 'of trades where you recorded it'],
            ['Avg holding', $hold($s['avg_hold_minutes']), '', ''],
        ] as [$label, $value, $cls, $sub])
            <div class="card p-4">
                <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">{{ $label }}</p>
                <p class="num mt-1 {{ mb_strlen($value) > 14 ? 'text-base' : 'text-xl' }} font-bold {{ $cls }}">{{ $value }}</p>
                @if ($sub)<p class="mt-0.5 text-[11px] t-muted">{{ $sub }}</p>@endif
            </div>
        @endforeach
    </section>

    {{-- Equity curve + daily P&L --}}
    <section class="grid gap-6 xl:grid-cols-5">
        <div class="card xl:col-span-3">
            <div class="card-h"><h2 class="card-t">Equity curve</h2><span class="text-[11px] t-muted">cumulative net P&amp;L, trade by trade</span></div>
            <div class="relative">
                <div x-ref="equity" id="eq" class="h-72 w-full"></div>
                <div x-show="tip.show && tip.el === 'eq'" x-cloak class="pointer-events-none absolute z-10 w-44 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs shadow-lg dark:border-white/10 dark:bg-ink-700" :style="`left:${tip.x}px;top:${tip.y}px`" x-html="tip.html"></div>
            </div>
        </div>
        <div class="card xl:col-span-2">
            <div class="card-h"><h2 class="card-t">Daily P&amp;L</h2></div>
            <div class="relative">
                <div x-ref="daily" id="dl" class="h-72 w-full"></div>
                <div x-show="tip.show && tip.el === 'dl'" x-cloak class="pointer-events-none absolute z-10 w-44 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs shadow-lg dark:border-white/10 dark:bg-ink-700" :style="`left:${tip.x}px;top:${tip.y}px`" x-html="tip.html"></div>
            </div>
        </div>
    </section>

    {{-- Calendar heat map --}}
    @php
        $daily = collect($s['daily'])->keyBy('date');
        $calEnd = $to->copy()->startOfDay();
        $calStart = ($from && $from->gt($calEnd->copy()->subWeeks(25)) ? $from->copy() : $calEnd->copy()->subWeeks(25))->startOfWeek();
        $maxAbs = max(1, $daily->max(fn ($d) => abs($d['pnl'])));
        $weeks = [];
        for ($d = $calStart->copy(); $d->lte($calEnd); $d->addDay()) { $weeks[$d->copy()->startOfWeek()->format('Y-m-d')][] = $d->copy(); }
    @endphp
    <section class="card">
        <div class="card-h"><h2 class="card-t">Trading calendar</h2>
            <div class="flex items-center gap-2 text-[11px] t-muted">Loss <span class="h-3 w-3 rounded-sm bg-red-600"></span><span class="h-3 w-3 rounded-sm bg-red-600/40"></span><span class="h-3 w-3 rounded-sm bg-slate-200 dark:bg-white/10"></span><span class="h-3 w-3 rounded-sm bg-blue-600/40"></span><span class="h-3 w-3 rounded-sm bg-blue-600"></span> Profit</div></div>
        <div class="card-b overflow-x-auto scroll-thin">
            <div class="flex gap-1">
                <div class="mr-1 grid grid-rows-7 gap-1 text-[10px] t-muted">@foreach (['M','T','W','T','F','S','S'] as $wd)<span class="flex h-4 items-center">{{ $wd }}</span>@endforeach</div>
                @foreach ($weeks as $wk => $days)
                    <div class="grid grid-rows-7 gap-1">
                        @foreach ($days as $day)
                            @php $e = $daily[$day->format('Y-m-d')] ?? null; $a = $e ? max(0.25, abs($e['pnl']) / $maxAbs) : 0; @endphp
                            @if ($e)
                                <span class="h-4 w-4 rounded-sm" style="background: {{ $e['pnl'] >= 0 ? 'rgba(37,99,235,'.round($a, 2).')' : 'rgba(220,38,38,'.round($a, 2).')' }}"
                                      title="{{ $day->format('D d M Y') }}: {{ $e['pnl'] >= 0 ? '+' : '−' }}₹{{ number_format(abs($e['pnl']), 0) }} ({{ $e['trades'] }} trades)"></span>
                            @else
                                <span class="h-4 w-4 rounded-sm bg-slate-100 dark:bg-white/5" title="{{ $day->format('D d M Y') }}: no closed trades"></span>
                            @endif
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- AI coach --}}
    <section class="card" x-data="aiPeriod('{{ route('journal.ai.period', request()->query()) }}')">
        <div class="card-h"><h2 class="card-t flex items-center gap-2"><x-icon name="sparkles" class="h-4 w-4 text-brand-600"/> AI performance coach</h2>
            @if ($aiConfigured)
                <button @click="run()" :disabled="busy" class="btn-primary btn-sm" x-text="busy ? 'Analysing your trades…' : (text ? 'Analyse again' : 'Analyse this period')"></button>
            @endif
        </div>
        <div class="card-b text-sm">
            @if (! $aiConfigured)
                <p class="t-muted">The AI coach becomes available once the admin adds an AI provider key.</p>
            @else
                <p x-show="!text && !error && !busy" class="t-muted">Finds the patterns that cost you money (times, strategies, emotions, mistakes) and gives you a concrete action plan.</p>
                <p x-show="error" class="text-red-600" x-text="error"></p>
                <div x-show="text" class="prose-chat leading-relaxed" x-html="text ? md(text) : ''"></div>
            @endif
        </div>
    </section>

    {{-- Breakdowns --}}
    <section class="grid gap-6 xl:grid-cols-2">
        @include('journal._breakdown', ['title' => 'By strategy', 'col' => 'Strategy', 'rows' => $s['by_strategy']])
        @include('journal._breakdown', ['title' => 'By instrument', 'col' => 'Underlying', 'rows' => $s['by_underlying'], 'hint' => 'top 12'])
        @include('journal._breakdown', ['title' => 'By entry hour', 'col' => 'Hour (IST)', 'rows' => $s['by_hour']])
        @include('journal._breakdown', ['title' => 'By weekday', 'col' => 'Day', 'rows' => $s['by_weekday']])
        @include('journal._breakdown', ['title' => 'By segment', 'col' => 'Segment', 'rows' => $s['by_segment']])
        @include('journal._breakdown', ['title' => 'Long vs short', 'col' => 'Side', 'rows' => $s['by_direction']])
        @include('journal._breakdown', ['title' => 'By emotion', 'col' => 'Emotion', 'rows' => $s['by_emotion']])
        @include('journal._breakdown', ['title' => 'Plan discipline', 'col' => 'Plan', 'rows' => $s['by_plan']])
        @include('journal._breakdown', ['title' => 'Cost of mistakes', 'col' => 'Mistake', 'rows' => $s['mistakes'], 'hint' => 'P&L of trades tagged with each mistake'])
    </section>
    @endif
</div>
@endsection
