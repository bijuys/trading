import Alpine from 'alpinejs';
import { createChart, CandlestickSeries, BarSeries, LineSeries, AreaSeries, BaselineSeries, HistogramSeries, LineStyle, CrosshairMode, ColorType } from 'lightweight-charts';

// ---------------------------------------------------------------- helpers
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content;

async function api(url, opts = {}) {
    const res = await fetch(url, {
        credentials: 'same-origin',
        ...opts,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrf(),
            ...(opts.body ? { 'Content-Type': 'application/json' } : {}),
            ...(opts.headers || {}),
        },
    });
    if (res.status === 401 || res.status === 419) { window.location.href = '/login'; return null; }
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw Object.assign(new Error(data.error || data.message || `HTTP ${res.status}`), { data, status: res.status });
    return data;
}

const nf = (d) => new Intl.NumberFormat('en-IN', { minimumFractionDigits: d, maximumFractionDigits: d });
const fmt = (n, d = 2) => (n === null || n === undefined || Number.isNaN(+n) ? '—' : nf(d).format(+n));
const signed = (n, d = 2) => (n === null || n === undefined ? '—' : (n > 0 ? '+' : '') + fmt(n, d));
const pct = (n) => (n === null || n === undefined ? '—' : signed(n, 2) + '%');
const tone = (n) => (n > 0 ? 't-up' : n < 0 ? 't-down' : 't-muted');
const chip = (n) => (n > 0 ? 'chip-up' : n < 0 ? 'chip-down' : 'chip-flat');
// Indian short format for big quantities / ₹ crore
const compact = (n) => {
    if (n === null || n === undefined) return '—';
    const a = Math.abs(n);
    if (a >= 1e7) return fmt(n / 1e7, 2) + ' Cr';
    if (a >= 1e5) return fmt(n / 1e5, 2) + ' L';
    if (a >= 1e3) return fmt(n / 1e3, 1) + ' K';
    return fmt(n, 0);
};

// localStorage can throw (private mode, blocked storage) — always go through these
const ls = {
    get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
    set(k, v) { try { localStorage.setItem(k, v); } catch (e) { /* ignore */ } },
};

window.tw = { api, fmt, signed, pct, tone, chip, compact, ls };

const isDark = () => document.documentElement.classList.contains('dark');

// Run a task now and every `ms`, paused while the tab is hidden.
function every(ms, fn) {
    let t = null;
    const tick = async () => { if (!document.hidden) { try { await fn(); } catch (e) { /* shown by caller */ } } t = setTimeout(tick, ms); };
    tick();
    document.addEventListener('visibilitychange', () => { if (!document.hidden) { clearTimeout(t); tick(); } });
    return () => clearTimeout(t);
}

// ---------------------------------------------------------------- theme
Alpine.data('theme', () => ({
    dark: isDark(),
    toggle() {
        this.dark = !this.dark;
        document.documentElement.classList.toggle('dark', this.dark);
        try { localStorage.setItem('tw-theme', this.dark ? 'dark' : 'light'); } catch (e) { /* storage unavailable */ }
        window.dispatchEvent(new CustomEvent('tw-theme', { detail: this.dark }));
    },
}));

