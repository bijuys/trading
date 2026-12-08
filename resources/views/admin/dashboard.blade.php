@extends('layouts.app')
@section('title', 'Admin overview')
@section('content')
<div class="space-y-6">
    @if (! $fyersConnected || ! $aiConfigured)
        <div class="grid gap-3 md:grid-cols-2">
            @unless ($fyersConnected)
                <a href="{{ route('admin.settings.edit', ['tab' => 'fyers']) }}" class="flex items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 hover:bg-amber-100 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                    <x-icon name="bolt" class="h-5 w-5"/>
                    <span><strong>Fyers is {{ $fyersConfigured ? 'not connected today' : 'not set up' }}.</strong> Users see free, delayed data and no futures / order flow. {{ $fyersConfigured ? 'Click to reconnect (tokens expire daily).' : 'Add your App ID & secret.' }}</span>
                </a>
            @endunless
            @unless ($aiConfigured)
                <a href="{{ route('admin.settings.edit', ['tab' => 'ai']) }}" class="flex items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 hover:bg-amber-100 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                    <x-icon name="sparkles" class="h-5 w-5"/>
                    <span><strong>AI assistant not configured.</strong> Add an API key for OpenAI, Anthropic, Gemini or any OpenAI-compatible provider.</span>
                </a>
            @endunless
        </div>
    @endif

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach ([['Pending approval', $counts['pending'], 'clock', 'text-amber-600', route('admin.users.index', ['status' => 'pending'])], ['Active members', $counts['approved'], 'users', 'text-brand-600', route('admin.users.index', ['status' => 'approved'])], ['Logged in today', $counts['active_today'], 'user', 'text-emerald-600', route('admin.users.index')], ['AI questions today', $counts['chats_today'], 'sparkles', 'text-red-600', null]] as [$l, $n, $i, $c, $href])
            <a @if($href) href="{{ $href }}" @endif class="card flex items-center gap-4 p-5 {{ $href ? 'hover:border-brand-300' : '' }}">
                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-slate-50 {{ $c }} dark:bg-white/5"><x-icon :name="$i"/></div>
                <div><p class="num text-2xl font-bold">{{ number_format($n) }}</p><p class="text-xs t-muted">{{ $l }}</p></div>
            </a>
        @endforeach
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <div class="card">
            <div class="card-h"><h2 class="card-t">Waiting for approval</h2><a href="{{ route('admin.users.index', ['status' => 'pending']) }}" class="text-xs font-semibold text-brand-600">View all →</a></div>
            <ul class="divide-y divide-slate-100 dark:divide-white/5">
                @forelse ($pending as $p)
                    <li class="flex items-center gap-3 px-4 py-3">
                        <img src="{{ $p->avatarUrl() }}" class="h-9 w-9 rounded-full object-cover" alt="">
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('admin.users.edit', $p) }}" class="block truncate text-sm font-semibold hover:underline">{{ $p->name }}</a>
                            <p class="truncate text-xs t-muted">{{ $p->email }} · {{ $p->city }}, {{ $p->state }} · {{ $p->created_at->diffForHumans() }}</p>
                        </div>
                        <form method="POST" action="{{ route('admin.users.status', $p) }}">@csrf @method('PATCH')
                            <input type="hidden" name="status" value="approved"><button class="btn-primary btn-sm">Approve</button></form>
                        <form method="POST" action="{{ route('admin.users.status', $p) }}">@csrf @method('PATCH')
                            <input type="hidden" name="status" value="rejected"><button class="btn-ghost btn-sm text-red-600">Reject</button></form>
                    </li>
                @empty
                    <li class="px-4 py-6 text-center text-sm t-muted">No pending signups. 🎉</li>
                @endforelse
            </ul>
        </div>

        <div class="card">
            <div class="card-h"><h2 class="card-t">Recent activity</h2></div>
            <ul class="max-h-[420px] divide-y divide-slate-100 overflow-y-auto text-sm scroll-thin dark:divide-white/5">
                @forelse ($activity as $a)
                    <li class="flex items-center justify-between gap-3 px-4 py-2.5">
                        <span class="min-w-0 truncate"><span class="font-medium">{{ $a->user?->name ?? 'Guest' }}</span> · {{ str_replace('_', ' ', $a->action) }} <span class="t-muted">{{ $a->description }}</span></span>
                        <span class="shrink-0 text-xs t-muted" title="{{ $a->ip_address }}">{{ $a->created_at->diffForHumans(short: true) }}</span>
                    </li>
                @empty
                    <li class="px-4 py-6 text-center t-muted">Nothing yet.</li>
                @endforelse
            </ul>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="card p-5"><p class="text-xs t-muted">Market data</p><p class="mt-1 font-semibold {{ $fyersConnected ? 't-up' : 't-down' }}">{{ $fyersConnected ? 'Fyers live feed connected' : 'Using free delayed feeds' }}</p></div>
        <div class="card p-5"><p class="text-xs t-muted">AI assistant</p><p class="mt-1 font-semibold {{ $aiConfigured ? 't-up' : 't-down' }}">{{ $aiConfigured ? 'Configured' : 'Not configured' }}</p></div>
        <a href="{{ route('admin.commentary.index') }}" class="card p-5 hover:border-brand-300"><p class="text-xs t-muted">Commentary written today</p><p class="mt-1 font-semibold">{{ $counts['commentaries_today'] }} candles</p></a>
    </div>
</div>
@endsection
