<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Api\MarketController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Api\FeedController;
use App\Http\Controllers\BrokerController;
use App\Http\Controllers\JournalController;
use App\Http\Controllers\PaperTradingController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : view('welcome'))->name('home');

// ---------- Guests ----------
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:register');
    Route::get('/register/pending', [RegisterController::class, 'pending'])->name('register.pending');

    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:login')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:login')->name('password.store');
});

// ---------- Signed-in & approved users ----------
Route::middleware(['auth', 'approved'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/terminal', [DashboardController::class, 'terminal'])->name('terminal');
    Route::get('/tools', [DashboardController::class, 'tools'])->name('tools');

    // Paper trading simulator (Nifty Futures & Options)
    Route::prefix('paper')->name('paper.')->group(function () {
        Route::get('/', [PaperTradingController::class, 'index'])->name('index');
        Route::get('/state', [PaperTradingController::class, 'state'])->middleware('throttle:market')->name('state');
        Route::get('/tick', [PaperTradingController::class, 'tick'])->middleware('throttle:tick')->name('tick');
        Route::post('/orders', [PaperTradingController::class, 'store'])->middleware('throttle:30,1')->name('orders.store');
        Route::patch('/trades/{trade}', [PaperTradingController::class, 'update'])->name('trades.update');
        Route::post('/trades/{trade}/close', [PaperTradingController::class, 'close'])->name('trades.close');
        Route::post('/trades/{trade}/journal', [PaperTradingController::class, 'journal'])->name('trades.journal');
        Route::post('/reset', [PaperTradingController::class, 'reset'])->middleware('throttle:10,1')->name('reset');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::post('/profile/avatar', [ProfileController::class, 'avatar'])->name('profile.avatar');
    Route::delete('/profile/avatar', [ProfileController::class, 'removeAvatar'])->name('profile.avatar.remove');

    Route::prefix('api/market')->name('api.market.')->middleware('throttle:market')->group(function () {
        Route::get('/snapshot', [MarketController::class, 'snapshot'])->name('snapshot');
        Route::get('/tick', [MarketController::class, 'tick'])->withoutMiddleware('throttle:market')->middleware('throttle:tick')->name('tick');
        Route::get('/technicals', [MarketController::class, 'technicals'])->name('technicals');
        Route::get('/options', [MarketController::class, 'options'])->name('options');
        Route::get('/minis', [MarketController::class, 'minis'])->name('minis');
        Route::get('/pulse', [MarketController::class, 'pulse'])->name('pulse');
        Route::get('/breadth', [MarketController::class, 'breadth'])->name('breadth');
        Route::get('/fii-dii', [MarketController::class, 'fiiDii'])->name('fiidii');
        Route::get('/news', [MarketController::class, 'news'])->name('news');
        Route::get('/commentary', [MarketController::class, 'commentary'])->name('commentary');
    });

    // Trade journal
    Route::prefix('journal')->name('journal.')->group(function () {
        Route::get('/', [JournalController::class, 'index'])->name('index');
        Route::get('/reports', [JournalController::class, 'reports'])->name('reports');
        Route::get('/calendar', [JournalController::class, 'calendar'])->name('calendar');
        Route::get('/brokers', [BrokerController::class, 'index'])->name('brokers');
        Route::get('/brokers/fyers/login', [BrokerController::class, 'fyersLogin'])->name('brokers.fyers.login');
        Route::get('/brokers/fyers/callback', [BrokerController::class, 'fyersCallback'])->name('brokers.fyers.callback');
        Route::post('/brokers/{broker}', [BrokerController::class, 'save'])->whereIn('broker', ['fyers', 'dhan', 'sahi'])->middleware('throttle:10,1')->name('brokers.save');
        Route::post('/brokers/{broker}/sync', [BrokerController::class, 'sync'])->whereIn('broker', ['fyers', 'dhan', 'sahi'])->middleware('throttle:10,1')->name('brokers.sync');
        Route::patch('/brokers/{broker}', [BrokerController::class, 'update'])->whereIn('broker', ['fyers', 'dhan', 'sahi'])->name('brokers.update');
        Route::delete('/brokers/{broker}', [BrokerController::class, 'destroy'])->whereIn('broker', ['fyers', 'dhan', 'sahi'])->name('brokers.destroy');
        Route::get('/export', [JournalController::class, 'export'])->name('export');
        Route::get('/instruments', [JournalController::class, 'instruments'])->middleware('throttle:60,1')->name('instruments');
        Route::post('/strategies', [JournalController::class, 'storeStrategy'])->name('strategies.store');
        Route::delete('/strategies/{strategy}', [JournalController::class, 'destroyStrategy'])->name('strategies.destroy');
        Route::post('/ai-review', [JournalController::class, 'aiReviewPeriod'])->middleware('throttle:chat')->name('ai.period');
        Route::post('/trades', [JournalController::class, 'store'])->name('store');
        Route::get('/trades/{trade}', [JournalController::class, 'show'])->name('show');
        Route::post('/trades/{trade}', [JournalController::class, 'update'])->name('update'); // POST so multipart uploads work
        Route::post('/trades/{trade}/close', [JournalController::class, 'close'])->name('close');
        Route::get('/trades/{trade}/duplicate', [JournalController::class, 'duplicate'])->name('duplicate');
        Route::delete('/trades/{trade}', [JournalController::class, 'destroy'])->name('destroy');
        Route::post('/trades/{trade}/ai-review', [JournalController::class, 'aiReviewTrade'])->middleware('throttle:chat')->name('ai.trade');
        Route::get('/trades/{trade}/screenshots/{index}', [JournalController::class, 'screenshot'])->whereNumber('index')->name('screenshot');
        Route::delete('/trades/{trade}/screenshots/{index}', [JournalController::class, 'deleteScreenshot'])->whereNumber('index')->name('screenshot.destroy');
    });

    Route::get('/chat', [ChatController::class, 'history'])->name('chat.history');
    Route::post('/chat', [ChatController::class, 'send'])->middleware('throttle:chat')->name('chat.send');
    Route::delete('/chat', [ChatController::class, 'clear'])->name('chat.clear');
});

// ---------- Admin ----------
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');

    Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
    Route::post('/users/bulk', [Admin\UserController::class, 'bulk'])->name('users.bulk');
    Route::get('/users/{user}', [Admin\UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [Admin\UserController::class, 'update'])->name('users.update');
    Route::patch('/users/{user}/status', [Admin\UserController::class, 'setStatus'])->name('users.status');
    Route::delete('/users/{user}', [Admin\UserController::class, 'destroy'])->name('users.destroy');

    Route::get('/settings', [Admin\SettingController::class, 'edit'])->name('settings.edit');
    Route::put('/settings', [Admin\SettingController::class, 'update'])->name('settings.update');
    Route::delete('/settings/secret', [Admin\SettingController::class, 'clearSecret'])->name('settings.secret.clear');
    Route::post('/settings/ai-test', [Admin\SettingController::class, 'aiTest'])->name('settings.ai.test');
    Route::post('/settings/feed-key', [Admin\SettingController::class, 'feedKey'])->name('settings.feed.key');

    Route::get('/fyers/connect', [Admin\SettingController::class, 'fyersConnect'])->name('fyers.connect');
    Route::get('/fyers/callback', [Admin\SettingController::class, 'fyersCallback'])->name('fyers.callback');
    Route::post('/fyers/test', [Admin\SettingController::class, 'fyersTest'])->name('fyers.test');
    Route::post('/fyers/diagnose', [Admin\SettingController::class, 'fyersDiagnose'])->name('fyers.diagnose');

    Route::get('/commentary', [Admin\CommentaryController::class, 'index'])->name('commentary.index');
    Route::post('/commentary/generate', [Admin\CommentaryController::class, 'generate'])->name('commentary.generate');
    Route::put('/commentary/{commentary}', [Admin\CommentaryController::class, 'update'])->name('commentary.update');
    Route::delete('/commentary/{commentary}', [Admin\CommentaryController::class, 'destroy'])->name('commentary.destroy');

    Route::post('/content/nifty-50/sync', [Admin\ContentController::class, 'syncNifty50'])->name('content.nifty50.sync');
    Route::get('/content/{type}', [Admin\ContentController::class, 'index'])->name('content.index');
    Route::post('/content/{type}', [Admin\ContentController::class, 'store'])->name('content.store');
    Route::put('/content/{type}/{id}', [Admin\ContentController::class, 'update'])->name('content.update');
    Route::patch('/content/{type}/{id}/toggle', [Admin\ContentController::class, 'toggle'])->name('content.toggle');
    Route::delete('/content/{type}/{id}', [Admin\ContentController::class, 'destroy'])->name('content.destroy');
});

// Live feed collector (tw_feed.py): key-authenticated (CSRF excluded in bootstrap/app.php)
Route::prefix('api/feed')->name('feed.')
    ->group(function () {
        Route::get('/config', [FeedController::class, 'config'])->middleware('throttle:30,1')->name('config');
        Route::post('/ingest', [FeedController::class, 'ingest'])->middleware('throttle:200,1')->name('ingest');
    });
