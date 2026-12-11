@extends('layouts.app')
@section('title', 'Nifty Dashboard')
@section('header_extra')
    <a href="{{ route('terminal') }}" class="btn-ghost btn-sm order-last hidden shrink-0 sm:inline-flex" title="Same data as dense live panels">Terminal view</a>
    {{-- Random trading quote + greeting, same line as the page title --}}
    <div class="hidden min-w-0 flex-1 items-center gap-3 border-l border-slate-200 pl-4 dark:border-white/10 md:flex">
        @if ($quote)
            @php $qtext = $quote->text; $qauth = $quote->author; @endphp
            <div class="tw-marquee min-w-0 text-sm italic text-slate-600 dark:text-slate-300" x-data="marquee" title="{{ $qtext }}{{ $qauth ? ' — '.$qauth : '' }}">
                <div class="tw-marquee-track" :class="on && 'is-moving'" :style="on && `--tw-marquee-dur:${dur}s`">
                    @foreach ([0, 1] as $copy)
                        <span class="tw-marquee-item" @if ($copy) x-show="on" aria-hidden="true" @else x-ref="item" @endif>
                            <span class="font-serif text-lg not-italic leading-none text-brand-600 dark:text-brand-400">&ldquo;</span>{{ $qtext }}<span class="font-serif text-lg not-italic leading-none text-brand-600 dark:text-brand-400">&rdquo;</span>
                            @if ($qauth)<span class="not-italic text-slate-400"> — {{ $qauth }}</span>@endif
                        </span>
                    @endforeach
                </div>
            </div>
            @include('dashboard._quote_help', ['quote' => $quote, 'align' => 'right'])
        @endif
        <p class="ml-auto hidden shrink-0 whitespace-nowrap pl-3 text-sm font-semibold text-brand-700 dark:text-brand-300 lg:block">
            Have a nice trading day, {{ \Illuminate\Support\Str::words(auth()->user()->name, 1, '') }}!
        </p>
    </div>
