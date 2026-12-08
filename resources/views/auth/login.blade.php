@extends('layouts.guest')
@section('title', 'Log in')
@section('content')
    <h1 class="text-2xl font-bold tracking-tight">Welcome back</h1>
    <p class="mt-1 text-sm t-muted">Log in to your Tradingwise dashboard.</p>

    <div class="mt-6">@include('partials.flash')</div>

    <form method="POST" action="{{ route('login') }}" class="space-y-4" x-data="{ show: false, busy: false }" @submit="busy = true">
        @csrf
        <div>
            <label class="label" for="email">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="input">
        </div>
        <div>
            <div class="flex items-center justify-between">
                <label class="label" for="password">Password</label>
                <a href="{{ route('password.request') }}" class="mb-1 text-xs font-medium text-brand-600 hover:underline dark:text-brand-400">Forgot password?</a>
            </div>
            <div class="relative">
                <input id="password" name="password" :type="show ? 'text' : 'password'" required autocomplete="current-password" class="input pr-16">
                <button type="button" @click="show=!show" class="absolute inset-y-0 right-3 text-xs font-semibold text-slate-500" x-text="show ? 'Hide' : 'Show'"></button>
            </div>
        </div>
        <label class="flex items-center gap-2 text-sm t-muted">
            <input type="checkbox" name="remember" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500"> Keep me signed in on this device
        </label>
        <button class="btn-primary w-full py-2.5" :disabled="busy"><x-icon name="lock" class="h-4 w-4"/> <span x-text="busy ? 'Signing in…' : 'Log in securely'"></span></button>
    </form>

    <p class="mt-6 text-center text-sm t-muted">New to Tradingwise? <a href="{{ route('register') }}" class="font-semibold text-brand-600 hover:underline dark:text-brand-400">Create an account</a></p>
@endsection
