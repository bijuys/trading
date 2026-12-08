<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class RegisterController extends Controller
{
    private function open(): bool
    {
        return Setting::get('site.registration_open', '1') === '1';
    }

    public function create()
    {
        return view('auth.register', ['closed' => ! $this->open()]);
    }

    public function store(Request $request)
    {
        abort_unless($this->open(), 403, 'Registrations are closed at the moment.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9\s\-]{7,20}$/'],
            'address' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\s\-]{3,20}$/'],
            'state' => ['required', 'string', 'max:100'],
            'country' => ['required', 'string', 'max:100'],
            'terms' => ['accepted'],
        ], [
            'email.unique' => 'An account with this email already exists.',
            'phone.regex' => 'Enter a valid phone number.',
            'terms.accepted' => 'Please accept the terms and risk disclosure.',
        ]);

        unset($data['terms']);
        $data['email'] = strtolower($data['email']);
        $user = User::create($data); // status defaults to "pending"

        ActivityLog::record('register', 'New signup awaiting approval', $user->id);

        return redirect()->route('register.pending')->with('registered_email', $user->email);
    }

    public function pending()
    {
        return view('auth.pending');
    }
}
