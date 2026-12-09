@extends('layouts.app')
@section('title', 'Nifty Dashboard')
@section('header_extra')
    {{-- Random trading quote + greeting, same line as the page title --}}
    <div class="hidden min-w-0 flex-1 items-center gap-3 border-l border-slate-200 pl-4 dark:border-white/10 md:flex">
        @if ($quote)
            <p class="min-w-0 truncate text-sm italic text-slate-600 dark:text-slate-300" title="{{ $quote->text }}{{ $quote->author ? ' — '.$quote->author : '' }}">
                <span class="font-serif text-lg not-italic leading-none text-brand-600 dark:text-brand-400">&ldquo;</span>{{ $quote->text }}<span class="font-serif text-lg not-italic leading-none text-brand-600 dark:text-brand-400">&rdquo;</span>
                @if ($quote->author)<span class="not-italic text-slate-400"> — {{ $quote->author }}</span>@endif
            </p>
        @endif
        <p class="hidden shrink-0 whitespace-nowrap text-sm font-semibold text-brand-700 dark:text-brand-300 lg:block">
            Have a nice trading day, {{ \Illuminate\Support\Str::words(auth()->user()->name, 1, '') }}!
        </p>
    </div>
@endsection
@section('content')
@if ($quote)
        <p class="-mt-2 mb-4 text-xs italic t-muted md:hidden">&ldquo;{{ $quote->text }}&rdquo;@if ($quote->author) — {{ $quote->author }}@endif · <span class="not-italic font-semibold text-brand-700 dark:text-brand-300">Have a nice trading day!</span></p>
