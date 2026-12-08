@extends('layouts.app')
@section('title', 'Edit user')
@section('content')
<div class="mb-4"><a href="{{ route('admin.users.index') }}" class="text-sm font-semibold text-brand-600">← All users</a></div>
<div class="grid gap-6 xl:grid-cols-3">
    <form method="POST" action="{{ route('admin.users.update', $user) }}" class="card xl:col-span-2">
        @csrf @method('PUT')
        <div class="card-h">
            <div class="flex items-center gap-3">
                <img src="{{ $user->avatarUrl() }}" class="h-10 w-10 rounded-full object-cover" alt="">
                <div><h2 class="card-t">{{ $user->name }}</h2><p class="text-xs t-muted">Joined {{ $user->created_at->format('d M Y H:i') }} · last login {{ $user->last_login_at?->format('d M Y H:i') ?? 'never' }} {{ $user->last_login_ip ? '('.$user->last_login_ip.')' : '' }}</p></div>
            </div>
        </div>
        <div class="card-b grid gap-4 sm:grid-cols-2">
            @foreach ([['name', 'Full name', 'sm:col-span-2'], ['email', 'Email', ''], ['phone', 'Phone', ''], ['address', 'Address', 'sm:col-span-2'], ['city', 'City', ''], ['postal_code', 'Postal code', ''], ['state', 'State', ''], ['country', 'Country', '']] as [$n, $label, $span])
                <div class="{{ $span }}">
                    <label class="label" for="{{ $n }}">{{ $label }}</label>
                    <input id="{{ $n }}" name="{{ $n }}" value="{{ old($n, $user->$n) }}" required class="input">
                </div>
            @endforeach
            <div>
                <label class="label" for="status">Account status</label>
                <select id="status" name="status" class="input">
                    @foreach (\App\Models\User::STATUSES as $s)<option value="{{ $s }}" @selected(old('status', $user->status) === $s)>{{ ucfirst($s) }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="label" for="new_password">Set new password (optional)</label>
                <input id="new_password" name="new_password" type="password" autocomplete="new-password" class="input">
            </div>
            <div class="sm:col-span-2">
                <label class="label" for="admin_note">Internal note</label>
                <textarea id="admin_note" name="admin_note" rows="2" class="input">{{ old('admin_note', $user->admin_note) }}</textarea>
            </div>
            <label class="flex items-center gap-2 text-sm sm:col-span-2">
                <input type="hidden" name="is_admin" value="0">
                <input type="checkbox" name="is_admin" value="1" @checked(old('is_admin', $user->is_admin)) class="rounded border-slate-300 text-brand-600"> Administrator (full access to this admin panel)
            </label>
        </div>
        <div class="flex justify-between border-t border-slate-100 px-4 py-3 dark:border-white/5">
            @if ($user->id !== auth()->id())
                <button form="del" class="btn-ghost text-red-600" onclick="return confirm('Permanently delete {{ addslashes($user->name) }}? This cannot be undone.')"><x-icon name="trash" class="h-4 w-4"/> Delete user</button>
            @else <span></span> @endif
            <button class="btn-primary">Save user</button>
        </div>
    </form>
    <form id="del" method="POST" action="{{ route('admin.users.destroy', $user) }}" class="hidden">@csrf @method('DELETE')</form>

    <div class="card">
        <div class="card-h"><h3 class="card-t">Activity</h3></div>
        <ul class="divide-y divide-slate-100 text-sm dark:divide-white/5">
            @forelse ($activity as $a)
                <li class="px-4 py-2.5"><p>{{ ucwords(str_replace('_', ' ', $a->action)) }} <span class="t-muted">{{ $a->description }}</span></p><p class="text-xs t-muted">{{ $a->created_at->format('d M H:i') }} · {{ $a->ip_address }}</p></li>
            @empty
                <li class="px-4 py-6 text-center t-muted">No activity.</li>
            @endforelse
        </ul>
    </div>
</div>
@endsection
