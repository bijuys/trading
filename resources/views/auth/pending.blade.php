@extends('layouts.guest')
@section('title', 'Awaiting approval')
@section('content')
    <div class="text-center">
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300"><x-icon name="clock" class="h-7 w-7"/></div>
        <h1 class="mt-5 text-2xl font-bold tracking-tight">Thanks for signing up!</h1>
        <p class="mt-2 text-sm t-muted">
            Your account{{ session('registered_email') ? ' ('.session('registered_email').')' : '' }} has been created and is waiting for review by our team.
            You'll be able to log in as soon as it's approved.
        </p>
        <a href="{{ route('login') }}" class="btn-primary mt-6">Go to login</a>
    </div>
@endsection