@endsection
@section('content')
@if ($quote)
        <div class="-mt-2 mb-4 flex items-center gap-1.5 md:hidden">
        <div class="tw-marquee min-w-0 flex-1 text-xs italic t-muted" x-data="marquee">
            <div class="tw-marquee-track" :class="on && 'is-moving'" :style="on && `--tw-marquee-dur:${dur}s`">
                @foreach ([0, 1] as $copy)
                    <span class="tw-marquee-item" @if ($copy) x-show="on" aria-hidden="true" @else x-ref="item" @endif>&ldquo;{{ $quote->text }}&rdquo;@if ($quote->author) — {{ $quote->author }}@endif · <span class="not-italic font-semibold text-brand-700 dark:text-brand-300">Have a nice trading day!</span></span>
                @endforeach
            </div>
        </div>
        @include('dashboard._quote_help', ['quote' => $quote, 'align' => 'right'])
        </div>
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
            pulse: '{{ route('api.market.pulse') }}',
            breadth: '{{ route('api.market.breadth') }}',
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
        @php $tickerHelp = [
            'nifty' => ['Nifty 50', 'The benchmark index of 50 large NSE companies — the underlying for Nifty options. Shows last price and the change since today\'s open (Tradingwise measures Indian indices and stocks from the open, not yesterday\'s close). The bar is today\'s range from low to high: the round dot is the current price and the dark tick is today\'s open. Green tint and ↑ = up on the day, red tint and ↓ = down. An index has no traded volume of its own, so Tradingwise uses the current-month future (\'Fut vol\'). <br><br><b>Volume row:</b> the small bars are the latest 5-minute volumes (newest in blue; dashed line = usual volume at that time of day). <i>Vol</i> = traded volume today, <i>5m</i> = the current 5-minute candle, and the × figures compare them with the average of the last 5 sessions at the same time (1.0× = normal, 1.5× or more = unusually heavy). The five signal bars fill up as volume rises.'],
            'banknifty' => ['Bank Nifty', 'Index of the most liquid bank stocks. Banks are about a third of Nifty, so Bank Nifty often leads Nifty\'s direction. Same layout as Nifty 50: change since today\'s open, today\'s range bar with the open marked. An index has no traded volume of its own, so Tradingwise uses the current-month future (\'Fut vol\'). <br><br><b>Volume row:</b> the small bars are the latest 5-minute volumes (newest in blue; dashed line = usual volume at that time of day). <i>Vol</i> = traded volume today, <i>5m</i> = the current 5-minute candle, and the × figures compare them with the average of the last 5 sessions at the same time (1.0× = normal, 1.5× or more = unusually heavy). The five signal bars fill up as volume rises.'],
            'nifty_fut' => ['Nifty Futures & premium', 'Current-month Nifty futures price; the change is measured from today\'s open. Premium = futures − spot. A rising premium suggests long build-up / bullish positioning; a shrinking or negative premium suggests shorts or weakness. The bar grows right (green) for a premium and left (red) for a discount. <br><br><b>Volume row:</b> the small bars are the latest 5-minute volumes (newest in blue; dashed line = usual volume at that time of day). <i>Vol</i> = traded volume today, <i>5m</i> = the current 5-minute candle, and the × figures compare them with the average of the last 5 sessions at the same time (1.0× = normal, 1.5× or more = unusually heavy). The five signal bars fill up as volume rises.'],
            'vix' => ['India VIX', 'The market\'s expected volatility for the next 30 days, from Nifty option prices; the change is since today\'s open. Low VIX (&lt;12) = cheap options, calm market. High VIX (&gt;20) = fear, wide swings — reduce position size. The gauge shows the zone: green calm, grey normal, amber elevated, red fear.'],
        ]; @endphp
        @foreach ([['nifty', 'NIFTY 50'], ['banknifty', 'BANK NIFTY'], ['nifty_fut', 'NIFTY FUT'], ['vix', 'INDIA VIX']] as [$k, $label])
            <div class="card relative overflow-hidden p-4 transition-colors duration-500" :class="[flash['{{ $k }}'], {{ $k === 'vix' ? "''" : "mood(q('$k')?.chp).card" }}]">
                <span class="absolute inset-x-0 top-0 h-1 transition-colors duration-500"
                      :class="{{ $k === 'vix' ? "q('vix') ? (q('vix').lp >= 20 ? 'bg-red-500' : q('vix').lp >= 16 ? 'bg-amber-500' : q('vix').lp >= 12 ? 'bg-slate-400' : 'bg-emerald-500') : 'bg-slate-200 dark:bg-white/10'" : "mood(q('$k')?.chp).bar" }}"></span>
                <div class="flex items-center justify-between gap-1">
                    <p class="flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wider t-muted">{{ $label }} <x-help :title="$tickerHelp[$k][0]" :align="$loop->index >= 2 ? 'right' : 'left'">{!! $tickerHelp[$k][1] !!}</x-help></p>
                    <span :class="chip(q('{{ $k }}')?.chp)" x-text="pct(q('{{ $k }}')?.chp)"></span>
                </div>
                <template x-if="q('{{ $k }}')">
                    <div>
                        @if ($k === 'vix')
                            <div class="mt-1 flex items-end justify-between gap-2">
                                <div>
                                    <p class="num text-2xl font-bold tracking-tight" x-text="fmt(q('vix').lp)"></p>
                                    <p class="num text-xs" :class="q('vix').ch > 0 ? 't-down' : q('vix').ch < 0 ? 't-up' : 't-muted'" x-text="signed(q('vix').ch)"></p>
                                </div>
                                <x-gauge :min="8" :max="32" value="q('vix')?.lp" size="h-11" label="India VIX gauge"
                                         :zones="[[8, 12, 'stroke-emerald-500'], [12, 16, 'stroke-slate-300 dark:stroke-slate-600'], [16, 20, 'stroke-amber-500'], [20, 32, 'stroke-red-500']]"/>
                            </div>
                            <p class="mt-1.5 truncate text-[11px] font-semibold" :class="q('vix').lp >= 20 ? 't-down' : q('vix').lp >= 16 ? 'text-amber-600 dark:text-amber-400' : q('vix').lp < 12 ? 't-up' : 't-muted'" x-text="vixMood"></p>
                        @else
                            <div class="mt-1 flex items-baseline gap-2">
                                <span class="text-xl font-bold leading-none transition-colors" :class="mood(q('{{ $k }}').chp).text" x-text="mood(q('{{ $k }}').chp).arrow" aria-hidden="true"></span>
                                <p class="num text-xl font-bold tracking-tight sm:text-2xl" x-text="fmt(q('{{ $k }}').lp)"></p>
                            </div>
                            <p class="num text-xs"><span :class="tone(q('{{ $k }}').ch)" x-text="signed(q('{{ $k }}').ch)"></span> <span class="font-semibold" :class="mood(q('{{ $k }}').chp).text" x-text="mood(q('{{ $k }}').chp).label"></span></p>
                            @if ($k === 'nifty_fut')
                                {{-- Premium: diverging bar around zero --}}
                                <div class="mt-2">
                                    <div class="relative h-2 rounded-full bg-slate-100 dark:bg-white/10" role="img" :aria-label="'Futures premium ' + signed(snap.futures_premium)">
                                        <span class="absolute inset-y-[-3px] left-1/2 w-px bg-slate-400"></span>
                                        <span class="absolute inset-y-0 rounded-full transition-all duration-700"
                                              :class="(snap.futures_premium ?? 0) >= 0 ? 'bg-emerald-500' : 'bg-red-500'"
                                              :style="(snap.futures_premium ?? 0) >= 0 ? `left:50%;width:${premiumPos - 50}%` : `left:${premiumPos}%;width:${50 - premiumPos}%`"></span>
                                    </div>
                                    <p class="mt-1 flex justify-between text-[11px] t-muted"><span>Premium <span class="num font-semibold" :class="tone(snap.futures_premium)" x-text="signed(snap.futures_premium)"></span></span></p>
                                    <p class="truncate text-[10px] t-muted" x-text="premiumRead"></p>
                                </div>
                            {{-- Volume: today's total, current 5-min candle, and how both compare with the usual for this time of day --}}
                            <template x-if="vol('{{ $k }}')">
                                <div class="mt-1.5 flex items-center gap-1.5 border-t border-slate-100 pt-1.5 dark:border-white/5" x-data="{ get v() { return vol('{{ $k }}') } }"
                                     :title="'Today ' + compact(v.today) + ' (' + ratio(v.rvol) + ' usual by now) · this 5-min ' + compact(v.cur5) + (v.cur5_avg ? ' vs usual ' + compact(v.cur5_avg) : '') + (v.basis === 'futures' ? ' · from the current-month future' : '')">
                                    <div class="flex h-5 w-9 shrink-0 items-end gap-px" role="img" :aria-label="'Recent 5-minute volume bars, ' + volLevel(v).label">
                                        <template x-for="(r, i) in volBars(v).rects" :key="i">
                                            <span class="relative flex-1 rounded-[1px]" :style="`height:${r.pct}%`" :class="r.last ? 'bg-brand-600 dark:bg-brand-400' : 'bg-slate-300 dark:bg-slate-600'">
                                                <span x-show="r.avg !== null" class="absolute inset-x-0 h-px bg-slate-600 dark:bg-slate-300" :style="`bottom:${r.avgRel}%`"></span>
                                            </span>
                                        </template>
                                    </div>
                                    <div class="min-w-0 flex-1 leading-tight">
                                        <p class="num flex items-center justify-between gap-1 text-[10px]"><span class="truncate t-muted">Vol <span class="font-semibold text-slate-700 dark:text-slate-200" x-text="vshort(v.today)"></span></span>
                                            <span class="flex shrink-0 items-center gap-0.5"><span class="flex items-end gap-px" aria-hidden="true"><template x-for="n in 5" :key="n"><span class="w-0.5 rounded-sm" :style="`height:${3 + n}px`" :class="n <= volLevel(v).seg ? volLevel(v).bar : 'bg-slate-200 dark:bg-white/10'"></span></template></span><span class="font-semibold" :class="volLevel(v).cls" x-text="ratio(v.rvol)"></span></span></p>
                                        <p class="num flex justify-between gap-1 text-[10px] t-muted"><span class="truncate">5m <span class="font-semibold text-slate-700 dark:text-slate-200" x-text="vshort(v.cur5)"></span></span><span class="shrink-0 font-semibold" :class="v.cur5_ratio >= 1.5 ? 'text-brand-700 dark:text-brand-300' : ''" x-text="ratio(v.cur5_ratio)"></span></p>
                                    </div>
                                </div>
                            </template>
                            @else
                                {{-- Day range: where the price sits between today's low and high, with today's open --}}
                                <template x-if="dayRange('{{ $k }}')">
                                    <div class="mt-2" x-data="{ get r() { return dayRange('{{ $k }}') } }">
                                        <div class="relative h-2 rounded-full bg-slate-100 dark:bg-white/10" role="img"
                                             :aria-label="'Day range: low ' + fmt(q('{{ $k }}').low) + ', high ' + fmt(q('{{ $k }}').high) + ', last ' + fmt(q('{{ $k }}').lp)">
                                            <span class="absolute inset-y-0 rounded-full opacity-40 transition-all duration-700" :class="mood(q('{{ $k }}').chp).bar" :style="`left:${r.low}%;width:${r.high - r.low}%`"></span>
                                            <span x-show="r.open !== null" class="absolute -top-1 h-4 w-0.5 -translate-x-1/2 rounded bg-slate-800 dark:bg-slate-200" :style="`left:${r.open}%`" title="Today's open"></span>
                                            <span class="absolute top-1/2 h-3.5 w-3.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white shadow transition-all duration-700 dark:border-ink-800" :class="mood(q('{{ $k }}').chp).bar" :style="`left:${r.lp}%`"></span>
                                        </div>
                                        <p class="num mt-1 flex justify-between text-[10px] t-muted"><span x-text="'L ' + fmt(q('{{ $k }}').low, 0)"></span><span x-text="'H ' + fmt(q('{{ $k }}').high, 0)"></span></p>
                                        <p class="truncate text-[10px] font-semibold" :class="r.inRange >= 75 ? 't-up' : r.inRange <= 25 ? 't-down' : 't-muted'"
                                           x-text="(r.inRange >= 75 ? 'Near day high' : r.inRange <= 25 ? 'Near day low' : 'Mid-range') + (r.fromOpen !== null ? ' · ' + signed(r.fromOpen, 0) + ' vs open' : '')"></p>
                                    </div>
                                </template>
                            {{-- Volume: today's total, current 5-min candle, and how both compare with the usual for this time of day --}}
                            <template x-if="vol('{{ $k }}')">
                                <div class="mt-1.5 flex items-center gap-1.5 border-t border-slate-100 pt-1.5 dark:border-white/5" x-data="{ get v() { return vol('{{ $k }}') } }"
                                     :title="'Today ' + compact(v.today) + ' (' + ratio(v.rvol) + ' usual by now) · this 5-min ' + compact(v.cur5) + (v.cur5_avg ? ' vs usual ' + compact(v.cur5_avg) : '') + (v.basis === 'futures' ? ' · from the current-month future' : '')">
                                    <div class="flex h-5 w-9 shrink-0 items-end gap-px" role="img" :aria-label="'Recent 5-minute volume bars, ' + volLevel(v).label">
                                        <template x-for="(r, i) in volBars(v).rects" :key="i">
                                            <span class="relative flex-1 rounded-[1px]" :style="`height:${r.pct}%`" :class="r.last ? 'bg-brand-600 dark:bg-brand-400' : 'bg-slate-300 dark:bg-slate-600'">
                                                <span x-show="r.avg !== null" class="absolute inset-x-0 h-px bg-slate-600 dark:bg-slate-300" :style="`bottom:${r.avgRel}%`"></span>
                                            </span>
                                        </template>
                                    </div>
                                    <div class="min-w-0 flex-1 leading-tight">
                                        <p class="num flex items-center justify-between gap-1 text-[10px]"><span class="truncate t-muted">Vol <span class="font-semibold text-slate-700 dark:text-slate-200" x-text="vshort(v.today)"></span></span>
                                            <span class="flex shrink-0 items-center gap-0.5"><span class="flex items-end gap-px" aria-hidden="true"><template x-for="n in 5" :key="n"><span class="w-0.5 rounded-sm" :style="`height:${3 + n}px`" :class="n <= volLevel(v).seg ? volLevel(v).bar : 'bg-slate-200 dark:bg-white/10'"></span></template></span><span class="font-semibold" :class="volLevel(v).cls" x-text="ratio(v.rvol)"></span></span></p>
                                        <p class="num flex justify-between gap-1 text-[10px] t-muted"><span class="truncate">5m <span class="font-semibold text-slate-700 dark:text-slate-200" x-text="vshort(v.cur5)"></span></span><span class="shrink-0 font-semibold" :class="v.cur5_ratio >= 1.5 ? 'text-brand-700 dark:text-brand-300' : ''" x-text="ratio(v.cur5_ratio)"></span></p>
                                    </div>
                                </div>
                            </template>
                            @endif
                        @endif
                    </div>
                </template>
                <template x-if="!q('{{ $k }}')">
                    <div class="mt-3 space-y-2"><div class="skeleton h-6 w-28"></div><div class="skeleton h-2 w-full"></div><div class="skeleton h-3 w-16"></div>
                        @if ($k === 'nifty_fut')<p x-show="snap" class="text-[11px] t-muted">Needs Fyers feed</p>@endif
                    </div>
                </template>
            </div>
        @endforeach
        @foreach ([['crude', 'CRUDE OIL', '$'], ['usdinr', 'USD / INR', '₹']] as [$k, $label, $cur])
            <div class="card relative overflow-hidden p-4">
                <span class="absolute inset-x-0 top-0 h-1 transition-colors duration-500" :class="macroImpact('{{ $k }}') ? (macroImpact('{{ $k }}').cls === 'chip-down' ? 'bg-red-500' : macroImpact('{{ $k }}').cls === 'chip-up' ? 'bg-emerald-500' : 'bg-slate-400') : 'bg-slate-200 dark:bg-white/10'"></span>
                <div class="flex items-center justify-between">
                    <p class="flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wider t-muted">{{ $label }}
                        <x-help :title="$label" align="right">{{ $k === 'crude' ? 'International crude oil (WTI futures, US$). India imports most of its oil, so rising crude raises inflation and import costs — usually negative for Nifty, especially paints, airlines and OMCs.' : 'Rupees per US dollar. A rising number = weaker rupee, which often comes with foreign (FII) selling; a stronger rupee usually supports Indian equities.' }} The bar shows today's % move (±3% full scale); the colour shows what it means for Nifty.</x-help></p>
                    <span :class="chip(snap?.macro?.{{ $k }}?.chp)" x-text="pct(snap?.macro?.{{ $k }}?.chp)"></span>
                </div>
                <template x-if="snap?.macro?.{{ $k }}">
                    <div>
                        <p class="num mt-2 text-2xl font-bold tracking-tight">{{ $cur }}<span x-text="fmt(snap.macro.{{ $k }}.lp, {{ $k === 'usdinr' ? 3 : 2 }})"></span></p>
                        <p class="num mt-0.5 text-xs" :class="tone(snap.macro.{{ $k }}.ch)" x-text="signed(snap.macro.{{ $k }}.ch, {{ $k === 'usdinr' ? 3 : 2 }})"></p>
                        <div class="mt-2.5 relative h-2 rounded-full bg-slate-100 dark:bg-white/10" role="img" :aria-label="'{{ $label }} change ' + pct(snap.macro.{{ $k }}.chp)">
                            <span class="absolute inset-y-[-3px] left-1/2 w-px bg-slate-400"></span>
                            <span class="absolute inset-y-0 rounded-full transition-all duration-700" :class="macroImpact('{{ $k }}').bar"
                                  :style="macroImpact('{{ $k }}').pos >= 50 ? `left:50%;width:${macroImpact('{{ $k }}').pos - 50}%` : `left:${macroImpact('{{ $k }}').pos}%;width:${50 - macroImpact('{{ $k }}').pos}%`"></span>
                        </div>
                        <p class="mt-1.5"><span :class="macroImpact('{{ $k }}').cls" x-text="macroImpact('{{ $k }}').label"></span></p>
                    </div>
                </template>
                <template x-if="!snap?.macro?.{{ $k }}"><div class="mt-3 space-y-2"><div class="skeleton h-6 w-24"></div><div class="skeleton h-3 w-14"></div></div></template>
            </div>
        @endforeach
    </section>

    {{-- ============ Mini line charts: Bank Nifty, Sensex, top-5 heavyweights ============ --}}
    @include('dashboard._pulse')

    <p class="-mb-3 flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wider t-muted">Today's moves — Bank Nifty, Sensex &amp; top heavyweights
        <x-help title="Intraday line charts" align="left">Each box plots today's 5-minute closing prices. The dashed line is today's opening price. Blue = the price is above today's open, red = below it. The ▲/▼ badge in the corner and the points at the bottom are the change since today's open, so they always agree with the line. All Indian indices and stocks on this dashboard are measured from today's open, not yesterday's close. Hover to read the time, price and 5-minute volume. The faint bars along the bottom are today's 5-minute volumes (latest in blue); the tag in the corner shows today's volume and how it compares with the usual volume by this time (1.0× = normal, signal bars fill up as volume rises).</x-help></p>
    <section aria-label="Mini charts" class="-mx-1 flex snap-x gap-3 overflow-x-auto px-1 pb-1 scroll-thin xl:grid xl:grid-cols-7 xl:overflow-visible">
        <template x-for="m in (minis?.items || Array.from({length: 7}, (_, i) => ({ key: 'sk' + i })))" :key="m.key">
            <div class="card min-w-[168px] snap-start p-3 xl:min-w-0" x-data="{ hov: null }">
                <div class="flex items-start justify-between gap-1">
                    <div class="min-w-0">
                        <p class="truncate text-[11px] font-bold uppercase tracking-wider t-muted" :title="m.name || m.label" x-text="m.label || ''"></p>
                        <p class="num text-base font-bold leading-tight" x-text="m.lp != null ? fmt(m.lp) : ''"></p>
                    </div>
                    {{-- Badge = change since today's open, so it always agrees with the line colour and the dashed open line --}}
                    <span x-show="spark(m) && m.open" class="num shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold"
                          :class="spark(m)?.up ? 'bg-blue-50 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300' : 'bg-red-50 text-red-700 dark:bg-red-500/15 dark:text-red-300'"
                          :title="'Since today\'s open'" x-text="spark(m) ? (spark(m).sinceOpen >= 0 ? '▲' : '▼') + Math.abs(spark(m).sinceOpen).toFixed(2) + '%' : ''"></span>
                    <span x-show="m.chp != null && !(spark(m) && m.open)" :class="chip(m.chp)" x-text="pct(m.chp)"></span>
                </div>
                <template x-if="spark(m)">
                    <div class="relative mt-1">
                        <div class="pointer-events-none absolute inset-x-0 top-0 h-14" aria-hidden="true">
                            <template x-for="(b, i) in sparkVol(m, spark(m))" :key="i">
                                <span class="absolute bottom-0" :style="`left:${b.left}%;width:${b.width}%;height:${b.pct}%`" :class="b.last ? 'bg-brand-500/70' : 'bg-slate-400/25 dark:bg-slate-500/30'"></span>
                            </template>
                        </div>
                        <svg viewBox="0 0 160 56" preserveAspectRatio="none" class="h-14 w-full overflow-visible" role="img"
                             :aria-label="m.label + ' intraday line chart, last ' + fmt(m.lp) + ', ' + pct(m.chp)"
                             @mousemove="hov = sparkHover($event, m, spark(m))" @mouseleave="hov = null">
                            <line x-show="spark(m).prevY !== null" x1="0" x2="160" :y1="spark(m).prevY ?? 0" :y2="spark(m).prevY ?? 0" stroke="currentColor" class="text-slate-300 dark:text-slate-600" stroke-width="1" stroke-dasharray="3 3" vector-effect="non-scaling-stroke"/>
                            <path :d="spark(m).area" :class="spark(m).up ? 'fill-blue-600/10 dark:fill-blue-500/15' : 'fill-red-600/10 dark:fill-red-500/15'"/>
                            <path :d="spark(m).line" fill="none" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"
                                  :class="spark(m).up ? 'stroke-blue-600 dark:stroke-blue-500' : 'stroke-red-600 dark:stroke-red-500'"/>
                            <line x-show="hov" :x1="hov?.x ?? 0" :x2="hov?.x ?? 0" y1="0" y2="56" stroke="currentColor" class="text-slate-400" stroke-width="1" vector-effect="non-scaling-stroke"/>
                        </svg>
                        <span x-show="vol(m.key) && !hov" class="num pointer-events-none absolute left-0 top-0 flex items-center gap-1 rounded bg-white/80 px-1 text-[9px] leading-4 t-muted backdrop-blur-sm dark:bg-ink-800/80"
                              :title="vol(m.key) ? 'Volume today ' + compact(vol(m.key).today) + ' · this 5-min ' + compact(vol(m.key).cur5) + ' · ' + ratio(vol(m.key).rvol) + ' of usual by now' : ''">
                            <span class="flex items-end gap-px" aria-hidden="true"><template x-for="n in 5" :key="n"><span class="w-0.5 rounded-sm" :style="`height:${3 + n}px`" :class="n <= volLevel(vol(m.key)).seg ? volLevel(vol(m.key)).bar : 'bg-slate-200 dark:bg-white/10'"></span></template></span>
                            <span x-text="'Vol ' + vshort(vol(m.key)?.today)"></span><span class="font-semibold" :class="volLevel(vol(m.key)).cls" x-text="ratio(vol(m.key)?.rvol)"></span>
                        </span>
                        <span x-show="hov" class="pointer-events-none absolute h-2.5 w-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white dark:border-ink-800"
                              :class="spark(m).up ? 'bg-blue-600' : 'bg-red-600'" :style="hov && `left:${hov.x / 160 * 100}%;top:${hov.y / 56 * 100}%`"></span>
                        <p class="num mt-0.5 h-4 truncate text-[10px] t-muted" x-show="hov" x-text="hov?.text"></p>
                        <p class="num mt-0.5 flex h-4 justify-between gap-1 whitespace-nowrap text-[10px] tracking-tight t-muted" x-show="!hov && m.open">
                            <span x-text="'Open ' + fmt(m.open, m.open >= 1000 ? 0 : 2)"></span>
                            <span class="font-semibold" :class="spark(m).up ? 'text-blue-600 dark:text-blue-400' : 'text-red-600 dark:text-red-400'" :title="'Points since today\'s open'" x-text="m.lp != null ? signed(m.lp - m.open, m.open >= 1000 ? 0 : 2) + ' pts' : ''"></span>
                        </p>
                    </div>
                </template>
                <template x-if="!spark(m)">
                    <div class="mt-2 space-y-1.5"><div class="skeleton h-12 w-full"></div><div class="skeleton h-2.5 w-20"></div></div>
                </template>
            </div>
        </template>
    </section>

    {{-- ============ Quick signal strip: each cell = number + a picture of what it means ============ --}}
    <section class="card grid grid-cols-2 divide-slate-100 dark:divide-white/5 sm:grid-cols-3 lg:grid-cols-6 lg:divide-x">
        {{-- PCR --}}
        <div class="p-4">
            <p class="flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wider t-muted">PCR (OI) <x-help title="Put–Call Ratio" align="left">Total put open interest ÷ total call open interest for the current expiry. Above 1.2 = more puts written (traders expect support, bullish tilt). Below 0.8 = more calls written (resistance, bearish tilt). Extreme readings can also signal a reversal. The bar runs from 0.5 to 1.7: red bearish zone, grey neutral, green bullish.</x-help></p>
            <div class="mt-1 flex items-baseline justify-between gap-2">
                <p class="num text-xl font-bold" x-text="opt ? fmt(opt.pcr) : '—'"></p>
                <p class="text-[11px] font-semibold capitalize" :class="opt?.pcr_bias === 'bullish' ? 't-up' : opt?.pcr_bias === 'bearish' ? 't-down' : 't-muted'" x-text="opt?.pcr_bias || ''"></p>
            </div>
            <div class="relative mt-2.5 flex h-2 overflow-hidden rounded-full" role="img" :aria-label="'PCR ' + (opt ? fmt(opt.pcr) : 'not loaded')">
                <span class="w-1/4 bg-red-400/70 dark:bg-red-500/50"></span><span class="w-1/3 bg-slate-200 dark:bg-white/15"></span><span class="flex-1 bg-emerald-400/70 dark:bg-emerald-500/50"></span>
            </div>
            <div class="relative h-0"><span x-show="opt" class="absolute -top-3.5 h-5 w-1.5 -translate-x-1/2 rounded-full border border-white bg-slate-900 shadow transition-all duration-700 dark:border-ink-800 dark:bg-white" :style="`left:${pcrPos}%`"></span></div>
            <p class="num relative mt-1.5 h-3 text-[10px] t-muted"><span class="absolute left-0">0.5</span><span class="absolute left-1/4 -translate-x-1/2">0.8</span><span class="absolute left-[58.3%] -translate-x-1/2">1.2</span><span class="absolute right-0">1.7</span></p>
        </div>
        {{-- Max pain --}}
        <div class="p-4">
            <p class="flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wider t-muted">Max pain <x-help title="Max pain" align="left">The expiry price at which option buyers in total lose the most (and option writers pay the least). Prices are often pulled towards max pain near expiry, especially on expiry day. The line shows spot (dot) and max pain (diamond); the arrow shows which way the pull is.</x-help></p>
            <p class="num mt-1 text-xl font-bold" x-text="opt ? fmt(opt.max_pain, 0) : '—'"></p>
            <template x-if="maxPainView">
                <div>
                    <div class="relative mt-2 h-4" role="img" :aria-label="'Max pain ' + fmt(opt.max_pain, 0) + ', ' + signed(maxPainView.d, 0) + ' points from spot'">
                        <span class="absolute inset-x-0 top-1/2 h-px bg-slate-200 dark:bg-white/15"></span>
                        <span class="absolute top-1/2 h-0.5 -translate-y-1/2 transition-all duration-700" :class="maxPainView.d >= 0 ? 'bg-emerald-500' : 'bg-red-500'"
                              :style="`left:${Math.min(maxPainView.spot, maxPainView.mp)}%;width:${Math.abs(maxPainView.mp - maxPainView.spot)}%`"></span>
                        <span class="absolute top-1/2 h-3 w-3 -translate-x-1/2 -translate-y-1/2 rotate-45 bg-amber-500 transition-all duration-700" :style="`left:${maxPainView.mp}%`" title="Max pain"></span>
                        <span class="absolute top-1/2 h-3 w-3 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-brand-600 shadow transition-all duration-700 dark:border-ink-800" :style="`left:${maxPainView.spot}%`" title="Spot"></span>
                    </div>
                    <p class="text-[11px] font-semibold" :class="maxPainView.d >= 0 ? 't-up' : 't-down'" x-text="(maxPainView.d >= 0 ? '▲ Pull up ' : '▼ Pull down ') + fmt(Math.abs(maxPainView.d), 0) + ' pts'"></p>
                </div>
            </template>
        </div>
        {{-- RSI --}}
        <div class="p-4">
            <p class="flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wider t-muted">RSI 14 · <span x-text="(tech?.tf || 5) + 'm'"></span> <x-help title="RSI (14)" align="left">Relative Strength Index on the selected chart timeframe, 0–100. Above 70 = overbought, below 30 = oversold, above 55 = bullish momentum, below 45 = bearish momentum. Gauge zones: amber extremes, red bearish, grey neutral, green bullish.</x-help></p>
            <div class="mt-1 flex items-end justify-between gap-1">
                <div>
                    <p class="num text-xl font-bold" x-text="tech ? fmt(tech.summary.rsi, 1) : '—'"></p>
                    <p class="text-[11px] font-semibold" :class="tech?.summary.rsi >= 55 ? 't-up' : tech?.summary.rsi <= 45 ? 't-down' : 't-muted'" x-text="tech?.summary.rsi_state || ''"></p>
                </div>
                <x-gauge :min="0" :max="100" value="tech?.summary?.rsi" size="h-10" label="RSI gauge"
                         :zones="[[0, 30, 'stroke-amber-500'], [30, 45, 'stroke-red-400'], [45, 55, 'stroke-slate-300 dark:stroke-slate-600'], [55, 70, 'stroke-emerald-500'], [70, 100, 'stroke-amber-500']]"/>
            </div>
        </div>
        {{-- VWAP --}}
        <div class="p-4">
            <p class="flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wider t-muted">VWAP <x-help title="VWAP" align="left">Volume-weighted average price of the day. Intraday traders treat it as fair value: price above VWAP = buyers in control, below = sellers in control. Pullbacks to VWAP are popular entry points. The centre line is VWAP; the dot is the price (±0.6% full scale).</x-help></p>
            <p class="num mt-1 text-xl font-bold" x-text="tech ? fmt(tech.summary.vwap) : '—'"></p>
            <template x-if="vwapView">
                <div>
                    <div class="relative mt-2 flex h-2 overflow-hidden rounded-full" role="img" :aria-label="'Price ' + signed(vwapView.d) + '% from VWAP'">
                        <span class="w-1/2 bg-red-100 dark:bg-red-500/20"></span><span class="w-1/2 bg-emerald-100 dark:bg-emerald-500/20"></span>
                    </div>
                    <div class="relative h-0">
                        <span class="absolute -top-3 left-1/2 h-4 w-0.5 -translate-x-1/2 bg-slate-500"></span>
                        <span class="absolute -top-[11px] h-3.5 w-3.5 -translate-x-1/2 rounded-full border-2 border-white shadow transition-all duration-700 dark:border-ink-800" :class="vwapView.d >= 0 ? 'bg-emerald-500' : 'bg-red-500'" :style="`left:${vwapView.pos}%`"></span>
                    </div>
                    <p class="mt-1.5 text-[11px] font-semibold" :class="vwapView.d >= 0 ? 't-up' : 't-down'" x-text="(vwapView.d >= 0 ? 'Buyers in control · ' : 'Sellers in control · ') + signed(vwapView.d) + '%'"></p>
                </div>
            </template>
        </div>
        {{-- OI support / resistance --}}
        <div class="p-4">
            <p class="flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wider t-muted">OI support / resist. <x-help title="OI support & resistance" align="right">Strikes with the highest put OI (support — put writers defend it) and the highest call OI (resistance — call writers defend it). A break of these levels often brings fast moves as writers cover. The bar shows where spot sits between them.</x-help></p>
            <p class="num mt-1 whitespace-nowrap text-lg font-bold xl:text-base 2xl:text-xl"><span class="text-emerald-600 dark:text-emerald-400" x-text="opt?.support?.[0]?.strike ?? '—'"></span> <span class="text-slate-300">/</span> <span class="text-red-600 dark:text-red-400" x-text="opt?.resistance?.[0]?.strike ?? '—'"></span></p>
            <template x-if="srView">
                <div>
                    <div class="relative mt-2 h-2 rounded-full bg-gradient-to-r from-emerald-400/70 via-slate-200 to-red-400/70 dark:from-emerald-500/50 dark:via-white/10 dark:to-red-500/50" role="img"
                         :aria-label="'Spot ' + fmt(srView.toS, 0) + ' points above support and ' + fmt(srView.toR, 0) + ' below resistance'">
                        <span class="absolute top-1/2 h-3.5 w-3.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-brand-600 shadow transition-all duration-700 dark:border-ink-800" :style="`left:${srView.pos}%`"></span>
                    </div>
                    <p class="num mt-1.5 flex justify-between text-[10px] t-muted">
                        <span x-text="srView.out ? '' : '▼ ' + fmt(srView.toS, 0) + ' to S'"></span>
                        <span class="font-semibold" :class="srView.out === 'above resistance' ? 't-up' : 't-down'" x-show="srView.out" x-text="'Spot ' + srView.out"></span>
                        <span x-text="srView.out ? '' : '▲ ' + fmt(srView.toR, 0) + ' to R'"></span>
                    </p>
                </div>
            </template>
        </div>
        {{-- Trend --}}
        <div class="p-4">
            <p class="flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wider t-muted">Trend (EMA 20/50) <x-help title="Trend" align="right">Uptrend when price > EMA 20 > EMA 50, downtrend when price < EMA 20 < EMA 50, otherwise sideways. The bar below splits the top-10 heavyweights into rising (green) and falling (red).</x-help></p>
            <div class="mt-1 flex items-center gap-2">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full transition-colors"
                      :class="tech?.summary.trend === 'uptrend' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300' : tech?.summary.trend === 'downtrend' ? 'bg-red-100 text-red-700 dark:bg-red-500/20 dark:text-red-300' : 'bg-slate-100 text-slate-500 dark:bg-white/10 dark:text-slate-300'">
                    <svg viewBox="0 0 24 24" class="h-5 w-5 transition-transform duration-700" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"
                         :style="`transform: rotate(${tech?.summary.trend === 'uptrend' ? -45 : tech?.summary.trend === 'downtrend' ? 45 : 0}deg)`" aria-hidden="true"><path d="M4 12h15M13 6l6 6-6 6"/></svg>
                </span>
                <p class="text-xl font-bold capitalize" :class="tech?.summary.trend === 'uptrend' ? 't-up' : tech?.summary.trend === 'downtrend' ? 't-down' : ''" x-text="tech?.summary.trend || '—'"></p>
            </div>
            <template x-if="hwSplit">
                <div class="mt-2">
                    <div class="flex h-2 gap-0.5 overflow-hidden rounded-full" role="img" :aria-label="hwSplit.advancing + ' heavyweights up, ' + hwSplit.declining + ' down'">
                        <span class="bg-emerald-500 transition-all duration-700" :style="`width:${hwSplit.up}%`"></span><span class="flex-1 bg-red-500"></span>
                    </div>
                    <p class="mt-1 text-[10px] t-muted">Heavyweights <span class="font-semibold t-up" x-text="hwSplit.advancing + '↑'"></span> <span class="font-semibold t-down" x-text="hwSplit.declining + '↓'"></span></p>
                </div>
            </template>
        </div>
    </section>

    {{-- ============ Chart + technicals ============ --}}
    <section id="chart" class="grid scroll-mt-20 gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2" x-data="liveChart({ url: '{{ route('api.market.technicals') }}', refresh: {{ $refresh }} })">
            <div class="card-h flex-wrap">
                <div class="flex items-center gap-2">
                    <h2 class="card-t flex items-center gap-1.5">NIFTY 50 live chart <x-help title="Live chart" align="left">Nifty candles for the chosen timeframe. Toggle overlays below: EMAs (trend), VWAP (intraday fair value), automatic support (blue) / resistance (red) lines from recent swing points, trendlines joining recent swing lows / highs, the highest put / call OI strikes, max pain and pivots. The lower pane is RSI.</x-help></h2>
                    <span class="chip-flat" x-show="meta" x-text="meta?.source === 'fyers' ? 'Fyers · live' : 'Free · delayed'"></span>
                </div>
                <div class="flex flex-wrap items-center gap-1">
                    <template x-for="t in [1,3,5,15,60]" :key="t">
                        <button @click="setTf(t)" class="rounded-lg px-2.5 py-1 text-xs font-semibold" :class="tf === t ? 'bg-brand-600 text-white' : 'text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5'" x-text="t === 60 ? '1h' : t + 'm'"></button>
                    </template>
                </div>
            </div>
            <div class="flex flex-wrap gap-x-4 gap-y-1 border-b border-slate-100 px-4 py-2 text-xs dark:border-white/5">
                @foreach (['ema' => ['EMA 9/20/50', '#8b5cf6'], 'vwap' => ['VWAP', '#e11d48'], 'sma200' => ['SMA 200', '#64748b'], 'levels' => ['Support / Resistance', '#2563eb'], 'trend' => ['Trendlines', '#dc2626'], 'oi' => ['OI levels & max pain', '#059669'], 'pivots' => ['Pivots', '#94a3b8'], 'flow' => ['Order flow (who dominates)', 'linear-gradient(90deg,#2563eb,#dc2626)']] as $key => [$label, $color])
                    <label class="flex cursor-pointer select-none items-center gap-1.5">
                        <input type="checkbox" x-model="show.{{ $key }}" class="h-3.5 w-3.5 rounded border-slate-300 text-brand-600 focus:ring-0">
                        <span class="h-0.5 w-3 rounded" style="background: {{ $color }}"></span>{{ $label }}
                    </label>
                @endforeach
            </div>
            <div class="relative">
                @include('dashboard._flow_badge')
                <div x-ref="chart" class="h-[520px] w-full"></div>
                <div x-show="loading" class="absolute inset-0 flex items-center justify-center bg-white/60 text-sm t-muted dark:bg-ink-800/60">Loading chart…</div>
                <div x-show="error && !loading" x-cloak class="absolute inset-x-4 top-4 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700 dark:bg-red-500/10 dark:text-red-300" x-text="error"></div>
            </div>
            <p class="border-t border-slate-100 px-4 py-2 text-[11px] t-muted dark:border-white/5">Levels and trendlines are drawn automatically from recent swing highs/lows — treat them as zones, not exact prices. Panes below: RSI 14 (70/30), then order-flow delta per candle (blue = more buying, red = more selling; faded = estimated).
                <x-help title="Order flow on the chart" align="left">
                    Shows who is dominating, candle by candle, from the Nifty futures order book:
                    <span class="mt-1 block"><b>Background tint</b> behind each candle — blue where buyers dominated, red where sellers did; deeper = more one-sided and heavier than usual volume.</span>
                    <span class="mt-1 block"><b>Arrows</b> — power trades: a burst of at least the admin's "big order" size traded in one refresh. ▲ below a candle = aggressive buying, ▼ above = aggressive selling; bigger arrow = bigger burst (lots shown for the largest).</span>
                    <span class="mt-1 block"><b>Delta pane</b> — buy volume minus sell volume for each candle.</span>
                    <span class="mt-1 block"><b>Badge</b> — buyers' share of the volume traded in the last 2 and 5 minutes.</span>
                    <span class="mt-1 block">Trades are classified by whether they hit the ask (buyer) or the bid (seller), read every few seconds while the dashboard is open; candles from before that use an estimate from the candle's shape. Needs the Fyers connection.</span>
                </x-help></p>

            {{-- Nifty commentary: latest 5-minute read, then the earlier ones --}}
            <div id="commentary" class="scroll-mt-20 border-t border-slate-100 dark:border-white/5">
                <div class="flex items-center justify-between gap-2 px-4 pb-2 pt-3">
                    <h3 class="card-t flex items-center gap-2"><x-icon name="message" class="h-4 w-4 text-brand-600"/> Nifty commentary
                        <x-help title="5-minute commentary" align="left">Written automatically after every 5-minute candle closes (09:20 to 15:30). It reads the candle, VWAP, RSI, moving averages, nearby levels and option data, then gives an overall tone (bullish / bearish / neutral). The newest read is on top; earlier ones are listed below it with a coloured dot for their tone. It is information, not a trade call.</x-help></h3>
                    <span class="chip-blue">Auto · every candle</span>
                </div>
                <template x-if="comments[0]">
                    <div class="mx-4 mb-3 rounded-xl border-l-4 bg-slate-50 px-4 py-3 text-sm leading-relaxed dark:bg-white/5"
                         :class="comments[0].bias === 'bullish' ? 'border-l-emerald-500' : comments[0].bias === 'bearish' ? 'border-l-red-500' : 'border-l-slate-400'">
                        <div class="flex flex-wrap items-center gap-2 text-[11px]">
                            <span class="capitalize" :class="comments[0].bias === 'bullish' ? 'chip-up' : comments[0].bias === 'bearish' ? 'chip-down' : 'chip-flat'" x-text="comments[0].bias"></span>
                            <span class="font-semibold" x-text="'Latest · ' + comments[0].time + '–' + comments[0].close_time"></span>
                            <span class="num ml-auto t-muted" x-text="fmt(comments[0].price) + (comments[0].change_pct !== null ? ' (' + pct(comments[0].change_pct) + ')' : '')"></span>
                        </div>
                        <p class="mt-1.5 text-slate-700 dark:text-slate-200" x-text="comments[0].body"></p>
                    </div>
                </template>
                <p x-show="!comments.length" class="px-4 pb-4 text-sm t-muted" x-text="commentaryState?.market?.state === 'open' ? 'Writing the commentary for the latest 5-minute candle — it appears here within a minute.' : 'No commentary yet. It is written after every 5-minute candle closes, 09:20–15:30 IST on trading days.'"></p>
                <ol x-show="comments.length > 1" class="max-h-72 overflow-y-auto border-t border-slate-100 scroll-thin dark:border-white/5">
                    <template x-for="c in comments.slice(1)" :key="c.id">
                        <li class="relative border-b border-slate-100 py-2.5 pl-8 pr-4 text-sm last:border-0 dark:border-white/5">
                            <span class="absolute left-3 top-3.5 h-2.5 w-2.5 rounded-full" :class="c.bias === 'bullish' ? 'bg-emerald-500' : c.bias === 'bearish' ? 'bg-red-500' : 'bg-slate-400'"></span>
                            <div class="flex items-center justify-between text-[11px]"><span class="font-semibold" x-text="c.time + '–' + c.close_time"></span><span class="num t-muted" x-text="fmt(c.price) + (c.change_pct !== null ? ' (' + pct(c.change_pct) + ')' : '')"></span></div>
                            <p class="mt-0.5 leading-relaxed text-slate-600 dark:text-slate-300" x-text="c.body"></p>
                        </li>
                    </template>
                </ol>
            </div>
        </div>

        <div class="space-y-6">
            <div class="card">
                <div class="card-h"><h2 class="card-t flex items-center gap-1.5">Technical snapshot <x-help title="Technical snapshot" align="left">Key levels for the chart timeframe. EMA = exponential moving average (9 fast, 20/50 trend), SMA 200 = long-term trend. ▲ means price is above that average (bullish), ▼ below (bearish).</x-help></h2><span class="chip-blue" x-text="tech ? (tech.tf === 60 ? '1h' : tech.tf + 'm') : ''"></span></div>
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
                        <p class="mb-2 flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wider t-muted">Floor pivots &amp; CPR (prev. day) <x-help title="Pivots & CPR" align="left">Classic floor pivots from yesterday's high, low and close. P is the central pivot; R1–R3 are resistances and S1–S3 supports. CPR (central pivot range) = BC to TC: a narrow CPR often precedes a trending day, a wide CPR a range day.</x-help></p>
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
                            <p class="mb-1 flex items-center gap-1 font-semibold text-brand-700 dark:text-brand-300">Chart supports <x-help title="Chart support & resistance" align="left">Price zones where Nifty turned repeatedly in the recent bars, found from swing highs and lows. (2×) means the level was touched twice — more touches = stronger level.</x-help></p>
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
        </div>
    </section>

    {{-- ============ Market breadth + sector heatmap (Nifty 50) ============ --}}
    <section id="breadth" class="grid scroll-mt-20 gap-6 xl:grid-cols-3">
        <div class="card">
            <div class="card-h">
                <h2 class="card-t flex items-center gap-1.5">Nifty 50 market breadth
                    <x-help title="Market breadth" align="left">How many of the 50 Nifty stocks are above vs below today\'s opening price. A rally where most stocks rise (strong breadth) is healthier than one carried by a few heavyweights. If Nifty is up but decliners outnumber advancers, the move is narrow and can reverse easily.</x-help>
                </h2>
                <span class="text-[11px] t-muted" x-text="breadth ? breadth.updated_at : ''"></span>
            </div>
            <template x-if="breadth">
                <div class="card-b space-y-5">
                    <div>
                        <div class="flex items-end justify-between">
                            <div><p class="num text-3xl font-bold text-blue-600 dark:text-blue-400" x-text="breadth.advances"></p><p class="text-[11px] t-muted">Advancing</p></div>
                            <div class="text-center">
                                <p class="num text-lg font-bold" x-text="breadth.ad_ratio !== null ? breadth.ad_ratio : '—'"></p>
                                <p class="flex items-center justify-center gap-1 text-[11px] t-muted">A/D ratio <x-help title="Advance / decline ratio" align="center">Advancing stocks divided by declining stocks. Above 1.5 = broad buying, below 0.67 = broad selling, around 1 = mixed / range-bound market.</x-help></p>
                            </div>
                            <div class="text-right"><p class="num text-3xl font-bold text-red-600 dark:text-red-400" x-text="breadth.declines"></p><p class="text-[11px] t-muted">Declining</p></div>
                        </div>
                        <div class="mt-3 flex h-3 overflow-hidden rounded-full bg-slate-200 dark:bg-white/10" role="img" :aria-label="breadth.advances + ' advancing, ' + breadth.unchanged + ' unchanged, ' + breadth.declines + ' declining'">
                            <div class="h-3 bg-blue-600 dark:bg-blue-500" :style="`width:${breadth.advances / breadth.count * 100}%`"></div>
                            <div class="h-3 bg-slate-300 dark:bg-white/20" :style="`width:${breadth.unchanged / breadth.count * 100}%`"></div>
                            <div class="h-3 bg-red-600 dark:bg-red-500" :style="`width:${breadth.declines / breadth.count * 100}%`"></div>
                        </div>
                        <p class="mt-1 text-[11px] t-muted"><span x-text="breadth.unchanged"></span> unchanged · weighted move <span class="num font-semibold" :class="tone(breadth.weighted_chp)" x-text="pct(breadth.weighted_chp)"></span></p>
                    </div>

                    <div>
                        <p class="mb-2 flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wider t-muted">Spread of moves
                            <x-help title="Spread of moves" align="left">How many stocks fall in each % change range today. A wide, even spread to the right means broad strength; a cluster near zero means a quiet, indecisive market.</x-help></p>
                        <div class="flex h-24 items-end gap-1.5">
                            <template x-for="b in breadth.distribution" :key="b.label">
                                <div class="flex h-full flex-1 flex-col items-center justify-end gap-1" :title="b.label + ': ' + b.count + ' stocks'">
                                    <span class="num text-[11px] font-semibold" x-text="b.count"></span>
                                    <div class="w-full rounded-t" :class="b.side === 'up' ? 'bg-blue-600 dark:bg-blue-500' : 'bg-red-600 dark:bg-red-500'" :style="`height:${Math.max(2, b.count / Math.max(1, ...breadth.distribution.map(x => x.count)) * 64)}px`"></div>
                                </div>
                            </template>
                        </div>
                        <div class="mt-1 flex gap-1.5 text-center text-[9px] t-muted"><template x-for="b in breadth.distribution" :key="'l' + b.label"><span class="flex-1" x-text="b.label"></span></template></div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 text-center">
                        <div class="rounded-xl bg-slate-50 p-2 dark:bg-white/5"><p class="num text-lg font-bold" x-text="breadth.near_high"></p><p class="flex items-center justify-center gap-1 text-[11px] t-muted">At day high <x-help title="At day high / low" align="center">Stocks trading within 0.2% of today's high (or low). Many at the high = buyers in control into the close; many at the low = sellers pressing.</x-help></p></div>
                        <div class="rounded-xl bg-slate-50 p-2 dark:bg-white/5"><p class="num text-lg font-bold" x-text="breadth.near_low"></p><p class="text-[11px] t-muted">At day low</p></div>
                    </div>

                    <div class="grid grid-cols-2 gap-4 text-xs">
                        <div>
                            <p class="mb-1 flex items-center gap-1 font-semibold text-blue-700 dark:text-blue-400">Top contributors <x-help title="Index contribution" align="left">Approximate Nifty points each stock adds or removes today = Nifty level × stock weight × stock % change. Uses approximate weights.</x-help></p>
                            <template x-for="k in breadth.top_contributors" :key="'c' + k.symbol"><div class="flex justify-between py-0.5"><span class="font-semibold" x-text="k.symbol"></span><span class="num" :class="tone(k.points)" x-text="k.points === null ? pct(k.chp) : signed(k.points, 1) + ' pts'"></span></div></template>
                        </div>
                        <div>
                            <p class="mb-1 font-semibold text-red-600">Top draggers</p>
                            <template x-for="k in breadth.top_draggers" :key="'d' + k.symbol"><div class="flex justify-between py-0.5"><span class="font-semibold" x-text="k.symbol"></span><span class="num" :class="tone(k.points)" x-text="k.points === null ? pct(k.chp) : signed(k.points, 1) + ' pts'"></span></div></template>
                        </div>
                    </div>
                </div>
            </template>
            <template x-if="!breadth">
                <div class="card-b"><p class="text-sm t-muted" x-text="err.breadth || 'Loading Nifty 50 prices…'"></p><div x-show="!err.breadth" class="mt-3 space-y-2"><div class="skeleton h-8 w-full"></div><div class="skeleton h-24 w-full"></div></div></div>
            </template>
        </div>

        <div class="card xl:col-span-2" x-data="heatmap()">
            <div class="card-h flex-wrap">
                <h2 class="card-t flex items-center gap-1.5">Sector heatmap — Nifty 50
                    <x-help title="Sector heatmap" align="left">Each tile is one Nifty 50 stock, grouped by sector. Tile size = its weight in the index (bigger moves Nifty more). Colour = % change since today's open: blue up, red down, grey flat — stronger colour = bigger move (capped at ±3%). Hover a tile for details.</x-help>
                </h2>
                <div class="flex items-center gap-3">
                    <div class="hidden items-center gap-1 text-[10px] t-muted sm:flex" aria-hidden="true">
                        <span>−3%</span>
                        <span class="h-2.5 w-28 rounded-full" style="background: linear-gradient(90deg,#dc2626,#e5e7eb 50%,#2563eb)"></span>
                        <span>+3%</span>
                    </div>
                    <div class="inline-flex rounded-lg bg-slate-100 p-0.5 text-xs font-semibold dark:bg-white/5">
                        <button @click="mode = 'map'" class="rounded-md px-2 py-1" :class="mode === 'map' ? 'bg-white shadow dark:bg-ink-600' : 't-muted'">Heatmap</button>
                        <button @click="mode = 'table'" class="rounded-md px-2 py-1" :class="mode === 'table' ? 'bg-white shadow dark:bg-ink-600' : 't-muted'">Sectors</button>
                    </div>
                </div>
            </div>
            <div x-show="mode === 'map'" class="p-2">
                <div x-ref="box" class="relative w-full overflow-hidden rounded-lg" :style="`height:${height}px`" @mouseleave="hover = null">
                    <template x-for="s in layout.sectors" :key="'s' + s.sector">
                        <div class="absolute rounded-md border border-white dark:border-ink-800" :style="`left:${s.x}px;top:${s.y}px;width:${s.w}px;height:${s.h}px`">
                            <p x-show="s.showHead" class="truncate px-1.5 text-[10px] font-bold uppercase tracking-wide t-muted" style="line-height:15px">
                                <span x-text="s.sector"></span> <span class="num" :class="tone(s.chp)" x-text="pct(s.chp)"></span>
                            </p>
                        </div>
                    </template>
                    <template x-for="t in layout.tiles" :key="t.symbol">
                        <div class="absolute flex cursor-default flex-col items-center justify-center overflow-hidden rounded-[3px] text-center transition-colors"
                             :style="`left:${t.x + 1}px;top:${t.y + 1}px;width:${Math.max(0, t.w - 2)}px;height:${Math.max(0, t.h - 2)}px;background:${t.color.bg};color:${t.color.fg}`"
                             @mousemove="move($event, t)" :aria-label="t.symbol + ' ' + pct(t.chp)">
                            <template x-if="t.h > 26 && t.w > t.symbol.length * (t.w > 90 && t.h > 50 ? 9 : 6.6) + 6">
                                <div class="leading-tight">
                                    <p class="font-bold" :class="t.w > 90 && t.h > 50 ? 'text-sm' : 'text-[10px]'" x-text="t.symbol"></p>
                                    <p class="num" :class="t.w > 90 && t.h > 50 ? 'text-xs' : 'text-[9px]'" x-text="pct(t.chp)"></p>
                                </div>
                            </template>
                        </div>
                    </template>
                    <div x-show="hover" x-cloak class="pointer-events-none absolute z-10 w-52 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs shadow-lg dark:border-white/10 dark:bg-ink-700" :style="hover && `left:${hover.x}px;top:${hover.y}px`">
                        <template x-if="hover">
                            <div>
                                <p class="font-semibold" x-text="hover.t.name"></p>
                                <p class="t-muted" x-text="hover.t.sector"></p>
                                <div class="mt-1 grid grid-cols-2 gap-x-2">
                                    <span class="t-muted">LTP</span><span class="num text-right" x-text="fmt(hover.t.lp)"></span>
                                    <span class="t-muted">Change</span><span class="num text-right font-semibold" :class="tone(hover.t.chp)" x-text="pct(hover.t.chp)"></span>
                                    <span class="t-muted">Weight</span><span class="num text-right" x-text="fmt(hover.t.weight, 2) + '%'"></span>
                                    <span class="t-muted">Nifty pts</span><span class="num text-right" :class="tone(hover.t.points)" x-text="hover.t.points === null ? '—' : signed(hover.t.points, 1)"></span>
                                </div>
                            </div>
                        </template>
                    </div>
                    <p x-show="!breadth" class="absolute inset-0 flex items-center justify-center text-sm t-muted">Loading heatmap…</p>
                </div>
            </div>
            <div x-show="mode === 'table'" x-cloak class="overflow-x-auto">
                <table class="tbl">
                    <thead><tr><th>Sector</th><th class="text-right">Weight</th><th class="text-right">Up / Down</th><th class="text-right">Avg move</th><th class="w-1/3 text-center">Nifty points</th></tr></thead>
                    <tbody>
                    <template x-for="s in (breadth?.sectors || [])" :key="'t' + s.sector">
                        <tr>
                            <td class="font-medium" x-text="s.sector"></td>
                            <td class="num text-right text-xs" x-text="fmt(s.weight, 1) + '%'"></td>
                            <td class="num text-right text-xs"><span class="text-blue-600 dark:text-blue-400" x-text="s.adv"></span> / <span class="text-red-600" x-text="s.dec"></span></td>
                            <td class="num text-right text-xs font-semibold" :class="tone(s.chp)" x-text="pct(s.chp)"></td>
                            <td>
                                <div class="flex items-center gap-2">
                                    <div class="relative h-2.5 flex-1">
                                        <div class="absolute inset-y-0 left-1/2 w-px bg-slate-300 dark:bg-white/15"></div>
                                        <div class="absolute inset-y-0 rounded" :class="s.points >= 0 ? 'left-1/2 bg-blue-600 dark:bg-blue-500' : 'right-1/2 bg-red-600 dark:bg-red-500'"
                                             :style="`width:${Math.max(0.5, Math.abs(s.points || 0) / Math.max(1, ...breadth.sectors.map(x => Math.abs(x.points || 0))) * 50)}%`"></div>
                                    </div>
                                    <span class="num w-14 text-right text-xs" x-text="s.points === null ? '—' : signed(s.points, 1)"></span>
                                </div>
                            </td>
                        </tr>
                    </template>
                    </tbody>
                </table>
            </div>
            <p class="border-t border-slate-100 px-4 py-2 text-[11px] t-muted dark:border-white/5">Sector avg move is weight-weighted. Weights are approximate (admin can update them). Source: <span x-text="breadth?.source === 'fyers' ? 'Fyers live' : 'free delayed feed'"></span>.</p>
        </div>
    </section>

    {{-- ============ Total OI change: today and last hour ============ --}}
    <section class="card">
        <div class="card-h">
            <h2 class="card-t flex items-center gap-1.5">Open interest change — Nifty options <x-help title="Open interest change" align="left">Open interest (OI) = number of option contracts still open. 'Today' compares with yesterday's close; 'Last 1 hour' compares with a reading taken about an hour ago. Writers (sellers) dominate Nifty options, so rising put OI usually means support is being built, rising call OI means resistance. Falling OI = positions being closed (unwinding).</x-help></h2>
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
            <div class="card-h"><h2 class="card-t flex items-center gap-1.5">Options sentiment <x-help title="Options sentiment" align="left">Summary of the current-expiry Nifty option chain: PCR, max pain, ATM strike, total call / put OI with today's change (Δ), and the strikes where the most OI sits (support / resistance) or is being added fastest (fresh build-up).</x-help></h2><span class="text-[11px] t-muted" x-text="opt ? 'Expiry ' + (opt.expiry || '—') + ' · ' + (opt.source || '') : ''"></span></div>
            <div class="card-b space-y-5">
                <template x-if="opt">
                    <div class="space-y-5">
                        <div>
                            <div class="flex items-end justify-between">
                                <div><p class="text-[11px] t-muted">Put–Call Ratio</p><p class="num text-3xl font-bold" x-text="fmt(opt.pcr)"></p></div>
                                <div class="text-right"><p class="flex items-center justify-end gap-1 text-[11px] t-muted">PCR of today's OI change <x-help title="Change-in-OI PCR" align="right">Put OI added today ÷ call OI added today. It shows what traders are doing today rather than the total position: above 1 = more fresh put writing (bullish), below 1 = more fresh call writing (bearish).</x-help></p><p class="num text-lg font-semibold" x-text="fmt(opt.pcr_change)"></p></div>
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
                                <p class="mb-1.5 mt-3 flex items-center gap-1 font-semibold text-brand-700 dark:text-brand-300">Fresh put build-up <x-help title="Fresh build-up" align="left">Strikes where the most new OI was added today. Fresh put writing below the price strengthens support; fresh call writing above the price strengthens resistance.</x-help></p>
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
            <div class="card-h"><h2 class="card-t flex items-center gap-1.5">Open interest &amp; OI change by strike <x-help title="OI by strike" align="left">Call OI (red, left) and put OI (blue, right) for strikes around the current price, with today's change (Δ) on the outside. ATM = strike nearest the price, MP = max pain. Long bars are the walls traders watch.</x-help></h2>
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
            <div class="card-h"><h2 class="card-t flex items-center gap-1.5">Top 10 Nifty heavyweights <x-help title="Heavyweights" align="left">The ten largest Nifty stocks by index weight — together they make up over half the index, so they drive most of its moves. Change = since today's open. Index impact = approximate Nifty points each stock has added or removed since the open. Under each change: today's volume and how it compares with the stock's usual volume by this time of day (1.0× = normal).</x-help></h2>
                <span class="text-[11px] t-muted">Net impact <span class="num font-bold" :class="tone(snap?.heavyweight_breadth?.points)" x-text="snap ? signed(snap.heavyweight_breadth.points, 1) + ' pts' : ''"></span></span></div>
            <table class="tbl">
                <thead><tr><th>Stock</th><th class="text-right">LTP</th><th class="text-right">Change</th><th class="text-right">Weight</th><th class="w-1/4">Index impact</th></tr></thead>
                <tbody>
                <template x-for="h in (snap?.heavyweights || [])" :key="h.symbol">
                    <tr>
                        <td><p class="font-semibold" x-text="h.symbol"></p><p class="text-[11px] t-muted" x-text="h.name"></p></td>
                        <td class="num text-right" x-text="fmt(h.lp)"></td>
                        <td class="text-right"><span :class="chip(h.chp)" x-text="pct(h.chp)"></span>
                            <p x-show="vol('stk_' + h.symbol)" class="num mt-0.5 flex items-center justify-end gap-1 text-[10px] t-muted"
                               :title="vol('stk_' + h.symbol) ? 'Volume today ' + compact(vol('stk_' + h.symbol).today) + ' · this 5-min ' + compact(vol('stk_' + h.symbol).cur5) + ' · ' + ratio(vol('stk_' + h.symbol).rvol) + ' of usual by now' : ''">
                                <span class="flex items-end gap-px" aria-hidden="true"><template x-for="n in 5" :key="n"><span class="w-0.5 rounded-sm" :style="`height:${3 + n}px`" :class="n <= volLevel(vol('stk_' + h.symbol)).seg ? volLevel(vol('stk_' + h.symbol)).bar : 'bg-slate-200 dark:bg-white/10'"></span></template></span>
                                <span x-text="'Vol ' + vshort(vol('stk_' + h.symbol)?.today)"></span><span class="font-semibold" :class="volLevel(vol('stk_' + h.symbol)).cls" x-text="ratio(vol('stk_' + h.symbol)?.rvol)"></span>
                            </p></td>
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
            <div class="card-h"><h2 class="card-t flex items-center gap-1.5">Nifty futures order flow &amp; big orders <x-help title="Order flow" align="right">From the Nifty futures order book (needs the Fyers feed). Buyers / Sellers = total quantity waiting to buy vs sell. Bids / Asks = the best 5 price levels; bold rows are unusually large orders. Big trades = sudden jumps in traded volume between refreshes — side is estimated from whether price ticked up or down.</x-help></h2><span class="text-[11px] t-muted" x-text="snap?.orderflow?.symbol || ''"></span></div>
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
                    <p class="mb-1 flex items-center gap-1 font-semibold">Intraday volume delta (estimate) <x-help title="Volume delta" align="left">For each futures candle today, volume is counted as buying if the candle closed up and selling if it closed down. Net positive = buyers more aggressive overall. It is an approximation, not true tick-by-tick order flow.</x-help></p>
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

    {{-- ============ FII/DII, Global ============ --}}
    <section class="grid gap-6 xl:grid-cols-2">
        <div id="fii" class="card scroll-mt-20">
            <div class="card-h"><h2 class="card-t flex items-center gap-1.5">FII / DII cash activity <x-help title="FII / DII" align="left">Net buying (+) or selling (−) in the cash market, in ₹ crore, published by NSE after market hours. FII = foreign investors, DII = Indian institutions (mutual funds, insurers). Sustained FII selling often weighs on Nifty; DII buying often cushions it.</x-help></h2><span class="text-[11px] t-muted" x-text="fii?.[0]?.date || ''"></span></div>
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
            <div class="card-h"><h2 class="card-t flex items-center gap-2"><x-icon name="globe" class="h-4 w-4 text-brand-600"/> Global cues &amp; macro <x-help title="Global cues" align="right">US index futures and Asian markets hint at the opening mood. The dollar index (DXY) and US 10-year yield matter for foreign flows: a stronger dollar / higher yields usually mean FII selling in India. Gold and Brent show risk sentiment and inflation pressure.</x-help></h2></div>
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
                <h2 class="card-t flex items-center gap-1.5">Market &amp; geopolitical news <x-help title="News" align="left">Latest headlines from the RSS feeds chosen by the admin, refreshed every 5 minutes. The dot is a simple keyword-based tone guess — green positive, red negative, grey neutral — always read the article before acting.</x-help></h2>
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
            <div class="card-h"><h2 class="card-t flex items-center gap-1.5">Market voices on X <x-help title="Market voices" align="right">Recent posts from market accounts selected by the admin, via X's free embed. If posts don't load (X sometimes blocks embeds), use the link to open the account on X.</x-help></h2></div>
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
