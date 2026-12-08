@extends('layouts.app')
@section('title', 'My profile')
@section('content')
@php $hideErrorSummary = true; @endphp
<div class="grid gap-6 xl:grid-cols-3">
    {{-- Left: identity card + picture --}}
    <div class="space-y-6">
        <div class="card overflow-hidden">
            <div class="h-24 bg-gradient-to-r from-brand-700 via-brand-600 to-red-600"></div>
            <div class="-mt-12 px-6 pb-6 text-center" x-data="{ preview: null }">
                <form method="POST" action="{{ route('profile.avatar') }}" enctype="multipart/form-data" x-ref="f">
                    @csrf
                    <label class="group relative mx-auto block h-24 w-24 cursor-pointer">
                        <img :src="preview || '{{ $user->avatarUrl() }}'" alt="Profile picture" class="h-24 w-24 rounded-full object-cover ring-4 ring-white dark:ring-ink-800">
                        <span class="absolute inset-0 flex items-center justify-center rounded-full bg-black/50 text-white opacity-0 transition group-hover:opacity-100"><x-icon name="camera" class="h-6 w-6"/></span>
                        <input type="file" name="avatar" accept="image/png,image/jpeg,image/webp" class="sr-only"
                               @change="const f = $event.target.files[0]; if (f) { preview = URL.createObjectURL(f); }">
                    </label>
                    <div x-show="preview" x-cloak class="mt-3 flex justify-center gap-2">
                        <button class="btn-primary btn-sm">Save picture</button>
                        <button type="button" class="btn-ghost btn-sm" @click="preview = null; $refs.f.reset()">Cancel</button>
                    </div>
                </form>
                @error('avatar', 'avatar')<p class="field-error">{{ $message }}</p>@enderror
                <h2 class="mt-3 text-lg font-bold">{{ $user->name }}</h2>
                <p class="text-sm t-muted">{{ $user->email }}</p>
                <div class="mt-3 flex justify-center gap-2">
                    <span class="chip-up">Verified member</span>
                    @if ($user->is_admin)<span class="chip-blue">Admin</span>@endif
                </div>
                <p class="mt-3 text-xs t-muted">JPG, PNG or WebP · max 2 MB. Click the photo to change it.</p>
                @if ($user->avatar_path)
                    <form method="POST" action="{{ route('profile.avatar.remove') }}" class="mt-2">@csrf @method('DELETE')
                        <button class="text-xs font-semibold text-red-600 hover:underline">Remove picture</button>
                    </form>
                @endif
            </div>
            <dl class="grid grid-cols-2 border-t border-slate-100 text-center text-xs dark:border-white/5">
                <div class="border-r border-slate-100 p-3 dark:border-white/5"><dt class="t-muted">Member since</dt><dd class="font-semibold">{{ $user->created_at->format('d M Y') }}</dd></div>
                <div class="p-3"><dt class="t-muted">Last login</dt><dd class="font-semibold">{{ $user->last_login_at?->format('d M, H:i') ?? '—' }}</dd></div>
            </dl>
        </div>

        <div class="card">
            <div class="card-h"><h3 class="card-t flex items-center gap-2"><x-icon name="shield" class="h-4 w-4 text-brand-600"/> Recent security activity</h3></div>
            <ul class="divide-y divide-slate-100 text-sm dark:divide-white/5">
                @forelse ($activity as $a)
                    <li class="flex items-center justify-between px-4 py-2.5">
                        <span>{{ ucwords(str_replace('_', ' ', $a->action)) }}</span>
                        <span class="text-xs t-muted" title="IP {{ $a->ip_address }}">{{ $a->created_at->diffForHumans() }}</span>
                    </li>
                @empty
                    <li class="px-4 py-3 text-sm t-muted">No activity yet.</li>
                @endforelse
            </ul>
        </div>
    </div>

    {{-- Right: details + password --}}
    <div class="space-y-6 xl:col-span-2">
        <form method="POST" action="{{ route('profile.update') }}" class="card" x-data="{ email: @js(old('email', $user->email)), original: @js($user->email) }">
            @csrf @method('PUT')
            <div class="card-h"><h3 class="card-t">Personal details</h3></div>
            <div class="card-b grid gap-4 sm:grid-cols-2">
                @php $fields = [['name', 'Full name', 'text', 'sm:col-span-2'], ['email', 'Email', 'email', ''], ['phone', 'Phone', 'tel', ''], ['address', 'Address', 'text', 'sm:col-span-2'], ['city', 'City', 'text', ''], ['postal_code', 'Postal code', 'text', ''], ['state', 'State', 'text', ''], ['country', 'Country', 'text', '']]; @endphp
                @foreach ($fields as [$n, $label, $type, $span])
                    <div class="{{ $span }}">
                        <label class="label" for="{{ $n }}">{{ $label }}</label>
                        <input id="{{ $n }}" name="{{ $n }}" type="{{ $type }}" value="{{ old($n, $user->$n) }}" required
                               @if ($n === 'email') x-model="email" @endif
                               @if ($n === 'state') list="states" @elseif ($n === 'country') list="countries" @endif
                               class="input @error($n) border-red-400 @enderror">
                        @error($n)<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                @include('partials.states-datalist')
                <div class="sm:col-span-2" x-show="email.toLowerCase() !== original.toLowerCase()" x-cloak>
                    <label class="label" for="current_password_for_email">Current password (required to change email)</label>
                    <input id="current_password_for_email" name="current_password_for_email" type="password" autocomplete="current-password" class="input">
                    @error('current_password_for_email')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="flex justify-end border-t border-slate-100 px-4 py-3 dark:border-white/5">
                <button class="btn-primary">Save changes</button>
            </div>
        </form>

        <form method="POST" action="{{ route('profile.password') }}" class="card" x-data="{ show: false }">
            @csrf @method('PUT')
            <div class="card-h"><h3 class="card-t flex items-center gap-2"><x-icon name="lock" class="h-4 w-4 text-brand-600"/> Change password</h3>
                <button type="button" @click="show=!show" class="text-xs font-semibold text-brand-600" x-text="show ? 'Hide' : 'Show'"></button></div>
            <div class="card-b grid gap-4 sm:grid-cols-3">
                @foreach ([['current_password', 'Current password', 'current-password'], ['password', 'New password', 'new-password'], ['password_confirmation', 'Confirm new password', 'new-password']] as [$n, $label, $ac])
                    <div>
                        <label class="label" for="{{ $n }}">{{ $label }}</label>
                        <input id="{{ $n }}" name="{{ $n }}" :type="show ? 'text' : 'password'" required autocomplete="{{ $ac }}" class="input @error($n, 'password') border-red-400 @enderror">
                        @error($n, 'password')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <p class="text-xs t-muted sm:col-span-3">Use 8+ characters with upper &amp; lower case, a number and a symbol. Changing your password signs you out on all other devices.</p>
            </div>
            <div class="flex justify-end border-t border-slate-100 px-4 py-3 dark:border-white/5">
                <button class="btn-primary">Update password</button>
            </div>
        </form>
    </div>
</div>
@endsection
