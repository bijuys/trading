@extends('layouts.app')
@section('title', 'P&L calendar')
@section('content')
@php
    $money = fn ($v) => ($v > 0 ? '+' : ($v < 0 ? '−' : '')).'₹'.number_format(abs((float) $v), 0);
    // Compact for small boxes: +₹12.4k, −₹1.2L
    $short = function ($v) {
        $a = abs((float) $v); $sign = $v > 0 ? '+' : ($v < 0 ? '−' : '');
        $txt = $a >= 1e7 ? round($a / 1e7, 2).'Cr' : ($a >= 1e5 ? round($a / 1e5, 2).'L' : ($a >= 1e3 ? round($a / 1e3, 1).'k' : number_format($a, 0)));
        return $sign.'₹'.$txt;
    };
    $tone = fn ($v) => $v > 0 ? 't-up' : ($v < 0 ? 't-down' : 't-muted');
    // Three intensity steps per side, scaled to this month's largest day
    $box = function ($net) use ($maxAbs) {
        if ($net == 0) return 'border-slate-200 bg-slate-50 dark:border-white/10 dark:bg-white/5';
        $step = abs($net) / $maxAbs;
        if ($net > 0) {
            return $step > 0.66 ? 'border-emerald-500 bg-emerald-200 dark:border-emerald-400/60 dark:bg-emerald-500/40'
                : ($step > 0.33 ? 'border-emerald-400 bg-emerald-100 dark:border-emerald-400/40 dark:bg-emerald-500/25'
                : 'border-emerald-300 bg-emerald-50 dark:border-emerald-400/30 dark:bg-emerald-500/10');
        }
        return $step > 0.66 ? 'border-red-500 bg-red-200 dark:border-red-400/60 dark:bg-red-500/40'
            : ($step > 0.33 ? 'border-red-400 bg-red-100 dark:border-red-400/40 dark:bg-red-500/25'
            : 'border-red-300 bg-red-50 dark:border-red-400/30 dark:bg-red-500/10');
    };
    $ink = fn ($v) => $v > 0 ? 'text-emerald-800 dark:text-emerald-200' : ($v < 0 ? 'text-red-800 dark:text-red-200' : 't-muted');

    $gridStart = $month->copy()->startOfMonth()->startOfWeek(\Carbon\Carbon::MONDAY);
    $gridEnd = $month->copy()->endOfMonth()->endOfWeek(\Carbon\Carbon::SUNDAY);
    $weeks = [];
    for ($d = $gridStart->copy(); $d <= $gridEnd; $d->addDay()) { $weeks[intdiv((int) round($gridStart->diffInDays($d)), 7)][] = $d->copy(); }
    $prev = $month->copy()->subMonth()->format('Y-m');
    $next = $month->copy()->addMonth()->format('Y-m');
    $isFutureNext = $month->copy()->addMonth()->startOfMonth()->isFuture();
    $winDays = $summary['green'] + $summary['red'] ? round($summary['green'] / ($summary['green'] + $summary['red']) * 100) : null;
