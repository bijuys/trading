<?php

namespace App\Http\Controllers;

use App\Models\BrokerConnection;
use App\Services\Brokers\BrokerException;
use App\Services\Brokers\BrokerSync;
use App\Services\Brokers\FyersAdapter;
use App\Services\Brokers\SahiAdapter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BrokerController extends Controller
{
    public function index(Request $request)
    {
        $conns = $request->user()->brokerConnections()->get()->keyBy('broker');

        return view('journal.brokers', [
            'conns' => $conns,
            'fields' => collect(BrokerConnection::BROKERS)->mapWithKeys(fn ($l, $b) => [$b => BrokerSync::adapter($b)::credentialFields()]),
            'fyersRedirect' => route('journal.brokers.fyers.callback'),
            'imported' => $request->user()->journalTrades()->whereNotNull('broker_connection_id')
                ->selectRaw('broker_connection_id, count(*) as n')->groupBy('broker_connection_id')->pluck('n', 'broker_connection_id'),
        ]);
    }

    public function save(Request $request, string $broker)
    {
        abort_unless(isset(BrokerConnection::BROKERS[$broker]), 404);
        $fields = BrokerSync::adapter($broker)::credentialFields();
        $conn = BrokerConnection::firstOrNew(['user_id' => $request->user()->id, 'broker' => $broker]);
        $conn->user_id = $request->user()->id;

        $rules = ['auto_sync' => ['nullable', 'boolean'], 'brokerage' => ['nullable', 'numeric', 'min:0', 'max:1000']];
        foreach ($fields as $key => [$label, $secret]) {
            // Secrets may be left blank to keep the saved value
            $required = ! ($secret && $conn->cred($key));
            $rules["cred.$key"] = [$required ? 'required' : 'nullable', 'string', 'max:4000'];
        }
        $data = $request->validate($rules, [], collect($fields)->mapWithKeys(fn ($f, $k) => ["cred.$k" => $f[0]])->all());

        $creds = $conn->credentials ?? [];
        $changed = false;
        foreach ($fields as $key => $f) {
            $v = trim((string) ($data['cred'][$key] ?? ''));
            if ($v !== '' && ($creds[$key] ?? null) !== $v) {
                $creds[$key] = $v;
                $changed = true;
            }
        }
        $creds['brokerage'] = isset($data['brokerage']) && $data['brokerage'] !== '' ? (float) $data['brokerage'] : null;
        $conn->credentials = $creds;
        $conn->auto_sync = $request->boolean('auto_sync');
        if ($changed) { // new keys → old token no longer applies
            $conn->access_token = null;
            $conn->token_expires_at = null;
            $conn->status = 'new';
        }
        $conn->save();

        if ($broker === 'fyers') {
            return $conn->hasValidToken() && ! $changed
                ? $this->runSync($request, $conn, 'Settings saved.')
                : redirect()->route('journal.brokers.fyers.login');
        }

        return $this->runSync($request, $conn, 'Saved.');
    }

    public function fyersLogin(Request $request)
    {
        $conn = $request->user()->brokerConnections()->where('broker', 'fyers')->firstOrFail();
        $state = Str::random(32);
        $request->session()->put('tw.fyers_user_state', $state);

        return redirect()->away(app(FyersAdapter::class)->authUrl($conn, route('journal.brokers.fyers.callback'), $state));
    }

    public function fyersCallback(Request $request)
    {
        $conn = $request->user()->brokerConnections()->where('broker', 'fyers')->firstOrFail();
        $expected = $request->session()->pull('tw.fyers_user_state');
        $code = $request->query('auth_code') ?? $request->query('code');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state')) || ! $code) {
            return redirect()->route('journal.brokers')->with('error', 'Fyers login was cancelled or expired. Please try again.');
        }
        try {
            app(FyersAdapter::class)->exchangeCode($conn, $code);
            $conn->status = 'connected';
            $conn->last_error = null;
            $conn->save();
        } catch (BrokerException $e) {
            $conn->forceFill(['status' => 'needs_login', 'last_error' => $e->getMessage()])->save();

            return redirect()->route('journal.brokers')->with('error', $e->getMessage());
        }

        return $this->runSync($request, $conn, 'Logged in to Fyers.');
    }

    public function sync(Request $request, string $broker)
    {
        $conn = $request->user()->brokerConnections()->where('broker', $broker)->firstOrFail();
        $data = $request->validate([
            'totp' => ['nullable', 'digits:6'],
            'from' => ['nullable', 'date', 'before_or_equal:today'],
            'to' => ['nullable', 'date', 'after_or_equal:from', 'before_or_equal:today'],
        ]);
        if ($broker === 'fyers' && ! $conn->hasValidToken()) {
            return redirect()->route('journal.brokers.fyers.login');
        }
        $from = $broker === 'dhan' && ! empty($data['from']) ? Carbon::parse($data['from'], 'Asia/Kolkata') : null;
        if ($from && $from->lt(now()->subDays(365))) {
            return back()->with('error', 'Dhan import goes back at most one year.');
        }
        $to = $from && ! empty($data['to']) ? Carbon::parse($data['to'], 'Asia/Kolkata')->endOfDay() : null;

        return $this->runSync($request, $conn, null, $from, $to, $data['totp'] ?? null);
    }

    public function update(Request $request, string $broker)
    {
        $conn = $request->user()->brokerConnections()->where('broker', $broker)->firstOrFail();
        $conn->auto_sync = $request->boolean('auto_sync');
        $conn->save();

        return back()->with('status', 'Auto-sync '.($conn->auto_sync ? 'on' : 'off').' for '.$conn->label().'.');
    }

    public function destroy(Request $request, string $broker)
    {
        $conn = $request->user()->brokerConnections()->where('broker', $broker)->firstOrFail();
        $label = $conn->label();
        $removed = 0;
        if ($request->boolean('delete_trades')) {
            // Only imported trades the user hasn't written anything in
            $removed = $conn->user->journalTrades()->where('broker_connection_id', $conn->id)
                ->whereNull('thoughts')->whereNull('lessons')->whereNull('strategy_id')->whereNull('execution_rating')->whereNull('screenshots')
                ->get()->each->delete()->count();
        }
        $conn->delete(); // fills cascade; remaining trades stay in the journal

        return redirect()->route('journal.brokers')->with('status', "$label disconnected and its saved credentials deleted.".($removed ? " $removed imported trades removed." : ''));
    }

    private function runSync(Request $request, BrokerConnection $conn, ?string $prefix, ?Carbon $from = null, ?Carbon $to = null, ?string $totp = null)
    {
        $adapter = BrokerSync::adapter($conn->broker);
        if ($adapter instanceof SahiAdapter) {
            $adapter->totp = $totp;
        }
        try {
            $r = app(BrokerSync::class)->sync($conn, $from, $to, $adapter);
        } catch (BrokerException $e) {
            return redirect()->route('journal.brokers')->with('error', trim($prefix.' '.$conn->label().': '.$e->getMessage()));
        }
        $msg = $r['created'] || $r['updated']
            ? sprintf('%s: %d new trade%s, %d updated (%d new fills).', $conn->label(), $r['created'], $r['created'] === 1 ? '' : 's', $r['updated'], $r['new_fills'])
            : $conn->label().': no new trades'.($r['new_fills'] ? '' : ' since the last sync').'.';

        return redirect()->route($r['created'] ? 'journal.index' : 'journal.brokers')->with('status', trim($prefix.' '.$msg));
    }
}
