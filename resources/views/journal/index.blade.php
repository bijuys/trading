@extends('layouts.app')
@section('title', 'Trade journal')
@section('content')
@php
    $money = fn ($v) => ($v > 0 ? '+' : ($v < 0 ? '−' : '')).'₹'.number_format(abs((float) $v), 0);
    $tone = fn ($v) => $v > 0 ? 't-up' : ($v < 0 ? 't-down' : 't-muted');
    $cfg = [
        'strategies' => $strategies->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'mine' => $s->user_id !== null])->values(),
        'maxShots' => $options['maxShots'],
        'maxKb' => $options['maxKb'],
        'urls' => [
            'store' => route('journal.store'),
            'show' => route('journal.show', '__ID__'),
            'update' => route('journal.update', '__ID__'),
            'duplicate' => route('journal.duplicate', '__ID__'),
            'instruments' => route('journal.instruments'),
            'strategies' => route('journal.strategies.store'),
            'shotDelete' => route('journal.screenshot.destroy', ['__ID__', 999999]),
            'aiTrade' => route('journal.ai.trade', '__ID__'),
        ],
    ];
    $cfg['urls']['shotDelete'] = str_replace('999999', '__I__', $cfg['urls']['shotDelete']);
@endphp
<div x-data="journalForm(@js($cfg))" class="space-y-5">

    {{-- KPI strip + primary action --}}
    <div class="flex flex-wrap items-stretch gap-3">
        @foreach ([['Today', $kpi['today']], ['This week', $kpi['week']], ['This month', $kpi['month']]] as [$label, $v])
            <div class="card min-w-[130px] flex-1 px-4 py-3">
                <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">{{ $label }}</p>
                <p class="num mt-1 text-xl font-bold {{ $tone($v) }}">{{ $money($v) }}</p>
            </div>
        @endforeach
        <div class="card min-w-[130px] flex-1 px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Win rate · 30d</p>
            <p class="num mt-1 text-xl font-bold">{{ $kpi['win30'] !== null ? $kpi['win30'].'%' : '—' }}</p>
            <p class="text-[11px] t-muted">{{ $kpi['n30'] }} closed trades</p>
        </div>
        <div class="card min-w-[130px] flex-1 px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Open positions</p>
            <p class="num mt-1 text-xl font-bold">{{ $kpi['open'] }}</p>
        </div>
        <button @click="openNew()" class="btn-primary min-w-[170px] flex-col gap-0 rounded-2xl px-6 py-3 text-base">
            <span class="flex items-center gap-2"><x-icon name="plus" class="h-5 w-5"/> Log a trade</span>
            <span class="text-[11px] font-normal text-brand-100">press <kbd class="rounded bg-white/20 px-1">N</kbd></span>
        </button>
    </div>

    @if ($storage['problems'])
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-xs text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
            Screenshots are being kept on this server for now (Amazon S3 not configured{{ auth()->user()->is_admin ? ': '.implode('; ', $storage['problems']) : '' }}).
        </div>
    @endif

    @if ($f['closed_on'])
        <div class="flex flex-wrap items-center gap-2 rounded-xl border border-brand-200 bg-brand-50 px-4 py-2 text-sm text-brand-800 dark:border-brand-500/30 dark:bg-brand-500/10 dark:text-brand-200">
            <x-icon name="calendar" class="h-4 w-4"/> Trades closed on <b>{{ \Carbon\Carbon::parse($f['closed_on'])->format('D, d M Y') }}</b>
            <a href="{{ route('journal.calendar', ['month' => substr($f['closed_on'], 0, 7)]) }}" class="ml-auto font-semibold hover:underline">Back to calendar</a>
            <a href="{{ route('journal.index') }}" class="font-semibold hover:underline">Show all</a>
        </div>
    @endif

    <div class="flex flex-wrap items-center gap-2 text-xs">
        @if ($brokers->isEmpty())
            <a href="{{ route('journal.brokers') }}" class="inline-flex items-center gap-1.5 rounded-full border border-dashed border-brand-300 px-3 py-1 font-semibold text-brand-700 hover:bg-brand-50 dark:border-brand-500/40 dark:text-brand-300 dark:hover:bg-brand-500/10"><x-icon name="link" class="h-3.5 w-3.5"/> Import trades automatically from Fyers, Dhan or Sahi</a>
        @else
            @foreach ($brokers as $bc)
                @php $chipCls = 'inline-flex items-center gap-1.5 rounded-full border px-3 py-1 font-semibold '.($bc->status === 'connected' ? 'border-slate-200 hover:bg-slate-50 dark:border-white/10 dark:hover:bg-white/5' : 'border-red-200 text-red-700 dark:border-red-500/30 dark:text-red-300'); @endphp
                @if ($bc->broker === 'fyers' && ! $bc->hasValidToken())
                    <a href="{{ route('journal.brokers.fyers.login') }}" class="{{ $chipCls }}" title="Fyers logins expire daily"><x-icon name="refresh" class="h-3.5 w-3.5"/> Fyers <span class="font-normal">log in</span></a>
                @else
                    <form method="POST" action="{{ route('journal.brokers.sync', $bc->broker) }}" class="inline">@csrf
                        <button class="{{ $chipCls }}" title="{{ $bc->last_error ?: 'Sync now · last sync '.($bc->last_synced_at?->diffForHumans() ?? 'never') }}">
                            <x-icon name="refresh" class="h-3.5 w-3.5"/> {{ $bc->label() }}
                            <span class="font-normal t-muted">{{ $bc->status === 'connected' ? ($bc->last_synced_at ? $bc->last_synced_at->diffForHumans(short: true) : 'sync') : 'check' }}</span>
                        </button>
                    </form>
                @endif
            @endforeach
            <a href="{{ route('journal.brokers') }}" class="t-muted hover:underline">Manage brokers</a>
        @endif
        <a href="{{ route('journal.calendar') }}" class="ml-auto inline-flex items-center gap-1 font-semibold text-brand-700 hover:underline dark:text-brand-300"><x-icon name="calendar" class="h-3.5 w-3.5"/> P&amp;L calendar</a>
    </div>

    {{-- Filters --}}
    <form method="GET" class="card flex flex-wrap items-end gap-3 p-3">
        <div class="min-w-[180px] flex-1"><label class="label">Search</label><input name="q" value="{{ $f['q'] }}" placeholder="Symbol or note" class="input"></div>
        <div><label class="label">Segment</label>
            <select name="segment" class="input"><option value="">All</option>@foreach ($options['segments'] as $k => $l)<option value="{{ $k }}" @selected($f['segment'] === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="label">Result</label>
            <select name="status" class="input">@foreach (['' => 'All', 'open' => 'Open', 'closed' => 'Closed', 'win' => 'Winners', 'loss' => 'Losers'] as $k => $l)<option value="{{ $k }}" @selected($f['status'] === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="label">Strategy</label>
            <select name="strategy" class="input max-w-[200px]"><option value="">All</option>@foreach ($strategies as $s)<option value="{{ $s->id }}" @selected($f['strategy'] == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        <div><label class="label">From</label><input type="date" name="from" value="{{ $f['from'] }}" class="input"></div>
        <div><label class="label">To</label><input type="date" name="to" value="{{ $f['to'] }}" class="input"></div>
        <button class="btn-ghost">Filter</button>
        @if (array_filter($f))<a href="{{ route('journal.index') }}" class="btn-ghost text-slate-500">Clear</a>@endif
        <a href="{{ route('journal.export', request()->query()) }}" class="btn-ghost ml-auto"><x-icon name="download" class="h-4 w-4"/> CSV</a>
    </form>

    {{-- Trade list --}}
    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="tbl">
                <thead><tr>
                    <th>Date</th><th>Instrument</th><th>Side</th><th class="text-right">Qty</th><th class="text-right">Entry → Exit</th>
                    <th class="text-right">Net P&amp;L</th><th class="text-right">R</th><th>Strategy</th><th></th><th class="text-right">Actions</th>
                </tr></thead>
                <tbody>
                @forelse ($trades as $t)
                    <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-white/5" @click="$dispatch('journal-edit', {{ $t->id }})">
                        <td class="whitespace-nowrap text-xs"><p class="font-semibold">{{ $t->entry_at->format('d M') }}</p><p class="t-muted">{{ $t->entry_at->format('H:i') }}{{ $t->exit_at ? '–'.$t->exit_at->format($t->exit_at->isSameDay($t->entry_at) ? 'H:i' : 'd M') : '' }}</p></td>
                        <td>
                            <p class="font-semibold">{{ $t->instrument_name ?: $t->symbol }}</p>
                            <p class="text-[11px] t-muted"><span class="chip-flat">{{ $options['segments'][$t->segment] ?? $t->segment }}</span>@if ($t->isImported()) <span class="chip-blue" title="Imported from {{ ucfirst($t->source) }}">{{ ucfirst($t->source) }}</span>@endif {{ $t->symbol }}</p>
                        </td>
                        <td><span class="{{ $t->direction === 'buy' ? 'chip-blue' : 'chip-down' }} uppercase">{{ $t->direction }}</span></td>
                        <td class="num text-right text-xs">{{ rtrim(rtrim(number_format($t->quantity, 2), '0'), '.') }}@if ($t->lots())<br><span class="t-muted">{{ $t->lots() }} lot{{ $t->lots() == 1 ? '' : 's' }}</span>@endif</td>
                        <td class="num whitespace-nowrap text-right text-xs">{{ number_format($t->entry_price, 2) }} → {{ $t->exit_price !== null ? number_format($t->exit_price, 2) : '…' }}</td>
                        <td class="num whitespace-nowrap text-right font-semibold {{ $t->status === 'closed' ? $tone($t->net_pnl) : '' }}">
                            @if ($t->status === 'closed') {{ $money($t->net_pnl) }} @else <span class="chip bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300">OPEN</span> @endif
                        </td>
                        <td class="num text-right text-xs {{ $tone($t->r_multiple) }}">{{ $t->r_multiple !== null ? ($t->r_multiple > 0 ? '+' : '').$t->r_multiple.'R' : '—' }}</td>
                        <td class="max-w-[160px] truncate text-xs">{{ $t->strategy?->name ?? '—' }}</td>
                        <td class="text-slate-400">@if ($t->screenshots)<span title="{{ count($t->screenshots) }} screenshot(s)"><x-icon name="image" class="h-4 w-4"/></span>@endif</td>
                        <td class="text-right" @click.stop>
                            <div class="flex justify-end gap-1">
                                @if ($t->status === 'open')
                                    <div x-data="quickClose('{{ route('journal.close', $t) }}')" class="relative">
                                        <button @click="open = !open; $nextTick(() => $refs.p?.focus())" class="btn-primary btn-sm">Close</button>
                                        <div x-show="open" x-cloak @click.outside="open = false" class="absolute right-0 z-20 mt-1 w-56 rounded-xl border border-slate-200 bg-white p-3 text-left shadow-lg dark:border-white/10 dark:bg-ink-700">
                                            <label class="label">Exit price (now)</label>
                                            <input x-ref="p" type="number" step="0.05" x-model="price" @keydown.enter.prevent="submit" class="input">
                                            <p x-show="error" class="field-error" x-text="error"></p>
                                            <button @click="submit" :disabled="busy" class="btn-primary btn-sm mt-2 w-full">Close position</button>
                                        </div>
                                    </div>
                                @endif
                                <button @click="$dispatch('journal-duplicate', {{ $t->id }})" class="btn-ghost btn-sm" title="Duplicate as a new trade"><x-icon name="copy" class="h-4 w-4"/></button>
                                <form method="POST" action="{{ route('journal.destroy', $t) }}" onsubmit="return confirm('Delete this trade and its screenshots?')">@csrf @method('DELETE')
                                    <button class="btn-ghost btn-sm text-red-600" title="Delete"><x-icon name="trash" class="h-4 w-4"/></button></form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="py-16 text-center">
                        <p class="text-lg font-semibold">No trades yet</p>
                        <p class="mt-1 text-sm t-muted">Log your first trade in under 20 seconds — it's the fastest way to find your edge.</p>
                        <button @click.stop="openNew()" class="btn-primary mt-4"><x-icon name="plus" class="h-4 w-4"/> Log a trade</button>
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{ $trades->links() }}

    @include('journal.drawer')
</div>
@endsection
