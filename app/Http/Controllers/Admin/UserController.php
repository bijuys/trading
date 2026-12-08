<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status');
        $q = trim((string) $request->query('q'));

        $users = User::query()
            ->when($status && in_array($status, User::STATUSES, true), fn ($x) => $x->where('status', $status))
            ->when($status === 'admins', fn ($x) => $x->where('is_admin', true))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('name', 'like', "%$q%")
                ->orWhere('email', 'like', "%$q%")->orWhere('phone', 'like', "%$q%")->orWhere('city', 'like', "%$q%")))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest()
            ->paginate(20)->withQueryString();

        $counts = User::select('status', DB::raw('count(*) as c'))->groupBy('status')->pluck('c', 'status');

        return view('admin.users.index', compact('users', 'status', 'q', 'counts'));
    }

    public function edit(User $user)
    {
        return view('admin.users.edit', [
            'user' => $user,
            'activity' => ActivityLog::where('user_id', $user->id)->latest()->limit(15)->get(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'string', 'max:20'],
            'state' => ['required', 'string', 'max:100'],
            'country' => ['required', 'string', 'max:100'],
            'status' => ['required', Rule::in(User::STATUSES)],
            'is_admin' => ['nullable', 'boolean'],
            'admin_note' => ['nullable', 'string', 'max:500'],
            'new_password' => ['nullable', Password::defaults()],
        ]);

        if ($user->id === $request->user()->id && (! $request->boolean('is_admin') || $data['status'] !== User::STATUS_APPROVED)) {
            return back()->withErrors(['status' => 'You cannot remove your own admin access or deactivate yourself.']);
        }

        $user->fill(collect($data)->only(['name', 'email', 'phone', 'address', 'city', 'postal_code', 'state', 'country'])->all());
        $user->forceFill([
            'status' => $data['status'],
            'is_admin' => $request->boolean('is_admin'),
            'admin_note' => $data['admin_note'] ?? null,
        ]);
        if ($data['status'] === User::STATUS_APPROVED && ! $user->approved_at) {
            $user->forceFill(['approved_at' => now(), 'approved_by' => $request->user()->id]);
        }
        if (! empty($data['new_password'])) {
            $user->forceFill(['password' => $data['new_password']]);
        }
        $user->save();

        ActivityLog::record('admin_user_updated', "Updated user #{$user->id} ({$user->email})");

        return back()->with('status', 'User saved.');
    }

    public function setStatus(Request $request, User $user)
    {
        $request->validate(['status' => ['required', Rule::in(User::STATUSES)]]);
        abort_if($user->id === $request->user()->id, 422, 'You cannot change your own status.');

        $user->forceFill(['status' => $request->status]);
        if ($request->status === User::STATUS_APPROVED) {
            $user->forceFill(['approved_at' => now(), 'approved_by' => $request->user()->id]);
        }
        $user->save();

        if ($request->status !== User::STATUS_APPROVED) {
            // kill their sessions immediately
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        ActivityLog::record('admin_status', "Set {$user->email} to {$request->status}");

        return back()->with('status', "{$user->name} is now {$request->status}.");
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['approve', 'reject', 'suspend'])],
        ]);
        $status = ['approve' => User::STATUS_APPROVED, 'reject' => User::STATUS_REJECTED, 'suspend' => User::STATUS_SUSPENDED][$data['action']];
        $ids = collect($data['ids'])->reject(fn ($id) => $id === $request->user()->id);

        User::whereIn('id', $ids)->update(array_filter([
            'status' => $status,
            'approved_at' => $status === User::STATUS_APPROVED ? now() : null,
            'approved_by' => $status === User::STATUS_APPROVED ? $request->user()->id : null,
        ]));
        if ($status !== User::STATUS_APPROVED) {
            DB::table('sessions')->whereIn('user_id', $ids)->delete();
        }
        ActivityLog::record('admin_bulk', "{$data['action']} ".$ids->count().' users');

        return back()->with('status', $ids->count().' users updated.');
    }

    public function destroy(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 422, 'You cannot delete yourself.');
        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $email = $user->email;
        $user->delete();
        ActivityLog::record('admin_user_deleted', "Deleted {$email}");

        return redirect()->route('admin.users.index')->with('status', 'User deleted.');
    }
}
