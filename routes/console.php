<?php

use App\Models\ActivityLog;
use App\Models\ChatMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
| Run the scheduler every minute:
|   Linux cron:        * * * * * cd /path/to/tradingwise && php artisan schedule:run >> /dev/null 2>&1
|   Windows (dev):     php artisan schedule:work
|   Windows (server):  Task Scheduler → every 1 minute → php artisan schedule:run
*/

// Fires at 09:20, 09:25 ... 15:30 IST — right after each 5-minute candle closes.
Schedule::command('tradingwise:commentary')
    ->everyFiveMinutes()
    ->weekdays()
    ->between('09:20', '15:31')
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping(4);

// Drop expired futures/options from the cached instrument list (before the market opens)
Schedule::command('tradingwise:instruments-prune')->dailyAt('06:05')->timezone('Asia/Kolkata');

// Sample total option OI every 3 minutes for the "last 1 hour" change
Schedule::call(function () {
    Cache::forget('tw.options');
    app(\App\Services\Market\MarketDataService::class)->options();
})->everyThreeMinutes()->weekdays()->between('09:15', '15:31')->timezone('Asia/Kolkata')->name('oi-snapshot')->withoutOverlapping(2);

// Live pulse: keep sampling futures OI and ATM premiums even when nobody has the dashboard open
Schedule::call(function () {
    app(\App\Services\Market\MarketPulse::class)->build();
})->everyMinute()->weekdays()->between('09:15', '15:31')->timezone('Asia/Kolkata')->name('pulse-sample')->withoutOverlapping(1);

// Import trades from users' connected brokers: every 15 min while the market is open, plus a final pass after close
Schedule::command('tradingwise:broker-sync')->everyFifteenMinutes()->weekdays()->between('09:30', '15:31')
    ->timezone('Asia/Kolkata')->withoutOverlapping(14);
Schedule::command('tradingwise:broker-sync')->weekdays()->at('15:45')->timezone('Asia/Kolkata')->name('broker-sync-close');

// Heartbeat so the admin panel can tell whether the scheduler is running
Schedule::call(fn () => Cache::forever('tw.scheduler.heartbeat', now()->toIso8601String()))->everyMinute()->name('heartbeat');

// Housekeeping
Schedule::call(function () {
    ChatMessage::where('created_at', '<', now()->subDays(30))->delete();
    ActivityLog::where('created_at', '<', now()->subDays(90))->delete();
    \App\Models\OiSnapshot::where('taken_at', '<', now()->subDays(10))->delete();
})->daily();