@endphp
<div class="space-y-5">

    {{-- Month navigation: one row, above everything --}}
    <div class="flex flex-wrap items-center gap-2">
        <div class="inline-flex items-center rounded-xl bg-white p-1 shadow-card dark:bg-ink-800">
            <a href="{{ route('journal.calendar', ['month' => $prev]) }}" class="rounded-lg px-3 py-1.5 text-sm font-semibold t-muted hover:bg-slate-100 dark:hover:bg-white/5" aria-label="Previous month">‹</a>
            <h1 class="min-w-[150px] px-2 text-center text-base font-bold">{{ $month->format('F Y') }}</h1>
            @if ($isFutureNext)
                <span class="px-3 py-1.5 text-sm text-slate-300 dark:text-slate-600">›</span>
            @else
                <a href="{{ route('journal.calendar', ['month' => $next]) }}" class="rounded-lg px-3 py-1.5 text-sm font-semibold t-muted hover:bg-slate-100 dark:hover:bg-white/5" aria-label="Next month">›</a>
            @endif
        </div>
        <form method="GET" class="flex items-center gap-1">
            <input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ now()->format('Y-m') }}" class="input w-auto py-1.5 text-xs" aria-label="Pick a month" onchange="this.form.submit()">
        </form>
        @unless ($month->isSameMonth(now()))
            <a href="{{ route('journal.calendar') }}" class="btn-ghost btn-sm">This month</a>
        @endunless
        <x-help title="P&L calendar" align="left">
            Each box is one day's realised <b>net</b> P&amp;L (after charges) from trades closed that day. Green = profit, red = loss; the deeper the colour, the bigger the day compared with this month's largest. Grey = trades that netted to zero. Click a day to see its trades. Open positions aren't counted until they're closed.
        </x-help>
        <div class="ml-auto flex gap-2">
            <a href="{{ route('journal.brokers') }}" class="btn-ghost btn-sm"><x-icon name="link" class="h-4 w-4"/> {{ $hasBroker ? 'Sync broker' : 'Connect broker' }}</a>
            <a href="{{ route('journal.index') }}" class="btn-ghost btn-sm"><x-icon name="book" class="h-4 w-4"/> Journal</a>
        </div>
    </div>

    {{-- Month summary --}}
    <section class="grid grid-cols-2 gap-3 md:grid-cols-5">
        <div class="card px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Net P&amp;L · {{ $month->format('M') }}</p>
            <p class="num mt-1 text-xl font-bold {{ $tone($summary['net']) }}">{{ $money($summary['net']) }}</p>
        </div>
        <div class="card px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Green / red days</p>
            <p class="num mt-1 text-xl font-bold"><span class="t-up">{{ $summary['green'] }}</span> <span class="t-muted">/</span> <span class="t-down">{{ $summary['red'] }}</span></p>
            <p class="text-[11px] t-muted">{{ $winDays !== null ? $winDays.'% green days' : 'no trading days' }}</p>
        </div>
        <div class="card px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Best day</p>
            <p class="num mt-1 text-xl font-bold {{ $summary['best'] ? $tone($days[$summary['best']]['net']) : 't-muted' }}">{{ $summary['best'] ? $money($days[$summary['best']]['net']) : '—' }}</p>
            <p class="text-[11px] t-muted">{{ $summary['best'] ? \Carbon\Carbon::parse($summary['best'])->format('D, d M') : '' }}</p>
        </div>
        <div class="card px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Worst day</p>
            <p class="num mt-1 text-xl font-bold {{ $summary['worst'] ? $tone($days[$summary['worst']]['net']) : 't-muted' }}">{{ $summary['worst'] ? $money($days[$summary['worst']]['net']) : '—' }}</p>
            <p class="text-[11px] t-muted">{{ $summary['worst'] ? \Carbon\Carbon::parse($summary['worst'])->format('D, d M') : '' }}</p>
        </div>
        <div class="card col-span-2 px-4 py-3 md:col-span-1">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Trades · charges</p>
            <p class="num mt-1 text-xl font-bold">{{ $summary['trades'] }}</p>
            <p class="text-[11px] t-muted">₹{{ number_format($summary['charges'], 0) }} in charges</p>
        </div>
    </section>

    {{-- Calendar grid --}}
    <section class="card overflow-hidden">
        <div class="overflow-x-auto">
            <div class="sm:min-w-[640px]">
                <div class="grid grid-cols-7 gap-1 border-b sm:grid-cols-[repeat(7,minmax(0,1fr))_minmax(84px,0.9fr)] sm:gap-1.5 border-slate-100 px-3 py-2 text-[11px] font-semibold uppercase tracking-wider t-muted dark:border-white/5">
                    @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dn)<div class="px-0.5 sm:px-1"><span class="sm:hidden">{{ substr($dn, 0, 1) }}</span><span class="hidden sm:inline">{{ $dn }}</span></div>@endforeach
                    <div class="hidden px-1 text-right sm:block">Week</div>
                </div>
                <div class="space-y-1 p-2 sm:space-y-1.5 sm:p-3">
                @foreach ($weeks as $week)
                    @php
                        $wk = collect($week)->filter(fn ($d) => $d->isSameMonth($month))->map(fn ($d) => $days[$d->toDateString()] ?? null)->filter();
                        $wkNet = $wk->sum('net');
                    @endphp
                    <div class="grid grid-cols-7 gap-1 sm:grid-cols-[repeat(7,minmax(0,1fr))_minmax(84px,0.9fr)] sm:gap-1.5">
                        @foreach ($week as $d)
                            @php $k = $d->toDateString(); $day = $d->isSameMonth($month) ? ($days[$k] ?? null) : null; $weekend = $d->isWeekend(); @endphp
                            @if (! $d->isSameMonth($month))
                                <div class="h-16 sm:h-20 lg:h-24 rounded-lg"></div>
                            @elseif ($day)
                                <a href="{{ route('journal.index', ['closed_on' => $k]) }}"
                                   class="group flex h-16 sm:h-20 lg:h-24 flex-col rounded-lg border p-1 transition hover:-translate-y-0.5 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 sm:p-2 {{ $box($day['net']) }} {{ $d->isToday() ? 'ring-2 ring-brand-500 ring-offset-1 dark:ring-offset-ink-800' : '' }}"
                                   title="{{ $d->format('D d M') }}: {{ $money($day['net']) }} net · {{ $day['trades'] }} trade{{ $day['trades'] === 1 ? '' : 's' }} ({{ $day['wins'] }} winning) · ₹{{ number_format($day['charges'], 0) }} charges">
                                    <span class="text-[11px] font-semibold {{ $ink($day['net']) }} opacity-80">{{ $d->day }}</span>
                                    <span class="num mt-auto truncate text-[10px] font-bold tracking-tight sm:hidden {{ $ink($day['net']) }}">{{ str_replace('₹', '', $short($day['net'])) }}</span>
                                    <span class="num mt-auto hidden truncate font-bold sm:block sm:text-sm lg:text-base {{ $ink($day['net']) }}">{{ $short($day['net']) }}</span>
                                    <span class="hidden truncate text-[10px] sm:block {{ $ink($day['net']) }} opacity-75">{{ $day['trades'] }} trade{{ $day['trades'] === 1 ? '' : 's' }}</span>
                                </a>
                            @else
                                <div class="flex h-16 sm:h-20 lg:h-24 flex-col rounded-lg border border-dashed p-1.5 sm:p-2 {{ $weekend ? 'border-transparent bg-slate-50/60 dark:bg-white/[0.02]' : 'border-slate-200 dark:border-white/10' }} {{ $d->isToday() ? 'ring-2 ring-brand-500' : '' }} {{ $d->isFuture() ? 'opacity-50' : '' }}">
                                    <span class="text-[11px] font-semibold t-muted">{{ $d->day }}</span>
                                </div>
                            @endif
                        @endforeach
                        <div class="hidden h-16 flex-col items-end justify-center rounded-lg bg-slate-50 px-2 sm:flex sm:h-20 lg:h-24 dark:bg-white/5">
                            @if ($wk->isNotEmpty())
                                <span class="num text-sm font-bold {{ $tone($wkNet) }}">{{ $short($wkNet) }}</span>
                                <span class="text-[10px] t-muted">{{ $wk->count() }} day{{ $wk->count() === 1 ? '' : 's' }}</span>
                            @else
                                <span class="text-xs t-muted">—</span>
                            @endif
                        </div>
                    </div>
                @endforeach
                </div>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-3 border-t border-slate-100 px-4 py-2 text-[11px] t-muted dark:border-white/5">
            <span class="flex items-center gap-1"><span class="h-3 w-3 rounded border border-emerald-500 bg-emerald-200 dark:bg-emerald-500/40"></span> Profit</span>
            <span class="flex items-center gap-1"><span class="h-3 w-3 rounded border border-red-500 bg-red-200 dark:bg-red-500/40"></span> Loss</span>
            <span class="flex items-center gap-1"><span class="h-3 w-3 rounded border border-slate-300 bg-slate-50 dark:bg-white/5"></span> Flat</span>
            <span>Deeper colour = bigger day (relative to {{ $money($maxAbs) }})</span>
        </div>
    </section>

    {{-- Year strip --}}
    <section class="card">
        <div class="card-h">
            <h2 class="card-t flex items-center gap-2">{{ $month->year }} by month
                <x-help title="Year at a glance" align="left">Net realised P&amp;L for each month of {{ $month->year }}, with the number of green and red days. Click a month to open it.</x-help>
            </h2>
            <span class="num text-sm font-bold {{ $tone($yearNet) }}">{{ $money($yearNet) }} <span class="text-xs font-normal t-muted">year to date</span></span>
        </div>
        <div class="grid grid-cols-3 gap-2 p-3 sm:grid-cols-4 lg:grid-cols-6 xl:grid-cols-12">
            @foreach ($months as $m => $info)
                @php $future = $month->copy()->month($m)->startOfMonth()->isFuture(); $cur = $m === $month->month; @endphp
                @if ($future)
                    <div class="rounded-lg border border-dashed border-slate-200 px-2 py-2 opacity-50 dark:border-white/10">
                        <p class="text-[11px] font-semibold t-muted">{{ \Carbon\Carbon::create(null, $m, 1)->format('M') }}</p>
                        <p class="text-xs t-muted">—</p>
                    </div>
                @else
                    <a href="{{ route('journal.calendar', ['month' => $info['key']]) }}"
                       class="rounded-lg border px-2 py-2 transition hover:shadow-md {{ $info['trades'] ? ($info['net'] > 0 ? 'border-emerald-300 bg-emerald-50 dark:border-emerald-400/30 dark:bg-emerald-500/10' : ($info['net'] < 0 ? 'border-red-300 bg-red-50 dark:border-red-400/30 dark:bg-red-500/10' : 'border-slate-200 dark:border-white/10')) : 'border-slate-200 dark:border-white/10' }} {{ $cur ? 'ring-2 ring-brand-500' : '' }}">
                        <p class="text-[11px] font-semibold t-muted">{{ \Carbon\Carbon::create(null, $m, 1)->format('M') }}</p>
                        <p class="num text-sm font-bold {{ $info['trades'] ? $ink($info['net']) : 't-muted' }}">{{ $info['trades'] ? $short($info['net']) : '—' }}</p>
                        @if ($info['trades'])<p class="text-[10px] t-muted"><span class="t-up">{{ $info['green'] }}</span>/<span class="t-down">{{ $info['red'] }}</span> days</p>@endif
                    </a>
                @endif
            @endforeach
        </div>
    </section>

    @if (! $summary['trades'])
        <div class="card p-8 text-center">
            <p class="font-semibold">No closed trades in {{ $month->format('F Y') }}</p>
            <p class="mt-1 text-sm t-muted">{{ $hasBroker ? 'Sync your broker or log trades in the journal to fill the calendar.' : 'Connect Fyers, Dhan or Sahi and your trades fill this calendar automatically.' }}</p>
            <a href="{{ route($hasBroker ? 'journal.index' : 'journal.brokers') }}" class="btn-primary mt-4">{{ $hasBroker ? 'Open journal' : 'Connect a broker' }}</a>
        </div>
    @endif
</div>
@endsection