// ---------------------------------------------------------------- dashboard data
const dashboardData = (cfg) => ({
    snap: null, opt: null, tech: null, news: [], fii: null, comments: [], commentaryState: null, minis: null, breadth: null, pulse: null,
    err: { snap: null, opt: null, news: null, fii: null, breadth: null },
    newsTab: 'all', flash: {}, prev: {},
    ...window.tw,

    init() {
        every(cfg.refresh * 1000, () => this.loadSnapshot());
        every(60_000, () => this.loadOptions());
        every(300_000, () => this.loadNews());
        every(1_800_000, () => this.loadFii());
        every(30_000, () => this.loadCommentary());
        every(60_000, () => this.loadMinis());
        every(15_000, () => this.loadPulse());
        every(Math.max(15, cfg.refresh) * 1000, () => this.loadBreadth());
        window.addEventListener('tw-tech', (e) => { this.tech = e.detail; });
    },

    async loadSnapshot() {
        try {
            const s = await api(cfg.urls.snapshot);
            if (!s) return;
            // flash cells whose price moved
            for (const k of ['nifty', 'banknifty', 'vix', 'nifty_fut']) {
                const lp = s.indices?.[k]?.lp;
                if (this.prev[k] !== undefined && lp !== undefined && lp !== this.prev[k]) {
                    this.flash[k] = lp > this.prev[k] ? 'flash-up' : 'flash-down';
                    setTimeout(() => (this.flash[k] = ''), 900);
                }
                this.prev[k] = lp;
            }
            this.snap = s; this.err.snap = null;
        } catch (e) { this.err.snap = e.message; }
    },
    async loadOptions() {
        try { const o = await api(cfg.urls.options); this.opt = o?.unavailable ? null : o; this.err.opt = o?.unavailable ? 'Option chain unavailable right now.' : null;
            window.dispatchEvent(new CustomEvent('tw-options', { detail: this.opt }));
        } catch (e) { this.err.opt = e.message; }
    },
    async loadNews() {
        try { this.news = (await api(cfg.urls.news))?.items || []; this.err.news = null; } catch (e) { this.err.news = e.message; }
    },
    async loadFii() {
        try { this.fii = (await api(cfg.urls.fii))?.rows || null; this.err.fii = this.fii ? null : 'NSE did not respond. Will retry.'; } catch (e) { this.err.fii = e.message; }
    },
    async loadCommentary() {
        try { const r = await api(cfg.urls.commentary); this.comments = r?.items || []; this.commentaryState = r; } catch (e) { /* keep last */ }
    },
    async loadBreadth() {
        try { const b = await api(cfg.urls.breadth); this.breadth = b?.unavailable ? null : b; this.err.breadth = b?.unavailable ? 'Breadth data unavailable right now.' : null; } catch (e) { this.err.breadth = e.message; }
    },
    async loadPulse() {
        try { this.pulse = await api(cfg.urls.pulse); } catch (e) { /* keep last */ }
    },
    // colour set for a pulse read
    ps(st) {
        return {
            bull: { chip: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-200', edge: 'border-l-emerald-500', text: 't-up', label: 'Bullish' },
            bear: { chip: 'bg-red-100 text-red-800 dark:bg-red-500/20 dark:text-red-200', edge: 'border-l-red-500', text: 't-down', label: 'Bearish' },
            warn: { chip: 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-200', edge: 'border-l-amber-500', text: 'text-amber-700 dark:text-amber-300', label: 'Watch' },
            neutral: { chip: 'bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-300', edge: 'border-l-slate-300 dark:border-l-slate-600', text: 't-muted', label: 'Neutral' },
            na: { chip: 'bg-slate-100 text-slate-400 dark:bg-white/5 dark:text-slate-500', edge: 'border-l-slate-200 dark:border-l-white/10', text: 't-muted', label: 'n/a' },
        }[st || 'na'];
    },
    pct1(v) { return v === null || v === undefined ? '—' : (v > 0 ? '+' : '') + v.toFixed(1) + '%'; },

    async loadMinis() {
        try { this.minis = await api(cfg.urls.minis); } catch (e) { /* keep last */ }
    },

    // ----- mini line charts (SVG). Geometry in a 160×56 box; today's open drawn dashed.
    spark(m, w = 160, h = 56) {
        const pts = m.points || []; if (pts.length < 2) return null;
        const vals = pts.map((p) => p[1]);
        const base = m.open || pts[0][1]; // today's open (first candle if the open isn't reported)
        let lo = Math.min(...vals), hi = Math.max(...vals);
        if (base) { lo = Math.min(lo, base); hi = Math.max(hi, base); }
        const pad = (hi - lo) * 0.08 || 1; lo -= pad; hi += pad;
        const t0 = pts[0][0], t1 = pts[pts.length - 1][0];
        // full session width (09:15–15:30) so a morning chart doesn't look stretched
        const dayStart = t0 - (t0 % 86400) + 9 * 3600 + 15 * 60, dayEnd = dayStart + 375 * 60;
        const x0 = Math.min(t0, dayStart), x1 = Math.max(t1, dayEnd);
        const X = (t) => ((t - x0) / (x1 - x0)) * w, Y = (v) => h - ((v - lo) / (hi - lo)) * h;
        const xy = pts.map((p) => [X(p[0]), Y(p[1])]);
        const line = 'M' + xy.map((q) => q[0].toFixed(1) + ',' + q[1].toFixed(1)).join(' L');
        const area = line + ` L${xy[xy.length - 1][0].toFixed(1)},${h} L${xy[0][0].toFixed(1)},${h} Z`;
        const sinceOpen = base ? ((m.lp ?? vals[vals.length - 1]) - base) / base * 100 : (m.chp ?? 0);
        return { line, area, xy, prevY: base ? Y(base) : null, up: sinceOpen >= 0, sinceOpen, w, h, x0, x1 };
    },
    // Volume bars along the bottom of a mini chart (bottom ~30% of the box), aligned to the price line's time axis
    sparkVol(m, g) {
        const v = this.vol(m.key); if (!v || !g || !v.series?.length) return [];
        const max = Math.max(...v.series.map((p) => p[1])) || 1, bw = 100 / 75 * 0.7, last = v.series.length - 1;
        return v.series.map((p, i) => ({
            left: (p[0] + 150 - g.x0) / (g.x1 - g.x0) * 100 - bw / 2, width: bw,
            pct: Math.max(2, p[1] / max * 30), last: i === last,   // bars use the bottom 30% of the box
        }));
    },
    sparkHover(e, m, g) {
        const box = e.currentTarget.getBoundingClientRect();
        const x = ((e.clientX - box.left) / box.width) * g.w;
        let best = 0; g.xy.forEach((q, i) => { if (Math.abs(q[0] - x) < Math.abs(g.xy[best][0] - x)) best = i; });
        const p = m.points[best];
        const t = new Date(p[0] * 1000).toISOString().slice(11, 16);
        const vp = (this.vol(m.key)?.series || []).find((q) => Math.abs(q[0] - p[0]) < 150);
        return { i: best, x: g.xy[best][0], y: g.xy[best][1], text: `${t}  ${fmt(p[1])}` + (vp ? `  · vol ${compact(vp[1])}` : '') };
    },

    q(key) { return this.snap?.indices?.[key] || null; },

    // ----- at-a-glance visuals for the ticker cards and the signal strip
    clamp(v, a = 0, b = 100) { return Math.max(a, Math.min(b, v)); },
    // Mood from % change: label, arrow and colour classes
    mood(chp) {
        if (chp === null || chp === undefined) return { label: '', arrow: '', tone: 'flat', card: '', bar: 'bg-slate-300 dark:bg-slate-600' };
        const t = chp >= 1 ? ['Strongly bullish', '⇈', 'up'] : chp >= 0.25 ? ['Bullish', '↑', 'up'] : chp > -0.25 ? ['Flat', '→', 'flat'] : chp > -1 ? ['Bearish', '↓', 'down'] : ['Strongly bearish', '⇊', 'down'];
        return {
            label: t[0], arrow: t[1], tone: t[2],
            card: t[2] === 'up' ? 'bg-gradient-to-br from-emerald-50 via-white to-white dark:from-emerald-500/10 dark:via-ink-800 dark:to-ink-800'
                : t[2] === 'down' ? 'bg-gradient-to-br from-red-50 via-white to-white dark:from-red-500/10 dark:via-ink-800 dark:to-ink-800' : '',
            bar: t[2] === 'up' ? 'bg-emerald-500' : t[2] === 'down' ? 'bg-red-500' : 'bg-slate-400',
            text: t[2] === 'up' ? 't-up' : t[2] === 'down' ? 't-down' : 't-muted',
        };
    },
    // Where today's price and open sit inside today's low–high range (0–100 %)
    dayRange(k) {
        const q = this.q(k); if (!q || !q.high || !q.low) return null;
        const lo = q.low, hi = q.high, span = hi - lo || 1;
        const P = (v) => this.clamp((v - lo) / span * 100);
        return { lp: P(q.lp), open: q.open ? P(q.open) : null, low: 0, high: 100,
            fromOpen: q.open ? q.lp - q.open : null, inRange: this.clamp((q.lp - q.low) / ((q.high - q.low) || 1) * 100) };
    },
    // Semicircle gauge needle angle (-90 = left end, +90 = right end)
    needle(v, min, max) { return v === null || v === undefined ? -90 : -90 + this.clamp((v - min) / (max - min) * 100) * 1.8; },
    get premiumPos() { const p = this.snap?.futures_premium; return p === null || p === undefined ? 50 : this.clamp(50 + p / 200 * 50); },
    get premiumRead() {
        const p = this.snap?.futures_premium; if (p === null || p === undefined) return '';
        return p > 120 ? 'Rich premium — longs in charge' : p > 40 ? 'Healthy premium — mild long bias' : p > 0 ? 'Thin premium — no conviction' : 'Discount — shorts in charge';
    },
    // Macro impact on Indian equities: rising crude / rising USDINR = headwind
    macroImpact(k) {
        const c = this.snap?.macro?.[k]?.chp; if (c === null || c === undefined) return null;
        const bad = c > 0.15, good = c < -0.15;
        return { label: bad ? 'Headwind for Nifty' : good ? 'Tailwind for Nifty' : 'Neutral for Nifty', cls: bad ? 'chip-down' : good ? 'chip-up' : 'chip-flat',
            pos: this.clamp(50 + c / 3 * 50), bar: c >= 0 ? 'bg-red-500' : 'bg-emerald-500' };
    },
    // Spot and max pain on one number line
    get maxPainView() {
        const mp = this.opt?.max_pain, spot = this.q('nifty')?.lp; if (!mp || !spot) return null;
        const d = mp - spot, pad = Math.max(Math.abs(d) * 0.35, 40), lo = Math.min(mp, spot) - pad, hi = Math.max(mp, spot) + pad;
        const P = (v) => (v - lo) / (hi - lo) * 100;
        return { spot: P(spot), mp: P(mp), d, dir: d > 0 ? 'up' : 'down' };
    },
    // Spot between OI support and resistance
    get srView() {
        const s = this.opt?.support?.[0]?.strike, r = this.opt?.resistance?.[0]?.strike, spot = this.q('nifty')?.lp;
        if (!s || !r || !spot) return null;
        const lo = Math.min(s, r), hi = Math.max(s, r);
        const pos = this.clamp((spot - lo) / ((hi - lo) || 1) * 100, -6, 106);
        return { pos: this.clamp(pos, 0, 100), toS: spot - s, toR: r - spot, out: spot < lo ? 'below support' : spot > hi ? 'above resistance' : null };
    },
    get vwapView() {
        const v = this.tech?.summary?.vwap, last = this.tech?.summary?.last; if (!v || !last) return null;
        const d = (last - v) / v * 100;
        return { d, pos: this.clamp(50 + d / 0.6 * 50, 3, 97) };
    },
    // ----- volume
    vol(k) { return this.minis?.volumes?.[k] || null; },
    volLevel(v) {
        const r = v?.rvol; if (r === null || r === undefined) return { label: '', seg: 0, cls: 't-muted', bar: 'bg-slate-300' };
        const seg = r >= 1.5 ? 5 : r >= 1.1 ? 4 : r >= 0.8 ? 3 : r >= 0.5 ? 2 : 1;
        return { seg, label: ['', 'Very low vol', 'Low vol', 'Normal vol', 'High vol', 'Very high vol'][seg],
            cls: seg >= 4 ? 'text-brand-700 dark:text-brand-300' : seg <= 2 ? 'text-slate-400 dark:text-slate-500' : 't-muted',
            bar: seg >= 4 ? 'bg-brand-600 dark:bg-brand-400' : seg === 3 ? 'bg-slate-500 dark:bg-slate-400' : 'bg-slate-400 dark:bg-slate-500' };
    },
    // Tiny bar chart of today's last 5-minute volumes; dashed line = usual volume at that time
    // (HTML bars: Alpine templates can't loop inside SVG). avg tick = usual volume for that 5-minute slot
    volBars(v) {
        const b = (v?.bars || []).slice(-12); if (!b.length) return null;
        const max = Math.max(...b.map((x) => Math.max(x[1], x[2] || 0))) || 1;
        return { rects: b.map((x, i) => {
            const pct = Math.max(6, x[1] / max * 100);
            return { pct, last: i === b.length - 1, avg: x[2], avgRel: x[2] ? Math.min(100, (x[2] / max * 100) / pct * 100) : 0 };
        }) };
    },
    vshort(n) { // compact volume for tight spaces: 6.8Cr, 68L, 2.2K
        if (n === null || n === undefined) return '—';
        const a = Math.abs(n), f = (x) => (x >= 100 ? Math.round(x) : x >= 10 ? x.toFixed(0) : x.toFixed(1));
        return a >= 1e7 ? f(a / 1e7) + 'Cr' : a >= 1e5 ? f(a / 1e5) + 'L' : a >= 1e3 ? f(a / 1e3) + 'K' : String(Math.round(a));
    },
    ratio(r) { return r === null || r === undefined ? '—' : (r >= 10 ? Math.round(r) : r.toFixed(1)) + '×'; },
    get hwSplit() {
        const b = this.snap?.heavyweight_breadth; if (!b) return null;
        const t = (b.advancing + b.declining) || 1; return { up: b.advancing / t * 100, ...b };
    },
    get filteredNews() { return this.newsTab === 'all' ? this.news : this.news.filter((n) => n.category === this.newsTab); },
    get pcrPos() { const p = this.opt?.pcr ?? 1; return Math.max(0, Math.min(100, ((p - 0.5) / 1.2) * 100)); },
    get vixMood() {
        const v = this.q('vix')?.lp; if (!v) return null;
        return v < 12 ? 'Calm — option premiums cheap' : v < 16 ? 'Normal volatility' : v < 20 ? 'Elevated — wider swings' : 'High fear — size down';
    },
    // Plain-English read of call vs put OI change (writers' positioning)
    oiRead(ce, pe) {
        if (ce == null || pe == null) return { text: '', tone: 'neutral' };
        if (ce < 0 && pe > 0) return { text: 'Call unwinding + put writing — bullish', tone: 'bullish' };
        if (pe < 0 && ce > 0) return { text: 'Put unwinding + call writing — bearish', tone: 'bearish' };
        if (ce < 0 && pe < 0) return { text: 'Both sides unwinding — expect a bigger move', tone: 'neutral' };
        if (pe > ce * 1.2) return { text: 'Put writers more active — support building (bullish tilt)', tone: 'bullish' };
        if (ce > pe * 1.2) return { text: 'Call writers more active — resistance building (bearish tilt)', tone: 'bearish' };
        return { text: 'Calls and puts adding evenly — range-bound', tone: 'neutral' };
    },
    oiBar(ce, pe) { const t = Math.abs(ce || 0) + Math.abs(pe || 0); return t ? Math.round(Math.abs(pe || 0) / t * 100) : 50; },
    oiMax() { return Math.max(1, ...(this.opt?.strikes || []).flatMap((r) => [r.ce_oi, r.pe_oi])); },
    fiiNet(cat) { const r = (this.fii || []).find((x) => x.category.toUpperCase().startsWith(cat)); return r ? r.net : null; },
    fiiRow(cat) { return (this.fii || []).find((x) => x.category.toUpperCase().startsWith(cat)) || null; },
});
Alpine.data('dashboard', dashboardData);

// ---------------------------------------------------------------- terminal (grid) view: same data, arranged as live panels
// Object spread would freeze the dashboard's getters, so properties are copied with their descriptors.
const mergeObj = (a, b) => Object.defineProperties(a, Object.getOwnPropertyDescriptors(b));
Alpine.data('terminal', (cfg) => {
    const base = dashboardData(cfg);
    const baseInit = base.init;
    return mergeObj(base, {
        clock: '', tape: [], log: [], radarCur: null, lastPulseKey: {}, lastCommentId: null, tapeDir: {},
        init() {
            baseInit.call(this);
            const tick = () => { this.clock = new Date().toLocaleTimeString('en-GB', { timeZone: 'Asia/Kolkata', hour12: false }); };
            tick(); setInterval(tick, 1000);
            this.$watch('snap', (s) => this.onSnap(s));
            this.$watch('pulse', (p) => this.onPulse(p));
            this.$watch('comments', (c) => this.onComments(c));
            try { this.log = JSON.parse(sessionStorage.getItem('tw-term-log') || '[]'); } catch (e) { this.log = []; }
        },
        now() { return new Date().toLocaleTimeString('en-GB', { timeZone: 'Asia/Kolkata', hour12: false }); },
        pushLog(kind, text, st = 'neutral') {
            const last = this.log[0];
            if (last && last.text === text) return;
            this.log.unshift({ id: Date.now() + Math.random(), t: this.now(), kind, text, st });
            this.log = this.log.slice(0, 60);
            try { sessionStorage.setItem('tw-term-log', JSON.stringify(this.log)); } catch (e) { /* ignore */ }
        },
        // every snapshot = one tape print per instrument whose price moved
        onSnap(s) {
            if (!s?.indices) return;
            for (const [k, label] of [['nifty', 'NIFTY'], ['nifty_fut', 'NIFTY FUT'], ['banknifty', 'BANK NIFTY']]) {
                const q = s.indices[k]; if (!q?.lp) continue;
                const prev = this.tapeDir[k];
                if (prev !== undefined && prev !== q.lp) {
                    this.tape.unshift({ id: Date.now() + k, t: this.now(), label, lp: q.lp, d: q.lp - prev, chp: q.chp });
                }
                this.tapeDir[k] = q.lp;
            }
            for (const b of (s.orderflow?.big_trades || []).slice(0, 3)) {
                const key = 'bt' + b.time + b.qty;
                if (!this.lastPulseKey[key]) { this.lastPulseKey[key] = 1; this.pushLog('PRINT', `Big ${b.side} print ${b.lots} lots @ ${fmt(b.price)}`, b.side === 'buy' ? 'bull' : b.side === 'sell' ? 'bear' : 'neutral'); }
            }
            this.tape = this.tape.slice(0, 40);
        },
        // log every read whose headline changed
        onPulse(p) {
            if (!p) return;
            const names = { aggression: 'FLOW', momentum: 'VOL', strength: 'TREND', levels: 'LEVEL', confirmation: 'BREADTH', premium: 'OPTN', buildup: 'OI', vwap: 'VWAP', rejection: 'WICK' };
            for (const [k, tag] of Object.entries(names)) {
                const r = p[k]; if (!r || r.state === 'na') continue;
                if (this.lastPulseKey[k] !== r.headline) {
                    if (this.lastPulseKey[k] !== undefined) this.pushLog(tag, r.headline, r.state);
                    this.lastPulseKey[k] = r.headline;
                }
            }
            if (p.verdict && this.lastPulseKey.verdict !== p.verdict.label) {
                this.pushLog('BIAS', p.verdict.label + ' — ' + p.verdict.summary, p.verdict.state);
                this.lastPulseKey.verdict = p.verdict.label;
            }
            this.animateRadar();
        },
        onComments(c) {
            const top = c?.[0]; if (!top || top.id === this.lastCommentId) return;
            this.lastCommentId = top.id;
            this.pushLog('NOTE', top.text || top.body || '', top.bias === 'bullish' ? 'bull' : top.bias === 'bearish' ? 'bear' : 'neutral');
        },

        // ---- pulse radar: 9 reads on 9 spokes; outer = bullish, centre = bearish, middle ring = neutral
        radarKeys: ['aggression', 'momentum', 'strength', 'buildup', 'premium', 'vwap', 'confirmation', 'levels', 'rejection'],
        radarLabels: ['Flow', 'Volume', 'Strength', 'Build-up', 'Premium', 'VWAP', 'Breadth', 'Levels', 'Wicks'],
        radarTarget() {
            return this.radarKeys.map((k) => { const st = this.pulse?.[k]?.state; return st === 'bull' ? 1 : st === 'bear' ? 0.12 : st === 'na' || !st ? 0.35 : 0.55; });
        },
        animateRadar() {
            const to = this.radarTarget(), from = this.radarCur || to.map(() => 0.35), t0 = performance.now();
            const step = (t) => {
                const k = Math.min(1, (t - t0) / 700), e = 1 - Math.pow(1 - k, 3);
                this.radarCur = from.map((v, i) => v + (to[i] - v) * e);
                if (k < 1) requestAnimationFrame(step);
            };
            requestAnimationFrame(step);
        },
        radarPt(i, r, R = 80, c = 100) { const a = -Math.PI / 2 + i * 2 * Math.PI / 9; return [c + Math.cos(a) * R * r, c + Math.sin(a) * R * r]; },
        get radarPoly() { return (this.radarCur || this.radarTarget()).map((r, i) => this.radarPt(i, r).map((v) => v.toFixed(1)).join(',')).join(' '); },
        ring(r) { return Array.from({ length: 9 }, (_, i) => this.radarPt(i, r).join(',')).join(' '); },

        // ---- futures candles split into buy / sell volume (estimate: close position inside the candle's range)
        get futCandles() { return this.tech?.fut_today || []; },
        split(c) { const r = c[2] - c[3]; const b = r > 0 ? (c[4] - c[3]) / r : 0.5; return { buy: c[5] * b, sell: c[5] * (1 - b) }; },
        band() { const fc = this.futCandles; if (!fc.length) return 10; const span = Math.max(...fc.map((c) => c[2])) - Math.min(...fc.map((c) => c[3])); return span > 400 ? 20 : span > 150 ? 10 : 5; },
        // Volume at price: each candle's volume spread evenly over the price bands it traded through
        get vap() {
            const fc = this.futCandles; if (!fc.length) return null;
            const bw = this.band(), m = {};
            for (const c of fc) {
                const lo = Math.floor(c[3] / bw) * bw, hi = Math.floor(c[2] / bw) * bw, n = (hi - lo) / bw + 1, sp = this.split(c);
                for (let p = lo; p <= hi; p += bw) { m[p] ??= { p, buy: 0, sell: 0 }; m[p].buy += sp.buy / n; m[p].sell += sp.sell / n; }
            }
            const rows = Object.values(m).sort((a, b) => b.p - a.p);
            const max = Math.max(...rows.map((r) => r.buy + r.sell)) || 1;
            const poc = rows.reduce((a, r) => (r.buy + r.sell > a.buy + a.sell ? r : a), rows[0]);
            const last = fc[fc.length - 1][4], lastBand = Math.floor(last / bw) * bw;
            // keep the 16 bands around the current price
            const idx = Math.max(0, rows.findIndex((r) => r.p === lastBand));
            const view = rows.slice(Math.max(0, idx - 8), Math.max(0, idx - 8) + 16);
            return { rows: view, max, poc, bw, last, lastBand, total: rows.reduce((a, r) => a + r.buy + r.sell, 0) };
        },
        // Footprint: last 8 candles × price bands, cell = buy − sell volume in that band
        get footprint() {
            const fc = this.futCandles.slice(-8); if (!fc.length) return null;
            const bw = this.band();
            const hi = Math.floor(Math.max(...fc.map((c) => c[2])) / bw) * bw, lo = Math.floor(Math.min(...fc.map((c) => c[3])) / bw) * bw;
            let prices = []; for (let p = hi; p >= lo; p -= bw) prices.push(p);
            const last = fc[fc.length - 1][4], lb = Math.floor(last / bw) * bw, li = prices.indexOf(lb);
            if (prices.length > 14) prices = prices.slice(Math.max(0, Math.min(li - 7, prices.length - 14)), Math.max(0, Math.min(li - 7, prices.length - 14)) + 14);
            const cells = fc.map((c) => {
                const clo = Math.floor(c[3] / bw) * bw, chi = Math.floor(c[2] / bw) * bw, n = (chi - clo) / bw + 1, sp = this.split(c);
                return prices.map((p) => (p >= clo && p <= chi ? (sp.buy - sp.sell) / n : null));
            });
            const max = Math.max(1, ...cells.flat().filter((v) => v !== null).map(Math.abs));
            const best = cells.flat().filter((v) => v !== null).reduce((a, v) => (Math.abs(v) > Math.abs(a) ? v : a), 0);
            return { prices, cells, max, times: fc.map((c) => new Date(c[0] * 1000).toISOString().slice(11, 16)), lastBand: lb, best, bw };
        },
        cellStyle(v, max) {
            if (v === null) return '';
            const a = Math.min(0.85, 0.12 + Math.abs(v) / max * 0.73);
            return v >= 0 ? `background: rgba(37, 99, 235, ${a})` : `background: rgba(220, 38, 38, ${a})`;
        },
        // Cumulative volume delta line (SVG path in a 300×90 box)
        get cvd() {
            const fc = this.futCandles; if (fc.length < 2) return null;
            let acc = 0; const pts = fc.map((c) => { const sp = this.split(c); acc += sp.buy - sp.sell; return acc; });
            const lo = Math.min(0, ...pts), hi = Math.max(0, ...pts), sp = hi - lo || 1;
            const X = (i) => i / (pts.length - 1) * 300, Y = (v) => 86 - (v - lo) / sp * 82;
            const line = pts.map((v, i) => `${i ? 'L' : 'M'}${X(i).toFixed(1)},${Y(v).toFixed(1)}`).join(' ');
            const buy = fc.reduce((a, c) => a + this.split(c).buy, 0), sell = fc.reduce((a, c) => a + this.split(c).sell, 0);
            return { line, area: `${line} L300,${Y(0).toFixed(1)} L0,${Y(0).toFixed(1)} Z`, zeroY: Y(0), net: acc, buy, sell, share: buy / ((buy + sell) || 1) * 100, up: acc >= 0 };
        },
        // Large print radar: big futures trades by time × size
        get prints() {
            const t = this.snap?.orderflow?.big_trades || []; if (!t.length) return null;
            const sec = (s) => { const [h, m, x] = s.split(':').map(Number); return h * 3600 + m * 60 + (x || 0); };
            const t1 = sec(this.now()), t0 = t1 - 3600, maxQ = Math.max(...t.map((x) => x.qty));
            return {
                dots: t.filter((x) => sec(x.time) >= t0).map((x, i) => ({ ...x, i, x: (sec(x.time) - t0) / 3600 * 100, y: 100 - Math.sqrt(x.qty / maxQ) * 88, r: 3 + Math.sqrt(x.qty / maxQ) * 9 })),
                top: [...t].sort((a, b) => b.qty - a.qty).slice(0, 3),
            };
        },
        // option chain rows around ATM for the matrix
        get chainRows() {
            const r = this.opt?.strikes || [], i = r.findIndex((x) => x.strike === this.opt?.atm);
            return i < 0 ? r.slice(0, 11) : r.slice(Math.max(0, i - 5), i + 6);
        },
        heat(v, max, pos = 'blue') { if (!v || !max) return ''; const a = Math.min(0.8, 0.08 + Math.abs(v) / max * 0.72); return pos === 'blue' ? `background: rgba(37,99,235,${a})` : `background: rgba(220,38,38,${a})`; },
    });
});

// ---------------------------------------------------------------- scrolling quote (only scrolls when it doesn't fit)
Alpine.data('marquee', () => ({
    on: false, dur: 20,
    init() {
        const check = () => {
            const item = this.$refs.item; if (!item) return;
            const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            this.on = !reduce && item.scrollWidth > this.$el.clientWidth + 2;
            this.dur = Math.max(14, Math.round(item.scrollWidth / 30)); // ~30 px per second
        };
        this.$nextTick(check);
        if (window.ResizeObserver) new ResizeObserver(check).observe(this.$el);
    },
}));

// ---------------------------------------------------------------- dominance heat (chart background primitive)
// Tints the background behind every candle: blue where buyers dominated, red where sellers did.
// Deeper tint = more one-sided AND heavier than usual volume. Estimated candles are drawn lighter.
class DominanceHeat {
    constructor() { this.bars = []; this.chart = null; this.requestUpdate = null; }
    attached({ chart, requestUpdate }) { this.chart = chart; this.requestUpdate = requestUpdate; }
    detached() { this.chart = null; }
    updateAllViews() {}
    setData(bars) {
        const vols = bars.map((b) => b.vol).filter((v) => v > 0).sort((a, b) => a - b);
        const med = vols.length ? vols[Math.floor(vols.length / 2)] : 1;
        this.bars = bars.map((b) => {
            const tot = b.buy + b.sell, dom = tot ? (b.buy - b.sell) / tot : 0, w = Math.min(1.6, (b.vol || 0) / (med || 1));
            return { time: b.time, dom, a: Math.min(0.34, Math.abs(dom) * (0.25 + 0.45 * w) * (b.src === 'est' ? 0.6 : 1)) };
        });
        this.requestUpdate?.();
    }
    paneViews() {
        const self = this;
        return [{
            zOrder: () => 'bottom',
            renderer: () => ({
                draw() {},
                drawBackground(target) {
                    if (!self.chart || !self.bars.length) return;
                    const ts = self.chart.timeScale(), spacing = ts.options().barSpacing;
                    target.useBitmapCoordinateSpace(({ context: ctx, horizontalPixelRatio: hr, bitmapSize }) => {
                        for (const b of self.bars) {
                            if (b.a < 0.02) continue;
                            const x = ts.timeToCoordinate(b.time); if (x === null) continue;
                            ctx.fillStyle = b.dom >= 0 ? `rgba(37, 99, 235, ${b.a})` : `rgba(220, 38, 38, ${b.a})`;
                            ctx.fillRect(Math.round((x - spacing / 2) * hr), 0, Math.max(1, Math.round(spacing * hr)), bitmapSize.height);
                        }
                    });
                },
            }),
        }];
    }
}

// ---------------------------------------------------------------- diagonal ray overlay (chart primitive)
// Draws user-placed diagonal rays starting at (from.time, from.value), passing through (to.time, to.value),
// and extending to the edge of the chart pane without altering the time scale.
class RayOverlay {
    constructor() { this.rays = []; this.chart = null; this.series = null; this.requestUpdate = null; }
    attached({ chart, series, requestUpdate }) { this.chart = chart; this.series = series; this.requestUpdate = requestUpdate; }
    detached() { this.chart = null; this.series = null; }
    updateAllViews() {}
    setData(rays) { this.rays = Array.isArray(rays) ? rays : []; this.requestUpdate?.(); }
    setSeries(series) { this.series = series; this.requestUpdate?.(); }
    paneViews() {
        const self = this;
        return [{
            zOrder: () => 'top',
            renderer: () => ({
                draw(target) {
                    if (!self.chart || !self.series || !self.rays.length) return;
                    const ts = self.chart.timeScale();
                    target.useBitmapCoordinateSpace(({ context: ctx, horizontalPixelRatio: hr, verticalPixelRatio: vr, bitmapSize }) => {
                        const W = bitmapSize.width;
                        const H = bitmapSize.height;
                        ctx.save();
                        ctx.strokeStyle = '#f59e0b';
                        ctx.fillStyle = '#f59e0b';
                        ctx.lineWidth = Math.max(1.5, 2 * hr);
                        ctx.lineCap = 'round';
                        for (const r of self.rays) {
                            if (!r?.from || !r?.to) continue;
                            const x1c = ts.timeToCoordinate(r.from.time);
                            const y1c = self.series.priceToCoordinate(r.from.value);
                            const x2c = ts.timeToCoordinate(r.to.time);
                            const y2c = self.series.priceToCoordinate(r.to.value);
                            if (x1c === null || y1c === null || x2c === null || y2c === null) continue;
                            const x1 = x1c * hr, y1 = y1c * vr, x2 = x2c * hr, y2 = y2c * vr;
                            const dx = x2 - x1, dy = y2 - y1;
                            if (Math.abs(dx) < 0.001 && Math.abs(dy) < 0.001) continue;
                            // Extend ray far past the pane edge along direction (dx, dy)
                            const maxDim = Math.max(W, H) * 4;
                            const len = Math.hypot(dx, dy);
                            const scale = maxDim / len;
                            const ex = x1 + dx * scale;
                            const ey = y1 + dy * scale;
                            ctx.beginPath();
                            ctx.moveTo(x1, y1);
                            ctx.lineTo(ex, ey);
                            ctx.stroke();
                            // Anchor dots for the two defining points
                            const rad = Math.max(2.5, 3 * hr);
                            ctx.beginPath(); ctx.arc(x1, y1, rad, 0, Math.PI * 2); ctx.fill();
                            ctx.beginPath(); ctx.arc(x2, y2, rad * 0.85, 0, Math.PI * 2); ctx.fill();
                        }
                        ctx.restore();
                    });
                },
            }),
        }];
    }
}

// ---------------------------------------------------------------- live chart
Alpine.data('liveChart', (cfg) => {
    // Private per-instance state kept outside Alpine's reactive Proxy so nested/sibling
    // chart components can never collide or share chart/series references.
    const inst = {
        chart: null,
        series: {},
        priceLines: [],
        trendSeries: [],
        userPriceLines: [],
        drawings: { rays: [], hlines: [] },
        oiData: null,
        lastData: null,
        heat: null,
        rayOverlay: null,
        stop: null,
        storageKey: cfg.storageKey || 'tw-chart',
        drawingsKey: (cfg.storageKey || 'tw-chart') + '-drawings',
    };

    const sanitizeSeries = (arr) => {
        if (!Array.isArray(arr) || !arr.length) return [];
        const byTime = new Map();
        for (const item of arr) {
            if (!item || item.time === undefined || item.time === null || Number.isNaN(+item.time)) continue;
            byTime.set(+item.time, item);
        }
        return Array.from(byTime.values()).sort((a, b) => +a.time - +b.time);
    };

    return {
        tf: 5,
        chartType: 'candles',
        drawTool: null,
        drawPending: null,
        userLinesCount: 0,
        loading: true,
        error: null,
        show: { ema: true, vwap: true, levels: true, trend: true, pivots: false, oi: true, sma200: false, flow: true },
        meta: null,
        flowLive: null,
        flowInfo: null,
        isPrimary: cfg.isPrimary !== false,
        activeSymbol: cfg.symbol || 'nifty',
        fallbackSymbol: cfg.fallbackSymbol || 'nifty_fut',
        activeLabel: cfg.label || 'Nifty 50',
        isOptionSelected: false,

        init() {
            inst.chart = null;
            inst.series = {};
            inst.priceLines = [];
            inst.trendSeries = [];
            inst.userPriceLines = [];
            inst.drawings = { rays: [], hlines: [] };
            inst.oiData = null;
            inst.lastData = null;

            try {
                const s = JSON.parse(localStorage.getItem(inst.storageKey) || 'null');
                if (s) {
                    this.tf = [1, 3, 5, 15, 60].includes(+s.tf) ? +s.tf : 5;
                    this.chartType = ['candles', 'bars', 'line', 'area'].includes(s.chartType) ? s.chartType : 'candles';
                    Object.assign(this.show, s.show || {});
                    if (!this.isPrimary && (s.fallbackSymbol === 'banknifty' || s.fallbackSymbol === 'nifty_fut')) {
                        this.fallbackSymbol = s.fallbackSymbol;
                        this.activeSymbol = s.fallbackSymbol;
                        this.activeLabel = s.fallbackSymbol === 'banknifty' ? 'Bank Nifty' : 'Nifty Futures';
                    }
                }
                const d = JSON.parse(localStorage.getItem(inst.drawingsKey) || 'null');
                if (d) {
                    inst.drawings = {
                        rays: Array.isArray(d.rays) ? d.rays : [],
                        hlines: Array.isArray(d.hlines) ? d.hlines : [],
                    };
                }
            } catch (e) { /* ignore */ }

            this.userLinesCount = inst.drawings.rays.length + inst.drawings.hlines.length;
            this.build();
            inst.stop = every(cfg.refresh * 1000, () => this.load(false));
            window.addEventListener('tw-theme', () => this.applyTheme());
            if (this.isPrimary) {
                window.addEventListener('tw-options', (e) => { inst.oiData = e.detail; this.drawLevels(); });
            } else if (cfg.listenOptionSelect) {
                window.addEventListener('tw-select-chart', (e) => {
                    const detail = e.detail;
                    if (!detail?.symbol) {
                        this.clearSelectedSymbol();
                        return;
                    }
                    this.activeSymbol = detail.symbol;
                    this.activeLabel = detail.label || detail.symbol.replace(/^[A-Z]+:/, '');
                    this.isOptionSelected = true;
                    this.drawPending = null;
                    this.loading = true;
                    inst.lastData = null;
                    this.load(true);
                });
            }
            window.addEventListener('tw-tick', (e) => this.applyTick(e.detail));
            this.$watch('show', () => { this.persist(); this.render(inst.lastData, false); }, { deep: true });
        },
        setFallback(sym) {
            if (this.isPrimary) return;
            this.fallbackSymbol = sym;
            this.activeSymbol = sym;
            this.activeLabel = sym === 'banknifty' ? 'Bank Nifty' : 'Nifty Futures';
            this.isOptionSelected = false;
            this.drawPending = null;
            this.loading = true;
            inst.lastData = null;
            this.persist();
            window.dispatchEvent(new CustomEvent('tw-chart-fallback', { detail: sym }));
            this.load(true);
        },
        clearSelectedSymbol() {
            if (this.isPrimary) return;
            this.setFallback(this.fallbackSymbol || 'nifty_fut');
        },
        setChartType(type) {
            if (this.chartType === type) return;
            this.chartType = type;
            this.persist();
            this.renderMainSeries();
            this.drawLevels();
            this.renderUserDrawings();
            if (inst.lastData && this.isPrimary) this.drawFlow(inst.lastData);
        },
        setDrawTool(tool) {
            this.drawTool = this.drawTool === tool ? null : tool;
            this.drawPending = null;
        },
        clearDrawings() {
            inst.drawings = { rays: [], hlines: [] };
            this.drawPending = null;
            this.drawTool = null;
            this.saveDrawings();
            this.renderUserDrawings();
        },
        fitChart() {
            inst.chart?.timeScale()?.fitContent();
        },
        saveDrawings() {
            this.userLinesCount = inst.drawings.rays.length + inst.drawings.hlines.length;
            try { localStorage.setItem(inst.drawingsKey, JSON.stringify(inst.drawings)); } catch (e) { /* ignore */ }
        },
        activeMainSeries() {
            return {
                candles: inst.series.candles,
                bars: inst.series.bars,
                line: inst.series.line,
                area: inst.series.area,
            }[this.chartType] || inst.series.candles;
        },
        renderMainSeries() {
            if (!inst.lastData?.candles) return;
            const ohlc = sanitizeSeries(inst.lastData.candles);
            const pts = ohlc.map((c) => ({ time: c.time, value: c.close }));
            inst.series.candles?.setData(this.chartType === 'candles' ? ohlc : []);
            inst.series.bars?.setData(this.chartType === 'bars' ? ohlc : []);
            inst.series.line?.setData(this.chartType === 'line' ? pts : []);
            inst.series.area?.setData(this.chartType === 'area' ? pts : []);
            inst.series.candles?.applyOptions({ visible: this.chartType === 'candles' });
            inst.series.bars?.applyOptions({ visible: this.chartType === 'bars' });
            inst.series.line?.applyOptions({ visible: this.chartType === 'line' });
            inst.series.area?.applyOptions({ visible: this.chartType === 'area' });
            inst.rayOverlay?.setSeries(this.activeMainSeries());
        },
        renderUserDrawings() {
            inst.userPriceLines.forEach((l) => { try { l.series.removePriceLine(l.line); } catch (e) { /* ignore */ } });
            inst.userPriceLines = [];
            if (!inst.chart) return;
            const plainRays = (inst.drawings.rays || [])
                .filter((r) => r?.from && r?.to && r.from.time != null && r.to.time != null)
                .map((r) => ({ from: { time: +r.from.time, value: +r.from.value }, to: { time: +r.to.time, value: +r.to.value } }));
            inst.rayOverlay?.setSeries(this.activeMainSeries());
            inst.rayOverlay?.setData(plainRays);
            const host = this.activeMainSeries();
            if (host) {
                for (const p of inst.drawings.hlines) {
                    const line = host.createPriceLine({ price: +p, color: '#f59e0b', title: 'Line', lineStyle: LineStyle.Dashed, lineWidth: 1, axisLabelVisible: true });
                    inst.userPriceLines.push({ series: host, line });
                }
            }
        },
        handleChartClick(param) {
            if (!this.drawTool || !param?.point) return;
            const host = this.activeMainSeries();
            if (!host) return;
            const price = host.coordinateToPrice(param.point.y);
            if (price === null || price === undefined || Number.isNaN(price)) return;
            const rounded = Math.round(price * 20) / 20;

            if (this.drawTool === 'hline') {
                inst.drawings.hlines.push(rounded);
                this.saveDrawings();
                this.renderUserDrawings();
                this.drawTool = null;
                return;
            }
            if (this.drawTool === 'ray' && param.time) {
                if (!this.drawPending) {
                    this.drawPending = { time: param.time, value: rounded };
                } else {
                    inst.drawings.rays.push({ from: { time: +this.drawPending.time, value: +this.drawPending.value }, to: { time: +param.time, value: rounded } });
                    this.drawPending = null;
                    this.drawTool = null;
                    this.saveDrawings();
                    this.renderUserDrawings();
                }
            }
        },
        applyTick(t) {
            let px = 0;
            if (this.isPrimary) {
                px = +(t?.spot || 0);
            } else if (this.activeSymbol === 'nifty_fut') {
                px = +(t?.fut_price || 0);
            } else if (t?.quotes && t.quotes[this.activeSymbol]) {
                px = +(t.quotes[this.activeSymbol] || 0);
            }
            if (!px || !inst.lastData?.candles?.length || !inst.series?.candles) return;
            const candles = inst.lastData.candles;
            const last = candles[candles.length - 1];
            const next = {
                ...last,
                close: px,
                high: Math.max(last.high, px),
                low: Math.min(last.low, px),
            };
            candles[candles.length - 1] = next;
            try {
                if (this.chartType === 'candles') inst.series.candles.update(next);
                else if (this.chartType === 'bars') inst.series.bars.update(next);
                else if (this.chartType === 'line') inst.series.line.update({ time: next.time, value: px });
                else if (this.chartType === 'area') inst.series.area.update({ time: next.time, value: px });
            } catch (e) { /* ignore out-of-order tick */ }
            if (this.meta?.summary) this.meta.summary.last = px;
        },
        persist() {
            try {
                const payload = { tf: this.tf, chartType: this.chartType, show: { ...this.show } };
                if (!this.isPrimary) payload.fallbackSymbol = this.fallbackSymbol;
                localStorage.setItem(inst.storageKey, JSON.stringify(payload));
            } catch (e) { /* ignore */ }
        },

        colors() {
            const d = isDark();
            return { bg: d ? '#11141b' : '#ffffff', text: d ? '#cbd5e1' : '#334155', grid: d ? 'rgba(255,255,255,0.05)' : 'rgba(15,23,42,0.06)', border: d ? 'rgba(255,255,255,0.1)' : 'rgba(15,23,42,0.12)' };
        },
        applyTheme() {
            if (!inst.chart) return;
            const c = this.colors();
            inst.chart.applyOptions({ layout: { background: { type: ColorType.Solid, color: c.bg }, textColor: c.text }, grid: { vertLines: { color: c.grid }, horzLines: { color: c.grid } }, rightPriceScale: { borderColor: c.border }, timeScale: { borderColor: c.border } });
        },
        build() {
            const c = this.colors();
            inst.chart = createChart(this.$refs.chart, {
                autoSize: true,
                layout: { background: { type: ColorType.Solid, color: c.bg }, textColor: c.text, fontFamily: 'Inter, system-ui, sans-serif', panes: { separatorColor: c.border } },
                grid: { vertLines: { color: c.grid }, horzLines: { color: c.grid } },
                crosshair: { mode: CrosshairMode.Normal },
                rightPriceScale: { borderColor: c.border },
                timeScale: { borderColor: c.border, timeVisible: true, secondsVisible: false, rightOffset: 6 },
                localization: { priceFormatter: (p) => nf(2).format(p) },
            });
            inst.series.candles = inst.chart.addSeries(CandlestickSeries, {
                upColor: '#2563eb', borderUpColor: '#2563eb', wickUpColor: '#2563eb',
                downColor: '#dc2626', borderDownColor: '#dc2626', wickDownColor: '#dc2626',
            });
            inst.series.bars = inst.chart.addSeries(BarSeries, {
                upColor: '#2563eb', downColor: '#dc2626', visible: false,
            });
            inst.series.line = inst.chart.addSeries(LineSeries, {
                color: '#2563eb', lineWidth: 2, visible: false,
            });
            inst.series.area = inst.chart.addSeries(AreaSeries, {
                lineColor: '#2563eb', topColor: 'rgba(37, 99, 235, 0.25)', bottomColor: 'rgba(37, 99, 235, 0.01)', lineWidth: 2, visible: false,
            });
            inst.chart.subscribeClick((param) => this.handleChartClick(param));
            const line = (color, width = 1.5, style = LineStyle.Solid) => inst.chart.addSeries(LineSeries, { color, lineWidth: width, lineStyle: style, priceLineVisible: false, lastValueVisible: false, crosshairMarkerVisible: false });
            inst.series.ema9 = line('#f59e0b', 1);
            inst.series.ema20 = line('#8b5cf6');
            inst.series.ema50 = line('#0ea5e9');
            inst.series.sma200 = line('#64748b', 1.5, LineStyle.Dashed);
            inst.series.vwap = line('#e11d48', 2, LineStyle.Dotted);
            // RSI in its own pane
            inst.series.rsi = inst.chart.addSeries(LineSeries, { color: '#7c3aed', lineWidth: 1.5, priceLineVisible: false, lastValueVisible: true }, 1);
            inst.series.rsi.createPriceLine({ price: 70, color: '#dc2626', lineStyle: LineStyle.Dashed, lineWidth: 1, axisLabelVisible: false });
            inst.series.rsi.createPriceLine({ price: 30, color: '#059669', lineStyle: LineStyle.Dashed, lineWidth: 1, axisLabelVisible: false });
            try { inst.chart.panes()[1]?.setHeight(90); } catch (e) { /* older API */ }
            // Order flow: delta histogram in its own pane and dominance heat behind the candles (signal arrows removed)
            inst.series.delta = inst.chart.addSeries(HistogramSeries, { priceLineVisible: false, lastValueVisible: false, priceFormat: { type: 'volume' }, base: 0 }, 2);
            try { inst.chart.panes()[2]?.setHeight(70); } catch (e) { /* older API */ }
            inst.heat = new DominanceHeat();
            inst.series.candles.attachPrimitive(inst.heat);
            inst.rayOverlay = new RayOverlay();
            inst.series.candles.attachPrimitive(inst.rayOverlay);
        },
        setTf(tf) { this.tf = tf; this.persist(); this.load(true); },

        async load(fit) {
            if (!inst.lastData) fit = true;
            try {
                const symParam = !this.isPrimary && this.activeSymbol ? '&symbol=' + encodeURIComponent(this.activeSymbol) : '';
                const d = await api(cfg.url + '?tf=' + this.tf + symParam);
                if (!d) return;
                if (!d.candles?.length) {
                    this.error = d.error || 'No data';
                    inst.lastData = null;
                    this.meta = { source: d.source, summary: null };
                    this.loading = false;
                    return;
                }
                this.error = null;
                inst.lastData = d;
                this.meta = { source: d.source, summary: d.summary };
                this.render(d, fit);
                if (this.isPrimary) {
                    window.dispatchEvent(new CustomEvent('tw-tech', { detail: d }));
                }
            } catch (e) { this.error = e.message; }
            this.loading = false;
        },

        render(d, fit) {
            if (!d) return;
            this.renderMainSeries();
            try { inst.series.ema9.setData(this.show.ema ? sanitizeSeries(d.ema9) : []); } catch (e) { /* ignore */ }
            try { inst.series.ema20.setData(this.show.ema ? sanitizeSeries(d.ema20) : []); } catch (e) { /* ignore */ }
            try { inst.series.ema50.setData(this.show.ema ? sanitizeSeries(d.ema50) : []); } catch (e) { /* ignore */ }
            try { inst.series.sma200.setData(this.show.sma200 ? sanitizeSeries(d.sma200) : []); } catch (e) { /* ignore */ }
            try { inst.series.vwap.setData(this.show.vwap ? sanitizeSeries(d.vwap) : []); } catch (e) { /* ignore */ }
            try { inst.series.rsi.setData(sanitizeSeries(d.rsi_series)); } catch (e) { /* ignore */ }

            // trendlines: one 2-point line series each
            inst.trendSeries.forEach((s) => { try { inst.chart.removeSeries(s); } catch (e) { /* ignore */ } });
            inst.trendSeries = [];
            if (this.show.trend) {
                for (const t of d.trendlines || []) {
                    try {
                        if (!t?.from || !t?.to || t.from.time >= t.to.time) continue;
                        const s = inst.chart.addSeries(LineSeries, { color: t.type === 'support' ? '#2563eb' : '#dc2626', lineWidth: 2, priceLineVisible: false, lastValueVisible: false, crosshairMarkerVisible: false });
                        s.setData([t.from, t.to]);
                        inst.trendSeries.push(s);
                    } catch (e) { /* ignore */ }
                }
            }
            try { this.drawLevels(); } catch (e) { /* ignore */ }
            try { this.renderUserDrawings(); } catch (e) { /* ignore */ }
            try { this.drawFlow(d); } catch (e) { /* ignore */ }
            if (fit) {
                inst.chart?.timeScale()?.fitContent();
                requestAnimationFrame(() => {
                    try {
                        const el = this.$refs.chart;
                        if (el && el.clientWidth > 0 && el.clientHeight > 0) {
                            inst.chart.resize(el.clientWidth, el.clientHeight);
                        }
                        inst.chart?.timeScale()?.fitContent();
                    } catch (e) { /* ignore */ }
                });
            }
        },

        // Who is dominating: heat behind candles and delta bars (arrow signal markers removed)
        drawFlow(d) {
            const f = this.show.flow ? d.flow : null;
            this.flowLive = f?.live || null;
            this.flowInfo = f ? { samples: f.samples, lots: f.threshold_lots, power: (f.power || []).length } : null;
            const bars = sanitizeSeries(f?.bars || []);
            inst.heat?.setData(bars);
            inst.series.delta?.setData(bars.map((b) => ({
                time: b.time,
                value: b.delta,
                color: b.delta >= 0 ? (b.src === 'est' ? 'rgba(37,99,235,0.45)' : '#2563eb') : (b.src === 'est' ? 'rgba(220,38,38,0.45)' : '#dc2626'),
            })));
        },

        drawLevels() {
            const s = this.activeMainSeries();
            const d = inst.lastData;
            if (!s || !d) return;
            inst.priceLines.forEach((l) => { try { (l.series || s).removePriceLine(l.line || l); } catch (e) { /* ignore */ } });
            inst.priceLines = [];
            const add = (price, color, title, style = LineStyle.Solid, width = 1) => price && inst.priceLines.push({ series: s, line: s.createPriceLine({ price, color, title, lineStyle: style, lineWidth: width, axisLabelVisible: true }) });
            if (this.show.levels) {
                (d.levels?.support || []).forEach((l, i) => add(l.price, '#2563eb', i === 0 ? 'S' : '', LineStyle.Solid, i === 0 ? 2 : 1));
                (d.levels?.resistance || []).forEach((l, i) => add(l.price, '#dc2626', i === 0 ? 'R' : '', LineStyle.Solid, i === 0 ? 2 : 1));
            }
            if (this.show.pivots && d.pivots) {
                for (const k of ['R2', 'R1', 'P', 'S1', 'S2']) add(d.pivots[k], '#94a3b8', k, LineStyle.Dotted);
            }
            if (this.show.oi && this.isPrimary && inst.oiData) {
                add(inst.oiData.support?.[0]?.strike, '#059669', 'PE OI', LineStyle.Dashed);
                add(inst.oiData.resistance?.[0]?.strike, '#ea580c', 'CE OI', LineStyle.Dashed);
                add(inst.oiData.max_pain, '#a855f7', 'Max pain', LineStyle.LargeDashed);
            }
        },
    };
});

// ---------------------------------------------------------------- AI chat
function md(text) {
    const esc = text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const lines = esc.split('\n');
    let html = ''; let list = null;
    const inline = (s) => s.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>').replace(/`([^`]+)`/g, '<code>$1</code>');
    for (const raw of lines) {
        const line = raw.trimEnd();
        const ul = line.match(/^\s*[-*•]\s+(.*)/); const ol = line.match(/^\s*\d+[.)]\s+(.*)/);
        if (ul || ol) {
            const type = ul ? 'ul' : 'ol';
            if (list !== type) { if (list) html += `</${list}>`; html += `<${type}>`; list = type; }
            html += `<li>${inline((ul || ol)[1])}</li>`;
            continue;
        }
        if (list) { html += `</${list}>`; list = null; }
        if (line.trim() === '') continue;
        const h = line.match(/^#{1,4}\s+(.*)/);
        html += h ? `<p><strong>${inline(h[1])}</strong></p>` : `<p>${inline(line)}</p>`;
    }
    if (list) html += `</${list}>`;
    return html;
}

Alpine.data('chatWidget', (cfg) => ({
    open: false, messages: [], input: '', sending: false, error: null, loaded: false,
    suggestions: ['What is the market trend right now?', 'Explain today\'s PCR and max pain', 'Where are the key support and resistance levels?', 'How much should I risk per trade?'],
    md,
    async toggle() {
        this.open = !this.open;
        if (this.open && !this.loaded) {
            try { this.messages = (await api(cfg.historyUrl))?.messages || []; } catch (e) { /* empty history */ }
            this.loaded = true; this.scroll();
        }
        if (this.open) this.$nextTick(() => this.$refs.input?.focus());
    },
    scroll() { this.$nextTick(() => { const el = this.$refs.log; if (el) el.scrollTop = el.scrollHeight; }); },
    async send(text) {
        const message = (text ?? this.input).trim();
        if (!message || this.sending) return;
        this.input = ''; this.error = null; this.sending = true;
        this.messages.push({ role: 'user', content: message }); this.scroll();
        try {
            const r = await api(cfg.sendUrl, { method: 'POST', body: JSON.stringify({ message }) });
            this.messages.push({ role: 'assistant', content: r.reply });
        } catch (e) {
            this.error = e.status === 429 ? 'You are sending messages too quickly. Please wait a minute.' : e.message;
            this.messages.pop(); this.input = message;
        }
        this.sending = false; this.scroll();
    },
    async clear() {
        if (!confirm('Clear this conversation?')) return;
        await api(cfg.historyUrl, { method: 'DELETE' }); this.messages = [];
    },
}));

// ---------------------------------------------------------------- trade journal: quick-entry drawer
const nowLocal = () => { const d = new Date(); d.setSeconds(0, 0); return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16); };
const blankTrade = () => ({
    id: null, instrument_id: null, symbol: '', instrument_name: '', segment: 'options', exchange: '', underlying: '', expiry: null, strike: null, option_type: null, lot_size: 1,
    direction: 'buy', product: null, entry_at: nowLocal(), exit_at: '', quantity: '', entry_price: '', exit_price: '', stop_loss: '', target: '', charges: '',
    strategy_id: '', emotion: '', confidence: null, execution_rating: null, followed_plan: null, mistakes: [], thoughts: '', lessons: '', screenshots: [], ai_review: null,
});

Alpine.data('journalForm', (cfg) => ({
    open: false, saving: false, errors: {}, message: '', form: blankTrade(), closed: false, more: false,
    q: '', results: [], searching: false, showResults: false, searchNote: '', activeIdx: -1,
    strategies: cfg.strategies, newStrategy: '', addingStrategy: false,
    files: [], dirty: false, aiBusy: false,
    ...window.tw, md,

    init() {
        this._t = null;
        window.addEventListener('keydown', (e) => {
            const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName);
            if (!this.open && !typing && (e.key === 'n' || e.key === 'N') && !e.ctrlKey && !e.metaKey) { e.preventDefault(); this.openNew(); }
            if (this.open && e.key === 'Escape') this.close();
            if (this.open && (e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); this.save(false); }
        });
        window.addEventListener('journal-edit', (e) => this.openEdit(e.detail));
        window.addEventListener('journal-duplicate', (e) => this.duplicate(e.detail));
        window.addEventListener('journal-new', () => this.openNew());
        // paste screenshots anywhere while the drawer is open
        window.addEventListener('paste', (e) => { if (this.open) { const f = [...(e.clipboardData?.files || [])].filter((x) => x.type.startsWith('image/')); if (f.length) { e.preventDefault(); this.addFiles(f); } } });
        const last = (() => { try { return JSON.parse(localStorage.getItem('tw-journal-last') || 'null'); } catch (e) { return null; } })();
        this.lastUsed = last;
    },

    // ---------- open / close
    reset(t = null) {
        this.form = Object.assign(blankTrade(), t || {});
        if (!t && this.lastUsed) { this.form.segment = this.lastUsed.segment || 'options'; this.form.strategy_id = this.lastUsed.strategy_id || ''; }
        this.closed = !!(this.form.exit_price !== '' && this.form.exit_price !== null && this.form.exit_at);
        this.q = this.form.symbol ? (this.form.instrument_name || this.form.symbol) : '';
        this.files.forEach((f) => URL.revokeObjectURL(f.url)); this.files = [];
        this.errors = {}; this.message = ''; this.results = []; this.showResults = false;
        this.more = !!(this.form.thoughts || this.form.lessons || this.form.emotion || (this.form.mistakes || []).length);
    },
    openNew() { this.reset(); this.open = true; this.$nextTick(() => this.$refs.instrument?.focus()); },
    async openEdit(id) {
        try { const r = await api(cfg.urls.show.replace('__ID__', id)); this.reset(this.normalize(r.trade)); this.open = true; } catch (e) { alert(e.message); }
    },
    async duplicate(id) {
        try { const r = await api(cfg.urls.duplicate.replace('__ID__', id)); this.reset(this.normalize(r.trade)); this.form.id = null; this.closed = false; this.open = true; this.$nextTick(() => this.$refs.entry?.focus()); } catch (e) { alert(e.message); }
    },
    normalize(t) { const o = {}; for (const [k, v] of Object.entries(t)) o[k] = v === null && !['confidence', 'execution_rating', 'followed_plan', 'expiry', 'strike', 'option_type', 'instrument_id', 'id', 'ai_review'].includes(k) ? '' : v; return o; },
    close() { this.open = false; if (this.dirty) window.location.reload(); },

    // ---------- instrument autocomplete
    onType() {
        this.form.instrument_id = null; this.form.symbol = this.q.trim().toUpperCase(); this.form.instrument_name = '';
        clearTimeout(this._t);
        if (this.q.trim().length < 2) { this.results = []; this.showResults = false; return; }
        this._t = setTimeout(() => this.search(), 250);
    },
    async search() {
        this.searching = true; this.searchNote = '';
        try {
            const r = await api(cfg.urls.instruments + '?q=' + encodeURIComponent(this.q.trim()));
            this.results = r.items || []; this.searchNote = r.error || (this.results.length ? '' : 'No match — keep typing, or save it as a manual symbol.');
            this.showResults = true; this.activeIdx = this.results.length ? 0 : -1;
        } catch (e) { this.searchNote = 'Search unavailable — you can type the symbol manually.'; }
        this.searching = false;
    },
    navResults(d) { if (!this.results.length) return; this.activeIdx = (this.activeIdx + d + this.results.length) % this.results.length; },
    pickActive() { if (this.showResults && this.results[this.activeIdx]) this.pick(this.results[this.activeIdx]); },
    pick(i) {
        Object.assign(this.form, { instrument_id: i.id, symbol: i.symbol, instrument_name: i.name, segment: i.segment, exchange: i.exchange, underlying: i.underlying, expiry: i.expiry, strike: i.strike, option_type: i.option_type, lot_size: i.lot_size || 1 });
        this.q = i.name; this.showResults = false;
        if (!this.form.quantity && i.lot_size > 1) this.form.quantity = i.lot_size;
        this.$nextTick(() => (this.form.lot_size > 1 ? this.$refs.lots : this.$refs.qty)?.focus());
    },
    segmentLabel(s) { return { equity: 'Equity', futures: 'Futures', options: 'Options' }[s] || s; },

    // ---------- quantity in lots
    get lots() { return this.form.lot_size > 1 && this.form.quantity ? +(this.form.quantity / this.form.lot_size).toFixed(2) : ''; },
    set lots(v) { this.form.quantity = v === '' ? '' : Math.round(+v * this.form.lot_size); },

    // ---------- live P&L preview
    num(v) { return v === '' || v === null || v === undefined ? null : +v; },
    get gross() { const e = this.num(this.form.entry_price), x = this.num(this.form.exit_price), q = this.num(this.form.quantity); if (!this.closed || e === null || x === null || !q) return null; return (x - e) * q * (this.form.direction === 'sell' ? -1 : 1); },
    get net() { return this.gross === null ? null : this.gross - (this.num(this.form.charges) || 0); },
    get riskAmt() { const e = this.num(this.form.entry_price), sl = this.num(this.form.stop_loss), q = this.num(this.form.quantity); return e !== null && sl !== null && q ? Math.abs(e - sl) * q : null; },
    get rMultiple() { return this.gross !== null && this.riskAmt ? this.gross / this.riskAmt : null; },
    get plannedRR() { const e = this.num(this.form.entry_price), sl = this.num(this.form.stop_loss), t = this.num(this.form.target); return e !== null && sl !== null && t !== null && e !== sl ? Math.abs(t - e) / Math.abs(e - sl) : null; },
    get slWarning() {
        const e = this.num(this.form.entry_price), sl = this.num(this.form.stop_loss), t = this.num(this.form.target); const buy = this.form.direction === 'buy';
        if (e !== null && sl !== null && (buy ? sl >= e : sl <= e)) return 'Stop-loss is on the wrong side of entry for a ' + (buy ? 'buy' : 'sell') + '.';
        if (e !== null && t !== null && (buy ? t <= e : t >= e)) return 'Target is on the wrong side of entry for a ' + (buy ? 'buy' : 'sell') + '.';
        return '';
    },
    setClosed(v) { this.closed = v; if (v && !this.form.exit_at) this.form.exit_at = nowLocal(); if (v) this.$nextTick(() => this.$refs.exit?.focus()); },
    toggleMistake(k) { const m = this.form.mistakes || []; this.form.mistakes = m.includes(k) ? m.filter((x) => x !== k) : [...m, k]; },

    // ---------- strategies
    async addStrategy() {
        const name = this.newStrategy.trim(); if (!name) return;
        try {
            const r = await api(cfg.urls.strategies, { method: 'POST', body: JSON.stringify({ name }) });
            if (!this.strategies.find((s) => s.id === r.strategy.id)) this.strategies.push(r.strategy);
            this.form.strategy_id = r.strategy.id; this.newStrategy = ''; this.addingStrategy = false;
        } catch (e) { alert(e.message); }
    },

    // ---------- screenshots (pick, drop, paste)
    get shotCount() { return (this.form.screenshots || []).length + this.files.length; },
    addFiles(list) {
        for (const f of list) {
            if (!f.type.startsWith('image/')) continue;
            if (this.shotCount >= cfg.maxShots) { this.message = `Up to ${cfg.maxShots} screenshots per trade.`; break; }
            if (f.size > cfg.maxKb * 1024) { this.message = `${f.name || 'Image'} is larger than ${Math.round(cfg.maxKb / 1024)} MB.`; continue; }
            const named = f.name && f.name !== 'image.png' ? f : new File([f], `screenshot-${Date.now()}.png`, { type: f.type });
            this.files.push({ file: named, url: URL.createObjectURL(named) });
        }
    },
    removeFile(i) { URL.revokeObjectURL(this.files[i].url); this.files.splice(i, 1); },
    async removeExisting(s) {
        if (!confirm('Delete this screenshot?')) return;
        try { const r = await api(cfg.urls.shotDelete.replace('__ID__', this.form.id).replace('__I__', s.index), { method: 'DELETE' }); this.form.screenshots = r.trade.screenshots; this.dirty = true; } catch (e) { alert(e.message); }
    },

    // ---------- save
    async save(another) {
        if (this.saving) return;
        this.saving = true; this.errors = {}; this.message = '';
        const fd = new FormData();
        const f = { ...this.form };
        if (!this.closed) { f.exit_price = ''; f.exit_at = ''; }
        if (!f.symbol) f.symbol = this.q.trim().toUpperCase();
        for (const [k, v] of Object.entries(f)) {
            if (['id', 'screenshots', 'ai_review'].includes(k)) continue;
            if (k === 'mistakes') { (v || []).forEach((m) => fd.append('mistakes[]', m)); continue; }
            if (k === 'followed_plan') { if (v !== null && v !== '') fd.append(k, v ? '1' : '0'); continue; }
            fd.append(k, v === null || v === undefined ? '' : v);
        }
        this.files.forEach((x) => fd.append('screenshots[]', x.file));
        const url = f.id ? cfg.urls.update.replace('__ID__', f.id) : cfg.urls.store;
        try {
            const res = await fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await res.json().catch(() => ({}));
            if (res.status === 422) { this.errors = data.errors || {}; this.message = data.message || 'Please fix the highlighted fields.'; this.saving = false; return; }
            if (!res.ok) throw new Error(data.message || `Could not save (HTTP ${res.status}).`);
            this.dirty = true;
            try { localStorage.setItem('tw-journal-last', JSON.stringify({ segment: f.segment, strategy_id: f.strategy_id })); } catch (e) { /* ignore */ }
            this.lastUsed = { segment: f.segment, strategy_id: f.strategy_id };
            if (another) { this.reset(); this.message = '✓ Saved. Ready for the next trade.'; this.$nextTick(() => this.$refs.instrument?.focus()); }
            else { this.open = false; window.location.reload(); }
        } catch (e) { this.message = e.message; }
        this.saving = false;
    },
    err(k) { return this.errors[k]?.[0] || ''; },

    async aiReview() {
        if (!this.form.id || this.aiBusy) return;
        this.aiBusy = true;
        try { const r = await api(cfg.urls.aiTrade.replace('__ID__', this.form.id), { method: 'POST' }); this.form.ai_review = r.review; }
        catch (e) { this.form.ai_review = '⚠ ' + e.message; }
        this.aiBusy = false;
    },
}));

