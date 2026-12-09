<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Commentary;
use App\Models\Quote;
use App\Models\TweetHandle;
use App\Services\Market\MarketDataService;
use App\Services\TwConfig;

class DashboardController extends Controller
{
    public function index()
    {
        return view('dashboard.index', [
            'announcements' => Announcement::where('is_active', true)->latest()->get(),
            'quote' => Quote::random(),
            'handles' => TweetHandle::where('is_active', true)->orderBy('sort')->get(),
            'commentaries' => Commentary::latest('candle_time')->limit(12)->get(),
            'refresh' => max(5, TwConfig::int('refresh_seconds', 10)),
            'market' => MarketDataService::marketStatus(),
        ]);
    }

    public function tools()
    {
        return view('tools.index');
    }
}
