<!DOCTYPE html>
<html lang="en">
<head>
    @include('partials.head')
</head>
<body class="font-sans">
<header class="sticky top-0 z-20 border-b border-slate-200/70 bg-white/80 backdrop-blur dark:border-white/10 dark:bg-ink-900/80">
    <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-6">
        <x-logo/>
        <div class="flex items-center gap-2">
            <button x-data="theme" @click="toggle" class="btn-ghost btn-sm" aria-label="Toggle dark mode">
                <span x-show="!dark"><x-icon name="moon" class="h-4 w-4"/></span><span x-show="dark" x-cloak><x-icon name="sun" class="h-4 w-4"/></span>
            </button>
            <a href="{{ route('login') }}" class="btn-ghost btn-sm">Log in</a>
            <a href="{{ route('register') }}" class="btn-primary btn-sm">Get started</a>
        </div>
    </div>
</header>

<section class="relative overflow-hidden">
    <div class="pointer-events-none absolute inset-0 opacity-60 dark:opacity-40" style="background: radial-gradient(50% 60% at 15% 0%, rgba(37,73,234,.18), transparent 70%), radial-gradient(35% 40% at 95% 30%, rgba(220,38,38,.12), transparent 70%);"></div>
    <div class="relative mx-auto grid max-w-6xl items-center gap-12 px-6 py-20 lg:grid-cols-2 lg:py-28">
        <div>
            <span class="chip-blue">Built for Nifty options traders</span>
            <h1 class="mt-5 text-4xl font-extrabold leading-[1.1] tracking-tight sm:text-5xl">
                Your Nifty <span class="text-brand-600 dark:text-brand-400">command centre</span>.<br>
                Fewer tabs. <span class="text-red-600">Better trades.</span>
            </h1>
            <p class="mt-5 max-w-lg text-lg t-muted">Live index &amp; futures, option-chain analytics, order flow, FII/DII, news and an AI assistant — arranged so you can read the market in seconds.</p>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ route('register') }}" class="btn-primary px-6 py-3 text-base">Create free account</a>
                <a href="{{ route('login') }}" class="btn-ghost px-6 py-3 text-base">I already have an account</a>
            </div>
            <p class="mt-4 flex items-center gap-2 text-xs t-muted"><x-icon name="shield" class="h-4 w-4 text-brand-600"/> Accounts are manually verified · encrypted sessions · no broker login needed</p>
        </div>
        <div class="card overflow-hidden p-0">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3 dark:border-white/5">
                <span class="text-sm font-semibold">NIFTY 50 · 5m</span>
                <span class="chip-up">Live</span>
            </div>
            <svg viewBox="0 0 520 260" class="w-full" aria-hidden="true">
                @php
                    $x = 20; $p = 170; srand(7); $bars = [];
                    for ($i = 0; $i < 30; $i++) { $o = $p; $c = $p + rand(-14, 16) - ($i > 18 ? 4 : -2); $h = max($o, $c) + rand(2, 9); $l = min($o, $c) - rand(2, 9); $bars[] = [$x, $o, $c, $h, $l]; $p = $c; $x += 16; }
                @endphp
                <line x1="0" y1="196" x2="520" y2="196" stroke="#2563eb" stroke-width="1.5" stroke-dasharray="5 5"/>
                <line x1="0" y1="92" x2="520" y2="92" stroke="#dc2626" stroke-width="1.5" stroke-dasharray="5 5"/>
                <text x="486" y="190" font-size="11" fill="#2563eb" font-weight="700">S</text>
                <text x="486" y="86" font-size="11" fill="#dc2626" font-weight="700">R</text>
                @foreach ($bars as [$bx, $o, $c, $h, $l])
                    @php $col = $c <= $o ? '#2563eb' : '#dc2626'; @endphp
                    <line x1="{{ $bx + 5 }}" y1="{{ $h }}" x2="{{ $bx + 5 }}" y2="{{ $l }}" stroke="{{ $col }}" stroke-width="1.5"/>
                    <rect x="{{ $bx }}" y="{{ min($o, $c) }}" width="10" height="{{ max(2, abs($c - $o)) }}" rx="1.5" fill="{{ $col }}"/>
                @endforeach
            </svg>
            <div class="grid grid-cols-3 divide-x divide-slate-100 border-t border-slate-100 text-center dark:divide-white/5 dark:border-white/5">
                <div class="p-3"><p class="text-[11px] t-muted">PCR</p><p class="num font-semibold">1.12</p></div>
                <div class="p-3"><p class="text-[11px] t-muted">Max pain</p><p class="num font-semibold">—</p></div>
                <div class="p-3"><p class="text-[11px] t-muted">RSI 14</p><p class="num font-semibold">58.4</p></div>
            </div>
        </div>
    </div>
</section>

<section class="mx-auto max-w-6xl px-6 pb-24">
    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ([
            ['chart', 'Live chart with levels', 'Candles with EMA, VWAP and RSI plus automatically drawn support, resistance and trendlines.'],
            ['bolt', 'Options intelligence', 'PCR, max pain, OI support/resistance and change-in-OI build-up for the current expiry.'],
            ['users', 'Smart-money tracking', 'FII/DII cash activity, big orders and order-book flow on Nifty futures.'],
            ['message', '5-minute commentary', 'A plain-English read of the market at every 5-minute candle close.'],
            ['globe', 'Global & macro', 'Crude, USD/INR, India VIX, US futures and Asian markets at a glance.'],
            ['sparkles', 'AI trading assistant', 'Ask anything — it answers with the live market context in mind.'],
        ] as [$icon, $h, $p])
            <div class="card p-6">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300"><x-icon :name="$icon"/></div>
                <h3 class="mt-4 font-semibold">{{ $h }}</h3>
                <p class="mt-1 text-sm t-muted">{{ $p }}</p>
            </div>
        @endforeach
    </div>
</section>

<footer class="border-t border-slate-200 py-8 dark:border-white/10">
    <div class="mx-auto max-w-6xl px-6">@include('partials.disclaimer')</div>
</footer>
</body>
</html>
