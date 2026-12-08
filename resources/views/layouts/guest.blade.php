<!DOCTYPE html>
<html lang="en">
<head>
    @include('partials.head')
</head>
<body class="min-h-screen font-sans">
<div class="grid min-h-screen lg:grid-cols-[1.05fr_1fr]">
    {{-- Brand panel --}}
    <div class="relative hidden overflow-hidden bg-ink-900 text-white lg:flex lg:flex-col lg:justify-between lg:p-12">
        <div class="pointer-events-none absolute inset-0 opacity-40" style="background: radial-gradient(60% 50% at 20% 10%, #1d37d7 0%, transparent 70%), radial-gradient(40% 40% at 90% 90%, #dc2626 0%, transparent 70%);"></div>
        <svg class="pointer-events-none absolute inset-x-0 bottom-24 w-full opacity-30" viewBox="0 0 600 160" preserveAspectRatio="none" aria-hidden="true">
            <path d="M0 120 L40 110 L80 118 L120 90 L160 96 L200 70 L240 82 L280 60 L320 72 L360 40 L400 52 L440 30 L480 44 L520 20 L560 28 L600 10" stroke="#608dfa" stroke-width="2.5" fill="none"/>
            <path d="M0 140 L600 40" stroke="#ef4444" stroke-width="1.5" stroke-dasharray="6 6" fill="none"/>
        </svg>
        <a href="{{ route('home') }}" class="relative"><x-logo size="lg" class="[&_span]:text-white"/></a>
        <div class="relative max-w-md">
            <h2 class="text-4xl font-extrabold leading-tight tracking-tight">See the whole Nifty picture<br><span class="text-brand-300">before you click buy.</span></h2>
            <ul class="mt-8 space-y-3 text-sm text-slate-300">
                <li class="flex gap-3"><x-icon name="chart" class="h-5 w-5 text-brand-300"/> Live chart with auto support, resistance &amp; trendlines</li>
                <li class="flex gap-3"><x-icon name="bolt" class="h-5 w-5 text-brand-300"/> PCR, max pain, OI build-up and order flow in one view</li>
                <li class="flex gap-3"><x-icon name="message" class="h-5 w-5 text-brand-300"/> Commentary at every 5-minute candle close</li>
                <li class="flex gap-3"><x-icon name="sparkles" class="h-5 w-5 text-brand-300"/> AI assistant that knows the live market context</li>
            </ul>
        </div>
        <p class="relative flex items-center gap-2 text-xs text-slate-400"><x-icon name="shield" class="h-4 w-4"/> Every account is verified by our team before access is granted.</p>
    </div>

    <div class="flex flex-col">
        <div class="flex items-center justify-between p-6">
            <a href="{{ route('home') }}" class="lg:invisible"><x-logo/></a>
            <button x-data="theme" @click="toggle" class="btn-ghost btn-sm" aria-label="Toggle dark mode">
                <span x-show="!dark"><x-icon name="moon" class="h-4 w-4"/></span><span x-show="dark" x-cloak><x-icon name="sun" class="h-4 w-4"/></span>
            </button>
        </div>
        <div class="flex flex-1 items-center justify-center px-6 pb-10">
            <div class="w-full @hasSection('wide') max-w-2xl @else max-w-md @endif">
                @yield('content')
            </div>
        </div>
        <div class="px-6 pb-6">@include('partials.disclaimer')</div>
    </div>
</div>
</body>
</html>
