@extends('layouts.guest')
@section('title', 'Create account')
@section('wide', true)
@section('content')
    <h1 class="text-2xl font-bold tracking-tight">Create your account</h1>
    <p class="mt-1 text-sm t-muted">Fill in your details. Our team reviews every signup and you can log in as soon as it is approved.</p>

    @if ($closed)
        <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
            New registrations are paused at the moment. Please check back later.
        </div>
    @else
    <form method="POST" action="{{ route('register') }}" class="mt-6 space-y-5" x-data="pwMeter()" @submit="busy = true">
        @csrf
        @php $f = fn ($n) => $errors->has($n) ? 'input border-red-400 focus:border-red-500 focus:ring-red-500' : 'input'; @endphp

        <fieldset class="grid gap-4 sm:grid-cols-2">
            <legend class="mb-3 text-xs font-bold uppercase tracking-wider text-brand-700 dark:text-brand-300">Account</legend>
            <div class="sm:col-span-2">
                <label class="label" for="name">Full name</label>
                <input id="name" name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name" class="{{ $f('name') }}">
                @error('name')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="email">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="{{ $f('email') }}">
                @error('email')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="phone">Phone</label>
                <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" required placeholder="+91 98765 43210" autocomplete="tel" class="{{ $f('phone') }}">
                @error('phone')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="password">Password</label>
                <input id="password" name="password" type="password" required autocomplete="new-password" x-model="pw" class="{{ $f('password') }}">
                <div class="mt-2 flex gap-1">
                    <template x-for="i in 4"><span class="h-1 flex-1 rounded-full" :class="i <= score ? colors[score] : 'bg-slate-200 dark:bg-white/10'"></span></template>
                </div>
                <p class="mt-1 text-[11px] t-muted">8+ characters with upper &amp; lower case, a number and a symbol.</p>
                @error('password')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="password_confirmation">Confirm password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="input">
            </div>
        </fieldset>

        <fieldset class="grid gap-4 sm:grid-cols-2">
            <legend class="mb-3 text-xs font-bold uppercase tracking-wider text-brand-700 dark:text-brand-300">Address</legend>
            <div class="sm:col-span-2">
                <label class="label" for="address">Address</label>
                <input id="address" name="address" value="{{ old('address') }}" required maxlength="500" autocomplete="street-address" class="{{ $f('address') }}">
                @error('address')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="city">City</label>
                <input id="city" name="city" value="{{ old('city') }}" required autocomplete="address-level2" class="{{ $f('city') }}">
                @error('city')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="postal_code">Postal code</label>
                <input id="postal_code" name="postal_code" value="{{ old('postal_code') }}" required autocomplete="postal-code" class="{{ $f('postal_code') }}">
                @error('postal_code')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="state">State</label>
                <input id="state" name="state" list="states" value="{{ old('state') }}" required autocomplete="address-level1" class="{{ $f('state') }}">
                @include('partials.states-datalist')
                @error('state')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="country">Country</label>
                <input id="country" name="country" list="countries" value="{{ old('country', 'India') }}" required autocomplete="country-name" class="{{ $f('country') }}">
                @error('country')<p class="field-error">{{ $message }}</p>@enderror
            </div>
        </fieldset>

        <label class="flex items-start gap-2 text-sm t-muted">
            <input type="checkbox" name="terms" value="1" {{ old('terms') ? 'checked' : '' }} class="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
            <span>I understand Tradingwise provides market information and education, not investment advice, and that F&amp;O trading carries a high risk of loss.</span>
        </label>
        @error('terms')<p class="field-error">{{ $message }}</p>@enderror

        <button class="btn-primary w-full py-2.5" :disabled="busy" x-text="busy ? 'Creating account…' : 'Create account'"></button>
    </form>
    <script>
        function pwMeter() {
            return {
                pw: '', busy: false,
                colors: { 1: 'bg-red-500', 2: 'bg-amber-500', 3: 'bg-brand-500', 4: 'bg-emerald-500' },
                get score() {
                    const p = this.pw; if (!p) return 0;
                    let s = 0; if (p.length >= 8) s++; if (/[a-z]/.test(p) && /[A-Z]/.test(p)) s++; if (/\d/.test(p)) s++; if (/[^A-Za-z0-9]/.test(p)) s++;
                    return s;
                },
            };
        }
    </script>
    @endif

    <p class="mt-6 text-center text-sm t-muted">Already registered? <a href="{{ route('login') }}" class="font-semibold text-brand-600 hover:underline dark:text-brand-400">Log in</a></p>
@endsection
