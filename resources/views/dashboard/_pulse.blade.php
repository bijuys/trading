{{-- ============ Live market pulse: what is happening in Nifty right now, in plain words ============ --}}
@php
    $tile = 'card border-l-4 p-3 transition-colors duration-500';
    $title = 'flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wider t-muted';
@endphp
<section class="space-y-3" aria-label="Live market pulse">
    {{-- Verdict --}}
    <div class="card flex flex-wrap items-center gap-x-4 gap-y-2 border-l-4 px-4 py-3 transition-colors duration-500" :class="ps(pulse?.verdict?.state).edge">
        <div class="flex items-center gap-2">
            <span class="relative flex h-2.5 w-2.5"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-brand-500 opacity-60"></span><span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-brand-600"></span></span>
            <h2 class="text-sm font-bold uppercase tracking-wider">Live market pulse</h2>
            <x-help title="Live market pulse" align="left">
                Reads Nifty every 15 seconds and says in plain words what is happening: who is aggressive, whether volume is backing the move, overall strength, nearby levels, whether Bank Nifty and the heavyweights agree, how ATM option premiums are moving, futures build-up, VWAP and wick rejections. Each tile's colour: green bullish, red bearish, amber "watch this", grey neutral.
                <span class="mt-2 block">The verdict weighs all the tiles together. These are rule-based reads of live data, not trade signals — always confirm with your own plan.</span>
            </x-help>
        </div>
        <span class="rounded-full px-3 py-1 text-sm font-bold" :class="ps(pulse?.verdict?.state).chip" x-text="pulse?.verdict?.label || 'Reading…'"></span>
        {{-- bull/bear balance --}}
        <div class="flex w-40 items-center gap-1.5" x-show="pulse?.verdict" role="img" :aria-label="'Overall score ' + (pulse?.verdict?.score ?? 0)">
            <span class="text-[10px] font-semibold t-down">Bear</span>
            <div class="relative h-2 flex-1 rounded-full bg-gradient-to-r from-red-400/70 via-slate-200 to-emerald-400/70 dark:via-white/10">
                <span class="absolute top-1/2 h-3.5 w-3.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-slate-900 shadow transition-all duration-700 dark:border-ink-800 dark:bg-white" :style="`left:${50 + (pulse?.verdict?.score ?? 0) * 50}%`"></span>
            </div>
            <span class="text-[10px] font-semibold t-up">Bull</span>
        </div>
        <p class="min-w-0 basis-full text-sm sm:basis-0 sm:flex-1" x-text="pulse?.verdict?.summary || ''"></p>
        <span class="num text-[10px] t-muted" x-show="pulse?.time" x-text="'as of ' + pulse?.time"></span>
    </div>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {{-- 1. Aggression --}}
        <div class="{{ $tile }}" :class="ps(pulse?.aggression?.state).edge">
            <div class="flex items-center justify-between gap-2">
                <p class="{{ $title }}">Buyers vs sellers <x-help title="Who is aggressive" align="left">From the latest 5-minute Nifty futures candle: its colour, where it closed in its range (a close near the high = buyers pushed it, near the low = sellers did) and its volume compared with the usual for that time of day. 1.5× or more = exceptional volume. The bar is the pending order quantity in the futures book (buy side vs sell side).</x-help></p>
                <span class="rounded px-1.5 py-0.5 text-[10px] font-bold" :class="ps(pulse?.aggression?.state).chip" x-text="ps(pulse?.aggression?.state).label"></span>
            </div>
            <p class="mt-1 text-sm font-bold" :class="ps(pulse?.aggression?.state).text" x-text="pulse?.aggression?.headline || '…'"></p>
            <template x-if="pulse?.aggression?.ratio !== undefined && pulse?.aggression?.state !== 'na'">
                <div class="mt-2 flex items-center gap-3">
                    {{-- volume vs usual --}}
                    <div class="w-24 shrink-0">
                        <div class="flex h-6 items-end gap-0.5" role="img" :aria-label="'Volume ' + ratio(pulse.aggression.ratio) + ' usual'">
                            <span class="w-4 rounded-sm bg-slate-300 dark:bg-slate-600" style="height:40%" title="Usual"></span>
                            <span class="w-4 rounded-sm transition-all duration-700" :class="pulse.aggression.up ? 'bg-emerald-500' : 'bg-red-500'" :style="`height:${Math.min(100, 40 * (pulse.aggression.ratio || 0))}%`"></span>
                            <span class="num ml-1 text-xs font-bold" :class="pulse.aggression.heavy ? 'text-brand-700 dark:text-brand-300' : 't-muted'" x-text="ratio(pulse.aggression.ratio)"></span>
                        </div>
                        <p class="text-[10px] t-muted">usual · now</p>
                    </div>
                    <div class="min-w-0 flex-1" x-show="pulse.aggression.buy_pct !== null">
                        <div class="flex h-2 overflow-hidden rounded-full bg-red-500"><span class="bg-emerald-500 transition-all duration-700" :style="`width:${pulse.aggression.buy_pct}%`"></span></div>
                        <p class="num mt-0.5 flex justify-between text-[10px]"><span class="t-up" x-text="'Buy ' + pulse.aggression.buy_pct + '%'"></span><span class="t-down" x-text="'Sell ' + (100 - pulse.aggression.buy_pct).toFixed(1) + '%'"></span></p>
                    </div>
                </div>
            </template>
            <p class="mt-1.5 text-[11px] leading-snug t-muted" x-text="pulse?.aggression?.detail || ''"></p>
        </div>

        {{-- 2. Volume momentum --}}
        <div class="{{ $tile }}" :class="ps(pulse?.momentum?.state).edge">
            <div class="flex items-center justify-between gap-2">
                <p class="{{ $title }}">Volume momentum <x-help title="Volume momentum" align="left">The last six completed 5-minute futures candles: bar height = volume, colour = candle direction, dashed line = usual volume. Rising volume in the direction of the move = momentum building. Price still moving but volume shrinking = the move is losing steam.</x-help></p>
                <span class="rounded px-1.5 py-0.5 text-[10px] font-bold" :class="ps(pulse?.momentum?.state).chip" x-text="ps(pulse?.momentum?.state).label"></span>
            </div>
            <p class="mt-1 text-sm font-bold" :class="ps(pulse?.momentum?.state).text" x-text="pulse?.momentum?.headline || '…'"></p>
            <div class="relative mt-2 flex h-8 items-end gap-1" x-show="pulse?.momentum?.bars?.length" role="img" aria-label="Last six 5-minute volumes">
                <template x-for="(b, i) in (pulse?.momentum?.bars || [])" :key="i">
                    <span class="flex-1 rounded-sm transition-all duration-700" :class="b.up ? 'bg-emerald-500/80' : 'bg-red-500/80'"
                          :style="`height:${Math.max(8, Math.min(100, (b.r ?? 1) * 50))}%`" :title="ratio(b.r) + ' usual'"></span>
                </template>
                <span class="pointer-events-none absolute inset-x-0 border-t border-dashed border-slate-500" style="bottom:50%" title="Usual volume"></span>
            </div>
            <p class="mt-1.5 text-[11px] leading-snug t-muted" x-text="pulse?.momentum?.detail || ''"></p>
        </div>

        {{-- 3. Strength --}}
        <div class="{{ $tile }}" :class="ps(pulse?.strength?.state).edge">
            <div class="flex items-center justify-between gap-2">
                <p class="{{ $title }}">Strength <x-help title="Market strength" align="right">Five quick checks: above today's open, above VWAP, EMA 20/50 trend, RSI momentum and position in today's range. Each passing check adds a point, each failing one takes a point away (−5 to +5). Checks that are neutral right now are left out.</x-help></p>
                <span class="rounded px-1.5 py-0.5 text-[10px] font-bold" :class="ps(pulse?.strength?.state).chip" x-text="ps(pulse?.strength?.state).label"></span>
            </div>
            <div class="mt-1 flex items-center gap-2">
                <x-gauge :min="-5" :max="5" value="pulse?.strength?.score" size="h-10" label="Strength gauge"
                         :zones="[[-5, -2, 'stroke-red-500'], [-2, 2, 'stroke-slate-300 dark:stroke-slate-600'], [2, 5, 'stroke-emerald-500']]"/>
                <p class="text-sm font-bold leading-tight" :class="ps(pulse?.strength?.state).text" x-text="pulse?.strength?.headline || '…'"></p>
            </div>
            <div class="mt-1.5 flex flex-wrap gap-1">
                <template x-for="c in (pulse?.strength?.checks || [])" :key="c.label">
                    <span class="rounded px-1.5 py-0.5 text-[10px]" :class="c.ok ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300' : 'bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-300'" x-text="(c.ok ? '✓ ' : '✗ ') + c.label"></span>
                </template>
            </div>
        </div>

        {{-- 4. Levels --}}
        <div class="{{ $tile }}" :class="ps(pulse?.levels?.state).edge">
            <div class="flex items-center justify-between gap-2">
                <p class="{{ $title }}">Support / resistance <x-help title="Levels" align="left">Watches price swing levels, the highest put and call OI strikes, floor pivots, today's high, low and open, and the support / resistance trendlines. "Approaching" = within about 30 points. "Broke above / below" = a 5-minute candle just closed beyond the level.</x-help></p>
                <span class="rounded px-1.5 py-0.5 text-[10px] font-bold" :class="ps(pulse?.levels?.state).chip" x-text="ps(pulse?.levels?.state).label"></span>
            </div>
            <p class="mt-1 text-sm font-bold" :class="ps(pulse?.levels?.state).text" x-text="pulse?.levels?.headline || '…'"></p>
            <template x-if="pulse?.levels?.above || pulse?.levels?.below">
                <div class="mt-2" x-data="{ get L() { const b = pulse.levels.below?.price, a = pulse.levels.above?.price, p = q('nifty')?.lp ?? ((a + b) / 2); const lo = b ?? p - 50, hi = a ?? p + 50; return { pos: clamp((p - lo) / ((hi - lo) || 1) * 100, 2, 98) }; } }">
                    <div class="relative h-2 rounded-full bg-gradient-to-r from-emerald-400/60 via-slate-200 to-red-400/60 dark:via-white/10">
                        <span class="absolute top-1/2 h-3.5 w-3.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-brand-600 shadow transition-all duration-700 dark:border-ink-800" :style="`left:${L.pos}%`"></span>
                    </div>
                    <p class="num mt-1 flex justify-between gap-2 text-[10px]">
                        <span class="truncate t-up" x-text="pulse.levels.below ? fmt(pulse.levels.below.price, 0) + ' · ' + pulse.levels.below.src : '—'"></span>
                        <span class="truncate text-right t-down" x-text="pulse.levels.above ? pulse.levels.above.src + ' · ' + fmt(pulse.levels.above.price, 0) : '—'"></span>
                    </p>
                </div>
            </template>
            <p class="mt-1 text-[11px] leading-snug t-muted" x-text="pulse?.levels?.detail || ''"></p>
        </div>

        {{-- 5. Confirmation --}}
        <div class="{{ $tile }}" :class="ps(pulse?.confirmation?.state).edge">
            <div class="flex items-center justify-between gap-2">
                <p class="{{ $title }}">Bank Nifty &amp; heavyweights <x-help title="Is the move supported?" align="left">A Nifty move is more reliable when Bank Nifty and the biggest stocks move the same way. Each chip is green if it is up since today's open, red if down; the small arrow shows its last 15 minutes. Divergence (Nifty one way, Bank Nifty and heavyweights the other) is a warning.</x-help></p>
                <span class="rounded px-1.5 py-0.5 text-[10px] font-bold" :class="ps(pulse?.confirmation?.state).chip" x-text="ps(pulse?.confirmation?.state).label"></span>
            </div>
            <p class="mt-1 text-sm font-bold leading-snug" :class="ps(pulse?.confirmation?.state).text" x-text="pulse?.confirmation?.headline || '…'"></p>
            <div class="mt-2 grid grid-cols-3 gap-1">
                <template x-for="it in (pulse?.confirmation?.items || [])" :key="it.label">
                    <span class="num flex items-center justify-between gap-1 rounded px-1.5 py-1 text-[10px]"
                          :class="it.chp === null ? 'bg-slate-100 t-muted dark:bg-white/5' : it.chp >= 0 ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-200' : 'bg-red-50 text-red-800 dark:bg-red-500/10 dark:text-red-200'">
                        <span class="truncate font-semibold" x-text="it.label === 'BANK NIFTY' ? 'BNF' : it.label"></span>
                        <span class="shrink-0"><span x-text="pct(it.chp)"></span><span x-show="it.recent !== null" class="ml-0.5" x-text="it.recent >= 0 ? '↗' : '↘'"></span></span>
                    </span>
                </template>
            </div>
        </div>

        {{-- 6. Option premium --}}
        <div class="{{ $tile }}" :class="ps(pulse?.premium?.state).edge">
            <div class="flex items-center justify-between gap-2">
                <p class="{{ $title }}">Option premium <x-help title="ATM option premium" align="right">The at-the-money call (CE) and put (PE) prices compared with 5 and 15 minutes ago. Calls gaining while puts lose = bullish pressure, and the reverse = bearish. Both rising = volatility expanding (big move expected); both falling = time decay, range-bound market where option sellers win.</x-help></p>
                <span class="rounded px-1.5 py-0.5 text-[10px] font-bold" :class="ps(pulse?.premium?.state).chip" x-text="ps(pulse?.premium?.state).label"></span>
            </div>
            <p class="mt-1 text-sm font-bold leading-snug" :class="ps(pulse?.premium?.state).text" x-text="pulse?.premium?.headline || '…'"></p>
            <template x-if="pulse?.premium?.ce">
                <div class="mt-2 grid grid-cols-2 gap-2">
                    @foreach (['ce' => 'CE', 'pe' => 'PE'] as $k => $lab)
                        <div class="rounded-lg bg-slate-50 px-2 py-1.5 dark:bg-white/5">
                            <p class="num flex items-baseline justify-between text-[11px]"><span class="font-semibold">{{ $lab }}</span><span class="font-bold" x-text="'₹' + fmt(pulse.premium.{{ $k }}, 1)"></span></p>
                            <p class="num flex justify-between text-[10px] t-muted">
                                <span>5m <span class="font-semibold" :class="tone(pulse.premium.{{ $k }}5)" x-text="pct1(pulse.premium.{{ $k }}5)"></span></span>
                                <span>15m <span class="font-semibold" :class="tone(pulse.premium.{{ $k }}15)" x-text="pct1(pulse.premium.{{ $k }}15)"></span></span>
                            </p>
                        </div>
                    @endforeach
                </div>
            </template>
            <p class="mt-1.5 text-[11px] leading-snug t-muted" x-text="pulse?.premium?.detail || ''"></p>
        </div>

        {{-- 7. Build-up --}}
        <div class="{{ $tile }}" :class="ps(pulse?.buildup?.state).edge">
            <div class="flex items-center justify-between gap-2">
                <p class="{{ $title }}">Futures build-up <x-help title="Long / short build-up" align="left">Combines the Nifty futures price change with the change in futures open interest over the last 15 minutes. Price ↑ + OI ↑ = long build-up (fresh buying). Price ↓ + OI ↑ = short build-up (fresh selling). Price ↑ + OI ↓ = short covering. Price ↓ + OI ↓ = long unwinding. The highlighted square is the current reading.</x-help></p>
                <span class="rounded px-1.5 py-0.5 text-[10px] font-bold" :class="ps(pulse?.buildup?.state).chip" x-text="ps(pulse?.buildup?.state).label"></span>
            </div>
            <div class="mt-1 flex items-center gap-3">
                <div class="grid shrink-0 grid-cols-2 gap-0.5 text-[9px] font-semibold leading-tight" role="img" :aria-label="pulse?.buildup?.headline || ''">
                    @foreach ([['short_covering', 'Short cover', 'P↑ OI↓', 'emerald'], ['long_buildup', 'Long build', 'P↑ OI↑', 'emerald'], ['long_unwinding', 'Long unwind', 'P↓ OI↓', 'red'], ['short_buildup', 'Short build', 'P↓ OI↑', 'red']] as [$qk, $ql, $qs, $qc])
                        <span class="w-[4.5rem] rounded px-1 py-1 text-center transition-colors duration-500"
                              :class="pulse?.buildup?.quadrant === '{{ $qk }}' ? 'bg-{{ $qc }}-500 text-white shadow' : 'bg-slate-100 text-slate-400 dark:bg-white/5 dark:text-slate-500'">{{ $ql }}<br><span class="font-normal">{{ $qs }}</span></span>
                    @endforeach
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-bold" :class="ps(pulse?.buildup?.state).text" x-text="pulse?.buildup?.headline || '…'"></p>
                    <p class="num text-[11px] t-muted" x-show="pulse?.buildup?.dp !== undefined" x-text="'Fut ' + signed(pulse?.buildup?.dp, 0) + ' pts · OI ' + (pulse?.buildup?.doi > 0 ? '+' : '') + pulse?.buildup?.doi + '%'"></p>
                </div>
            </div>
            <p class="mt-1.5 text-[11px] leading-snug t-muted" x-text="pulse?.buildup?.detail || ''"></p>
        </div>

        {{-- 8. VWAP --}}
        <div class="{{ $tile }}" :class="ps(pulse?.vwap?.state).edge">
            <div class="flex items-center justify-between gap-2">
                <p class="{{ $title }}">VWAP action <x-help title="VWAP action" align="left">Watches how price behaves around VWAP (the day's volume-weighted average price): breaking above or below it, bouncing off it, being rejected at it, or testing it (within about 0.08%). The dot shows price against VWAP (centre line, ±0.6% full scale).</x-help></p>
                <span class="rounded px-1.5 py-0.5 text-[10px] font-bold" :class="ps(pulse?.vwap?.state).chip" x-text="ps(pulse?.vwap?.state).label"></span>
            </div>
            <p class="mt-1 text-sm font-bold" :class="ps(pulse?.vwap?.state).text" x-text="pulse?.vwap?.headline || '…'"></p>
            <template x-if="pulse?.vwap?.dist !== undefined">
                <div class="mt-2">
                    <div class="relative flex h-2 overflow-hidden rounded-full"><span class="w-1/2 bg-red-100 dark:bg-red-500/20"></span><span class="w-1/2 bg-emerald-100 dark:bg-emerald-500/20"></span></div>
                    <div class="relative h-0">
                        <span class="absolute -top-3 left-1/2 h-4 w-0.5 -translate-x-1/2 bg-slate-500"></span>
                        <span class="absolute -top-[11px] h-3.5 w-3.5 -translate-x-1/2 rounded-full border-2 border-white shadow transition-all duration-700 dark:border-ink-800" :class="pulse.vwap.dist >= 0 ? 'bg-emerald-500' : 'bg-red-500'" :style="`left:${clamp(50 + pulse.vwap.dist / 0.6 * 50, 3, 97)}%`"></span>
                    </div>
                    <p class="num mt-1.5 flex justify-between text-[10px] t-muted"><span>below</span><span x-text="'VWAP ' + fmt(pulse.vwap.vwap, 0) + ' · ' + signed(pulse.vwap.pts, 0) + ' pts'"></span><span>above</span></p>
                </div>
            </template>
            <p class="mt-1 text-[11px] leading-snug t-muted" x-text="pulse?.vwap?.detail || ''"></p>
        </div>

        {{-- 9. Rejection --}}
        <div class="{{ $tile }}" :class="ps(pulse?.rejection?.state).edge">
            <div class="flex items-center justify-between gap-2">
                <p class="{{ $title }}">Quick rejection <x-help title="Wick rejections" align="right">Looks at the last two closed 5-minute candles for a long wick (more than half the candle's range) on a larger-than-usual candle — a sign that price was pushed into an area and quickly sent back. A long upper wick at a resistance level is bearish; a long lower wick at a support level is bullish.</x-help></p>
                <span class="rounded px-1.5 py-0.5 text-[10px] font-bold" :class="ps(pulse?.rejection?.state).chip" x-text="ps(pulse?.rejection?.state).label"></span>
            </div>
            <div class="mt-1 flex items-center gap-3">
                {{-- the candle itself --}}
                <template x-if="pulse?.rejection?.candle">
                    <div class="relative h-12 w-6 shrink-0" x-data="{ get c() { const k = pulse.rejection.candle, r = (k.high - k.low) || 1, y = (v) => (k.high - v) / r * 100; return { top: y(Math.max(k.open, k.close)), bot: y(Math.min(k.open, k.close)), up: k.close >= k.open }; } }" role="img" aria-label="Last candle shape">
                        <span class="absolute inset-y-0 left-1/2 w-px -translate-x-1/2 bg-slate-500"></span>
                        <span class="absolute left-1 right-1 rounded-sm transition-all duration-500" :class="c.up ? 'bg-emerald-500' : 'bg-red-500'" :style="`top:${c.top}%;height:${Math.max(4, c.bot - c.top)}%`"></span>
                    </div>
                </template>
                <p class="text-sm font-bold leading-snug" :class="ps(pulse?.rejection?.state).text" x-text="pulse?.rejection?.headline || '…'"></p>
            </div>
            <p class="mt-1.5 text-[11px] leading-snug t-muted" x-text="pulse?.rejection?.detail || ''"></p>
        </div>
    </div>
</section>
