<?php

use App\Models\ActivityLog;
use App\Models\ChatMessage;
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

// Housekeeping
Schedule::call(function () {
    ChatMessage::where('created_at', '<', now()->subDays(30))->delete();
    ActivityLog::where('created_at', '<', now()->subDays(90))->delete();
})->daily();
