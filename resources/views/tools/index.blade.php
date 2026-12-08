@extends('layouts.app')
@section('title', 'Trading tools')
@section('content')
<div class="grid gap-6 lg:grid-cols-2">
    {{-- Position size --}}
    <div class="card" x-data="{ capital: 200000, riskPct: 1, entry: 120, stop: 100, lot: {{ (int) \App\Services\TwConfig::get('nifty_lot_size', 75) }},
            get riskAmt() { return this.capital * this.riskPct / 100 },
            get perUnit() { return Math.abs(this.entry - this.stop) },
            get lots() { return this.perUnit > 0 ? Math.floor(this.riskAmt / (this.perUnit * this.lot)) : 0 },
            get capitalUsed() { return this.lots * this.lot * this.entry } }">
        <div class="card-h"><h2 class="card-t">Option position-size calculator</h2></div>
        <div class="card-b grid gap-4 sm:grid-cols-2">
            <div><label class="label">Trading capital (₹)</label><input type="number" x-model.number="capital" class="input"></div>
            <div><label class="label">Risk per trade (%)</label><input type="number" step="0.1" x-model.number="riskPct" class="input"></div>
            <div><label class="label">Entry premium (₹)</label><input type="number" step="0.05" x-model.number="entry" class="input"></div>
            <div><label class="label">Stop-loss premium (₹)</label><input type="number" step="0.05" x-model.number="stop" class="input"></div>
            <div><label class="label">Lot size</label><input type="number" x-model.number="lot" class="input"></div>
            <div class="rounded-xl bg-brand-50 p-4 dark:bg-brand-500/10 sm:row-span-1">
                <p class="text-[11px] t-muted">Max lots</p>
                <p class="num text-3xl font-bold text-brand-700 dark:text-brand-300" x-text="lots"></p>
            </div>
            <div class="sm:col-span-2 grid grid-cols-3 gap-3 text-sm">
                <div><p class="text-[11px] t-muted">Max loss allowed</p><p class="num font-semibold t-down" x-text="'₹' + tw.fmt(riskAmt, 0)"></p></div>
                <div><p class="text-[11px] t-muted">Risk if SL hits</p><p class="num font-semibold" x-text="'₹' + tw.fmt(lots * lot * perUnit, 0)"></p></div>
                <div><p class="text-[11px] t-muted">Premium deployed</p><p class="num font-semibold" x-text="'₹' + tw.fmt(capitalUsed, 0)"></p></div>
            </div>
            <p class="sm:col-span-2 text-xs t-muted">Professional traders usually risk 0.5–2% of capital per trade. If the result is 0 lots, the stop is too wide for your risk budget.</p>
        </div>
    </div>

    {{-- Risk : reward --}}
    <div class="card" x-data="{ entry: 120, stop: 100, target: 170, lots: 1, lot: {{ (int) \App\Services\TwConfig::get('nifty_lot_size', 75) }}, winRate: 45,
            get risk() { return Math.abs(this.entry - this.stop) }, get reward() { return Math.abs(this.target - this.entry) },
            get rr() { return this.risk ? this.reward / this.risk : 0 },
            get breakeven() { return 100 / (1 + this.rr) },
            get expectancy() { return (this.winRate / 100) * this.reward - (1 - this.winRate / 100) * this.risk } }">
        <div class="card-h"><h2 class="card-t">Risk : reward &amp; expectancy</h2></div>
        <div class="card-b grid gap-4 sm:grid-cols-3">
            <div><label class="label">Entry</label><input type="number" step="0.05" x-model.number="entry" class="input"></div>
            <div><label class="label">Stop-loss</label><input type="number" step="0.05" x-model.number="stop" class="input"></div>
            <div><label class="label">Target</label><input type="number" step="0.05" x-model.number="target" class="input"></div>
            <div><label class="label">Lots</label><input type="number" x-model.number="lots" class="input"></div>
            <div><label class="label">Lot size</label><input type="number" x-model.number="lot" class="input"></div>
            <div><label class="label">Your win rate %</label><input type="number" x-model.number="winRate" class="input"></div>
            <div class="sm:col-span-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="rounded-xl bg-slate-50 p-3 dark:bg-white/5"><p class="text-[11px] t-muted">R : R</p><p class="num text-xl font-bold" x-text="'1 : ' + tw.fmt(rr, 2)"></p></div>
                <div class="rounded-xl bg-slate-50 p-3 dark:bg-white/5"><p class="text-[11px] t-muted">Break-even win %</p><p class="num text-xl font-bold" x-text="tw.fmt(breakeven, 1) + '%'"></p></div>
                <div class="rounded-xl bg-red-50 p-3 dark:bg-red-500/10"><p class="text-[11px] t-muted">Loss at SL</p><p class="num text-xl font-bold t-down" x-text="'₹' + tw.fmt(risk * lots * lot, 0)"></p></div>
                <div class="rounded-xl bg-emerald-50 p-3 dark:bg-emerald-500/10"><p class="text-[11px] t-muted">Profit at target</p><p class="num text-xl font-bold t-up" x-text="'₹' + tw.fmt(reward * lots * lot, 0)"></p></div>
            </div>
            <p class="sm:col-span-3 text-sm">Expectancy per trade: <span class="num font-bold" :class="tw.tone(expectancy)" x-text="'₹' + tw.fmt(expectancy * lots * lot, 0)"></span> <span class="text-xs t-muted">(positive = an edge over many trades)</span></p>
        </div>
    </div>

    {{-- Pivot calculator --}}
    <div class="card" x-data="{ h: 0, l: 0, c: 0,
            get p() { return (this.h + this.l + this.c) / 3 },
            get rows() { const p = this.p, h = this.h, l = this.l; const bc = (h + l) / 2, tc = 2 * p - bc;
                return [['R3', h + 2 * (p - l)], ['R2', p + (h - l)], ['R1', 2 * p - l], ['Pivot', p], ['S1', 2 * p - h], ['S2', p - (h - l)], ['S3', l - 2 * (h - p)], ['CPR top', Math.max(tc, bc)], ['CPR bottom', Math.min(tc, bc)]] } }">
        <div class="card-h"><h2 class="card-t">Pivot point &amp; CPR calculator</h2></div>
        <div class="card-b">
            <div class="grid grid-cols-3 gap-3">
                <div><label class="label">Prev. high</label><input type="number" step="0.05" x-model.number="h" class="input"></div>
                <div><label class="label">Prev. low</label><input type="number" step="0.05" x-model.number="l" class="input"></div>
                <div><label class="label">Prev. close</label><input type="number" step="0.05" x-model.number="c" class="input"></div>
            </div>
            <div class="mt-4 grid grid-cols-3 gap-2 text-sm" x-show="h && l && c">
                <template x-for="[k, v] in rows" :key="k">
                    <div class="rounded-lg px-3 py-2" :class="k.startsWith('R') ? 'bg-red-50 dark:bg-red-500/10' : k.startsWith('S') ? 'bg-brand-50 dark:bg-brand-500/10' : 'bg-slate-100 dark:bg-white/5'">
                        <p class="text-[11px] t-muted" x-text="k"></p><p class="num font-semibold" x-text="tw.fmt(v)"></p>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- Expected move --}}
    <div class="card" x-data="{ spot: 24000, vix: 14, days: 1,
            get move() { return this.spot * (this.vix / 100) * Math.sqrt(this.days / 365) } }">
        <div class="card-h"><h2 class="card-t">Expected move from India VIX</h2></div>
        <div class="card-b">
            <div class="grid grid-cols-3 gap-3">
                <div><label class="label">Nifty spot</label><input type="number" x-model.number="spot" class="input"></div>
                <div><label class="label">India VIX</label><input type="number" step="0.01" x-model.number="vix" class="input"></div>
                <div><label class="label">Calendar days</label><input type="number" x-model.number="days" class="input"></div>
            </div>
            <div class="mt-4 grid grid-cols-3 gap-3 text-center">
                <div class="rounded-xl bg-brand-50 p-3 dark:bg-brand-500/10"><p class="text-[11px] t-muted">Lower (1σ)</p><p class="num text-lg font-bold" x-text="tw.fmt(spot - move, 0)"></p></div>
                <div class="rounded-xl bg-slate-50 p-3 dark:bg-white/5"><p class="text-[11px] t-muted">± move</p><p class="num text-lg font-bold" x-text="'± ' + tw.fmt(move, 0)"></p></div>
                <div class="rounded-xl bg-red-50 p-3 dark:bg-red-500/10"><p class="text-[11px] t-muted">Upper (1σ)</p><p class="num text-lg font-bold" x-text="tw.fmt(spot + move, 0)"></p></div>
            </div>
            <p class="mt-3 text-xs t-muted">VIX is the market's annualised expected volatility. About 68% of the time Nifty stays inside the 1σ range for the period.</p>
        </div>
    </div>
</div>
@endsection
