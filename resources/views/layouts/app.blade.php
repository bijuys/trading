<!DOCTYPE html>
<html lang="en">
<head>
    @include('partials.head')
    @stack('head')
</head>
<body class="min-h-screen font-sans" x-data="{ nav: false }">
@php $u = auth()->user(); $admin = request()->routeIs('admin.*'); @endphp
<div class="flex min-h-screen">
    {{-- Sidebar --}}
    <aside class="fixed inset-y-0 left-0 z-40 w-64 -translate-x-full border-r border-slate-200 bg-white transition-transform dark:border-white/10 dark:bg-ink-800 lg:translate-x-0"
           :class="nav && '!translate-x-0'">
        <div class="flex h-16 items-center px-5">
            <a href="{{ $u->is_admin && $admin ? route('admin.dashboard') : route('dashboard') }}"><x-logo/></a>
        </div>
        <nav class="space-y-1 px-3 py-2">
            @if ($admin)
                <p class="px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wider text-slate-400">Admin</p>
                <a href="{{ route('admin.dashboard') }}" class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}"><x-icon name="home"/> Overview</a>
                <a href="{{ route('admin.users.index') }}" class="nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}"><x-icon name="users"/> Users
                    @php $pc = \App\Models\User::where('status','pending')->count(); @endphp
                    @if ($pc)<span class="ml-auto rounded-full bg-red-600 px-2 py-0.5 text-[10px] font-bold text-white">{{ $pc }}</span>@endif
                </a>
                <a href="{{ route('admin.commentary.index') }}" class="nav-link {{ request()->routeIs('admin.commentary.*') ? 'active' : '' }}"><x-icon name="message"/> Commentary</a>
                <p class="px-3 pb-1 pt-4 text-[11px] font-semibold uppercase tracking-wider text-slate-400">Content</p>
                @foreach (['announcements' => ['Announcements', 'megaphone'], 'news-sources' => ['News sources', 'news'], 'tweet-handles' => ['X handles', 'twitter'], 'heavyweights' => ['Heavyweights', 'chart'], 'nifty-50' => ['Nifty 50 members', 'chart'], 'strategies' => ['Journal strategies', 'book'], 'quotes' => ['Trading quotes', 'message']] as $t => [$label, $icon])
                    <a href="{{ route('admin.content.index', $t) }}" class="nav-link {{ request()->is('admin/content/'.$t) ? 'active' : '' }}"><x-icon :name="$icon"/> {{ $label }}</a>
                @endforeach
                <p class="px-3 pb-1 pt-4 text-[11px] font-semibold uppercase tracking-wider text-slate-400">System</p>
                <a href="{{ route('admin.settings.edit') }}" class="nav-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}"><x-icon name="settings"/> Settings</a>
                <a href="{{ route('dashboard') }}" class="nav-link"><x-icon name="chart"/> User dashboard</a>
            @else
                <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}"><x-icon name="chart"/> Dashboard</a>
                <a href="{{ route('terminal') }}" class="nav-link {{ request()->routeIs('terminal') ? 'active' : '' }}"><x-icon name="trend"/> Live terminal</a>
                <a href="{{ route('paper.index') }}" class="nav-link {{ request()->routeIs('paper.*') ? 'active' : '' }}"><x-icon name="bolt"/> Paper trading</a>
                <a href="{{ route('journal.index') }}" class="nav-link {{ request()->routeIs('journal.index') ? 'active' : '' }}"><x-icon name="book"/> Trade journal</a>
                <a href="{{ route('journal.calendar') }}" class="nav-link {{ request()->routeIs('journal.calendar') ? 'active' : '' }}"><x-icon name="calendar"/> P&amp;L calendar</a>
                <a href="{{ route('journal.reports') }}" class="nav-link {{ request()->routeIs('journal.reports') ? 'active' : '' }}"><x-icon name="trend"/> Performance</a>
                <a href="{{ route('journal.brokers') }}" class="nav-link {{ request()->routeIs('journal.brokers*') ? 'active' : '' }}"><x-icon name="link"/> Broker import</a>
                <a href="{{ route('tools') }}" class="nav-link {{ request()->routeIs('tools') ? 'active' : '' }}"><x-icon name="tools"/> Trading tools</a>
                <a href="{{ route('profile.edit') }}" class="nav-link {{ request()->routeIs('profile.*') ? 'active' : '' }}"><x-icon name="user"/> My profile</a>
                @if ($u->is_admin)
                    <a href="{{ route('admin.dashboard') }}" class="nav-link"><x-icon name="shield"/> Admin panel</a>
                @endif
                @if (request()->routeIs('dashboard'))
                    <p class="px-3 pb-1 pt-4 text-[11px] font-semibold uppercase tracking-wider text-slate-400">Jump to</p>
                    @foreach (['chart' => 'Live chart', 'breadth' => 'Breadth & sectors', 'options' => 'Options & OI', 'flow' => 'Order flow', 'commentary' => '5-min commentary', 'news' => 'News', 'fii' => 'FII / DII', 'voices' => 'Market voices'] as $id => $label)
                        <a href="#{{ $id }}" @click="nav=false" class="nav-link py-1.5 text-[13px]"><span class="ml-1 h-1.5 w-1.5 rounded-full bg-slate-300 dark:bg-slate-600"></span>{{ $label }}</a>
                    @endforeach
                @endif
            @endif
        </nav>
        <div class="absolute inset-x-0 bottom-0 border-t border-slate-100 p-4 dark:border-white/5">
            <div class="flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2 text-xs text-slate-500 dark:bg-white/5 dark:text-slate-400">
                <x-icon name="lock" class="h-4 w-4 text-brand-600"/> Encrypted session · {{ $u->last_login_at?->diffForHumans() ? 'Last login '.$u->last_login_at->diffForHumans() : 'Secure' }}
            </div>
        </div>
    </aside>
    <div x-show="nav" x-cloak @click="nav=false" class="fixed inset-0 z-30 bg-black/40 lg:hidden"></div>

    <div class="flex min-w-0 flex-1 flex-col lg:pl-64">
        {{-- Top bar --}}
        <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200 bg-white/85 px-4 backdrop-blur dark:border-white/10 dark:bg-ink-900/85 sm:px-6">
            <button class="btn-ghost btn-sm lg:hidden" @click="nav=!nav" aria-label="Menu"><x-icon name="menu" class="h-5 w-5"/></button>
            <div class="shrink-0">
                <h1 class="truncate text-base font-bold tracking-tight sm:text-lg">@yield('title', 'Dashboard')</h1>
            </div>
            @yield('header_extra')
            <div class="ml-auto flex shrink-0 items-center gap-2">
                @php $ms = \App\Services\Market\MarketDataService::marketStatus(); @endphp
                <span class="hidden items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-semibold sm:inline-flex {{ $ms['state'] === 'open' ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-400' : 'border-slate-200 bg-slate-50 text-slate-600 dark:border-white/10 dark:bg-white/5 dark:text-slate-300' }}" title="{{ $ms['note'] }}">
                    <span class="h-2 w-2 rounded-full {{ $ms['state'] === 'open' ? 'animate-pulse bg-emerald-500' : 'bg-slate-400' }}"></span>{{ $ms['label'] }}
                </span>
                <button x-data="theme" @click="toggle" class="btn-ghost btn-sm" aria-label="Toggle dark mode">
                    <span x-show="!dark"><x-icon name="moon" class="h-4 w-4"/></span><span x-show="dark" x-cloak><x-icon name="sun" class="h-4 w-4"/></span>
                </button>
                <div x-data="{ o: false }" class="relative" @click.outside="o=false">
                    <button @click="o=!o" class="flex items-center gap-2 rounded-xl p-1 pr-2 hover:bg-slate-100 dark:hover:bg-white/5">
                        <img src="{{ $u->avatarUrl() }}" alt="" class="h-8 w-8 rounded-full object-cover ring-2 ring-white dark:ring-ink-800">
                        <span class="hidden text-sm font-medium md:block">{{ \Illuminate\Support\Str::words($u->name, 1, '') }}</span>
                    </button>
                    <div x-show="o" x-cloak x-transition class="absolute right-0 mt-2 w-56 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-lg dark:border-white/10 dark:bg-ink-700">
                        <div class="border-b border-slate-100 px-4 py-2 dark:border-white/5">
                            <p class="truncate text-sm font-semibold">{{ $u->name }}</p>
                            <p class="truncate text-xs text-slate-500">{{ $u->email }}</p>
                        </div>
                        <a href="{{ route('profile.edit') }}" class="block px-4 py-2 text-sm hover:bg-slate-50 dark:hover:bg-white/5">My profile</a>
                        @if ($u->is_admin)<a href="{{ route('admin.dashboard') }}" class="block px-4 py-2 text-sm hover:bg-slate-50 dark:hover:bg-white/5">Admin panel</a>@endif
                        <form method="POST" action="{{ route('logout') }}">@csrf
                            <button class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-red-600 hover:bg-red-50 dark:hover:bg-red-500/10"><x-icon name="logout" class="h-4 w-4"/> Log out</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="flex-1 px-4 py-6 sm:px-6">
            @include('partials.flash')
            @yield('content')
        </main>

        <footer class="border-t border-slate-200 px-4 py-4 dark:border-white/10 sm:px-6">
            @include('partials.disclaimer')
        </footer>
    </div>
</div>

@unless ($admin)
    @include('partials.chat')
@endunless
@stack('scripts')
</body>
</html>
