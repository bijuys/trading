<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ChatMessage;
use App\Models\Commentary;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Market\FyersClient;

class DashboardController extends Controller
{
    public function index(FyersClient $fyers, AiClient $ai)
    {
        return view('admin.dashboard', [
            'counts' => [
                'total' => User::where('is_admin', false)->count(),
                'pending' => User::where('status', User::STATUS_PENDING)->count(),
                'approved' => User::where('status', User::STATUS_APPROVED)->where('is_admin', false)->count(),
                'suspended' => User::whereIn('status', [User::STATUS_SUSPENDED, User::STATUS_REJECTED])->count(),
                'active_today' => User::where('last_login_at', '>=', today())->count(),
                'chats_today' => ChatMessage::where('role', 'user')->where('created_at', '>=', today())->count(),
                'commentaries_today' => Commentary::where('candle_time', '>=', today())->count(),
            ],
            'pending' => User::where('status', User::STATUS_PENDING)->latest()->limit(8)->get(),
            'activity' => ActivityLog::with('user')->latest()->limit(15)->get(),
            'fyersConnected' => $fyers->isConnected(),
            'fyersConfigured' => $fyers->isConfigured(),
            'aiConfigured' => $ai->isConfigured(),
        ]);
    }
}
