@extends('layouts.guest')
@section('title', 'Reset password')
@section('content')
    <h1 class="text-2xl font-bold tracking-tight">Forgot your password?</h1>
    <p class="mt-1 text-sm t-muted">Enter your email and we'll send you a reset link.</p>
    <div class="mt-6">@include('partials.flash')</div>
    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <div>
            <label class="label" for="email">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus class="input">
        </div>
        <button class="btn-primary w-full py-2.5">Email reset link</button>
    </form>
    <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="font-semibold text-brand-600 hover:underline dark:text-brand-400">Back to login</a></p>
@endsection
