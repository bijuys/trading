@extends('layouts.app')
@section('title', 'Nifty terminal')
@section('header_extra')
    <a href="{{ route('dashboard') }}" class="btn-ghost btn-sm hidden sm:inline-flex">Classic view</a>
@endsection
@section('content')
<div x-data="terminal({
        refresh: {{ $refresh }},
        urls: {
            snapshot: '{{ route('api.market.snapshot') }}',
            options: '{{ route('api.market.options') }}',
            news: '{{ route('api.market.news') }}',
            fii: '{{ route('api.market.fiidii') }}',
            commentary: '{{ route('api.market.commentary') }}',
            minis: '{{ route('api.market.minis') }}',
            pulse: '{{ route('api.market.pulse') }}',
            breadth: '{{ route('api.market.breadth') }}',
        }
    })" class="-mx-2 -my-3 space-y-2 sm:-mx-3">

    {{-- ===== Status bar ===== --}}
    <section class="tp" aria-label="Status">
        <div class="flex items-stretch overflow-x-auto scroll-thin">
            <div class="flex shrink-0 items-center gap-2 border-r border-slate-100 px-2.5 py-2 dark:border-white/5">
                <span class="relative flex h-2.5 w-2.5"><span class="absolute inline-flex h-full w-full animate-ping rounded-full opacity-70" :class="snap?.market?.state === 'open' ? 'bg-emerald-500' : 'bg-slate-400'"></span><span class="relative inline-flex h-2.5 w-2.5 rounded-full" :class="snap?.market?.state === 'open' ? 'bg-emerald-500' : 'bg-slate-400'"></span></span>
                <div>
                    <p class="font-mono text-xs font-bold tracking-wider">TRADINGWISE /// NIFTY</p>
                    <p class="tp-k" x-text="(snap?.market?.label || '{{ $market['label'] ?? '' }}') + ' · ' + (snap?.source === 'fyers' ? 'Fyers live' : 'delayed')"></p>
                </div>
            </div>
            @foreach ([['nifty', 'Nifty 50'], ['banknifty', 'Bank Nifty'], ['nifty_fut', 'Nifty fut'], ['vix', 'India VIX']] as [$k, $label])
                <div class="shrink-0 border-r border-slate-100 px-2.5 py-2 transition-colors duration-500 dark:border-white/5" :class="flash['{{ $k }}']">
                    <p class="tp-k">{{ $label }} · since open</p>
                    <p class="num flex items-baseline gap-2 text-sm font-bold"><span x-text="q('{{ $k }}') ? fmt(q('{{ $k }}').lp) : '—'"></span>
                        <span class="text-[11px]" :class="{{ $k === 'vix' ? "tone(-(q('vix')?.chp ?? 0))" : "tone(q('$k')?.chp)" }}" x-text="q('{{ $k }}') ? pct(q('{{ $k }}').chp) : ''"></span></p>
                </div>
            @endforeach
            <div class="shrink-0 border-r border-slate-100 px-2.5 py-2 dark:border-white/5">
                <p class="tp-k">Premium · PCR · Max pain</p>
                <p class="num text-sm font-bold"><span :class="tone(snap?.futures_premium)" x-text="snap?.futures_premium != null ? signed(snap.futures_premium, 1) : '—'"></span> · <span x-text="opt ? fmt(opt.pcr) : '—'"></span> · <span x-text="opt ? fmt(opt.max_pain, 0) : '—'"></span></p>
            </div>
            <div class="shrink-0 border-r border-slate-100 px-2.5 py-2 dark:border-white/5">
                <p class="tp-k">My P&amp;L today</p>
                <p class="num text-sm font-bold {{ $todayPnl > 0 ? 't-up' : ($todayPnl < 0 ? 't-down' : '') }}">{{ $todayPnl === null ? '—' : ($todayPnl >= 0 ? '+' : '−').'₹'.number_format(abs($todayPnl), 0) }}</p>
            </div>
            <div class="ml-auto shrink-0 px-3 py-1.5 text-right">
                <p class="num text-lg font-bold leading-tight tracking-tight" x-text="clock"></p>
                <p class="tp-k">IST · {{ now('Asia/Kolkata')->format('d M') }}</p>
            </div>
        </div>
        {{-- scrolling tape of every instrument, measured from today's open --}}
        <div class="tw-marquee border-t border-slate-100 py-1 font-mono text-[11px] dark:border-white/5" x-data="{ on: true, dur: 60 }">
            <div class="tw-marquee-track is-moving" style="--tw-marquee-dur: 70s">
                @foreach ([0, 1] as $copy)
                    <span class="tw-marquee-item flex gap-6 pl-6" @if ($copy) aria-hidden="true" @endif>
                        <template x-for="m in (minis?.items || [])" :key="'{{ $copy }}' + m.key">
                            <span class="whitespace-nowrap"><span class="font-semibold" x-text="m.label"></span> <span x-text="m.lp != null ? fmt(m.lp) : ''"></span> <span :class="tone(m.chp)" x-text="m.chp == null ? '' : (m.chp >= 0 ? '▲' : '▼') + Math.abs(m.chp).toFixed(2) + '%'"></span></span>
                        </template>
                        <template x-for="h in (snap?.heavyweights || []).slice(5)" :key="'{{ $copy }}h' + h.symbol">
                            <span class="whitespace-nowrap"><span class="font-semibold" x-text="h.symbol"></span> <span x-text="fmt(h.lp)"></span> <span :class="tone(h.chp)" x-text="h.chp == null ? '' : (h.chp >= 0 ? '▲' : '▼') + Math.abs(h.chp).toFixed(2) + '%'"></span></span>
                        </template>
                        <span class="whitespace-nowrap t-muted" x-show="snap?.macro?.crude">CRUDE <span x-text="fmt(snap?.macro?.crude?.lp)"></span></span>
                        <span class="whitespace-nowrap t-muted" x-show="snap?.macro?.usdinr">USDINR <span x-text="fmt(snap?.macro?.usdinr?.lp, 3)"></span></span>
                    </span>
                @endforeach
            </div>
        </div>
    </section>

    <div class="grid gap-2 lg:grid-cols-2 xl:grid-cols-12">

        {{-- ===== Signal board ===== --}}
        <section class="tp xl:col-span-3">
            <div class="tp-h"><span class="tp-t">Signal board</span><span class="tp-s">/ live pulse</span><span class="tp-m" x-text="pulse?.time || ''"></span></div>
            <div class="tp-b space-y-1.5">
                <div class="mb-2 flex items-center gap-2">
                    <span class="rounded px-2 py-0.5 text-sm font-bold" :class="ps(pulse?.verdict?.state).chip" x-text="pulse?.verdict?.label || 'Reading…'"></span>
                    <div class="relative h-1.5 flex-1 rounded-full bg-gradient-to-r from-red-400/70 via-slate-200 to-blue-500/70 dark:via-white/10">
                        <span class="absolute top-1/2 h-3 w-3 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-slate-900 transition-all duration-700 dark:border-ink-800 dark:bg-white" :style="`left:${50 + (pulse?.verdict?.score ?? 0) * 50}%`"></span>
                    </div>
                </div>
                <p class="mb-2 text-xs leading-snug" x-text="pulse?.verdict?.summary || ''"></p>
                <template x-for="[k, tag] in [['aggression','Flow'],['momentum','Volume'],['strength','Strength'],['levels','Levels'],['confirmation','Breadth'],['premium','Premium'],['buildup','OI build-up'],['vwap','VWAP'],['rejection','Wicks']]" :key="k">
                    <div class="flex items-start gap-2 rounded-md px-1.5 py-1 transition-colors duration-500" :class="pulse?.[k]?.state === 'warn' ? 'bg-amber-50 dark:bg-amber-500/10' : ''" :title="pulse?.[k]?.detail || ''">
                        <span class="mt-1 h-2 w-2 shrink-0 rounded-full" :class="{ bull: 'bg-emerald-500', bear: 'bg-red-500', warn: 'bg-amber-500 animate-pulse', neutral: 'bg-slate-400', na: 'bg-slate-200 dark:bg-white/10' }[pulse?.[k]?.state || 'na']"></span>
                        <span class="tp-k w-20 shrink-0 pt-0.5" x-text="tag"></span>
                        <span class="text-xs font-semibold leading-snug" :class="ps(pulse?.[k]?.state).text" x-text="pulse?.[k]?.headline || '…'"></span>
                    </div>
                </template>
            </div>
        </section>

        {{-- ===== Chart ===== --}}
        <section class="tp lg:col-span-2 xl:col-span-6" x-data="liveChart({ url: '{{ route('api.market.technicals') }}', refresh: {{ $refresh }} })">
            <div class="tp-h">
                <span class="tp-t">Nifty 50</span><span class="tp-s">/ price × time · order-flow heat · power trades</span>
                <div class="ml-auto flex items-center gap-0.5">
                    <template x-for="t in [1,3,5,15,60]" :key="t">
                        <button @click="setTf(t)" class="rounded px-1.5 py-0.5 font-mono text-[10px] font-semibold" :class="tf === t ? 'bg-brand-600 text-white' : 'text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5'" x-text="t === 60 ? '1h' : t + 'm'"></button>
                    </template>
                </div>
            </div>
            <div class="relative flex-1">
                @include('dashboard._flow_badge')
                <div x-ref="chart" class="h-[460px] w-full xl:h-full xl:min-h-[460px]"></div>
                <div x-show="loading" class="absolute inset-0 flex items-center justify-center text-sm t-muted">Loading chart…</div>
                <div x-show="error && !loading" x-cloak class="absolute inset-x-4 top-4 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700 dark:bg-red-500/10 dark:text-red-300" x-text="error"></div>
            </div>
        </section>

        {{-- ===== Volume at price ===== --}}
        <section class="tp xl:col-span-3">
            <div class="tp-h"><span class="tp-t">Volume at price</span><span class="tp-s">/ Nifty fut</span><span class="tp-m" x-text="vap ? 'band ' + vap.bw : ''"></span></div>
            <div class="tp-b">
                <template x-if="vap">
                    <div>
                        <div class="mb-2 flex items-end justify-between">
                            <div><p class="tp-k">Point of control</p><p class="num text-xl font-bold" x-text="fmt(vap.poc.p + vap.bw / 2, 0)"></p></div>
                            <div class="text-right"><p class="tp-k">Session volume</p><p class="num text-sm font-semibold" x-text="vshort(vap.total)"></p></div>
                        </div>
                        <div class="space-y-px">
                            <template x-for="r in vap.rows" :key="r.p">
                                <div class="flex items-center gap-1.5 font-mono text-[10px]" :class="r.p === vap.lastBand ? 'font-bold' : ''">
                                    <span class="w-12 shrink-0 text-right" :class="r.p === vap.lastBand ? 'text-brand-700 dark:text-brand-300' : 't-muted'" x-text="fmt(r.p, 0)"></span>
                                    <div class="relative flex h-3 flex-1">
                                        <span class="tw-grow h-full rounded-l-sm bg-red-500/70" :style="`width:${r.sell / vap.max * 100}%`"></span>
                                        <span class="tw-grow h-full rounded-r-sm bg-blue-600/70" :style="`width:${r.buy / vap.max * 100}%`"></span>
                                        <span x-show="r.p === vap.poc.p" class="absolute -right-0.5 top-0 h-3 w-0.5 bg-amber-500" title="Point of control"></span>
                                    </div>
                                    <span x-show="r.p === vap.lastBand" class="tw-cursor text-brand-600">◀</span>
                                </div>
                            </template>
                        </div>
                        <p class="mt-2 flex justify-between text-[10px] t-muted"><span><span class="mr-1 inline-block h-2 w-2 rounded-sm bg-red-500/70"></span>selling</span><span><span class="mr-1 inline-block h-2 w-2 rounded-sm bg-blue-600/70"></span>buying</span><span><span class="mr-1 inline-block h-2 w-0.5 bg-amber-500"></span>busiest price</span></p>
                    </div>
                </template>
                <p x-show="!vap" class="py-10 text-center text-xs t-muted">Needs Nifty futures candles (Fyers feed).</p>
            </div>
        </section>

        {{-- ===== Order book imbalance ===== --}}
        <section class="tp xl:col-span-3">
            <div class="tp-h"><span class="tp-t">Order book</span><span class="tp-s">/ who is waiting</span><span class="tp-m" x-text="snap?.orderflow?.symbol?.replace('NSE:', '') || ''"></span></div>
            <div class="tp-b">
                <template x-if="snap?.orderflow">
                    <div>
                        <div class="flex items-center gap-3">
                            <x-gauge :min="0" :max="100" value="snap?.orderflow?.buy_pct" size="h-16" label="Buy share of the order book"
                                     :zones="[[0, 40, 'stroke-red-500'], [40, 60, 'stroke-slate-300 dark:stroke-slate-600'], [60, 100, 'stroke-blue-600']]"/>
                            <div>
                                <p class="num text-2xl font-bold" :class="snap.orderflow.buy_pct >= 60 ? 'text-blue-600 dark:text-blue-400' : snap.orderflow.buy_pct <= 40 ? 't-down' : ''" x-text="(snap.orderflow.buy_pct ?? '—') + '%'"></p>
                                <p class="tp-k">buy side</p>
                            </div>
                        </div>
                        <div class="mt-2 grid grid-cols-2 gap-2 font-mono text-[10px]">
                            <div class="space-y-px">
                                <template x-for="b in snap.orderflow.bids" :key="'b' + b.price">
                                    <div class="relative flex justify-between px-1 py-0.5"><span class="tw-grow absolute inset-y-0 right-0 bg-blue-600/15" :style="`width:${Math.min(100, b.qty / snap.orderflow.threshold * 100)}%`"></span>
                                        <span class="relative" x-text="vshort(b.qty)"></span><span class="relative font-semibold text-blue-700 dark:text-blue-300" x-text="fmt(b.price)"></span></div>
                                </template>
                            </div>
                            <div class="space-y-px">
                                <template x-for="a in snap.orderflow.asks" :key="'a' + a.price">
                                    <div class="relative flex justify-between px-1 py-0.5"><span class="tw-grow absolute inset-y-0 left-0 bg-red-500/15" :style="`width:${Math.min(100, a.qty / snap.orderflow.threshold * 100)}%`"></span>
                                        <span class="relative font-semibold text-red-700 dark:text-red-300" x-text="fmt(a.price)"></span><span class="relative" x-text="vshort(a.qty)"></span></div>
                                </template>
                            </div>
                        </div>
                    </div>
                </template>
                <p x-show="!snap?.orderflow" class="py-10 text-center text-xs t-muted">Needs the Fyers feed.</p>
            </div>
        </section>

        {{-- ===== Footprint ===== --}}
        <section class="tp lg:col-span-2 xl:col-span-6">
            <div class="tp-h"><span class="tp-t">Footprint</span><span class="tp-s">/ buy − sell volume in each price band, last 8 candles</span><span class="tp-m">est.</span></div>
            <div class="tp-b overflow-x-auto">
                <template x-if="footprint">
                    <table class="w-full border-separate border-spacing-0.5 font-mono text-[10px]">
                        <thead><tr><th class="w-14"></th><template x-for="(t, i) in footprint.times" :key="t"><th class="pb-1 font-normal t-muted" x-text="t"></th></template></tr></thead>
                        <tbody>
                            <template x-for="(p, pi) in footprint.prices" :key="p">
                                <tr>
                                    <td class="pr-1 text-right" :class="p === footprint.lastBand ? 'font-bold text-brand-700 dark:text-brand-300' : 't-muted'" x-text="fmt(p, 0)"></td>
                                    <template x-for="(col, ci) in footprint.cells" :key="ci">
                                        <td class="h-5 min-w-[52px] rounded-sm px-1 text-center transition-colors duration-700"
                                            :class="[col[pi] === null ? 'bg-slate-50 dark:bg-white/[0.03]' : (Math.abs(col[pi]) / footprint.max > 0.5 ? 'font-bold text-white' : ''), col[pi] !== null && col[pi] === footprint.best ? 'ring-2 ring-amber-400' : '']"
                                            :style="cellStyle(col[pi], footprint.max)" x-text="col[pi] === null ? '·' : (col[pi] > 0 ? '+' : '−') + vshort(Math.abs(col[pi]))"></td>
                                    </template>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </template>
                <p x-show="!footprint" class="py-10 text-center text-xs t-muted">Needs Nifty futures candles (Fyers feed).</p>
                <p x-show="footprint" class="mt-1 text-[10px] t-muted">Blue = more buying, red = more selling in that price band; the ringed cell is the biggest imbalance. Estimated from 5-minute futures candles (where each candle closed in its range), not tick data.</p>
            </div>
        </section>

        {{-- ===== Cumulative volume delta ===== --}}
        <section class="tp xl:col-span-3">
            <div class="tp-h"><span class="tp-t">Delta · CVD</span><span class="tp-s">/ buy − sell</span><span class="tp-m">est.</span></div>
            <div class="tp-b">
                <template x-if="cvd">
                    <div>
                        <p class="tp-k">Net since open</p>
                        <p class="num text-2xl font-bold" :class="cvd.up ? 'text-blue-600 dark:text-blue-400' : 't-down'" x-text="(cvd.net >= 0 ? '+' : '−') + vshort(Math.abs(cvd.net))"></p>
                        <svg viewBox="0 0 300 90" preserveAspectRatio="none" class="mt-1 h-24 w-full" role="img" aria-label="Cumulative volume delta since the open">
                            <line x1="0" x2="300" :y1="cvd.zeroY" :y2="cvd.zeroY" stroke="currentColor" class="text-slate-300 dark:text-slate-600" stroke-dasharray="3 3" vector-effect="non-scaling-stroke"/>
                            <path :d="cvd.area" :class="cvd.up ? 'fill-blue-600/15' : 'fill-red-600/15'"/>
                            <path :d="cvd.line" fill="none" stroke-width="2" vector-effect="non-scaling-stroke" :class="cvd.up ? 'stroke-blue-600' : 'stroke-red-600'"/>
                        </svg>
                        <div class="mt-2 grid grid-cols-2 gap-2 text-xs">
                            <div><p class="tp-k">Buy vol</p><p class="num font-semibold text-blue-600 dark:text-blue-400" x-text="vshort(cvd.buy)"></p></div>
                            <div class="text-right"><p class="tp-k">Sell vol</p><p class="num font-semibold t-down" x-text="vshort(cvd.sell)"></p></div>
                        </div>
                        <div class="mt-1 flex h-1.5 overflow-hidden rounded-full bg-red-500"><span class="tw-grow bg-blue-600" :style="`width:${cvd.share}%`"></span></div>
                        <p class="mt-1 text-[10px] t-muted" x-text="'Buy share ' + cvd.share.toFixed(1) + '%'"></p>
                    </div>
                </template>
                <p x-show="!cvd" class="py-10 text-center text-xs t-muted">Needs Nifty futures candles (Fyers feed).</p>
            </div>
        </section>

        {{-- ===== Option chain matrix ===== --}}
        <section class="tp lg:col-span-2 xl:col-span-5">
            <div class="tp-h"><span class="tp-t">Option chain</span><span class="tp-s">/ OI · change · premium around ATM</span><span class="tp-m" x-text="opt?.expiry || ''"></span></div>
            <div class="tp-b overflow-x-auto">
                <template x-if="chainRows.length">
                    <table class="w-full border-separate border-spacing-0.5 font-mono text-[10px]" x-data="{ get mx() { const r = chainRows; return { oi: Math.max(1, ...r.flatMap(x => [x.ce_oi, x.pe_oi])), ch: Math.max(1, ...r.flatMap(x => [Math.abs(x.ce_oich), Math.abs(x.pe_oich)])) }; } }">
                        <thead><tr class="t-muted"><th class="font-normal">CE OI</th><th class="font-normal">CE Δ</th><th class="font-normal">CE ₹</th><th class="font-semibold">Strike</th><th class="font-normal">PE ₹</th><th class="font-normal">PE Δ</th><th class="font-normal">PE OI</th></tr></thead>
                        <tbody>
                            <template x-for="r in chainRows" :key="r.strike">
                                <tr :class="r.strike === opt.atm ? 'font-bold' : ''">
                                    <td class="rounded-sm px-1 py-1 text-right transition-colors duration-700" :style="heat(r.ce_oi, mx.oi, 'red')" x-text="vshort(r.ce_oi)"></td>
                                    <td class="rounded-sm px-1 py-1 text-right transition-colors duration-700" :style="heat(r.ce_oich, mx.ch, r.ce_oich >= 0 ? 'red' : 'blue')" x-text="(r.ce_oich >= 0 ? '+' : '−') + vshort(Math.abs(r.ce_oich))"></td>
                                    <td class="px-1 py-1 text-right" x-text="fmt(r.ce_ltp, 1)"></td>
                                    <td class="rounded-sm px-1 py-1 text-center" :class="r.strike === opt.atm ? 'bg-brand-600 text-white' : (opt.max_pain === r.strike ? 'bg-amber-100 dark:bg-amber-500/20' : 'bg-slate-50 dark:bg-white/5')" x-text="fmt(r.strike, 0)"></td>
                                    <td class="px-1 py-1" x-text="fmt(r.pe_ltp, 1)"></td>
                                    <td class="rounded-sm px-1 py-1 transition-colors duration-700" :style="heat(r.pe_oich, mx.ch, r.pe_oich >= 0 ? 'blue' : 'red')" x-text="(r.pe_oich >= 0 ? '+' : '−') + vshort(Math.abs(r.pe_oich))"></td>
                                    <td class="rounded-sm px-1 py-1 transition-colors duration-700" :style="heat(r.pe_oi, mx.oi, 'blue')" x-text="vshort(r.pe_oi)"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </template>
                <p x-show="!chainRows.length" class="py-10 text-center text-xs t-muted">Option chain loading…</p>
                <p x-show="chainRows.length" class="mt-1 text-[10px] t-muted">Call OI (red, resistance) and put OI (blue, support); deeper colour = more contracts. Highlighted strike = ATM, amber = max pain.</p>
            </div>
        </section>

        {{-- ===== Pulse radar ===== --}}
        <section class="tp xl:col-span-4">
            <div class="tp-h"><span class="tp-t">Pulse radar</span><span class="tp-s">/ nine reads at a glance</span><span class="tp-m" :class="ps(pulse?.verdict?.state).text" x-text="pulse?.verdict?.label || ''"></span></div>
            <div class="tp-b flex items-center justify-center">
                <svg viewBox="-20 -10 240 220" class="h-64 w-full max-w-sm" role="img" :aria-label="'Pulse radar: ' + (pulse?.verdict?.label || 'loading')">
                    <polygon :points="ring(1)" fill="none" stroke="currentColor" class="text-slate-200 dark:text-white/10"/>
                    <polygon :points="ring(0.55)" fill="none" stroke="currentColor" stroke-dasharray="3 3" class="text-slate-300 dark:text-white/15"/>
                    <polygon :points="ring(0.12)" fill="none" stroke="currentColor" class="text-slate-200 dark:text-white/10"/>
                    @for ($i = 0; $i < 9; $i++)
                        @php $a = -M_PI / 2 + $i * 2 * M_PI / 9; @endphp
                        <line x1="100" y1="100" x2="{{ round(100 + cos($a) * 80, 1) }}" y2="{{ round(100 + sin($a) * 80, 1) }}" stroke="currentColor" class="text-slate-200 dark:text-white/10"/>
                    @endfor
                    {{-- sweep --}}
                    <g class="tw-sweep"><path d="M100,100 L100,20 A80,80 0 0,1 156.6,43.4 Z" class="fill-brand-500/10"/><line x1="100" y1="100" x2="100" y2="20" stroke="currentColor" class="text-brand-500/50"/></g>
                    <polygon :points="radarPoly" stroke-width="2" stroke-linejoin="round"
                             :class="pulse?.verdict?.state === 'bull' ? 'fill-blue-600/20 stroke-blue-600' : pulse?.verdict?.state === 'bear' ? 'fill-red-600/20 stroke-red-600' : 'fill-slate-400/20 stroke-slate-500'"/>
                    @foreach ([['Flow', 'aggression'], ['Volume', 'momentum'], ['Strength', 'strength'], ['Build-up', 'buildup'], ['Premium', 'premium'], ['VWAP', 'vwap'], ['Breadth', 'confirmation'], ['Levels', 'levels'], ['Wicks', 'rejection']] as $i => [$lab, $key])
                        @php $a = -M_PI / 2 + $i * 2 * M_PI / 9; @endphp
                        <circle :cx="radarPt({{ $i }}, (radarCur || radarTarget())[{{ $i }}])[0]" :cy="radarPt({{ $i }}, (radarCur || radarTarget())[{{ $i }}])[1]" r="3.5"
                                :class="{ bull: 'fill-emerald-500', bear: 'fill-red-500', warn: 'fill-amber-500', neutral: 'fill-slate-400', na: 'fill-slate-300' }[pulse?.{{ $key }}?.state || 'na']"/>
                        <text x="{{ round(100 + cos($a) * 96, 1) }}" y="{{ round(100 + sin($a) * 96 + 3, 1) }}" text-anchor="middle" class="fill-slate-500 font-mono text-[9px] uppercase dark:fill-slate-400">{{ $lab }}</text>
                    @endforeach
                    <text x="100" y="104" text-anchor="middle" class="fill-slate-400 font-mono text-[8px]">BEAR</text>
                </svg>
            </div>
            <p class="px-3 pb-2 text-[10px] t-muted">Each spoke is one read from the signal board: outer edge = bullish, centre = bearish, dashed ring = neutral. A big, round shape means everything agrees.</p>
        </section>

        {{-- ===== Breadth confirmation ===== --}}
        <section class="tp xl:col-span-3">
            <div class="tp-h"><span class="tp-t">Heavyweights</span><span class="tp-s">/ since open · volume</span><span class="tp-m" x-text="snap ? signed(snap.heavyweight_breadth.points, 1) + ' pts' : ''"></span></div>
            <div class="tp-b space-y-1">
                <template x-for="h in (snap?.heavyweights || [])" :key="h.symbol">
                    <div class="flex items-center gap-2 font-mono text-[10px]">
                        <span class="w-20 shrink-0 truncate font-semibold" x-text="h.symbol"></span>
                        <div class="relative h-2.5 flex-1 rounded-sm bg-slate-100 dark:bg-white/5">
                            <span class="absolute inset-y-0 left-1/2 w-px bg-slate-300 dark:bg-white/20"></span>
                            <span class="tw-grow absolute inset-y-0 rounded-sm" :class="(h.chp ?? 0) >= 0 ? 'left-1/2 bg-blue-600/80' : 'right-1/2 bg-red-500/80'" :style="`width:${Math.min(50, Math.abs(h.chp ?? 0) * 25)}%`"></span>
                        </div>
                        <span class="w-12 shrink-0 text-right" :class="tone(h.chp)" x-text="pct(h.chp)"></span>
                        <span class="w-9 shrink-0 text-right" :class="volLevel(vol('stk_' + h.symbol)).cls" x-text="vol('stk_' + h.symbol) ? ratio(vol('stk_' + h.symbol).rvol) : ''"></span>
                    </div>
                </template>
                <p x-show="snap" class="pt-1 text-[10px] t-muted" x-text="'Rising ' + (snap?.heavyweight_breadth?.advancing ?? 0) + ' · falling ' + (snap?.heavyweight_breadth?.declining ?? 0) + ' · last column = volume vs usual'"></p>
            </div>
        </section>

        {{-- ===== Large print radar ===== --}}
        <section class="tp xl:col-span-4">
            <div class="tp-h"><span class="tp-t">Large prints</span><span class="tp-s">/ big futures trades · last hour</span><span class="tp-m">size × time</span></div>
            <div class="tp-b">
                <template x-if="prints">
                    <div>
                        <div class="relative h-40 rounded-md border border-slate-100 bg-slate-50/50 dark:border-white/5 dark:bg-white/[0.02]">
                            <template x-for="d in prints.dots" :key="d.time + d.qty">
                                <span class="tw-row-in absolute -translate-x-1/2 -translate-y-1/2 rounded-full border-2" :title="d.time + ' · ' + d.side + ' ' + d.lots + ' lots @ ' + fmt(d.price)"
                                      :class="d.side === 'buy' ? 'border-blue-600 bg-blue-600/20' : d.side === 'sell' ? 'border-red-500 bg-red-500/20' : 'border-slate-400 bg-slate-400/20'"
                                      :style="`left:${d.x}%;top:${d.y}%;width:${d.r * 2}px;height:${d.r * 2}px`"></span>
                            </template>
                            <span class="tw-scan absolute inset-y-0 right-0 w-0.5 bg-brand-500"></span>
                            <span class="absolute bottom-1 left-1 tp-k">−60 min</span><span class="absolute bottom-1 right-2 tp-k">now</span>
                        </div>
                        <table class="mt-2 w-full font-mono text-[10px]">
                            <template x-for="(t, i) in prints.top" :key="'top' + i">
                                <tr><td class="font-bold" x-text="'#' + (i + 1)"></td><td x-text="t.time"></td><td class="uppercase" :class="t.side === 'buy' ? 'text-blue-600 dark:text-blue-400' : 't-down'" x-text="t.side"></td><td class="text-right" x-text="t.lots + ' lots'"></td><td class="text-right" x-text="fmt(t.price)"></td></tr>
                            </template>
                        </table>
                    </div>
                </template>
                <p x-show="!prints" class="py-10 text-center text-xs t-muted">Big trades (jumps of at least the admin's "big order" size between refreshes) appear here. Needs the Fyers feed.</p>
            </div>
        </section>

        {{-- ===== Event log ===== --}}
        <section class="tp lg:col-span-2 xl:col-span-5">
            <div class="tp-h"><span class="tp-t">Event log</span><span class="tp-s">/ tail -f nifty.pulse</span><span class="tp-m" x-text="log.length + ' events'"></span></div>
            <div class="tp-b max-h-72 overflow-y-auto font-mono text-[11px] scroll-thin">
                <p class="mb-1 t-muted">tradingwise@nifty:~$ tail -f pulse.log <span class="tw-cursor">▌</span></p>
                <template x-for="e in log" :key="e.id">
                    <div class="tw-row-in flex gap-2 py-0.5">
                        <span class="shrink-0 t-muted" x-text="e.t"></span>
                        <span class="w-14 shrink-0 rounded-sm px-1 text-center text-[10px] font-semibold"
                              :class="{ bull: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-200', bear: 'bg-red-100 text-red-800 dark:bg-red-500/20 dark:text-red-200', warn: 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-200', neutral: 'bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-300' }[e.st] || ''" x-text="e.kind"></span>
                        <span class="line-clamp-2 min-w-0" :title="e.text" x-text="e.text"></span>
                    </div>
                </template>
                <p x-show="!log.length" class="t-muted">Waiting for the first change… events appear as soon as a read changes, a big print hits or a new 5-minute commentary is written.</p>
            </div>
        </section>

        {{-- ===== Price tape ===== --}}
        <section class="tp xl:col-span-3">
            <div class="tp-h"><span class="tp-t">Price tape</span><span class="tp-s">/ every tick we receive</span><span class="relative ml-auto flex h-2 w-2"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-red-500 opacity-70"></span><span class="relative inline-flex h-2 w-2 rounded-full bg-red-500"></span></span><span class="font-mono text-[10px] font-bold text-red-600">LIVE</span></div>
            <div class="tp-b max-h-72 overflow-y-auto scroll-thin">
                <table class="w-full font-mono text-[10px]">
                    <thead class="t-muted"><tr><th class="text-left font-normal">Time</th><th class="text-left font-normal">Inst.</th><th class="text-right font-normal">Price</th><th class="text-right font-normal">Tick</th></tr></thead>
                    <tbody>
                        <template x-for="r in tape" :key="r.id">
                            <tr class="tw-row-in">
                                <td class="t-muted" x-text="r.t"></td>
                                <td x-text="r.label"></td>
                                <td class="text-right font-semibold" x-text="fmt(r.lp)"></td>
                                <td class="text-right" :class="r.d >= 0 ? 'text-blue-600 dark:text-blue-400' : 't-down'" x-text="(r.d >= 0 ? '▲' : '▼') + fmt(Math.abs(r.d))"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
                <p x-show="!tape.length" class="py-6 text-center text-xs t-muted">Prints appear as prices change (every {{ $refresh }} s).</p>
            </div>
        </section>
    </div>

    {{-- ===== Footer status ===== --}}
    <section class="tp flex-row flex-wrap items-center gap-x-6 gap-y-1 px-3 py-1.5 font-mono text-[10px] uppercase tracking-wider t-muted">
        <span>Tradingwise /// Nifty terminal</span>
        <span x-text="'Feed: ' + (snap?.source === 'fyers' ? 'Fyers (live)' : 'free (delayed)')"></span>
        <span>Refresh {{ $refresh }} s · pulse 15 s</span>
        <span>Changes measured from today's open</span>
        <span class="ml-auto">Rule-based reads — not trade advice</span>
    </section>
</div>
@endsection