@endif
<div x-data="dashboard({
        refresh: {{ $refresh }},
        urls: {
            snapshot: '{{ route('api.market.snapshot') }}',
            options: '{{ route('api.market.options') }}',
            news: '{{ route('api.market.news') }}',
            fii: '{{ route('api.market.fiidii') }}',
            commentary: '{{ route('api.market.commentary') }}',
            minis: '{{ route('api.market.minis') }}',
        }
    })" class="space-y-6">

    {{-- Announcements --}}
    @foreach ($announcements as $a)
        @php $cls = ['info' => 'border-brand-200 bg-brand-50 text-brand-900 dark:border-brand-500/30 dark:bg-brand-500/10 dark:text-brand-100', 'success' => 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-100', 'warning' => 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100', 'danger' => 'border-red-200 bg-red-50 text-red-900 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-100'][$a->level] ?? ''; @endphp
        <div x-data="{ hide: false }" x-init="hide = tw.ls.get('tw-ann-{{ $a->id }}-{{ $a->updated_at->timestamp }}') === '1'" x-show="!hide"
             class="flex items-start gap-3 rounded-2xl border px-4 py-3 text-sm {{ $cls }}">
            <x-icon name="megaphone" class="mt-0.5 h-5 w-5 shrink-0"/>
            <div class="flex-1"><p class="font-semibold">{{ $a->title }}</p><p class="opacity-90">{{ $a->body }}</p></div>
            <button @click="hide = true; tw.ls.set('tw-ann-{{ $a->id }}-{{ $a->updated_at->timestamp }}', '1')" class="opacity-60 hover:opacity-100" aria-label="Dismiss"><x-icon name="close" class="h-4 w-4"/></button>
        </div>
    @endforeach

    {{-- Data source notice --}}
    <template x-if="snap && snap.delayed">
        <div class="flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-xs text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
            <x-icon name="clock" class="h-4 w-4"/> Showing free, possibly delayed data. Futures, order flow and big orders appear once the admin connects the live Fyers feed.
        </div>
    </template>

    {{-- ============ Headline tickers ============ --}}
    <section class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
        @foreach ([['nifty', 'NIFTY 50'], ['banknifty', 'BANK NIFTY'], ['nifty_fut', 'NIFTY FUT'], ['vix', 'INDIA VIX']] as [$k, $label])
            <div class="card p-4" :class="flash['{{ $k }}']">
                <div class="flex items-center justify-between">
                    <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">{{ $label }}</p>
                    <span :class="chip(q('{{ $k }}')?.chp)" x-text="pct(q('{{ $k }}')?.chp)"></span>
                </div>
                <template x-if="q('{{ $k }}')">
                    <div>
                        <p class="num mt-2 text-2xl font-bold tracking-tight" x-text="fmt(q('{{ $k }}').lp)"></p>
                        <p class="num mt-0.5 text-xs" :class="tone(q('{{ $k }}').ch)" x-text="signed(q('{{ $k }}').ch)"></p>
                        @if ($k === 'nifty_fut')
                            <p class="mt-1 text-[11px] t-muted">Premium <span class="num font-semibold" :class="tone(snap.futures_premium)" x-text="signed(snap.futures_premium)"></span></p>
                        @elseif ($k === 'vix')
                            <p class="mt-1 truncate text-[11px] t-muted" x-text="vixMood"></p>
                        @else
                            <p class="mt-1 text-[11px] t-muted">H <span class="num" x-text="fmt(q('{{ $k }}').high)"></span> · L <span class="num" x-text="fmt(q('{{ $k }}').low)"></span></p>
                        @endif
                    </div>
                </template>
                <template x-if="!q('{{ $k }}')">
                    <div class="mt-3 space-y-2"><div class="skeleton h-6 w-28"></div><div class="skeleton h-3 w-16"></div>
                        @if ($k === 'nifty_fut')<p x-show="snap" class="text-[11px] t-muted">Needs Fyers feed</p>@endif
                    </div>
                </template>
            </div>
        @endforeach
        @foreach ([['crude', 'CRUDE OIL', '$'], ['usdinr', 'USD / INR', '₹']] as [$k, $label, $cur])
            <div class="card p-4">
                <div class="flex items-center justify-between">
                    <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">{{ $label }}</p>
                    <span :class="chip(snap?.macro?.{{ $k }}?.chp)" x-text="pct(snap?.macro?.{{ $k }}?.chp)"></span>
                </div>
                <template x-if="snap?.macro?.{{ $k }}">
                    <div>
                        <p class="num mt-2 text-2xl font-bold tracking-tight">{{ $cur }}<span x-text="fmt(snap.macro.{{ $k }}.lp, {{ $k === 'usdinr' ? 3 : 2 }})"></span></p>
                        <p class="num mt-0.5 text-xs" :class="tone(snap.macro.{{ $k }}.ch)" x-text="signed(snap.macro.{{ $k }}.ch, {{ $k === 'usdinr' ? 3 : 2 }})"></p>
                        <p class="mt-1 text-[11px] t-muted">{{ $k === 'crude' ? 'Higher crude = pressure on India' : 'Weaker rupee = FII outflow risk' }}</p>
                    </div>
                </template>
                <template x-if="!snap?.macro?.{{ $k }}"><div class="mt-3 space-y-2"><div class="skeleton h-6 w-24"></div><div class="skeleton h-3 w-14"></div></div></template>
            </div>
        @endforeach
    </section>

    {{-- ============ Mini line charts: Bank Nifty, Sensex, top-5 heavyweights ============ --}}
    <section aria-label="Mini charts" class="-mx-1 flex snap-x gap-3 overflow-x-auto px-1 pb-1 scroll-thin xl:grid xl:grid-cols-7 xl:overflow-visible">
        <template x-for="m in (minis?.items || Array.from({length: 7}, (_, i) => ({ key: 'sk' + i })))" :key="m.key">
            <div class="card min-w-[168px] snap-start p-3 xl:min-w-0" x-data="{ hov: null }">
                <div class="flex items-start justify-between gap-1">
                    <div class="min-w-0">
                        <p class="truncate text-[11px] font-bold uppercase tracking-wider t-muted" :title="m.name || m.label" x-text="m.label || ''"></p>
                        <p class="num text-base font-bold leading-tight" x-text="m.lp != null ? fmt(m.lp) : ''"></p>
                    </div>
                    <span x-show="m.chp != null" :class="chip(m.chp)" x-text="pct(m.chp)"></span>
                </div>
                <template x-if="spark(m)">
                    <div class="relative mt-1">
                        <svg viewBox="0 0 160 56" preserveAspectRatio="none" class="h-14 w-full overflow-visible" role="img"
                             :aria-label="m.label + ' intraday line chart, last ' + fmt(m.lp) + ', ' + pct(m.chp)"
                             @mousemove="hov = sparkHover($event, m, spark(m))" @mouseleave="hov = null">
                            <line x-show="spark(m).prevY !== null" x1="0" x2="160" :y1="spark(m).prevY ?? 0" :y2="spark(m).prevY ?? 0" stroke="currentColor" class="text-slate-300 dark:text-slate-600" stroke-width="1" stroke-dasharray="3 3" vector-effect="non-scaling-stroke"/>
                            <path :d="spark(m).area" :class="spark(m).up ? 'fill-blue-600/10 dark:fill-blue-500/15' : 'fill-red-600/10 dark:fill-red-500/15'"/>
                            <path :d="spark(m).line" fill="none" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"
                                  :class="spark(m).up ? 'stroke-blue-600 dark:stroke-blue-500' : 'stroke-red-600 dark:stroke-red-500'"/>
                            <line x-show="hov" :x1="hov?.x ?? 0" :x2="hov?.x ?? 0" y1="0" y2="56" stroke="currentColor" class="text-slate-400" stroke-width="1" vector-effect="non-scaling-stroke"/>
                        </svg>
                        <span x-show="hov" class="pointer-events-none absolute h-2.5 w-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white dark:border-ink-800"
                              :class="spark(m).up ? 'bg-blue-600' : 'bg-red-600'" :style="hov && `left:${hov.x / 160 * 100}%;top:${hov.y / 56 * 100}%`"></span>
                        <p class="num mt-0.5 h-4 text-[10px] t-muted" x-text="hov ? hov.text : (m.prev_close ? 'Prev close ' + fmt(m.prev_close) : '')"></p>
                    </div>
                </template>
                <template x-if="!spark(m)">
                    <div class="mt-2 space-y-1.5"><div class="skeleton h-12 w-full"></div><div class="skeleton h-2.5 w-20"></div></div>
                </template>
            </div>
        </template>
    </section>

    {{-- ============ Quick signal strip ============ --}}
    <section class="card grid grid-cols-2 divide-slate-100 dark:divide-white/5 sm:grid-cols-3 lg:grid-cols-6 lg:divide-x">
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">PCR (OI)</p>
            <p class="num mt-1 text-xl font-bold" x-text="opt ? fmt(opt.pcr) : '—'"></p>
            <p class="text-[11px] font-semibold capitalize" :class="opt?.pcr_bias === 'bullish' ? 't-up' : opt?.pcr_bias === 'bearish' ? 't-down' : 't-muted'" x-text="opt?.pcr_bias || ''"></p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Max pain</p>
            <p class="num mt-1 text-xl font-bold" x-text="opt ? fmt(opt.max_pain, 0) : '—'"></p>
            <p class="text-[11px] t-muted" x-text="opt && q('nifty') ? signed(opt.max_pain - q('nifty').lp, 0) + ' from spot' : ''"></p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">RSI 14 · <span x-text="(tech?.tf || 5) + 'm'"></span></p>
            <p class="num mt-1 text-xl font-bold" x-text="tech ? fmt(tech.summary.rsi) : '—'"></p>
            <p class="text-[11px] font-semibold" :class="tech?.summary.rsi >= 55 ? 't-up' : tech?.summary.rsi <= 45 ? 't-down' : 't-muted'" x-text="tech?.summary.rsi_state || ''"></p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">VWAP</p>
            <p class="num mt-1 text-xl font-bold" x-text="tech ? fmt(tech.summary.vwap) : '—'"></p>
            <p class="text-[11px] font-semibold" :class="tech?.summary.above_vwap ? 't-up' : 't-down'" x-text="tech?.summary.vwap ? (tech.summary.above_vwap ? 'Price above VWAP' : 'Price below VWAP') : ''"></p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">OI support / resist.</p>
            <p class="num mt-1 text-xl font-bold"><span class="text-brand-600 dark:text-brand-400" x-text="opt?.support?.[0]?.strike ?? '—'"></span> <span class="text-slate-300">/</span> <span class="text-red-600" x-text="opt?.resistance?.[0]?.strike ?? '—'"></span></p>
            <p class="text-[11px] t-muted">Highest put / call OI</p>
        </div>
        <div class="p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Trend (EMA 20/50)</p>
            <p class="mt-1 text-xl font-bold capitalize" :class="tech?.summary.trend === 'uptrend' ? 't-up' : tech?.summary.trend === 'downtrend' ? 't-down' : ''" x-text="tech?.summary.trend || '—'"></p>
            <p class="text-[11px] t-muted">Heavyweights: <span class="font-semibold" x-text="snap ? snap.heavyweight_breadth.advancing + '↑ ' + snap.heavyweight_breadth.declining + '↓' : ''"></span></p>
        </div>
    </section>

    {{-- ============ Chart + technicals ============ --}}
    <section id="chart" class="grid scroll-mt-20 gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2" x-data="liveChart({ url: '{{ route('api.market.technicals') }}', refresh: {{ $refresh }} })">
            <div class="card-h flex-wrap">
                <div class="flex items-center gap-2">
                    <h2 class="card-t">NIFTY 50 live chart</h2>
                    <span class="chip-flat" x-show="meta" x-text="meta?.source === 'fyers' ? 'Fyers · live' : 'Free · delayed'"></span>
                </div>
                <div class="flex flex-wrap items-center gap-1">
                    <template x-for="t in [1,3,5,15,60]" :key="t">
                        <button @click="setTf(t)" class="rounded-lg px-2.5 py-1 text-xs font-semibold" :class="tf === t ? 'bg-brand-600 text-white' : 'text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5'" x-text="t === 60 ? '1h' : t + 'm'"></button>
                    </template>
                </div>
            </div>
            <div class="flex flex-wrap gap-x-4 gap-y-1 border-b border-slate-100 px-4 py-2 text-xs dark:border-white/5">
                @foreach (['ema' => ['EMA 9/20/50', '#8b5cf6'], 'vwap' => ['VWAP', '#e11d48'], 'sma200' => ['SMA 200', '#64748b'], 'levels' => ['Support / Resistance', '#2563eb'], 'trend' => ['Trendlines', '#dc2626'], 'oi' => ['OI levels & max pain', '#059669'], 'pivots' => ['Pivots', '#94a3b8']] as $key => [$label, $color])
                    <label class="flex cursor-pointer select-none items-center gap-1.5">
                        <input type="checkbox" x-model="show.{{ $key }}" class="h-3.5 w-3.5 rounded border-slate-300 text-brand-600 focus:ring-0">
                        <span class="h-0.5 w-3 rounded" style="background: {{ $color }}"></span>{{ $label }}
                    </label>
                @endforeach
            </div>
            <div class="relative">
                <div x-ref="chart" class="h-[460px] w-full"></div>
                <div x-show="loading" class="absolute inset-0 flex items-center justify-center bg-white/60 text-sm t-muted dark:bg-ink-800/60">Loading chart…</div>
                <div x-show="error && !loading" x-cloak class="absolute inset-x-4 top-4 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700 dark:bg-red-500/10 dark:text-red-300" x-text="error"></div>
            </div>
            <p class="border-t border-slate-100 px-4 py-2 text-[11px] t-muted dark:border-white/5">Levels and trendlines are drawn automatically from recent swing highs/lows — treat them as zones, not exact prices. Lower pane: RSI 14 (70/30).</p>
        </div>

        <div class="space-y-6">
            <div class="card">
                <div class="card-h"><h2 class="card-t">Technical snapshot</h2><span class="chip-blue" x-text="tech ? (tech.tf === 60 ? '1h' : tech.tf + 'm') : ''"></span></div>
                <div class="card-b">
                    <template x-if="tech">
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                            <div><dt class="text-[11px] t-muted">Last</dt><dd class="num font-semibold" x-text="fmt(tech.summary.last)"></dd></div>
                            <div><dt class="text-[11px] t-muted">Day open</dt><dd class="num font-semibold" x-text="fmt(tech.summary.day_open)"></dd></div>
                            <div><dt class="text-[11px] t-muted">Day high</dt><dd class="num font-semibold t-up" x-text="fmt(tech.summary.day_high)"></dd></div>
                            <div><dt class="text-[11px] t-muted">Day low</dt><dd class="num font-semibold t-down" x-text="fmt(tech.summary.day_low)"></dd></div>
                            <template x-for="[k, label] in [['ema9','EMA 9'],['ema20','EMA 20'],['ema50','EMA 50'],['sma200','SMA 200']]" :key="k">
                                <div>
                                    <dt class="text-[11px] t-muted" x-text="label"></dt>
                                    <dd class="num font-semibold" :class="tech.summary[k] ? tone(tech.summary.last - tech.summary[k]) : ''">
                                        <span x-text="fmt(tech.summary[k])"></span>
                                        <span class="text-[10px]" x-show="tech.summary[k]" x-text="tech.summary.last >= tech.summary[k] ? '▲' : '▼'"></span>
                                    </dd>
                                </div>
                            </template>
                            <div class="col-span-2"><dt class="text-[11px] t-muted">VWAP basis</dt><dd class="text-xs" x-text="tech.summary.vwap_basis"></dd></div>
                        </dl>
                    </template>
                    <template x-if="!tech"><div class="space-y-2"><div class="skeleton h-4 w-full"></div><div class="skeleton h-4 w-3/4"></div><div class="skeleton h-4 w-2/3"></div></div></template>
                </div>
                <template x-if="tech?.pivots">
                    <div class="border-t border-slate-100 px-4 py-3 dark:border-white/5">
                        <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider t-muted">Floor pivots &amp; CPR (prev. day)</p>
                        <div class="grid grid-cols-7 gap-1 text-center text-[11px]">
                            <template x-for="k in ['S3','S2','S1','P','R1','R2','R3']" :key="k">
                                <div class="rounded-lg py-1" :class="k.startsWith('S') ? 'bg-brand-50 dark:bg-brand-500/10' : k.startsWith('R') ? 'bg-red-50 dark:bg-red-500/10' : 'bg-slate-100 dark:bg-white/5'">
                                    <p class="font-semibold" x-text="k"></p><p class="num" x-text="fmt(tech.pivots[k], 0)"></p>
                                </div>
                            </template>
                        </div>
                        <p class="mt-2 text-[11px] t-muted">CPR <span class="num" x-text="fmt(tech.pivots.BC) + ' – ' + fmt(tech.pivots.TC)"></span></p>
                    </div>
                </template>
                <template x-if="tech">
                    <div class="grid grid-cols-2 gap-3 border-t border-slate-100 px-4 py-3 text-xs dark:border-white/5">
                        <div>
                            <p class="mb-1 font-semibold text-brand-700 dark:text-brand-300">Chart supports</p>
                            <template x-for="l in tech.levels.support" :key="l.price"><p class="num" x-text="fmt(l.price) + '  (' + l.touches + '×)'"></p></template>
                            <p x-show="!tech.levels.support.length" class="t-muted">—</p>
                        </div>
                        <div>
                            <p class="mb-1 font-semibold text-red-600">Chart resistances</p>
                            <template x-for="l in tech.levels.resistance" :key="l.price"><p class="num" x-text="fmt(l.price) + '  (' + l.touches + '×)'"></p></template>
                            <p x-show="!tech.levels.resistance.length" class="t-muted">—</p>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Latest commentary --}}
            <div class="card">
                <div class="card-h"><h2 class="card-t flex items-center gap-2"><x-icon name="message" class="h-4 w-4 text-brand-600"/> Latest 5-min read</h2>
                    <span class="text-[11px] t-muted" x-text="comments[0] ? comments[0].date + ' · ' + comments[0].time + '–' + comments[0].close_time : ''"></span></div>
                <div class="card-b text-sm leading-relaxed">
                    <template x-if="comments[0]">
                        <div>
                            <span class="mb-2 capitalize" :class="comments[0].bias === 'bullish' ? 'chip-up' : comments[0].bias === 'bearish' ? 'chip-down' : 'chip-flat'" x-text="comments[0].bias"></span>
                            <p class="mt-2" x-text="comments[0].body"></p>
                        </div>
                    </template>
                    <p x-show="!comments.length" class="t-muted" x-text="commentaryState?.market?.state === 'open' ? 'Writing the commentary for the latest 5-minute candle — it appears here within a minute.' : 'No commentary yet. It is written after every 5-minute candle closes, 09:20–15:30 IST on trading days.'"></p>
                </div>
            </div>
        </div>
    </section>

    {{-- ============ Total OI change: today and last hour ============ --}}
    <section class="card">
        <div class="card-h">
            <h2 class="card-t">Open interest change — Nifty options</h2>
            <span class="text-[11px] t-muted" x-text="opt ? 'Expiry ' + (opt.expiry || '—') + ' · all strikes' : ''"></span>
        </div>
        <div class="grid divide-y divide-slate-100 dark:divide-white/5 md:grid-cols-2 md:divide-x md:divide-y-0">
            <template x-for="p in [
                { key: 'day', title: 'Today', sub: 'vs previous day close', ce: opt?.total_ce_oich, pe: opt?.total_pe_oich, ready: !!opt },
                { key: 'hour', title: 'Last 1 hour', sub: opt?.hour ? (opt.hour.partial ? 'since ' + opt.hour.since + ' (' + opt.hour.minutes + ' min — full hour not recorded yet)' : 'since ' + opt.hour.since) : '', ce: opt?.hour?.ce_change, pe: opt?.hour?.pe_change, ready: !!opt?.hour },
            ]" :key="p.key">
                <div class="p-4">
                    <div class="flex items-baseline justify-between gap-2">
                        <p class="text-sm font-semibold" x-text="p.title"></p>
                        <p class="text-[11px] t-muted" x-text="p.sub"></p>
                    </div>
                    <template x-if="p.ready">
                        <div>
                            <div class="mt-3 grid grid-cols-2 gap-3">
                                <div class="rounded-xl bg-red-50 p-3 dark:bg-red-500/10">
                                    <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Call OI change</p>
                                    <p class="num mt-1 text-2xl font-bold" x-text="(p.ce > 0 ? '+' : '') + compact(p.ce)"></p>
                                </div>
                                <div class="rounded-xl bg-brand-50 p-3 dark:bg-brand-500/10">
                                    <p class="text-[11px] font-semibold uppercase tracking-wider t-muted">Put OI change</p>
                                    <p class="num mt-1 text-2xl font-bold" x-text="(p.pe > 0 ? '+' : '') + compact(p.pe)"></p>
                                </div>
                            </div>
                            <div class="mt-3">
                                <div class="flex h-2 overflow-hidden rounded-full bg-red-500" :title="'Share of total OI change: puts ' + oiBar(p.ce, p.pe) + '%, calls ' + (100 - oiBar(p.ce, p.pe)) + '%'">
                                    <div class="h-2 bg-brand-600" :style="`width:${oiBar(p.ce, p.pe)}%`"></div>
                                </div>
                                <div class="mt-1 flex justify-between text-[10px] t-muted"><span x-text="'Puts ' + oiBar(p.ce, p.pe) + '%'"></span><span x-text="'Calls ' + (100 - oiBar(p.ce, p.pe)) + '%'"></span></div>
                            </div>
                            <p class="mt-2 text-xs font-semibold" :class="oiRead(p.ce, p.pe).tone === 'bullish' ? 't-up' : oiRead(p.ce, p.pe).tone === 'bearish' ? 't-down' : 't-muted'" x-text="oiRead(p.ce, p.pe).text"></p>
                        </div>
                    </template>
                    <template x-if="!p.ready">
                        <p class="mt-3 text-sm t-muted" x-text="p.key === 'day' ? (err.opt || 'Loading option chain…') : 'Collecting readings — the 1-hour change appears about 10 minutes after the market opens and fills to a full hour by 10:15.'"></p>
                    </template>
                </div>
            </template>
        </div>
        <p class="border-t border-slate-100 px-4 py-2 text-[11px] t-muted dark:border-white/5">OI is in quantity (contracts × lot size). Rising put OI usually means put writers expect support; rising call OI means call writers expect a ceiling.</p>
    </section>

    {{-- ============ Options & OI ============ --}}
    <section id="options" class="grid scroll-mt-20 gap-6 xl:grid-cols-3">
        <div class="card">
            <div class="card-h"><h2 class="card-t">Options sentiment</h2><span class="text-[11px] t-muted" x-text="opt ? 'Expiry ' + (opt.expiry || '—') + ' · ' + (opt.source || '') : ''"></span></div>
            <div class="card-b space-y-5">
                <template x-if="opt">
                    <div class="space-y-5">
                        <div>
                            <div class="flex items-end justify-between">
                                <div><p class="text-[11px] t-muted">Put–Call Ratio</p><p class="num text-3xl font-bold" x-text="fmt(opt.pcr)"></p></div>
                                <div class="text-right"><p class="text-[11px] t-muted">PCR of today's OI change</p><p class="num text-lg font-semibold" x-text="fmt(opt.pcr_change)"></p></div>
                            </div>
                            <div class="relative mt-3 h-2.5 rounded-full bg-gradient-to-r from-red-500 via-slate-300 to-brand-600 dark:via-slate-600">
                                <span class="absolute -top-1 h-4.5 w-1.5 -translate-x-1/2 rounded-full bg-slate-900 ring-2 ring-white dark:bg-white dark:ring-ink-800" style="height:18px" :style="`left:${pcrPos}%`"></span>
                            </div>
                            <div class="mt-1 flex justify-between text-[10px] t-muted"><span>Bearish &lt;0.8</span><span>Neutral</span><span>Bullish &gt;1.2</span></div>
                        </div>
                        <div class="grid grid-cols-2 gap-3 text-sm">
                            <div class="rounded-xl bg-slate-50 p-3 dark:bg-white/5"><p class="text-[11px] t-muted">Max pain</p><p class="num text-lg font-bold" x-text="fmt(opt.max_pain, 0)"></p></div>
                            <div class="rounded-xl bg-slate-50 p-3 dark:bg-white/5"><p class="text-[11px] t-muted">ATM strike</p><p class="num text-lg font-bold" x-text="fmt(opt.atm, 0)"></p></div>
                            <div class="rounded-xl bg-red-50 p-3 dark:bg-red-500/10"><p class="text-[11px] t-muted">Total call OI</p><p class="num font-bold" x-text="compact(opt.total_ce_oi)"></p><p class="num text-[11px]" :class="tone(opt.total_ce_oich)" x-text="'Δ ' + compact(opt.total_ce_oich)"></p></div>
                            <div class="rounded-xl bg-brand-50 p-3 dark:bg-brand-500/10"><p class="text-[11px] t-muted">Total put OI</p><p class="num font-bold" x-text="compact(opt.total_pe_oi)"></p><p class="num text-[11px]" :class="tone(opt.total_pe_oich)" x-text="'Δ ' + compact(opt.total_pe_oich)"></p></div>
                        </div>
                        <div class="grid grid-cols-2 gap-4 text-xs">
                            <div>
                                <p class="mb-1.5 font-semibold text-brand-700 dark:text-brand-300">OI support (put writers)</p>
                                <template x-for="s in opt.support" :key="s.strike"><div class="flex justify-between py-0.5"><span class="num font-semibold" x-text="s.strike"></span><span class="num t-muted" x-text="compact(s.oi)"></span></div></template>
                                <p class="mb-1.5 mt-3 font-semibold text-brand-700 dark:text-brand-300">Fresh put build-up</p>
                                <template x-for="s in opt.support_buildup" :key="'b'+s.strike"><div class="flex justify-between py-0.5"><span class="num font-semibold" x-text="s.strike"></span><span class="num" :class="tone(s.oi)" x-text="compact(s.oi)"></span></div></template>
                            </div>
                            <div>
                                <p class="mb-1.5 font-semibold text-red-600">OI resistance (call writers)</p>
                                <template x-for="s in opt.resistance" :key="s.strike"><div class="flex justify-between py-0.5"><span class="num font-semibold" x-text="s.strike"></span><span class="num t-muted" x-text="compact(s.oi)"></span></div></template>
                                <p class="mb-1.5 mt-3 font-semibold text-red-600">Fresh call build-up</p>
                                <template x-for="s in opt.resistance_buildup" :key="'r'+s.strike"><div class="flex justify-between py-0.5"><span class="num font-semibold" x-text="s.strike"></span><span class="num" :class="tone(s.oi)" x-text="compact(s.oi)"></span></div></template>
                            </div>
                        </div>
                    </div>
                </template>
                <template x-if="!opt">
                    <div><p class="text-sm t-muted" x-text="err.opt || 'Loading option chain…'"></p><div class="mt-3 space-y-2" x-show="!err.opt"><div class="skeleton h-8 w-24"></div><div class="skeleton h-3 w-full"></div></div></div>
                </template>
            </div>
        </div>

        <div class="card xl:col-span-2">
            <div class="card-h"><h2 class="card-t">Open interest &amp; OI change by strike</h2>
                <div class="flex items-center gap-3 text-[11px]"><span class="flex items-center gap-1"><span class="h-2 w-3 rounded bg-red-500"></span>Calls</span><span class="flex items-center gap-1"><span class="h-2 w-3 rounded bg-brand-600"></span>Puts</span></div></div>
            <div class="overflow-x-auto scroll-thin">
                <table class="tbl min-w-[640px]">
                    <thead><tr>
                        <th class="text-right">Call OI Δ</th><th class="w-[28%] text-right">Call OI</th><th class="text-center">Strike</th><th class="w-[28%]">Put OI</th><th>Put OI Δ</th>
                    </tr></thead>
                    <tbody>
                    <template x-for="r in (opt?.strikes || [])" :key="r.strike">
                        <tr :class="r.strike === opt.atm ? 'bg-amber-50/70 dark:bg-amber-500/10' : ''">
                            <td class="num whitespace-nowrap text-right text-xs" :class="tone(r.ce_oich)" x-text="compact(r.ce_oich)"></td>
                            <td>
                                <div class="flex items-center gap-2">
                                    <span class="num whitespace-nowrap text-xs t-muted" x-text="compact(r.ce_oi)"></span>
                                    <div class="flex flex-1 justify-end"><div class="h-3 rounded-l bg-red-500/80" :style="`width:${Math.max(2, r.ce_oi / oiMax() * 100)}%`"></div></div>
                                </div>
                            </td>
                            <td class="num text-center font-semibold" :class="r.strike === opt.max_pain ? 'text-purple-600' : ''">
                                <span x-text="r.strike"></span><span x-show="r.strike === opt.atm" class="ml-1 text-[9px] font-bold text-amber-600">ATM</span><span x-show="r.strike === opt.max_pain" class="ml-1 text-[9px] font-bold text-purple-600">MP</span>
                            </td>
                            <td>
                                <div class="flex items-center gap-2">
                                    <div class="flex-1"><div class="h-3 rounded-r bg-brand-600/80" :style="`width:${Math.max(2, r.pe_oi / oiMax() * 100)}%`"></div></div>
                                    <span class="num whitespace-nowrap text-xs t-muted" x-text="compact(r.pe_oi)"></span>
                                </div>
                            </td>
                            <td class="num whitespace-nowrap text-xs" :class="tone(r.pe_oich)" x-text="compact(r.pe_oich)"></td>
                        </tr>
                    </template>
                    </tbody>
                </table>
                <p x-show="!opt" class="p-6 text-center text-sm t-muted">Waiting for option-chain data…</p>
            </div>
            <p class="border-t border-slate-100 px-4 py-2 text-[11px] t-muted dark:border-white/5">Rising put OI below spot often acts as support; rising call OI above spot as resistance. OI is in quantity (contracts × lot size).</p>
        </div>
    </section>

    {{-- ============ Heavyweights + order flow ============ --}}
    <section class="grid gap-6 xl:grid-cols-2">
        <div class="card">
            <div class="card-h"><h2 class="card-t">Top 10 Nifty heavyweights</h2>
                <span class="text-[11px] t-muted">Net impact <span class="num font-bold" :class="tone(snap?.heavyweight_breadth?.points)" x-text="snap ? signed(snap.heavyweight_breadth.points, 1) + ' pts' : ''"></span></span></div>
            <table class="tbl">
                <thead><tr><th>Stock</th><th class="text-right">LTP</th><th class="text-right">Change</th><th class="text-right">Weight</th><th class="w-1/4">Index impact</th></tr></thead>
                <tbody>
                <template x-for="h in (snap?.heavyweights || [])" :key="h.symbol">
                    <tr>
                        <td><p class="font-semibold" x-text="h.symbol"></p><p class="text-[11px] t-muted" x-text="h.name"></p></td>
                        <td class="num text-right" x-text="fmt(h.lp)"></td>
                        <td class="text-right"><span :class="chip(h.chp)" x-text="pct(h.chp)"></span></td>
                        <td class="num text-right text-xs t-muted" x-text="fmt(h.weight, 1) + '%'"></td>
                        <td>
                            <div class="flex items-center gap-2">
                                <div class="relative h-2 flex-1 rounded-full bg-slate-100 dark:bg-white/5">
                                    <div class="absolute top-0 h-2 rounded-full" :class="h.points >= 0 ? 'left-1/2 bg-emerald-500' : 'right-1/2 bg-red-500'" :style="`width:${Math.min(50, Math.abs(h.points || 0) * 2)}%`"></div>
                                </div>
                                <span class="num w-10 text-right text-[11px]" :class="tone(h.points)" x-text="h.points === null ? '—' : signed(h.points, 1)"></span>
                            </div>
                        </td>
                    </tr>
                </template>
                </tbody>
            </table>
            <p x-show="!snap" class="p-6 text-center text-sm t-muted">Loading…</p>
        </div>

        <div id="flow" class="card scroll-mt-20">
            <div class="card-h"><h2 class="card-t">Nifty futures order flow &amp; big orders</h2><span class="text-[11px] t-muted" x-text="snap?.orderflow?.symbol || ''"></span></div>
            <template x-if="snap?.orderflow">
                <div class="card-b space-y-5">
                    <div>
                        <div class="mb-1 flex justify-between text-xs font-semibold"><span class="t-up">Buyers <span class="num" x-text="compact(snap.orderflow.total_buy_qty)"></span></span><span class="t-down">Sellers <span class="num" x-text="compact(snap.orderflow.total_sell_qty)"></span></span></div>
                        <div class="flex h-3 overflow-hidden rounded-full bg-red-500"><div class="h-3 bg-emerald-500 transition-all" :style="`width:${snap.orderflow.buy_pct ?? 50}%`"></div></div>
                        <p class="mt-1 text-[11px] t-muted">Pending order quantity in the book: <span class="num font-semibold" x-text="(snap.orderflow.buy_pct ?? '—') + '% buy side'"></span></p>
                    </div>
                    <div class="grid grid-cols-2 gap-4 text-xs">
                        <div>
                            <p class="mb-1 font-semibold t-up">Bids</p>
                            <template x-for="b in snap.orderflow.bids" :key="'b'+b.price"><div class="flex justify-between py-0.5" :class="b.qty >= snap.orderflow.threshold ? 'font-bold text-emerald-600' : ''"><span class="num" x-text="fmt(b.price)"></span><span class="num" x-text="compact(b.qty)"></span></div></template>
                        </div>
                        <div>
                            <p class="mb-1 font-semibold t-down">Asks</p>
                            <template x-for="a in snap.orderflow.asks" :key="'a'+a.price"><div class="flex justify-between py-0.5" :class="a.qty >= snap.orderflow.threshold ? 'font-bold text-red-600' : ''"><span class="num" x-text="fmt(a.price)"></span><span class="num" x-text="compact(a.qty)"></span></div></template>
                        </div>
                    </div>
                    <div>
                        <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider t-muted">Big trades today (≥ <span x-text="compact(snap.orderflow.threshold)"></span> qty)</p>
                        <div class="max-h-44 space-y-1 overflow-y-auto scroll-thin">
                            <template x-for="t in snap.orderflow.big_trades" :key="t.time + t.qty">
                                <div class="flex items-center justify-between rounded-lg px-2 py-1 text-xs" :class="t.side === 'buy' ? 'bg-emerald-50 dark:bg-emerald-500/10' : t.side === 'sell' ? 'bg-red-50 dark:bg-red-500/10' : 'bg-slate-50 dark:bg-white/5'">
                                    <span class="num t-muted" x-text="t.time"></span>
                                    <span class="font-semibold uppercase" :class="t.side === 'buy' ? 't-up' : t.side === 'sell' ? 't-down' : ''" x-text="t.side"></span>
                                    <span class="num" x-text="t.lots + ' lots'"></span>
                                    <span class="num font-semibold" x-text="'@ ' + fmt(t.price)"></span>
                                </div>
                            </template>
                            <p x-show="!snap.orderflow.big_trades.length" class="text-xs t-muted">No large prints detected yet.</p>
                        </div>
                    </div>
                </div>
            </template>
            <template x-if="snap && !snap.orderflow">
                <div class="card-b text-sm t-muted">Order-book depth and big orders need the live Fyers feed. Ask your admin to connect Fyers in Admin → Settings.</div>
            </template>
            <template x-if="tech?.delta">
                <div class="border-t border-slate-100 px-4 py-3 text-xs dark:border-white/5">
                    <p class="mb-1 font-semibold">Intraday volume delta (estimate)</p>
                    <div class="flex h-10 items-center gap-px">
                        <template x-for="d in tech.delta.series" :key="d.time">
                            <div class="flex h-full flex-1 flex-col justify-center"><div :class="d.value >= 0 ? 'self-end bg-emerald-500' : 'bg-red-500'" class="w-full rounded-sm" :style="`height:${Math.max(4, Math.abs(d.value) / Math.max(...tech.delta.series.map(x => Math.abs(x.value)), 1) * 100)}%`"></div></div>
                        </template>
                    </div>
                    <p class="mt-1 t-muted">Up-candle volume <span class="num t-up" x-text="compact(tech.delta.buy)"></span> vs down-candle <span class="num t-down" x-text="compact(tech.delta.sell)"></span> · net <span class="num font-semibold" :class="tone(tech.delta.net)" x-text="compact(tech.delta.net)"></span></p>
                </div>
            </template>
        </div>
    </section>

    {{-- ============ Commentary, FII/DII, Global ============ --}}
    <section class="grid gap-6 xl:grid-cols-3">
        <div id="commentary" class="card scroll-mt-20 xl:col-span-1">
            <div class="card-h"><h2 class="card-t">5-minute commentary</h2><span class="chip-blue">Auto · every candle</span></div>
            <ol class="max-h-[520px] space-y-0 overflow-y-auto scroll-thin">
                <template x-for="c in comments" :key="c.id">
                    <li class="relative border-b border-slate-100 py-3 pl-8 pr-4 text-sm dark:border-white/5">
                        <span class="absolute left-3 top-4 h-2.5 w-2.5 rounded-full" :class="c.bias === 'bullish' ? 'bg-emerald-500' : c.bias === 'bearish' ? 'bg-red-500' : 'bg-slate-400'"></span>
                        <div class="flex items-center justify-between text-[11px]"><span class="font-semibold" x-text="c.time + '–' + c.close_time"></span><span class="num t-muted" x-text="fmt(c.price) + (c.change_pct !== null ? ' (' + pct(c.change_pct) + ')' : '')"></span></div>
                        <p class="mt-1 leading-relaxed text-slate-700 dark:text-slate-300" x-text="c.body"></p>
                    </li>
                </template>
                <li x-show="!comments.length" class="p-6 text-center text-sm t-muted" x-text="commentaryState?.market?.state === 'open' ? 'Writing the first commentary — check back in a minute.' : 'No commentary yet.'"></li>
            </ol>
        </div>

        <div id="fii" class="card scroll-mt-20">
            <div class="card-h"><h2 class="card-t">FII / DII cash activity</h2><span class="text-[11px] t-muted" x-text="fii?.[0]?.date || ''"></span></div>
            <div class="card-b space-y-4">
                <template x-for="cat in ['FII', 'DII']" :key="cat">
                    <div x-show="fiiRow(cat)" class="rounded-xl border border-slate-100 p-4 dark:border-white/5">
                        <div class="flex items-center justify-between">
                            <p class="font-semibold" x-text="cat === 'FII' ? 'FII / FPI' : 'DII'"></p>
                            <p class="num text-xl font-bold" :class="tone(fiiNet(cat))" x-text="'₹' + signed(fiiNet(cat), 0) + ' Cr'"></p>
                        </div>
                        <div class="mt-2 grid grid-cols-2 gap-2 text-xs">
                            <p>Buy <span class="num font-semibold" x-text="'₹' + fmt(fiiRow(cat)?.buy, 0)"></span></p>
                            <p class="text-right">Sell <span class="num font-semibold" x-text="'₹' + fmt(fiiRow(cat)?.sell, 0)"></span></p>
                        </div>
                    </div>
                </template>
                <p x-show="!fii" class="text-sm t-muted" x-text="err.fii || 'Loading NSE data…'"></p>
                <p class="text-[11px] t-muted">Provisional cash-market figures published by NSE after market hours (₹ crore).</p>
            </div>
        </div>

        <div class="card">
            <div class="card-h"><h2 class="card-t flex items-center gap-2"><x-icon name="globe" class="h-4 w-4 text-brand-600"/> Global cues &amp; macro</h2></div>
            <table class="tbl">
                <tbody>
                <template x-for="g in [...Object.values(snap?.global || {}), ...Object.entries(snap?.macro || {}).filter(([k]) => !['crude','usdinr'].includes(k)).map(([,v]) => v)]" :key="g.symbol">
                    <tr>
                        <td class="font-medium" x-text="g.label"></td>
                        <td class="num text-right" x-text="fmt(g.lp)"></td>
                        <td class="text-right"><span :class="chip(g.chp)" x-text="pct(g.chp)"></span></td>
                    </tr>
                </template>
                </tbody>
            </table>
            <p x-show="!snap" class="p-6 text-center text-sm t-muted">Loading…</p>
            <p class="border-t border-slate-100 px-4 py-2 text-[11px] t-muted dark:border-white/5">US futures and Asian markets hint at the opening gap; a stronger dollar and higher US yields usually weigh on FII flows.</p>
        </div>
    </section>

    {{-- ============ News + Market voices ============ --}}
    <section class="grid gap-6 xl:grid-cols-3">
        <div id="news" class="card scroll-mt-20 xl:col-span-2">
            <div class="card-h">
                <h2 class="card-t">Market &amp; geopolitical news</h2>
                <div class="flex gap-1 text-xs">
                    <template x-for="[k, l] in [['all','All'],['market','Market'],['global','Global']]" :key="k">
                        <button @click="newsTab = k" class="rounded-lg px-2.5 py-1 font-semibold" :class="newsTab === k ? 'bg-brand-600 text-white' : 't-muted hover:bg-slate-100 dark:hover:bg-white/5'" x-text="l"></button>
                    </template>
                </div>
            </div>
            <ul class="max-h-[560px] divide-y divide-slate-100 overflow-y-auto scroll-thin dark:divide-white/5">
                <template x-for="n in filteredNews" :key="n.link">
                    <li>
                        <a :href="n.link" target="_blank" rel="noopener noreferrer nofollow" class="flex gap-3 px-4 py-3 hover:bg-slate-50 dark:hover:bg-white/5">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full" :class="n.sentiment === 'positive' ? 'bg-emerald-500' : n.sentiment === 'negative' ? 'bg-red-500' : 'bg-slate-300 dark:bg-slate-600'" :title="n.sentiment"></span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-medium leading-snug" x-text="n.title"></span>
                                <span class="mt-0.5 block text-[11px] t-muted"><span x-text="n.source"></span> · <span x-text="n.ago || n.published"></span></span>
                            </span>
                        </a>
                    </li>
                </template>
                <li x-show="!news.length" class="p-6 text-center text-sm t-muted" x-text="err.news || 'Loading headlines…'"></li>
            </ul>
        </div>

        <div id="voices" class="card scroll-mt-20" x-data="{ h: '{{ $handles->first()?->handle }}' }">
            <div class="card-h"><h2 class="card-t">Market voices on X</h2></div>
            @if ($handles->isEmpty())
                <p class="card-b text-sm t-muted">No handles configured yet.</p>
            @else
                <div class="flex flex-wrap gap-1 border-b border-slate-100 px-3 py-2 dark:border-white/5">
                    @foreach ($handles as $hd)
                        <button @click="h = '{{ $hd->handle }}'; $nextTick(() => window.twttr?.widgets?.load($refs.tl))" class="rounded-lg px-2 py-1 text-xs font-semibold" :class="h === '{{ $hd->handle }}' ? 'bg-brand-600 text-white' : 't-muted hover:bg-slate-100 dark:hover:bg-white/5'">{{ $hd->display_name ?: '@'.$hd->handle }}</button>
                    @endforeach
                </div>
                <div x-ref="tl" class="max-h-[520px] overflow-y-auto p-3 scroll-thin">
                    @foreach ($handles as $hd)
                        <template x-if="h === '{{ $hd->handle }}'">
                            <div x-init="$nextTick(() => window.twttr?.widgets?.load($el))">
                                <a class="twitter-timeline" data-height="500" data-dnt="true" data-chrome="noheader nofooter transparent" :data-theme="document.documentElement.classList.contains('dark') ? 'dark' : 'light'" href="https://twitter.com/{{ $hd->handle }}">Posts by {{ '@'.$hd->handle }}</a>
                                <a href="https://x.com/{{ $hd->handle }}" target="_blank" rel="noopener" class="mt-2 block text-center text-xs font-semibold text-brand-600 hover:underline">Open {{ '@'.$hd->handle }} on X →</a>
                            </div>
                        </template>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <p class="text-center text-[11px] t-muted">Last update <span class="num" x-text="snap?.updated_at || '—'"></span> IST · source <span x-text="snap?.source === 'fyers' ? 'Fyers (live)' : 'free feeds (delayed)'"></span> · refreshes every {{ $refresh }}s</p>
</div>
@endsection

@push('scripts')
    <script async src="https://platform.twitter.com/widgets.js" charset="utf-8"></script>
@endpush
