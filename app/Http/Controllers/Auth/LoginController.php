<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function create()
    {
        return view('auth.login');
    }

    public function store(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $credentials['email'] = strtolower($credentials['email']);

        if (! Auth::validate($credentials)) {
            ActivityLog::record('login_failed', $credentials['email'], null);
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        $user = User::where('email', $credentials['email'])->first();
        if (! $user->is_admin && ! $user->isApproved()) {
            $msg = match ($user->status) {
                User::STATUS_PENDING => 'Your account is awaiting admin approval. You will be able to log in once it is approved.',
                User::STATUS_REJECTED => 'Your registration was not approved. Please contact support.',
                User::STATUS_SUSPENDED => 'Your account has been suspended. Please contact support.',
                default => 'Your account is not active.',
            };
            throw ValidationException::withMessages(['email' => $msg]);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();
        ActivityLog::record('login', null, $user->id);

        return redirect()->intended($user->is_admin ? route('admin.dashboard') : route('dashboard'));
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been logged out safely.');
    }
}