// Inline "close position" popover in the trade list
Alpine.data('quickClose', (url) => ({
    open: false, price: '', busy: false, error: '',
    async submit() {
        if (!this.price) return;
        this.busy = true; this.error = '';
        try { await api(url, { method: 'POST', body: JSON.stringify({ exit_price: this.price }) }); window.location.reload(); }
        catch (e) { this.error = e.message; this.busy = false; }
    },
}));

// ---------------------------------------------------------------- journal performance charts
// Profit/loss polarity = brand blue / red (validated CVD-safe pair, light + dark).
const PNL = () => (isDark() ? { up: '#3b82f6', down: '#ef4444', upFill: 'rgba(59,130,246,0.18)', downFill: 'rgba(239,68,68,0.18)' } : { up: '#2563eb', down: '#dc2626', upFill: 'rgba(37,99,235,0.14)', downFill: 'rgba(220,38,38,0.14)' });
const istDate = (t) => new Date(t * 1000).toLocaleString('en-IN', { timeZone: 'UTC', day: '2-digit', month: 'short', year: 'numeric' });

Alpine.data('journalCharts', (stats) => ({
    tip: { show: false, x: 0, y: 0, html: '' },
    ...window.tw,
    init() {
        this.charts = [];
        this.$nextTick(() => { this.drawEquity(); this.drawDaily(); });
        window.addEventListener('tw-theme', () => { this.charts.forEach((c) => c.remove()); this.charts = []; this.drawEquity(); this.drawDaily(); });
    },
    base(el) {
        const d = isDark();
        const c = createChart(el, {
            autoSize: true,
            layout: { background: { type: ColorType.Solid, color: 'transparent' }, textColor: d ? '#9c9c9c' : '#666666', fontFamily: 'Inter, system-ui, sans-serif' },
            grid: { vertLines: { visible: false }, horzLines: { color: d ? 'rgba(255,255,255,0.05)' : 'rgba(15,23,42,0.06)' } },
            rightPriceScale: { borderVisible: false }, timeScale: { borderVisible: false, timeVisible: false },
            crosshair: { mode: CrosshairMode.Magnet },
            localization: { priceFormatter: (p) => '₹' + nf(0).format(p) },
            handleScroll: false, handleScale: false,
        });
        this.charts.push(c);
        return c;
    },
    tooltip(chart, el, render) {
        chart.subscribeCrosshairMove((p) => {
            if (!p.time || !p.point || p.point.x < 0 || p.point.y < 0) { this.tip.show = false; return; }
            const html = render(p.time); if (!html) { this.tip.show = false; return; }
            const w = el.clientWidth;
            this.tip = { show: true, x: Math.min(p.point.x + 14, w - 190), y: Math.max(0, p.point.y - 10), html, el: el.id };
        });
    },
    drawEquity() {
        const el = this.$refs.equity; if (!el || !stats.curve.length) return;
        const c = PNL(); const chart = this.base(el);
        const s = chart.addSeries(BaselineSeries, {
            baseValue: { type: 'price', price: 0 }, lineWidth: 2,
            topLineColor: c.up, topFillColor1: c.upFill, topFillColor2: 'rgba(0,0,0,0)',
            bottomLineColor: c.down, bottomFillColor1: 'rgba(0,0,0,0)', bottomFillColor2: c.downFill,
            priceLineVisible: false, lastValueVisible: true,
        });
        s.setData(stats.curve.map((p) => ({ time: p.time, value: p.value })));
        s.createPriceLine({ price: 0, color: isDark() ? '#555' : '#bbb', lineWidth: 1, lineStyle: LineStyle.Dashed, axisLabelVisible: false });
        chart.timeScale().fitContent();
        const byTime = Object.fromEntries(stats.curve.map((p) => [p.time, p]));
        this.tooltip(chart, el, (t) => { const p = byTime[t]; if (!p) return ''; return `<p class="font-semibold">${istDate(t)}</p><p>Cumulative <b class="num">₹${fmt(p.value, 0)}</b></p><p class="t-muted">${p.symbol}: <span class="num">${p.pnl > 0 ? '+' : ''}₹${fmt(p.pnl, 0)}</span></p>`; });
    },
    drawDaily() {
        const el = this.$refs.daily; if (!el || !stats.daily.length) return;
        const c = PNL(); const chart = this.base(el);
        const s = chart.addSeries(HistogramSeries, { priceLineVisible: false, lastValueVisible: false, base: 0 });
        const data = stats.daily.map((d) => ({ time: d.date, value: d.pnl, color: d.pnl >= 0 ? c.up : c.down }));
        s.setData(data);
        chart.timeScale().fitContent();
        const byDate = Object.fromEntries(stats.daily.map((d) => [d.date, d]));
        this.tooltip(chart, el, (t) => {
            const key = typeof t === 'string' ? t : `${t.year}-${String(t.month).padStart(2, '0')}-${String(t.day).padStart(2, '0')}`;
            const d = byDate[key]; if (!d) return '';
            return `<p class="font-semibold">${new Date(key + 'T00:00:00').toLocaleDateString('en-IN', { weekday: 'short', day: '2-digit', month: 'short' })}</p><p>Net <b class="num">${d.pnl > 0 ? '+' : ''}₹${fmt(d.pnl, 0)}</b></p><p class="t-muted">${d.trades} trades · ${d.wins} wins</p>`;
        });
    },
}));

