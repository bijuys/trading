@extends('layouts.app')
@section('title', $cfg['title'])
@section('content')
<div class="grid gap-6 xl:grid-cols-3">
    <div class="card xl:col-span-2">
        <div class="card-h"><h2 class="card-t">{{ $cfg['title'] }}</h2>
            <div class="flex items-center gap-2">
                @foreach ($cfg['actions'] ?? [] as $act)
                    <form method="POST" action="{{ route($act['route']) }}">@csrf<button class="btn-primary btn-sm"><x-icon name="refresh" class="h-3.5 w-3.5"/> {{ $act['label'] }}</button></form>
                @endforeach
                <span class="text-xs t-muted">{{ $items->count() }} items</span>
            </div>
        </div>
        <ul class="divide-y divide-slate-100 dark:divide-white/5">
            @forelse ($items as $item)
                <li x-data="{ edit: false }" class="px-4 py-3">
                    <div x-show="!edit" class="flex items-start gap-3">
                        <div class="min-w-0 flex-1">
                            @php $firstKey = array_key_first($cfg['fields']); @endphp
                            <p class="font-semibold {{ $item->is_active ? '' : 'line-through opacity-50' }}">{{ $item->$firstKey }}</p>
                            <p class="truncate text-xs t-muted">
                                @foreach (array_slice(array_keys($cfg['fields']), 1) as $f)
                                    {{ $cfg['fields'][$f]['label'] }}: {{ \Illuminate\Support\Str::limit((string) $item->$f, 90) }}@if (! $loop->last) · @endif
                                @endforeach
                            </p>
                        </div>
                        <form method="POST" action="{{ route('admin.content.toggle', [$cfg['type'], $item->id]) }}">@csrf @method('PATCH')
                            <button class="{{ $item->is_active ? 'chip-up' : 'chip-flat' }}">{{ $item->is_active ? 'Active' : 'Hidden' }}</button></form>
                        <button @click="edit = true" class="btn-ghost btn-sm">Edit</button>
                        <form method="POST" action="{{ route('admin.content.destroy', [$cfg['type'], $item->id]) }}" onsubmit="return confirm('Delete this {{ $cfg['singular'] }}?')">@csrf @method('DELETE')
                            <button class="btn-ghost btn-sm text-red-600" aria-label="Delete"><x-icon name="trash" class="h-4 w-4"/></button></form>
                    </div>
                    <form x-show="edit" x-cloak method="POST" action="{{ route('admin.content.update', [$cfg['type'], $item->id]) }}" class="grid gap-3 sm:grid-cols-2">
                        @csrf @method('PUT')
                        @include('admin.content.fields', ['item' => $item])
                        <input type="hidden" name="is_active" value="{{ $item->is_active ? 1 : 0 }}">
                        <div class="flex gap-2 sm:col-span-2"><button class="btn-primary btn-sm">Save</button><button type="button" @click="edit = false" class="btn-ghost btn-sm">Cancel</button></div>
                    </form>
                </li>
            @empty
                <li class="px-4 py-8 text-center text-sm t-muted">Nothing here yet.</li>
            @endforelse
        </ul>
    </div>

    <div class="space-y-6">
        <form method="POST" action="{{ route('admin.content.store', $cfg['type']) }}" class="card">
            @csrf
            <div class="card-h"><h3 class="card-t">Add {{ $cfg['singular'] }}</h3></div>
            <div class="card-b grid gap-3">
                @include('admin.content.fields', ['item' => null])
                <input type="hidden" name="is_active" value="1">
                <button class="btn-primary">Add</button>
            </div>
        </form>
        <p class="text-xs leading-relaxed t-muted">{{ $cfg['help'] }}</p>
    </div>
</div>
@endsection
