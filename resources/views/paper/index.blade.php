@extends('layouts.app')
@section('title', 'Paper trading')

@section('header_extra')
    <span class="hidden items-center gap-1.5 rounded-full border border-brand-200 bg-brand-50 px-2.5 py-0.5 text-[11px] font-semibold text-brand-700 dark:border-brand-500/30 dark:bg-brand-500/10 dark:text-brand-300 md:inline-flex">
        SIMULATION · NO REAL MONEY
    </span>
@endsection

@section('content')
@php
    $cfg = [
        'refresh' => $refresh,
        'lotSize' => $lotSize,
        'urls' => [
            'state' => route('paper.state'),
            'tick' => route('paper.tick'),
            'order' => route('paper.orders.store'),
            'update' => route('paper.trades.update', '__ID__'),
            'close' => route('paper.trades.close', '__ID__'),
            'journal' => route('paper.trades.journal', '__ID__'),
            'reset' => route('paper.reset'),
            'journalIndex' => route('journal.index'),
        ],
    ];
    $chartCfg = [
        'url' => route('api.market.technicals'),
        'refresh' => $refresh,
        'isPrimary' => true,
        'symbol' => 'nifty',
        'label' => 'Nifty 50',
        'storageKey' => 'tw-chart-nifty',
    ];
    $secondaryChartCfg = [
        'url' => route('api.market.technicals'),
        'refresh' => $refresh,
        'isPrimary' => false,
        'symbol' => 'nifty_fut',
        'fallbackSymbol' => 'nifty_fut',
        'label' => 'Nifty Futures',
        'storageKey' => 'tw-chart-secondary',
        'listenOptionSelect' => true,
    ];
@endphp

