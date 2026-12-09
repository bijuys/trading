@extends('layouts.app')
@section('title', '5-minute commentary')
@section('content')
<div class="space-y-4">
    <div class="card flex flex-wrap items-center gap-4 p-4">
        <div class="flex-1 text-sm">
            <p class="font-semibold">Automatic commentary</p>
            <p class="t-muted">Written right after every 5-minute candle closes (09:20 → 15:30 IST, weekdays) — by the scheduler, or automatically when any user has the dashboard open.</p>
            <p class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                <span class="{{ $schedulerOk ? 'chip-up' : 'chip bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300' }}">
                    Scheduler {{ $schedulerOk ? 'running' : 'not running' }}{{ $heartbeat ? ' · last tick '.\Carbon\Carbon::parse($heartbeat)->timezone('Asia/Kolkata')->format('d M H:i') : '' }}
                </span>
                @unless ($schedulerOk)
                    <span class="t-muted">Commentary still updates while someone views the dashboard. For guaranteed updates run <code>php artisan schedule:work</code> (PC) or add a cron job every minute: <code>php artisan schedule:run</code>.</span>
                @endunless
            </p>
            @if ($lastError)<p class="mt-2 text-xs text-red-600">Last problem: {{ $lastError }}</p>@endif
        </div>
        <form method="POST" action="{{ route('admin.commentary.generate') }}">@csrf<button class="btn-primary"><x-icon name="refresh" class="h-4 w-4"/> Generate for last closed candle</button></form>
    </div>

    <div class="card divide-y divide-slate-100 dark:divide-white/5">
        @forelse ($items as $c)
            <div x-data="{ edit: false }" class="px-4 py-3">
                <div class="flex items-center gap-3 text-xs">
                    <span class="font-semibold">{{ $c->candle_time->format('d M · H:i') }}–{{ $c->candle_time->copy()->addMinutes(5)->format('H:i') }}</span>
                    <span class="{{ $c->bias === 'bullish' ? 'chip-up' : ($c->bias === 'bearish' ? 'chip-down' : 'chip-flat') }} capitalize">{{ $c->bias }}</span>
                    <span class="chip-blue uppercase">{{ $c->source }}</span>
                    <span class="num t-muted">{{ number_format((float) $c->price, 2) }}</span>
                    <button @click="edit = !edit" class="ml-auto font-semibold text-brand-600">Edit</button>
                    <form method="POST" action="{{ route('admin.commentary.destroy', $c) }}" onsubmit="return confirm('Delete?')">@csrf @method('DELETE')<button class="font-semibold text-red-600">Delete</button></form>
                </div>
                <p x-show="!edit" class="mt-1 text-sm leading-relaxed">{{ $c->body }}</p>
                <form x-show="edit" x-cloak method="POST" action="{{ route('admin.commentary.update', $c) }}" class="mt-2 space-y-2">
                    @csrf @method('PUT')
                    <textarea name="body" rows="4" class="input">{{ $c->body }}</textarea>
                    <div class="flex gap-2">
                        <select name="bias" class="input w-40">@foreach (['bullish', 'neutral', 'bearish'] as $b)<option @selected($c->bias === $b)>{{ $b }}</option>@endforeach</select>
                        <button class="btn-primary btn-sm">Save</button>
                    </div>
                </form>
            </div>
        @empty
            <p class="px-4 py-10 text-center text-sm t-muted">No commentary yet.</p>
        @endforelse
    </div>
    {{ $items->links() }}
</div>
@endsection
