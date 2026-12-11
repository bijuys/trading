{{-- Live "who is in control" badge over the chart (inside a liveChart scope) --}}
<div x-show="show.flow && (flowLive?.m2 || flowInfo)" x-cloak class="pointer-events-none absolute left-2 top-2 z-10 w-44 rounded-lg border border-slate-200/70 bg-white/90 px-2.5 py-1.5 shadow-sm backdrop-blur dark:border-white/10 dark:bg-ink-800/90">
    <template x-if="flowLive?.m2">
        <div>
            <p class="flex items-center gap-1.5 text-[11px] font-bold"
               :class="flowLive.m2.buy_pct >= 60 ? 'text-blue-700 dark:text-blue-300' : flowLive.m2.buy_pct <= 40 ? 'text-red-700 dark:text-red-300' : 'text-slate-600 dark:text-slate-300'">
                <span class="relative flex h-2 w-2"><span class="absolute inline-flex h-full w-full animate-ping rounded-full opacity-70" :class="flowLive.m2.buy_pct >= 50 ? 'bg-blue-500' : 'bg-red-500'"></span><span class="relative inline-flex h-2 w-2 rounded-full" :class="flowLive.m2.buy_pct >= 50 ? 'bg-blue-600' : 'bg-red-600'"></span></span>
                <span x-text="flowLive.m2.buy_pct >= 60 ? 'Buyers in control' : flowLive.m2.buy_pct <= 40 ? 'Sellers in control' : 'Balanced'"></span>
            </p>
            <div class="mt-1 flex h-1.5 overflow-hidden rounded-full bg-red-500"><span class="bg-blue-600 transition-all duration-700" :style="`width:${flowLive.m2.buy_pct}%`"></span></div>
            <p class="num mt-0.5 flex justify-between text-[10px] text-slate-500 dark:text-slate-400">
                <span x-text="'Buy ' + flowLive.m2.buy_pct + '% · 2m'"></span>
                <span x-show="flowLive.m5" x-text="'5m ' + (flowLive.m5?.buy_pct ?? '—') + '%'"></span>
            </p>
        </div>
    </template>
    <p x-show="!flowLive?.m2" class="text-[10px] leading-snug text-slate-500 dark:text-slate-400">
        <span class="font-semibold">Order flow: estimated.</span> Live buyer/seller split starts once the Fyers order book has been read a few times.
    </p>
</div>
