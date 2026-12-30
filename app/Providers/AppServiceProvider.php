<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useTailwind();

        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Password::defaults(fn () => Password::min(8)->letters()->mixedCase()->numbers()->symbols());

        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(strtolower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perMinute(20)->by($r->ip()),
        ]);
        RateLimiter::for('register', fn (Request $r) => Limit::perHour(10)->by($r->ip()));
        RateLimiter::for('chat', fn (Request $r) => [
            Limit::perMinute(10)->by('chat:'.$r->user()?->id),
            Limit::perDay(200)->by('chatday:'.$r->user()?->id),
        ]);
        RateLimiter::for('market', fn (Request $r) => Limit::perMinute(120)->by('m:'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('tick', fn (Request $r) => Limit::perMinute(120)->by('t:'.($r->user()?->id ?? $r->ip())));
    }
}