Alpine.data('aiPeriod', (url) => ({
    busy: false, text: '', error: '', md,
    async run() {
        this.busy = true; this.error = '';
        try { const r = await api(url, { method: 'POST' }); this.text = r.review; } catch (e) { this.error = e.message; }
        this.busy = false;
    },
}));

// ---------------------------------------------------------------- Nifty 50 sector heatmap (squarified treemap)
function squarify(items, x, y, w, h) {
    // items: [{value, ...}] sorted desc; returns items with {x,y,w,h}
    const total = items.reduce((a, b) => a + b.value, 0);
    if (!total || w <= 0 || h <= 0) return [];
    const scale = (w * h) / total;
    const nodes = items.map((it) => ({ ...it, area: it.value * scale }));
    const out = []; let rect = { x, y, w, h }; let row = [];
    const worst = (r, side) => { const s = r.reduce((a, b) => a + b.area, 0); const mx = Math.max(...r.map((n) => n.area)), mn = Math.min(...r.map((n) => n.area)); return Math.max((side * side * mx) / (s * s), (s * s) / (side * side * mn)); };
    const layout = (r) => {
        const s = r.reduce((a, b) => a + b.area, 0);
        if (rect.w >= rect.h) { const cw = s / rect.h; let cy = rect.y; r.forEach((n) => { const nh = n.area / cw; out.push({ ...n, x: rect.x, y: cy, w: cw, h: nh }); cy += nh; }); rect = { x: rect.x + cw, y: rect.y, w: rect.w - cw, h: rect.h }; }
        else { const rh = s / rect.w; let cx = rect.x; r.forEach((n) => { const nw = n.area / rh; out.push({ ...n, x: cx, y: rect.y, w: nw, h: rh }); cx += nw; }); rect = { x: rect.x, y: rect.y + rh, w: rect.w, h: rect.h - rh }; }
    };
    nodes.forEach((n) => {
        const side = Math.min(rect.w, rect.h);
        if (!row.length || worst([...row, n], side) <= worst(row, side)) row.push(n);
        else { layout(row); row = [n]; }
    });
    if (row.length) layout(row);
    return out;
}
const mixHex = (a, b, t) => { const p = (h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16)); const A = p(a), B = p(b); return '#' + A.map((v, i) => Math.round(v + (B[i] - v) * t).toString(16).padStart(2, '0')).join(''); };

