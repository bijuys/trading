<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        return view('profile.edit', [
            'user' => $request->user(),
            'activity' => ActivityLog::where('user_id', $request->user()->id)->latest()->limit(8)->get(),
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9\s\-]{7,20}$/'],
            'address' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\s\-]{3,20}$/'],
            'state' => ['required', 'string', 'max:100'],
            'country' => ['required', 'string', 'max:100'],
        ]);
        $data['email'] = strtolower($data['email']);

        // Changing email requires the current password
        if ($data['email'] !== $user->email) {
            $request->validate(['current_password_for_email' => ['required', 'current_password']],
                ['current_password_for_email.required' => 'Enter your current password to change your email.',
                    'current_password_for_email.current_password' => 'Current password is incorrect.']);
        }

        $user->fill($data)->save();
        ActivityLog::record('profile_updated');

        return back()->with('status', 'Profile updated.');
    }

    public function password(Request $request)
    {
        $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::defaults()],
        ]);

        $user = $request->user();
        $user->forceFill(['password' => Hash::make($request->password), 'remember_token' => Str::random(60)])->save();

        // Sign out every other device that used the old password
        Auth::logoutOtherDevices($request->password);
        ActivityLog::record('password_changed');

        return back()->with('status', 'Password changed. Other sessions have been signed out.');
    }

    public function avatar(Request $request)
    {
        $request->validateWithBag('avatar', [
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=64,min_height=64,max_width=4000,max_height=4000'],
        ]);

        $user = $request->user();
        $path = $request->file('avatar')->storeAs('avatars', $user->id.'-'.Str::random(20).'.'.$request->file('avatar')->extension(), 'public');

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }
        $user->forceFill(['avatar_path' => $path])->save();
        ActivityLog::record('avatar_updated');

        return back()->with('status', 'Profile picture updated.');
    }

    public function removeAvatar(Request $request)
    {
        $user = $request->user();
        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
            $user->forceFill(['avatar_path' => null])->save();
        }

        return back()->with('status', 'Profile picture removed.');
    }
}
