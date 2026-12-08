@extends('layouts.app')
@section('title', 'Users')
@section('content')
<div class="space-y-4" x-data="{ selected: [], all: false }">
    <div class="flex flex-wrap items-center gap-2">
        @foreach (['' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'suspended' => 'Suspended', 'rejected' => 'Rejected', 'admins' => 'Admins'] as $k => $l)
            <a href="{{ route('admin.users.index', array_filter(['status' => $k, 'q' => $q])) }}"
               class="rounded-xl px-3 py-1.5 text-sm font-semibold {{ ($status ?? '') === $k ? 'bg-brand-600 text-white' : 'bg-white text-slate-600 hover:bg-slate-100 dark:bg-ink-800 dark:text-slate-300' }}">
                {{ $l }} @if ($k && isset($counts[$k]))<span class="ml-1 opacity-70">{{ $counts[$k] }}</span>@endif
            </a>
        @endforeach
        <form class="ml-auto flex gap-2" method="GET">
            <input type="hidden" name="status" value="{{ $status }}">
            <input name="q" value="{{ $q }}" placeholder="Search name, email, phone, city" class="input w-64">
            <button class="btn-ghost">Search</button>
        </form>
    </div>

    <form method="POST" action="{{ route('admin.users.bulk') }}" class="card overflow-hidden">
        @csrf
        <div class="flex items-center gap-2 border-b border-slate-100 px-4 py-2 dark:border-white/5" x-show="selected.length" x-cloak>
            <span class="text-sm font-semibold" x-text="selected.length + ' selected'"></span>
            <template x-for="id in selected" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <button name="action" value="approve" class="btn-primary btn-sm">Approve</button>
            <button name="action" value="suspend" class="btn-ghost btn-sm">Suspend</button>
            <button name="action" value="reject" class="btn-ghost btn-sm text-red-600">Reject</button>
        </div>
        <div class="overflow-x-auto">
            <table class="tbl">
                <thead><tr>
                    <th class="w-8"><input type="checkbox" class="rounded border-slate-300" x-model="all" @change="selected = all ? [...document.querySelectorAll('[data-uid]')].map(e => +e.dataset.uid) : []"></th>
                    <th>User</th><th>Phone</th><th>Location</th><th>Status</th><th>Joined</th><th>Last login</th><th class="text-right">Actions</th>
                </tr></thead>
                <tbody>
                @forelse ($users as $u)
                    @php $badge = ['pending' => 'chip bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300', 'approved' => 'chip-up', 'suspended' => 'chip-down', 'rejected' => 'chip-flat'][$u->status] ?? 'chip-flat'; @endphp
                    <tr>
                        <td>@if ($u->id !== auth()->id())<input type="checkbox" data-uid="{{ $u->id }}" value="{{ $u->id }}" x-model.number="selected" class="rounded border-slate-300">@endif</td>
                        <td>
                            <a href="{{ route('admin.users.edit', $u) }}" class="flex items-center gap-3">
                                <img src="{{ $u->avatarUrl() }}" class="h-8 w-8 rounded-full object-cover" alt="">
                                <span><span class="block font-semibold hover:underline">{{ $u->name }} @if ($u->is_admin)<span class="chip-blue ml-1">Admin</span>@endif</span><span class="block text-xs t-muted">{{ $u->email }}</span></span>
                            </a>
                        </td>
                        <td class="text-xs">{{ $u->phone }}</td>
                        <td class="text-xs">{{ $u->city }}, {{ $u->state }}<br><span class="t-muted">{{ $u->country }}</span></td>
                        <td><span class="{{ $badge }} capitalize">{{ $u->status }}</span></td>
                        <td class="text-xs t-muted">{{ $u->created_at->format('d M Y') }}</td>
                        <td class="text-xs t-muted">{{ $u->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                @if ($u->id !== auth()->id())
                                    @if ($u->status !== 'approved')
                                        <button form="st-{{ $u->id }}-approved" class="btn-primary btn-sm">Approve</button>
                                    @else
                                        <button form="st-{{ $u->id }}-suspended" class="btn-ghost btn-sm">Suspend</button>
                                    @endif
                                @endif
                                <a href="{{ route('admin.users.edit', $u) }}" class="btn-ghost btn-sm">Edit</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-10 text-center t-muted">No users found.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </form>

    {{-- Standalone status forms (forms cannot be nested inside the bulk form) --}}
    @foreach ($users as $u)
        @foreach (['approved', 'suspended'] as $s)
            <form id="st-{{ $u->id }}-{{ $s }}" method="POST" action="{{ route('admin.users.status', $u) }}" class="hidden">@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $s }}"></form>
        @endforeach
    @endforeach

    {{ $users->links() }}
</div>
@endsection