<div x-data="paperTrading(@js($cfg))" class="space-y-5">

    {{-- Toast notifications --}}
    <div class="fixed bottom-5 right-5 z-50 flex flex-col gap-2" aria-live="polite">
        <template x-for="t in toasts" :key="t.id">
            <div class="flex max-w-sm items-center gap-2.5 rounded-xl border px-4 py-2.5 text-sm font-medium shadow-lg"
                 :class="t.type === 'error'
                    ? 'border-red-200 bg-red-50 text-red-800 dark:border-red-500/30 dark:bg-red-950 dark:text-red-200'
                    : t.type === 'warn'
                    ? 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-500/30 dark:bg-amber-950 dark:text-amber-200'
                    : 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-950 dark:text-emerald-200'">
                <span x-text="t.msg"></span>
                <button @click="toasts = toasts.filter(x => x.id !== t.id)" class="ml-auto opacity-60 hover:opacity-100">
                    <x-icon name="close" class="h-3.5 w-3.5"/>
                </button>
            </div>
        </template>
    </div>

    {{-- Account summary strip --}}
    <div class="flex flex-wrap items-stretch gap-3">
        <div class="card min-w-[140px] flex-1 px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Paper equity</p>
            <p class="num mt-1 text-lg font-bold" x-text="inr(account.equity)"></p>
            <p class="num text-[11px]" :class="tone(account.return_pct)" x-text="(account.return_pct >= 0 ? '+' : '') + fmt(account.return_pct ?? 0, 2) + '% overall'"></p>
        </div>
        <div class="card min-w-[140px] flex-1 px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Available margin</p>
            <p class="num mt-1 text-lg font-bold" x-text="inr(account.cash_balance)"></p>
            <p class="num text-[11px] t-muted" x-text="'Used: ' + inr(account.used_margin)"></p>
        </div>
        <div class="card min-w-[140px] flex-1 px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Unrealized P&amp;L</p>
            <p class="num mt-1 text-lg font-bold" :class="tone(account.unrealized_pnl)" x-text="inrSigned(account.unrealized_pnl)"></p>
            <p class="text-[11px] t-muted" x-text="(account.open_count ?? 0) + ' open position' + ((account.open_count ?? 0) === 1 ? '' : 's')"></p>
        </div>
        <div class="card min-w-[140px] flex-1 px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Realized P&amp;L</p>
            <p class="num mt-1 text-lg font-bold" :class="tone(account.realized_pnl)" x-text="inrSigned(account.realized_pnl)"></p>
            <p class="num text-[11px] t-muted" x-text="'Charges: ' + inr(account.total_charges)"></p>
        </div>
        <div class="card min-w-[130px] flex-1 px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Win rate</p>
            <p class="num mt-1 text-lg font-bold" x-text="account.win_rate !== null && account.win_rate !== undefined ? account.win_rate + '%' : '—'"></p>
            <p class="text-[11px] t-muted" x-text="(account.closed_count ?? 0) + ' closed trades'"></p>
        </div>
        <div class="card flex flex-col justify-between gap-2 px-4 py-3 min-w-[155px]">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Live feed</p>
                <p class="mt-0.5 flex items-center gap-1.5 text-xs font-semibold">
                    <span class="h-2 w-2 rounded-full" :class="tickLive ? 'bg-emerald-500 animate-pulse' : (market.source === 'fyers' ? 'bg-emerald-500' : (market.spot > 0 ? 'bg-amber-500' : 'bg-slate-400'))"></span>
                    <span x-text="tickLive ? '1s Live Feed' : (market.source === 'fyers' ? 'Fyers Live' : (market.spot > 0 ? 'Delayed / Free' : 'Offline'))"></span>
                </p>
            </div>
            <div class="flex items-center gap-1.5">
                <button @click="openOrder()" class="btn-primary btn-sm flex-1 whitespace-nowrap">
                    <x-icon name="plus" class="h-3.5 w-3.5"/> New order
                </button>
                <button @click="resetOpen = true" class="btn-ghost btn-sm" title="Reset funds">
                    <x-icon name="refresh" class="h-3.5 w-3.5"/>
                </button>
            </div>
        </div>
    </div>

    {{-- Open Positions (prominently pinned at top so running trades are always visible) --}}
    <div class="card overflow-hidden" :class="openTrades.length > 0 ? 'ring-1 ring-emerald-500/30 dark:ring-emerald-400/25' : ''">
        <div class="card-h">
            <div class="flex items-center gap-2">
                <span x-show="openTrades.length > 0" class="h-2 w-2 rounded-full bg-emerald-500 animate-pulse"></span>
                <span class="card-t">Open positions</span>
                <span class="num" :class="openTrades.length > 0 ? 'chip-up' : 'chip-flat'" x-text="openTrades.length"></span>
                <span x-show="openTrades.length === 0" class="hidden text-xs t-muted sm:inline">· No running trades</span>
            </div>
            <div class="flex items-center gap-2.5">
                <span x-show="openTrades.length > 0" class="num text-xs font-bold" :class="tone(account.unrealized_pnl)" x-text="'M2M: ' + inrSigned(account.unrealized_pnl)"></span>
                <button @click="openOrder('futures')" class="btn-ghost btn-sm py-1 px-2.5 text-[11px]">
                    <x-icon name="plus" class="h-3 w-3"/> Nifty Futures
                </button>
            </div>
        </div>
        <div x-show="openTrades.length > 0" class="overflow-x-auto scroll-thin">
            <table class="tbl text-xs">
                <thead>
                    <tr>
                        <th>Instrument</th>
                        <th>Side</th>
                        <th class="text-right">Qty</th>
                        <th class="text-right">Entry</th>
                        <th class="text-right">LTP</th>
                        <th class="text-right">Stop loss</th>
                        <th class="text-right">Target</th>
                        <th class="text-right">Unrealized P&amp;L</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="tr in openTrades" :key="tr.id">
                        <tr>
                            <td>
                                <p class="font-semibold" x-text="tr.instrument_name"></p>
                                <p class="text-[10px] t-muted" x-text="tr.entry_at"></p>
                            </td>
                            <td>
                                <span :class="tr.direction === 'buy' ? 'chip-up' : 'chip-down'" class="uppercase" x-text="tr.direction"></span>
                            </td>
                            <td class="num text-right" x-text="tr.quantity + ' (' + tr.lots + 'L)'"></td>
                            <td class="num text-right" x-text="'₹' + fmt(tr.entry_price, 2)"></td>
                            <td class="num text-right font-semibold" x-text="'₹' + fmt(tr.ltp, 2)"></td>
                            <td class="num text-right" :class="tr.stop_loss ? 't-down font-medium' : 't-muted'" x-text="tr.stop_loss ? '₹' + fmt(tr.stop_loss, 2) : '—'"></td>
                            <td class="num text-right" :class="tr.target ? 't-up font-medium' : 't-muted'" x-text="tr.target ? '₹' + fmt(tr.target, 2) : '—'"></td>
                            <td class="num text-right font-bold">
                                <span :class="tone(tr.unrealized_pnl)" x-text="inrSigned(tr.unrealized_pnl)"></span>
                                <span class="block text-[10px] font-normal" :class="tone(tr.unrealized_pct)" x-text="tr.unrealized_pct !== null ? ((tr.unrealized_pct >= 0 ? '+' : '') + fmt(tr.unrealized_pct, 2) + '%') : ''"></span>
                            </td>
                            <td class="text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button @click="openEdit(tr)" class="btn-ghost btn-sm py-1 px-2 text-[11px]">SL / TP</button>
                                    <button @click="exitTrade(tr)" class="btn-danger btn-sm py-1 px-2.5 text-[11px]">Exit</button>
                                    <template x-if="!tr.journal_trade_id">
                                        <button @click="addToJournal(tr)" class="btn-primary btn-sm py-1 px-2 text-[11px]" title="Add to Trade Journal">
                                            <x-icon name="book" class="h-3 w-3"/> Journal
                                        </button>
                                    </template>
                                    <template x-if="tr.journal_trade_id">
                                        <a :href="cfg.urls.journalIndex" class="chip-up py-1 px-2 text-[11px]">Journaled ✓</a>
                                    </template>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Full-width Trading Desk: Chart + Option Chain / OI Charts --}}
    <div class="space-y-5">

            {{-- Dual Live Charts (50% / 50%) --}}
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">

                {{-- Chart 1: Nifty 50 --}}
                <div class="card overflow-hidden" x-data="liveChart(@js($chartCfg))">
                    <div class="card-h flex-wrap gap-y-2">
                        <div class="flex items-center gap-2">
                            <span class="card-t">Nifty 50</span>
                            <span class="num text-xs font-semibold t-muted" x-show="meta?.summary?.last" x-text="fmt(meta?.summary?.last)"></span>
                        </div>
                        <div class="flex flex-wrap items-center gap-1">
                            @foreach ([1 => '1m', 3 => '3m', 5 => '5m', 15 => '15m', 60 => '1h'] as $v => $lbl)
                                <button @click="setTf({{ $v }})"
                                        class="rounded-lg px-1.5 py-0.5 text-[11px] font-semibold transition"
                                        :class="tf === {{ $v }} ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'">
                                    {{ $lbl }}
                                </button>
                            @endforeach
                            <span class="mx-0.5 h-3.5 w-px bg-slate-200 dark:bg-white/10"></span>
                            @foreach (['candles' => 'C', 'bars' => 'B', 'line' => 'L', 'area' => 'A'] as $k => $lbl)
                                <button @click="setChartType('{{ $k }}')"
                                        class="rounded-lg px-1.5 py-0.5 text-[11px] font-medium transition"
                                        title="{{ ucfirst($k) }}"
                                        :class="chartType === '{{ $k }}' ? 'bg-slate-800 text-white dark:bg-white dark:text-slate-900' : 'text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-white/5'">
                                    {{ $lbl }}
                                </button>
                            @endforeach
                            <span class="mx-0.5 h-3.5 w-px bg-slate-200 dark:bg-white/10"></span>
                            @foreach (['ema' => 'EMA', 'vwap' => 'VWAP', 'levels' => 'S/R', 'oi' => 'OI'] as $k => $lbl)
                                <button @click="show.{{ $k }} = !show.{{ $k }}"
                                        class="rounded-lg px-1.5 py-0.5 text-[11px] font-medium transition"
                                        :class="show.{{ $k }} ? 'bg-brand-50 text-brand-700 dark:bg-brand-500/15 dark:text-brand-300' : 'text-slate-400 hover:text-slate-600 dark:hover:text-slate-200'">
                                    {{ $lbl }}
                                </button>
                            @endforeach
                            <span class="mx-0.5 h-3.5 w-px bg-slate-200 dark:bg-white/10"></span>
                            <button @click="setDrawTool('ray')"
                                    class="rounded-lg px-1.5 py-0.5 text-[11px] font-medium transition"
                                    :class="drawTool === 'ray' ? 'bg-amber-500 text-white' : 'text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-white/5'"
                                    title="Click 2 points to draw a diagonal ray">
                                ↗ Ray
                            </button>
                            <button @click="setDrawTool('hline')"
                                    class="rounded-lg px-1.5 py-0.5 text-[11px] font-medium transition"
                                    :class="drawTool === 'hline' ? 'bg-amber-500 text-white' : 'text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-white/5'"
                                    title="Click a price level to draw a horizontal line">
                                ― H-Line
                            </button>
                            <button x-show="userLinesCount > 0" x-cloak @click="clearDrawings()"
                                    class="rounded-lg px-1.5 py-0.5 text-[11px] font-medium text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-500/10"
                                    title="Clear drawn lines">
                                Clear (<span x-text="userLinesCount"></span>)
                            </button>
                            <button @click="fitChart()"
                                    class="rounded-lg px-1.5 py-0.5 text-[11px] font-medium text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-white/5"
                                    title="Fit chart to view">
                                Fit
                            </button>
                        </div>
                    </div>
                    <div x-show="drawTool" x-cloak class="flex items-center justify-between border-b border-amber-200 bg-amber-50 px-4 py-1.5 text-[11px] font-medium text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                        <span x-text="drawTool === 'hline' ? 'Click any price on the chart to drop a horizontal line.' : (drawPending ? 'Click the second point to set the direction of the diagonal ray.' : 'Click the first point on the chart to start the diagonal ray.')"></span>
                        <button @click="drawTool = null; drawPending = null" class="font-semibold hover:underline">Cancel</button>
                    </div>
                    <div class="relative h-[420px] w-full" :class="drawTool ? 'cursor-crosshair' : ''">
                        <div x-ref="chart" class="h-full w-full"></div>
                        <div x-show="loading" class="absolute inset-0 flex items-center justify-center bg-white/70 dark:bg-ink-800/70">
                            <span class="text-xs font-medium t-muted">Loading chart…</span>
                        </div>
                        <div x-show="error && !loading" x-cloak class="absolute inset-0 flex items-center justify-center bg-white/80 p-4 text-center text-xs t-muted dark:bg-ink-800/80" x-text="error"></div>
                    </div>
                </div>

                {{-- Chart 2: Selected Option Strike / Nifty Futures / Bank Nifty --}}
                <div class="card overflow-hidden" x-data="liveChart(@js($secondaryChartCfg))">
                    <div class="card-h flex-wrap gap-y-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <template x-if="isOptionSelected">
                                <span class="inline-flex items-center gap-1 rounded-md bg-brand-50 px-2 py-0.5 text-xs font-bold text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">
                                    <span x-text="activeLabel"></span>
                                    <button @click="clearSelectedSymbol()" class="ml-0.5 opacity-70 hover:opacity-100" title="Back to Nifty Futures / Bank Nifty">×</button>
                                </span>
                            </template>
                            <template x-if="!isOptionSelected">
                                <div class="inline-flex items-center gap-0.5 rounded-lg bg-slate-100 p-0.5 dark:bg-white/5">
                                    <button @click="setFallback('nifty_fut')"
                                            class="rounded-md px-2 py-0.5 text-[11px] font-semibold transition"
                                            :class="fallbackSymbol === 'nifty_fut' ? 'bg-white text-slate-900 shadow-sm dark:bg-ink-700 dark:text-white' : 't-muted hover:text-slate-900 dark:hover:text-white'">
                                        Nifty Fut
                                    </button>
                                    <button @click="setFallback('banknifty')"
                                            class="rounded-md px-2 py-0.5 text-[11px] font-semibold transition"
                                            :class="fallbackSymbol === 'banknifty' ? 'bg-white text-slate-900 shadow-sm dark:bg-ink-700 dark:text-white' : 't-muted hover:text-slate-900 dark:hover:text-white'">
                                        Bank Nifty
                                    </button>
                                </div>
                            </template>
                            <span class="num text-xs font-semibold t-muted" x-show="meta?.summary?.last" x-text="fmt(meta?.summary?.last)"></span>
                        </div>
                        <div class="flex flex-wrap items-center gap-1">
                            @foreach ([1 => '1m', 3 => '3m', 5 => '5m', 15 => '15m', 60 => '1h'] as $v => $lbl)
                                <button @click="setTf({{ $v }})"
                                        class="rounded-lg px-1.5 py-0.5 text-[11px] font-semibold transition"
                                        :class="tf === {{ $v }} ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'">
                                    {{ $lbl }}
                                </button>
                            @endforeach
                            <span class="mx-0.5 h-3.5 w-px bg-slate-200 dark:bg-white/10"></span>
                            @foreach (['candles' => 'C', 'bars' => 'B', 'line' => 'L', 'area' => 'A'] as $k => $lbl)
                                <button @click="setChartType('{{ $k }}')"
                                        class="rounded-lg px-1.5 py-0.5 text-[11px] font-medium transition"
                                        title="{{ ucfirst($k) }}"
                                        :class="chartType === '{{ $k }}' ? 'bg-slate-800 text-white dark:bg-white dark:text-slate-900' : 'text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-white/5'">
                                    {{ $lbl }}
                                </button>
                            @endforeach
                            <span class="mx-0.5 h-3.5 w-px bg-slate-200 dark:bg-white/10"></span>
                            @foreach (['ema' => 'EMA', 'vwap' => 'VWAP', 'levels' => 'S/R'] as $k => $lbl)
                                <button @click="show.{{ $k }} = !show.{{ $k }}"
                                        class="rounded-lg px-1.5 py-0.5 text-[11px] font-medium transition"
                                        :class="show.{{ $k }} ? 'bg-brand-50 text-brand-700 dark:bg-brand-500/15 dark:text-brand-300' : 'text-slate-400 hover:text-slate-600 dark:hover:text-slate-200'">
                                    {{ $lbl }}
                                </button>
                            @endforeach
                            <span class="mx-0.5 h-3.5 w-px bg-slate-200 dark:bg-white/10"></span>
                            <button @click="setDrawTool('ray')"
                                    class="rounded-lg px-1.5 py-0.5 text-[11px] font-medium transition"
                                    :class="drawTool === 'ray' ? 'bg-amber-500 text-white' : 'text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-white/5'"
                                    title="Click 2 points to draw a diagonal ray">
                                ↗ Ray
                            </button>
                            <button @click="setDrawTool('hline')"
                                    class="rounded-lg px-1.5 py-0.5 text-[11px] font-medium transition"
                                    :class="drawTool === 'hline' ? 'bg-amber-500 text-white' : 'text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-white/5'"
                                    title="Click a price level to draw a horizontal line">
                                ― H-Line
                            </button>
                            <button x-show="userLinesCount > 0" x-cloak @click="clearDrawings()"
                                    class="rounded-lg px-1.5 py-0.5 text-[11px] font-medium text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-500/10"
                                    title="Clear drawn lines">
                                Clear (<span x-text="userLinesCount"></span>)
                            </button>
                            <button @click="fitChart()"
                                    class="rounded-lg px-1.5 py-0.5 text-[11px] font-medium text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-white/5"
                                    title="Fit chart to view">
                                Fit
                            </button>
                        </div>
                    </div>
                    <div x-show="drawTool" x-cloak class="flex items-center justify-between border-b border-amber-200 bg-amber-50 px-4 py-1.5 text-[11px] font-medium text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                        <span x-text="drawTool === 'hline' ? 'Click any price on the chart to drop a horizontal line.' : (drawPending ? 'Click the second point to set the direction of the diagonal ray.' : 'Click the first point on the chart to start the diagonal ray.')"></span>
                        <button @click="drawTool = null; drawPending = null" class="font-semibold hover:underline">Cancel</button>
                    </div>
                    <div class="relative h-[420px] w-full" :class="drawTool ? 'cursor-crosshair' : ''">
                        <div x-ref="chart" class="h-full w-full"></div>
                        <div x-show="loading" class="absolute inset-0 flex items-center justify-center bg-white/70 dark:bg-ink-800/70">
                            <span class="text-xs font-medium t-muted">Loading chart…</span>
                        </div>
                        <div x-show="error && !loading" x-cloak class="absolute inset-0 flex items-center justify-center bg-white/80 p-4 text-center text-xs t-muted dark:bg-ink-800/80" x-text="error"></div>
                    </div>
                </div>

            </div>

            {{-- Option Chain & OI Charts Card --}}
            <div class="card overflow-hidden">
                <div class="card-h flex-wrap">
                    <div class="flex items-center gap-1 rounded-xl bg-slate-100 p-1 dark:bg-white/5">
                        <button @click="chainTab = 'chain'"
                                class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                                :class="chainTab === 'chain' ? 'bg-white text-slate-900 shadow-sm dark:bg-ink-700 dark:text-white' : 't-muted hover:text-slate-900 dark:hover:text-white'">
                            Option chain
                        </button>
                        <button @click="chainTab = 'oi'"
                                class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                                :class="chainTab === 'oi' ? 'bg-white text-slate-900 shadow-sm dark:bg-ink-700 dark:text-white' : 't-muted hover:text-slate-900 dark:hover:text-white'">
                            OI chart
                        </button>
                        <button @click="chainTab = 'change'"
                                class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                                :class="chainTab === 'change' ? 'bg-white text-slate-900 shadow-sm dark:bg-ink-700 dark:text-white' : 't-muted hover:text-slate-900 dark:hover:text-white'">
                            OI change
                        </button>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs" x-show="opt">
                        <span class="chip-flat" x-show="opt?.expiry" x-text="'Exp: ' + opt.expiry"></span>
                        <span class="chip-flat" x-show="opt?.pcr !== null && opt?.pcr !== undefined">PCR <b class="num ml-1" x-text="fmt(opt?.pcr, 2)"></b></span>
                        <span class="chip-flat" x-show="opt?.max_pain">Max Pain <b class="num ml-1" x-text="fmt(opt?.max_pain, 0)"></b></span>
                    </div>
                </div>

                {{-- Empty / unavailable state --}}
                <div x-show="!opt || !(opt.strikes?.length)" class="p-8 text-center">
                    <p class="text-sm font-medium">Option chain is unavailable right now.</p>
                    <p class="mt-1 text-xs t-muted">You can still place simulated Nifty Futures or Option orders manually from the order ticket on the right.</p>
                </div>

                {{-- Option Chain table with 1-click Buy/Sell --}}
                <div x-show="chainTab === 'chain' && opt?.strikes?.length" class="overflow-x-auto scroll-thin">
                    <table class="tbl text-xs">
                        <thead>
                            <tr class="bg-slate-50/70 dark:bg-white/[0.02]">
                                <th class="text-right">CE OI</th>
                                <th class="text-right">CE LTP</th>
                                <th class="text-center">Call</th>
                                <th class="text-center bg-slate-100/80 dark:bg-white/5">Strike</th>
                                <th class="text-center">Put</th>
                                <th class="text-right">PE LTP</th>
                                <th class="text-right">PE OI</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="row in opt?.strikes || []" :key="row.strike">
                                <tr class="transition hover:bg-slate-50 dark:hover:bg-white/[0.03]"
                                    :class="row.strike === opt?.atm ? 'bg-brand-50/50 dark:bg-brand-500/10' : ''">
                                    <td class="num text-right t-muted" x-text="compact(row.ce_oi)"></td>
                                    <td class="num text-right font-semibold" :class="row.strike < opt?.spot ? 'text-amber-700 dark:text-amber-300' : ''" x-text="row.ce_ltp > 0 ? fmt(row.ce_ltp, 2) : '—'"></td>
                                    <td class="text-center whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1">
                                            <button @click="viewOptionChart(row, 'CE')"
                                                    class="rounded px-1.5 py-0.5 text-[10px] font-bold bg-slate-100 text-slate-600 hover:bg-brand-600 hover:text-white dark:bg-white/10 dark:text-slate-300 dark:hover:bg-brand-500 dark:hover:text-white transition"
                                                    title="Open Call chart">↗</button>
                                            <button @click="selectOption(row, 'CE', 'buy')"
                                                    class="rounded px-1.5 py-0.5 text-[10px] font-bold bg-emerald-50 text-emerald-700 hover:bg-emerald-600 hover:text-white dark:bg-emerald-500/15 dark:text-emerald-300 dark:hover:bg-emerald-500 dark:hover:text-white transition"
                                                    title="Buy Call">B</button>
                                            <button @click="selectOption(row, 'CE', 'sell')"
                                                    class="rounded px-1.5 py-0.5 text-[10px] font-bold bg-red-50 text-red-700 hover:bg-red-600 hover:text-white dark:bg-red-500/15 dark:text-red-300 dark:hover:bg-red-500 dark:hover:text-white transition"
                                                    title="Sell Call">S</button>
                                        </div>
                                    </td>
                                    <td class="num text-center font-bold bg-slate-50/80 dark:bg-white/[0.04]">
                                        <span x-text="fmt(row.strike, 0)"></span>
                                        <span x-show="row.strike === opt?.atm" class="ml-1 rounded bg-brand-600 px-1 py-0.5 text-[9px] font-bold text-white">ATM</span>
                                    </td>
                                    <td class="text-center whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1">
                                            <button @click="selectOption(row, 'PE', 'buy')"
                                                    class="rounded px-1.5 py-0.5 text-[10px] font-bold bg-emerald-50 text-emerald-700 hover:bg-emerald-600 hover:text-white dark:bg-emerald-500/15 dark:text-emerald-300 dark:hover:bg-emerald-500 dark:hover:text-white transition"
                                                    title="Buy Put">B</button>
                                            <button @click="selectOption(row, 'PE', 'sell')"
                                                    class="rounded px-1.5 py-0.5 text-[10px] font-bold bg-red-50 text-red-700 hover:bg-red-600 hover:text-white dark:bg-red-500/15 dark:text-red-300 dark:hover:bg-red-500 dark:hover:text-white transition"
                                                    title="Sell Put">S</button>
                                            <button @click="viewOptionChart(row, 'PE')"
                                                    class="rounded px-1.5 py-0.5 text-[10px] font-bold bg-slate-100 text-slate-600 hover:bg-brand-600 hover:text-white dark:bg-white/10 dark:text-slate-300 dark:hover:bg-brand-500 dark:hover:text-white transition"
                                                    title="Open Put chart">↗</button>
                                        </div>
                                    </td>
                                    <td class="num text-right font-semibold" :class="row.strike > opt?.spot ? 'text-amber-700 dark:text-amber-300' : ''" x-text="row.pe_ltp > 0 ? fmt(row.pe_ltp, 2) : '—'"></td>
                                    <td class="num text-right t-muted" x-text="compact(row.pe_oi)"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                {{-- Total OI bar chart --}}
                <div x-show="chainTab === 'oi' && opt?.strikes?.length" class="card-b space-y-2.5">
                    <div class="flex items-center justify-between text-[11px] font-semibold uppercase tracking-wide t-muted">
                        <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-red-500"></span> Call OI (Resistance)</span>
                        <span class="flex items-center gap-1.5">Put OI (Support) <span class="h-2.5 w-2.5 rounded-sm bg-emerald-500"></span></span>
                    </div>
                    <template x-for="row in opt?.strikes || []" :key="'oi-' + row.strike">
                        <div class="grid grid-cols-[1fr_76px_1fr] items-center gap-2 text-xs">
                            <div class="flex items-center justify-end gap-2">
                                <span class="num text-[11px] t-muted" x-text="compact(row.ce_oi)"></span>
                                <div class="h-3.5 w-full max-w-[200px] overflow-hidden rounded-l bg-slate-100 dark:bg-white/5 flex justify-end">
                                    <div class="h-full rounded-l bg-red-500/85 tw-grow" :style="'width:' + oiPct(row.ce_oi) + '%'"></div>
                                </div>
                            </div>
                            <div class="num text-center font-semibold rounded py-0.5"
                                 :class="row.strike === opt?.atm ? 'bg-brand-100 text-brand-800 dark:bg-brand-500/20 dark:text-brand-200' : ''"
                                 x-text="fmt(row.strike, 0)"></div>
                            <div class="flex items-center gap-2">
                                <div class="h-3.5 w-full max-w-[200px] overflow-hidden rounded-r bg-slate-100 dark:bg-white/5">
                                    <div class="h-full rounded-r bg-emerald-500/85 tw-grow" :style="'width:' + oiPct(row.pe_oi) + '%'"></div>
                                </div>
                                <span class="num text-[11px] t-muted" x-text="compact(row.pe_oi)"></span>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- OI Change bar chart --}}
                <div x-show="chainTab === 'change' && opt?.strikes?.length" class="card-b space-y-2.5">
                    <div class="flex items-center justify-between text-[11px] font-semibold uppercase tracking-wide t-muted">
                        <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-red-500"></span> Call OI Change</span>
                        <span class="flex items-center gap-1.5">Put OI Change <span class="h-2.5 w-2.5 rounded-sm bg-emerald-500"></span></span>
                    </div>
                    <template x-for="row in opt?.strikes || []" :key="'oich-' + row.strike">
                        <div class="grid grid-cols-[1fr_76px_1fr] items-center gap-2 text-xs">
                            <div class="flex items-center justify-end gap-2">
                                <span class="num text-[11px]" :class="row.ce_oich < 0 ? 't-up' : 't-muted'" x-text="(row.ce_oich > 0 ? '+' : '') + compact(row.ce_oich)"></span>
                                <div class="h-3.5 w-full max-w-[200px] overflow-hidden rounded-l bg-slate-100 dark:bg-white/5 flex justify-end">
                                    <div class="h-full rounded-l tw-grow"
                                         :class="row.ce_oich < 0 ? 'bg-red-300/60 dark:bg-red-400/40' : 'bg-red-500/85'"
                                         :style="'width:' + oichPct(row.ce_oich) + '%'"></div>
                                </div>
                            </div>
                            <div class="num text-center font-semibold rounded py-0.5"
                                 :class="row.strike === opt?.atm ? 'bg-brand-100 text-brand-800 dark:bg-brand-500/20 dark:text-brand-200' : ''"
                                 x-text="fmt(row.strike, 0)"></div>
                            <div class="flex items-center gap-2">
                                <div class="h-3.5 w-full max-w-[200px] overflow-hidden rounded-r bg-slate-100 dark:bg-white/5">
                                    <div class="h-full rounded-r tw-grow"
                                         :class="row.pe_oich < 0 ? 'bg-emerald-300/60 dark:bg-emerald-400/40' : 'bg-emerald-500/85'"
                                         :style="'width:' + oichPct(row.pe_oich) + '%'"></div>
                                </div>
                                <span class="num text-[11px]" :class="row.pe_oich < 0 ? 't-down' : 't-muted'" x-text="(row.pe_oich > 0 ? '+' : '') + compact(row.pe_oich)"></span>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
    </div>

    {{-- Place Paper Order Modal --}}
    <div x-show="orderOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @keydown.escape.window="orderOpen = false">
        <div class="card w-full max-w-md overflow-hidden shadow-2xl" @click.outside="orderOpen = false">
            <div class="card-h">
                <div class="flex items-center gap-2">
                    <span class="card-t">Place paper order</span>
                    <span class="num text-[11px] font-semibold t-muted" x-text="'Spot: ' + (market.spot > 0 ? fmt(market.spot, 2) : '—')"></span>
                </div>
                <button @click="orderOpen = false" class="t-muted hover:text-slate-900 dark:hover:text-white"><x-icon name="close" class="h-4 w-4"/></button>
            </div>
            <form @submit.prevent="submitOrder()" class="card-b space-y-4">
                {{-- Segment toggle --}}
                <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 dark:bg-white/5">
                    <button type="button" @click="setSegment('futures')"
                            class="rounded-lg py-1.5 text-xs font-semibold transition"
                            :class="order.segment === 'futures' ? 'bg-white text-slate-900 shadow-sm dark:bg-ink-700 dark:text-white' : 't-muted'">
                        Nifty Futures
                    </button>
                    <button type="button" @click="setSegment('options')"
                            class="rounded-lg py-1.5 text-xs font-semibold transition"
                            :class="order.segment === 'options' ? 'bg-white text-slate-900 shadow-sm dark:bg-ink-700 dark:text-white' : 't-muted'">
                        Nifty Options
                    </button>
                </div>

                {{-- Side toggle --}}
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" @click="order.direction = 'buy'"
                            class="rounded-xl border-2 py-2 text-sm font-bold transition"
                            :class="order.direction === 'buy'
                                ? 'border-emerald-600 bg-emerald-600 text-white'
                                : 'border-slate-200 text-slate-600 hover:border-emerald-300 dark:border-white/10 dark:text-slate-300'">
                        BUY
                    </button>
                    <button type="button" @click="order.direction = 'sell'"
                            class="rounded-xl border-2 py-2 text-sm font-bold transition"
                            :class="order.direction === 'sell'
                                ? 'border-red-600 bg-red-600 text-white'
                                : 'border-slate-200 text-slate-600 hover:border-red-300 dark:border-white/10 dark:text-slate-300'">
                        SELL
                    </button>
                </div>

                {{-- Selected Instrument --}}
                <div class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 dark:border-white/10 dark:bg-white/[0.03]">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wide t-muted" x-text="order.segment === 'futures' ? 'Contract' : 'Selected option'"></p>
                            <p class="mt-0.5 text-sm font-bold" x-text="selectedLabel"></p>
                        </div>
                        <div class="text-right">
                            <p class="text-[11px] uppercase t-muted">Live LTP</p>
                            <p class="num text-base font-bold" x-text="liveOrderPrice > 0 ? '₹' + fmt(liveOrderPrice, 2) : '—'"></p>
                        </div>
                    </div>
                </div>

                {{-- Options strike/type picker --}}
                <div x-show="order.segment === 'options'" class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label">Strike</label>
                        <input type="number" step="50" x-model.number="order.strike" @input="syncOptionFromInputs()" class="input num" placeholder="e.g. 24000">
                    </div>
                    <div>
                        <label class="label">Option type</label>
                        <select x-model="order.option_type" @change="syncOptionFromInputs()" class="input">
                            <option value="CE">CE (Call)</option>
                            <option value="PE">PE (Put)</option>
                        </select>
                    </div>
                </div>

                {{-- Lots & quantity --}}
                <div>
                    <div class="flex items-center justify-between">
                        <label class="label mb-0">Lots</label>
                        <span class="num text-[11px] t-muted" x-text="qty + ' qty (' + lotSize + ' / lot)'"></span>
                    </div>
                    <div class="mt-1 flex items-center gap-2">
                        <button type="button" @click="order.lots = Math.max(1, (order.lots || 1) - 1)" class="btn-ghost btn-sm h-9 w-9 p-0 text-base">−</button>
                        <input type="number" min="1" max="500" x-model.number="order.lots" class="input num text-center font-bold">
                        <button type="button" @click="order.lots = Math.min(500, (order.lots || 1) + 1)" class="btn-ghost btn-sm h-9 w-9 p-0 text-base">+</button>
                    </div>
                </div>

                {{-- Manual entry price only if live price unavailable --}}
                <div x-show="liveOrderPrice <= 0" x-cloak>
                    <label class="label">Simulation entry price (₹)</label>
                    <input type="number" step="0.05" min="0.05" x-model="order.entry_price" class="input num" placeholder="Live LTP unavailable — enter price">
                </div>

                {{-- Stop Loss & Target --}}
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label">Stop loss (₹)</label>
                        <input type="number" step="0.05" min="0.05" x-model="order.stop_loss" class="input num" placeholder="Optional">
                    </div>
                    <div>
                        <label class="label">Target (₹)</label>
                        <input type="number" step="0.05" min="0.05" x-model="order.target" class="input num" placeholder="Optional">
                    </div>
                </div>

                {{-- Live Risk / Reward preview --}}
                <div x-show="rrPreview" x-cloak class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-slate-50 px-3 py-2 text-[11px] dark:bg-white/[0.04]">
                    <span x-show="rrPreview?.risk !== null" class="num t-down font-semibold" x-text="'Risk: −₹' + fmt(rrPreview.risk, 0)"></span>
                    <span x-show="rrPreview?.reward !== null" class="num t-up font-semibold" x-text="'Reward: +₹' + fmt(rrPreview.reward, 0)"></span>
                    <span x-show="rrPreview?.ratio !== null" class="num font-bold chip-blue" x-text="'R:R 1:' + rrPreview.ratio"></span>
                </div>

                {{-- Notes --}}
                <div>
                    <label class="label">Setup / notes (optional)</label>
                    <textarea x-model="order.notes" rows="2" class="input text-xs" placeholder="Why are you taking this trade? Saved when added to journal."></textarea>
                </div>

                {{-- Margin estimate --}}
                <div class="flex items-center justify-between border-t border-slate-100 pt-3 text-xs dark:border-white/10">
                    <span class="t-muted">Est. margin required</span>
                    <span class="num font-bold" x-text="inr(estimatedMargin)"></span>
                </div>

                <p x-show="orderError" x-cloak class="rounded-lg bg-red-50 px-3 py-2 text-xs font-medium text-red-700 dark:bg-red-500/10 dark:text-red-300" x-text="orderError"></p>

                <div class="flex gap-2">
                    <button type="button" @click="orderOpen = false" class="btn-ghost w-24">Cancel</button>
                    <button type="submit" :disabled="submitting"
                            class="flex-1 rounded-xl py-2.5 text-sm font-bold text-white transition disabled:opacity-60"
                            :class="order.direction === 'buy' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-red-600 hover:bg-red-700'">
                        <span x-show="!submitting" x-text="(order.direction === 'buy' ? 'BUY ' : 'SELL ') + order.lots + ' LOT' + (order.lots > 1 ? 'S' : '') + ' · ' + selectedShort"></span>
                        <span x-show="submitting">Placing order…</span>
                    </button>
                </div>

                <p class="text-center text-[11px] t-muted">
                    SL &amp; target auto-trigger on live price ticks while this page is open or refreshed.
                </p>
            </form>
        </div>
    </div>

    {{-- Closed Trade History --}}
    <div class="card overflow-hidden">
        <div class="card-h">
            <div class="flex items-center gap-2">
                <span class="card-t">Closed paper trades</span>
                <span class="chip-flat num" x-text="closedTrades.length"></span>
            </div>
            <a href="{{ route('journal.index') }}" class="text-xs font-semibold text-brand-600 hover:underline dark:text-brand-400">Open Trade Journal →</a>
        </div>
        <div x-show="closedTrades.length === 0" class="p-8 text-center text-sm t-muted">
            Your exited paper trades will appear here. Add any trade to your Journal with one click.
        </div>
        <div x-show="closedTrades.length > 0" class="overflow-x-auto scroll-thin">
            <table class="tbl text-xs">
                <thead>
                    <tr>
                        <th>Instrument</th>
                        <th>Side</th>
                        <th class="text-right">Qty</th>
                        <th class="text-right">Entry → Exit</th>
                        <th>Exit reason</th>
                        <th class="text-right">Charges</th>
                        <th class="text-right">Net P&amp;L</th>
                        <th class="text-right">Journal</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="tr in closedTrades" :key="tr.id">
                        <tr>
                            <td>
                                <p class="font-semibold" x-text="tr.instrument_name"></p>
                                <p class="text-[10px] t-muted" x-text="tr.entry_at + ' → ' + tr.exit_at"></p>
                            </td>
                            <td>
                                <span :class="tr.direction === 'buy' ? 'chip-up' : 'chip-down'" class="uppercase" x-text="tr.direction"></span>
                            </td>
                            <td class="num text-right" x-text="tr.quantity + ' (' + tr.lots + 'L)'"></td>
                            <td class="num text-right" x-text="'₹' + fmt(tr.entry_price, 2) + ' → ₹' + fmt(tr.exit_price, 2)"></td>
                            <td>
                                <span class="chip capitalize"
                                      :class="tr.exit_reason === 'target' ? 'chip-up' : (tr.exit_reason === 'stop_loss' ? 'chip-down' : 'chip-flat')"
                                      x-text="(tr.exit_reason || 'manual').replace('_', ' ')"></span>
                            </td>
                            <td class="num text-right t-muted" x-text="'₹' + fmt(tr.charges, 2)"></td>
                            <td class="num text-right font-bold">
                                <span :class="tone(tr.net_pnl)" x-text="inrSigned(tr.net_pnl)"></span>
                                <span x-show="tr.r_multiple !== null" class="block text-[10px] font-normal t-muted" x-text="tr.r_multiple + 'R'"></span>
                            </td>
                            <td class="text-right whitespace-nowrap">
                                <template x-if="!tr.journal_trade_id">
                                    <button @click="addToJournal(tr)" class="btn-primary btn-sm py-1 px-2.5 text-[11px]">
                                        <x-icon name="book" class="h-3 w-3"/> Add to Journal
                                    </button>
                                </template>
                                <template x-if="tr.journal_trade_id">
                                    <a :href="cfg.urls.journalIndex" class="chip-up py-1 px-2.5 text-[11px] hover:underline">In Journal ✓</a>
                                </template>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Edit SL / Target Modal --}}
    <div x-show="editTrade" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @keydown.escape.window="editTrade = null">
        <div class="card w-full max-w-md overflow-hidden" @click.outside="editTrade = null">
            <div class="card-h">
                <span class="card-t" x-text="'Edit SL / Target · ' + (editTrade?.instrument_name || '')"></span>
                <button @click="editTrade = null" class="t-muted hover:text-slate-900 dark:hover:text-white"><x-icon name="close" class="h-4 w-4"/></button>
            </div>
            <form @submit.prevent="saveEdit()" class="card-b space-y-4">
                <div class="flex justify-between rounded-xl bg-slate-50 px-3 py-2 text-xs dark:bg-white/5">
                    <span>Entry: <b class="num" x-text="'₹' + fmt(editTrade?.entry_price, 2)"></b></span>
                    <span>Current LTP: <b class="num" x-text="'₹' + fmt(editTrade?.ltp, 2)"></b></span>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label">Stop loss (₹)</label>
                        <input type="number" step="0.05" min="0.05" x-model="editForm.stop_loss" class="input num" placeholder="Remove SL">
                    </div>
                    <div>
                        <label class="label">Target (₹)</label>
                        <input type="number" step="0.05" min="0.05" x-model="editForm.target" class="input num" placeholder="Remove target">
                    </div>
                </div>
                <p x-show="editError" x-cloak class="text-xs font-medium text-red-600 dark:text-red-400" x-text="editError"></p>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="editTrade = null" class="btn-ghost btn-sm">Cancel</button>
                    <button type="submit" class="btn-primary btn-sm">Save changes</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Reset Paper Account Modal --}}
    <div x-show="resetOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @keydown.escape.window="resetOpen = false">
        <div class="card w-full max-w-md overflow-hidden" @click.outside="resetOpen = false">
            <div class="card-h">
                <span class="card-t">Reset paper account</span>
                <button @click="resetOpen = false" class="t-muted hover:text-slate-900 dark:hover:text-white"><x-icon name="close" class="h-4 w-4"/></button>
            </div>
            <form @submit.prevent="submitReset()" class="card-b space-y-4">
                <p class="text-xs t-muted">Choose a fresh starting virtual capital. Any open simulated positions will be closed.</p>
                <div class="grid grid-cols-2 gap-2">
                    @foreach ([500000 => '₹5,00,000', 1000000 => '₹10,00,000', 2500000 => '₹25,00,000', 5000000 => '₹50,00,000'] as $amt => $label)
                        <button type="button" @click="resetForm.capital = {{ $amt }}; resetError = null"
                                class="rounded-xl border px-3 py-2 text-sm font-semibold num transition"
                                :class="+resetForm.capital === {{ $amt }} ? 'border-brand-600 bg-brand-50 text-brand-700 dark:bg-brand-500/15 dark:text-brand-300' : 'border-slate-200 dark:border-white/10'">
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
                <div>
                    <label class="label">Or enter custom amount (₹)</label>
                    <input type="number" step="1" min="1000" max="1000000000" required
                           x-model.number="resetForm.capital" @input="resetError = null"
                           class="input num" placeholder="e.g. 250000">
                    <p class="mt-1 text-[11px] t-muted">Min ₹1,000 · Max ₹100,00,00,000</p>
                </div>
                <p x-show="resetError" x-cloak class="text-xs font-medium text-red-600 dark:text-red-400" x-text="resetError"></p>
                <label class="flex items-center gap-2 text-xs">
                    <input type="checkbox" x-model="resetForm.clear_history" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                    Also clear closed paper trade history (journaled trades remain safe in your Journal)
                </label>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="resetOpen = false" class="btn-ghost btn-sm">Cancel</button>
                    <button type="submit" class="btn-danger btn-sm">Reset account</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