Alpine.data('heatmap', () => ({
    width: 0, height: 420, hover: null, mode: 'map',
    init() {
        const measure = () => { this.width = this.$refs.box?.clientWidth || 0; this.height = this.width < 640 ? 520 : 420; };
        measure();
        new ResizeObserver(measure).observe(this.$el);
        window.addEventListener('tw-theme', () => { this.width = this.width + 0.0001; });
    },
    tileColor(chp) {
        const d = isDark(); const t = Math.min(1, Math.abs(chp || 0) / 3);
        const mid = d ? '#2a2f3a' : '#e5e7eb';
        if (!chp) return { bg: mid, fg: d ? '#cbd5e1' : '#334155' };
        const end = chp > 0 ? (d ? '#3b82f6' : '#2563eb') : (d ? '#ef4444' : '#dc2626');
        return { bg: mixHex(mid, end, 0.25 + 0.75 * t), fg: t > 0.35 ? '#ffffff' : (d ? '#e2e8f0' : '#0f172a') };
    },
    get layout() {
        const b = this.breadth; if (!b || !this.width) return { sectors: [], tiles: [] };
        const W = this.width, H = this.height, head = 16;
        const secs = squarify(b.sectors.map((s) => ({ ...s, value: s.weight })).sort((a, z) => z.value - a.value), 0, 0, W, H);
        const tiles = [];
        secs.forEach((s) => {
            const inner = { x: s.x + 1, y: s.y + (s.h > 60 && s.w > 70 ? head : 1), w: s.w - 2, h: s.h - (s.h > 60 && s.w > 70 ? head + 1 : 2) };
            const st = b.stocks.filter((k) => k.sector === s.sector).map((k) => ({ ...k, value: k.weight })).sort((a, z) => z.value - a.value);
            squarify(st, inner.x, inner.y, inner.w, inner.h).forEach((t) => tiles.push({ ...t, color: this.tileColor(t.chp) }));
        });
        return { sectors: secs.map((s) => ({ ...s, showHead: s.h > 60 && s.w > 70 })), tiles };
    },
    move(e, t) {
        const r = this.$refs.box.getBoundingClientRect();
        const x = e.clientX - r.left, y = e.clientY - r.top;
        this.hover = { t, x: Math.min(x + 14, r.width - 220), y: Math.min(y + 14, this.height - 120) };
    },
}));

