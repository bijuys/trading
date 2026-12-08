@extends('layouts.guest')
@section('title', 'Choose a new password')
@section('content')
    <h1 class="text-2xl font-bold tracking-tight">Choose a new password</h1>
    <div class="mt-6">@include('partials.flash')</div>
    <form method="POST" action="{{ route('password.store') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div>
            <label class="label" for="email">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required class="input">
        </div>
        <div>
            <label class="label" for="password">New password</label>
            <input id="password" name="password" type="password" required autocomplete="new-password" class="input">
        </div>
        <div>
            <label class="label" for="password_confirmation">Confirm password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="input">
        </div>
        <button class="btn-primary w-full py-2.5">Update password</button>
    </form>
@endsection