// ---------------------------------------------------------------- paper trading simulator
Alpine.data('paperTrading', (cfg) => ({
    cfg,
    lotSize: cfg.lotSize || 75,
    chainTab: 'chain',
    account: {
        starting_capital: 1000000, cash_balance: 1000000, used_margin: 0,
        realized_pnl: 0, unrealized_pnl: 0, total_pnl: 0, total_charges: 0,
        equity: 1000000, return_pct: 0, win_rate: null, closed_count: 0, open_count: 0,
    },
    market: { source: 'unavailable', delayed: true, spot: 0, fut_price: 0, fut_symbol: '' },
    opt: null,
    openTrades: [],
    closedTrades: [],
    toasts: [],
    submitting: false,
    orderOpen: false,
    orderError: null,
    tickLive: false,
    order: {
        segment: 'futures',
        direction: 'buy',
        lots: 1,
        symbol: '',
        instrument_name: '',
        expiry: '',
        strike: '',
        option_type: 'CE',
        entry_price: '',
        stop_loss: '',
        target: '',
        notes: '',
    },
    editTrade: null,
    editForm: { stop_loss: '', target: '' },
    editError: null,
    resetOpen: false,
    resetError: null,
    resetForm: { capital: 1000000, clear_history: false },
    ...window.tw,

    init() {
        every(Math.max(4, cfg.refresh || 10) * 1000, () => this.loadState());
        if (cfg.urls.tick) {
            every(1000, () => this.loadTick());
        }
    },

    async loadTick() {
        try {
            const t = await api(cfg.urls.tick);
            if (!t) return;
            this.tickLive = !!(t.live && t.market_open);
            if (!this.tickLive) return;

            if (t.spot) this.market.spot = t.spot;
            if (t.fut_price) this.market.fut_price = t.fut_price;
            if (t.updated_at) this.market.updated_at = t.updated_at;

            // Patch option chain LTPs in place from cached WebSocket quotes
            if (t.quotes && this.opt?.strikes?.length) {
                for (const row of this.opt.strikes) {
                    if (row.ce_symbol && t.quotes[row.ce_symbol]) row.ce_ltp = t.quotes[row.ce_symbol];
                    if (row.pe_symbol && t.quotes[row.pe_symbol]) row.pe_ltp = t.quotes[row.pe_symbol];
                }
            }

            // Update open positions + account live M2M
            if (Array.isArray(t.open_trades)) this.openTrades = t.open_trades;
            if (t.account) Object.assign(this.account, t.account);

            // Smoothly update the live chart candle
            window.dispatchEvent(new CustomEvent('tw-tick', { detail: t }));

            if (t.triggered?.length) {
                for (const trig of t.triggered) {
                    const label = trig.reason === 'target' ? 'Target hit' : 'Stop loss hit';
                    this.toast(`${label}: ${trig.symbol} closed @ ₹${fmt(trig.exit_price, 2)} (${this.inrSigned(trig.net_pnl)})`, trig.reason === 'target' ? 'ok' : 'warn');
                }
                await this.loadState();
            }
        } catch (e) {
            this.tickLive = false;
        }
    },

    toast(msg, type = 'ok') {
        const id = Date.now() + Math.random();
        this.toasts.push({ id, msg, type });
        setTimeout(() => { this.toasts = this.toasts.filter((t) => t.id !== id); }, 4500);
    },

    inr(v) {
        if (v === null || v === undefined || Number.isNaN(+v)) return '—';
        return '₹' + nf(Math.abs(+v) >= 1000 ? 0 : 2).format(+v);
    },
    inrSigned(v) {
        if (v === null || v === undefined || Number.isNaN(+v)) return '—';
        const n = +v;
        return (n > 0 ? '+' : (n < 0 ? '−' : '')) + '₹' + nf(2).format(Math.abs(n));
    },

    async loadState() {
        try {
            const d = await api(cfg.urls.state);
            if (!d) return;
            this.account = d.account || this.account;
            this.lotSize = d.account?.lot_size || this.lotSize;
            this.market = d.market || this.market;
            this.opt = d.options?.strikes?.length ? d.options : null;
            this.openTrades = d.open_trades || [];
            this.closedTrades = d.closed_trades || [];

            window.dispatchEvent(new CustomEvent('tw-options', { detail: this.opt }));

            // Pre-fill strike if switching to options and none chosen
            if (!this.order.strike && this.opt?.atm) {
                this.order.strike = this.opt.atm;
            }
            if (this.order.segment === 'futures') {
                this.order.symbol = this.market.fut_symbol || '';
                this.order.instrument_name = 'NIFTY FUTURES';
            }

            for (const trig of d.triggered || []) {
                const label = trig.reason === 'target' ? 'Target hit' : 'Stop loss hit';
                this.toast(`${label}: ${trig.symbol} closed @ ₹${fmt(trig.exit_price, 2)} (${this.inrSigned(trig.net_pnl)})`, trig.reason === 'target' ? 'ok' : 'warn');
            }
        } catch (e) {
            /* keep last rendered state */
        }
    },

    setSegment(seg) {
        this.order.segment = seg;
        this.orderError = null;
        if (seg === 'futures') {
            this.order.symbol = this.market.fut_symbol || '';
            this.order.instrument_name = 'NIFTY FUTURES';
            this.order.expiry = '';
        } else {
            if (!this.order.strike && this.opt?.atm) this.order.strike = this.opt.atm;
            this.syncOptionFromInputs();
        }
    },

    openOrder(seg = null) {
        if (seg) this.setSegment(seg);
        else if (this.order.segment === 'futures' && !this.order.symbol) this.setSegment('futures');
        this.orderError = null;
        this.orderOpen = true;
    },

    selectOption(row, type, dir) {
        this.order.segment = 'options';
        this.order.direction = dir;
        this.order.strike = row.strike;
        this.order.option_type = type;
        this.order.expiry = this.opt?.expiry || '';
        const p = type === 'CE' ? 'ce_' : 'pe_';
        this.order.symbol = row[p + 'symbol'] || `NSE:NIFTY_${Math.round(row.strike)}${type}`;
        this.order.instrument_name = `NIFTY ${this.opt?.expiry ? this.opt.expiry + ' ' : ''}${Math.round(row.strike)} ${type}`;
        this.order.entry_price = '';
        this.orderError = null;
        this.orderOpen = true;
        this.viewOptionChart(row, type);
    },

    viewOptionChart(row, type) {
        const p = type === 'CE' ? 'ce_' : 'pe_';
        const symbol = row[p + 'symbol'];
        if (!symbol) return;
        const label = `NIFTY ${Math.round(row.strike)} ${type}`;
        window.dispatchEvent(new CustomEvent('tw-select-chart', {
            detail: { symbol, label, strike: row.strike, option_type: type },
        }));
    },

    syncOptionFromInputs() {
        const s = +this.order.strike;
        const type = (this.order.option_type || 'CE').toUpperCase();
        if (!s) return;
        const row = (this.opt?.strikes || []).find((r) => +r.strike === s);
        const p = type === 'CE' ? 'ce_' : 'pe_';
        this.order.symbol = row?.[p + 'symbol'] || `NSE:NIFTY_${Math.round(s)}${type}`;
        this.order.expiry = this.opt?.expiry || '';
        this.order.instrument_name = `NIFTY ${this.opt?.expiry ? this.opt.expiry + ' ' : ''}${Math.round(s)} ${type}`;
    },

    get qty() {
        return Math.max(1, +this.order.lots || 1) * this.lotSize;
    },

    get liveOrderPrice() {
        if (this.order.segment === 'futures') return +(this.market.fut_price || 0);
        const s = +this.order.strike;
        const type = (this.order.option_type || 'CE').toUpperCase();
        const row = (this.opt?.strikes || []).find((r) => +r.strike === s);
        return +(row?.[type === 'CE' ? 'ce_ltp' : 'pe_ltp'] || 0);
    },

    get effectivePrice() {
        return this.liveOrderPrice > 0 ? this.liveOrderPrice : (+this.order.entry_price || 0);
    },

    get selectedLabel() {
        if (this.order.segment === 'futures') return this.market.fut_symbol || 'NIFTY FUTURES';
        const s = this.order.strike ? Math.round(+this.order.strike) : '—';
        return `NIFTY ${s} ${this.order.option_type || 'CE'}`;
    },

    get selectedShort() {
        if (this.order.segment === 'futures') return 'NIFTY FUT';
        return `${this.order.strike ? Math.round(+this.order.strike) : ''} ${this.order.option_type || 'CE'}`;
    },

    get estimatedMargin() {
        const px = this.effectivePrice;
        if (px <= 0) return 0;
        const spot = +(this.market.spot || px);
        if (this.order.segment === 'options') {
            return this.order.direction === 'buy' ? this.qty * px : this.qty * spot * 0.18;
        }
        return this.qty * px * 0.12;
    },

    get rrPreview() {
        const px = this.effectivePrice;
        if (px <= 0) return null;
        const sl = +this.order.stop_loss || 0;
        const tp = +this.order.target || 0;
        if (!sl && !tp) return null;
        const riskPts = sl > 0 ? Math.abs(px - sl) : 0;
        const rewardPts = tp > 0 ? Math.abs(tp - px) : 0;
        return {
            risk: riskPts > 0 ? riskPts * this.qty : null,
            reward: rewardPts > 0 ? rewardPts * this.qty : null,
            ratio: (riskPts > 0 && rewardPts > 0) ? (rewardPts / riskPts).toFixed(2) : null,
        };
    },

    oiMax() {
        return Math.max(1, ...(this.opt?.strikes || []).flatMap((r) => [Math.abs(r.ce_oi || 0), Math.abs(r.pe_oi || 0)]));
    },
    oichMax() {
        return Math.max(1, ...(this.opt?.strikes || []).flatMap((r) => [Math.abs(r.ce_oich || 0), Math.abs(r.pe_oich || 0)]));
    },
    oiPct(v) { return Math.min(100, Math.round(Math.abs(v || 0) / this.oiMax() * 100)); },
    oichPct(v) { return Math.min(100, Math.round(Math.abs(v || 0) / this.oichMax() * 100)); },

    async submitOrder() {
        if (this.submitting) return;
        this.orderError = null;
        this.submitting = true;
        try {
            const payload = {
                ...this.order,
                stop_loss: this.order.stop_loss === '' ? null : +this.order.stop_loss,
                target: this.order.target === '' ? null : +this.order.target,
                entry_price: this.liveOrderPrice > 0 ? null : (+this.order.entry_price || null),
            };
            const r = await api(cfg.urls.order, { method: 'POST', body: JSON.stringify(payload) });
            this.toast(r.message || 'Paper order placed.');
            this.order.stop_loss = '';
            this.order.target = '';
            this.order.notes = '';
            this.orderOpen = false;
            await this.loadState();
        } catch (e) {
            const firstErr = e.data?.errors ? Object.values(e.data.errors).flat()[0] : null;
            this.orderError = firstErr || e.message;
        } finally {
            this.submitting = false;
        }
    },

    openEdit(tr) {
        this.editTrade = tr;
        this.editForm = { stop_loss: tr.stop_loss ?? '', target: tr.target ?? '' };
        this.editError = null;
    },

    async saveEdit() {
        if (!this.editTrade) return;
        this.editError = null;
        try {
            const url = cfg.urls.update.replace('__ID__', this.editTrade.id);
            const r = await api(url, {
                method: 'PATCH',
                body: JSON.stringify({
                    stop_loss: this.editForm.stop_loss === '' ? null : +this.editForm.stop_loss,
                    target: this.editForm.target === '' ? null : +this.editForm.target,
                }),
            });
            this.toast(r.message || 'Updated SL / Target.');
            this.editTrade = null;
            await this.loadState();
        } catch (e) {
            const firstErr = e.data?.errors ? Object.values(e.data.errors).flat()[0] : null;
            this.editError = firstErr || e.message;
        }
    },

    async exitTrade(tr) {
        if (!confirm(`Exit ${tr.instrument_name} at live price (₹${fmt(tr.ltp, 2)})?`)) return;
        try {
            const url = cfg.urls.close.replace('__ID__', tr.id);
            const r = await api(url, { method: 'POST', body: JSON.stringify({}) });
            this.toast(r.message || 'Trade exited.');
            await this.loadState();
        } catch (e) {
            this.toast(e.message, 'error');
        }
    },

    async addToJournal(tr) {
        try {
            const url = cfg.urls.journal.replace('__ID__', tr.id);
            const r = await api(url, { method: 'POST', body: JSON.stringify({}) });
            tr.journal_trade_id = r.journal_trade_id;
            this.toast(r.message || 'Added to Trade Journal!');
        } catch (e) {
            this.toast(e.message, 'error');
        }
    },

    async submitReset() {
        this.resetError = null;
        const cap = +this.resetForm.capital;
        if (!Number.isFinite(cap) || cap < 1000 || cap > 1000000000) {
            this.resetError = 'Enter a valid amount between ₹1,000 and ₹100,00,00,000.';
            return;
        }
        try {
            const r = await api(cfg.urls.reset, { method: 'POST', body: JSON.stringify({ ...this.resetForm, capital: cap }) });
            this.toast(r.message || 'Paper account reset.');
            this.resetOpen = false;
            await this.loadState();
        } catch (e) {
            const firstErr = e.data?.errors ? Object.values(e.data.errors).flat()[0] : null;
            this.resetError = firstErr || e.message;
        }
    },
}));

window.Alpine = Alpine;
Alpine.start();
