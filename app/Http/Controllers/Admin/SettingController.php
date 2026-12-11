<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\Ai\AiClient;
use App\Services\Market\FyersClient;
use App\Services\TwConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class SettingController extends Controller
{
    public function edit(FyersClient $fyers, AiClient $ai)
    {
        $has = fn (string $k) => TwConfig::isSet($k);

        return view('admin.settings.edit', [
            'v' => [
                'refresh_seconds' => TwConfig::get('refresh_seconds'),
                'big_order_qty' => TwConfig::get('big_order_qty'),
                'nifty_lot_size' => TwConfig::get('nifty_lot_size'),
                'symbols.nifty' => TwConfig::get('symbols.nifty'),
                'symbols.banknifty' => TwConfig::get('symbols.banknifty'),
                'symbols.vix' => TwConfig::get('symbols.vix'),
                'symbols.sensex' => TwConfig::get('symbols.sensex'),
                'symbols.nifty_fut' => TwConfig::get('symbols.nifty_fut'),
                'fyers.app_id' => TwConfig::get('fyers.app_id'),
                'fyers.redirect_uri' => $fyers->redirectUri(),
                'ai.provider' => TwConfig::get('ai.provider'),
                'ai.model' => TwConfig::get('ai.model'),
                'ai.base_url' => TwConfig::get('ai.base_url'),
                'ai.max_tokens' => TwConfig::get('ai.max_tokens'),
                'ai.commentary_enabled' => TwConfig::bool('ai.commentary_enabled'),
                'site.disclaimer' => Setting::get('site.disclaimer'),
                'site.registration_open' => Setting::get('site.registration_open', '1') === '1',
            ],
            'secrets' => [
                'fyers.secret_key' => $has('fyers.secret_key'),
                'fyers.access_token' => $has('fyers.access_token'),
                'ai.api_key' => $has('ai.api_key'),
            ],
            'currentFuture' => FyersClient::currentNiftyFuture(),
            'fyersConnected' => $fyers->isConnected(),
            'fyersConfigured' => $fyers->isConfigured(),
            'fyersTokenAt' => Setting::get('fyers.token_at'),
            'fyersLastError' => Cache::get('tw.fyers.last_error'),
            'aiConfigured' => $ai->isConfigured(),
            'defaultModels' => config('tradingwise.default_models'),
            'feed' => \App\Services\Market\LiveFeed::status(),
            'feedKeySet' => $has('feed.key'),
            'feedKeyNew' => session('feed_key_new'),
            'fyersUsage' => FyersClient::usage(),
        ]);
    }

    /** Create (or replace) the key the tw_feed.py collector uses. Shown once. */
    public function feedKey(Request $request)
    {
        $key = 'twf_'.\Illuminate\Support\Str::random(40);
        TwConfig::set('feed.key', $key);

        return redirect()->route('admin.settings.edit', ['tab' => 'fyers'])
            ->with('feed_key_new', $key)
            ->with('status', 'New feed key created. Put it in feed.ini on the computer that runs the live feed — any old key stops working.');
    }

    public function update(Request $request)
    {
        $section = $request->input('section');

        if ($section === 'general') {
            $data = $request->validate([
                'refresh_seconds' => ['required', 'integer', 'min:5', 'max:120'],
                'big_order_qty' => ['required', 'integer', 'min:75'],
                'nifty_lot_size' => ['required', 'integer', 'min:1'],
                'symbols_nifty' => ['required', 'string', 'max:60'],
                'symbols_banknifty' => ['required', 'string', 'max:60'],
                'symbols_vix' => ['required', 'string', 'max:60'],
                'symbols_sensex' => ['required', 'string', 'max:60'],
                'symbols_nifty_fut' => ['nullable', 'string', 'max:60'],
                'site_disclaimer' => ['nullable', 'string', 'max:2000'],
            ]);
            foreach ($data as $k => $val) {
                $key = preg_replace('/^(symbols|site)_/', '$1.', $k);
                Setting::put($key, $val);
            }
            Setting::put('site.registration_open', $request->boolean('site_registration_open') ? '1' : '0');
        } elseif ($section === 'fyers') {
            $data = $request->validate([
                'fyers_app_id' => ['nullable', 'string', 'max:60'],
                'fyers_secret_key' => ['nullable', 'string', 'max:200'],
                'fyers_redirect_uri' => ['nullable', 'url', 'max:300'],
                'fyers_access_token' => ['nullable', 'string', 'max:3000'],
            ]);
            TwConfig::set('fyers.app_id', $data['fyers_app_id'] ?? null);
            TwConfig::set('fyers.redirect_uri', $data['fyers_redirect_uri'] ?? null);
            // Blank secret fields mean "keep the existing value"
            if (! empty($data['fyers_secret_key'])) {
                TwConfig::set('fyers.secret_key', $data['fyers_secret_key']);
            }
            if (! empty($data['fyers_access_token'])) {
                TwConfig::set('fyers.access_token', FyersClient::cleanToken($data['fyers_access_token']));
                Setting::put('fyers.token_at', now()->toDateTimeString());
                Cache::forget('tw.fyers.token_invalid');
            }
        } elseif ($section === 'ai') {
            $data = $request->validate([
                'ai_provider' => ['required', Rule::in(['openai', 'anthropic', 'gemini', 'openai_compatible'])],
                'ai_api_key' => ['nullable', 'string', 'max:500'],
                'ai_model' => ['nullable', 'string', 'max:120'],
                'ai_base_url' => ['nullable', 'url', 'max:300'],
                'ai_max_tokens' => ['required', 'integer', 'min:100', 'max:8000'],
            ]);
            TwConfig::set('ai.provider', $data['ai_provider']);
            TwConfig::set('ai.model', $data['ai_model'] ?? null);
            TwConfig::set('ai.base_url', $data['ai_base_url'] ?? null);
            TwConfig::set('ai.max_tokens', $data['ai_max_tokens']);
            TwConfig::set('ai.commentary_enabled', $request->boolean('ai_commentary_enabled') ? '1' : '0');
            if (! empty($data['ai_api_key'])) {
                TwConfig::set('ai.api_key', $data['ai_api_key']);
            }
        } else {
            abort(422);
        }

        Cache::forget('tw.snapshot');
        ActivityLog::record('settings_updated', "Section: $section");

        return redirect()->route('admin.settings.edit', ['tab' => $section])->with('status', 'Settings saved.');
    }

    public function clearSecret(Request $request)
    {
        $key = $request->validate(['key' => ['required', Rule::in(TwConfig::SECRET_KEYS)]])['key'];
        Setting::forget($key);
        ActivityLog::record('settings_secret_cleared', $key);

        return back()->with('status', 'Removed. The .env value (if any) applies again.');
    }

    public function fyersConnect(Request $request, FyersClient $fyers)
    {
        if (! $fyers->isConfigured()) {
            return redirect()->route('admin.settings.edit', ['tab' => 'fyers'])->withErrors(['fyers' => 'Save your Fyers App ID and Secret first.']);
        }
        $state = Str::random(32);
        $request->session()->put('fyers_state', $state);

        return redirect()->away($fyers->authUrl($state));
    }

    public function fyersCallback(Request $request, FyersClient $fyers)
    {
        $back = fn (string $msg) => redirect()->route('admin.settings.edit', ['tab' => 'fyers'])->withErrors(['fyers' => $msg]);

        if ($request->query('s') === 'error') {
            return $back('Fyers login failed: '.($request->query('message') ?: 'code '.$request->query('code')));
        }
        $expected = $request->session()->pull('fyers_state');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state'))) {
            return $back('Security check failed (state mismatch). This usually means you clicked "Connect Fyers" on one address (e.g. 127.0.0.1) '
                .'but the Fyers redirect URL points to another (e.g. localhost). Open Tradingwise at '.parse_url($fyers->redirectUri(), PHP_URL_SCHEME).'://'.parse_url($fyers->redirectUri(), PHP_URL_HOST).(parse_url($fyers->redirectUri(), PHP_URL_PORT) ? ':'.parse_url($fyers->redirectUri(), PHP_URL_PORT) : '').' and click Connect Fyers again.');
        }
        // Fyers returns the code as "auth_code"; "code" is a numeric status (e.g. 200)
        $code = $request->query('auth_code');
        if (! $code) {
            return $back('Fyers did not return an auth_code. Check that the redirect URL in your Fyers app matches '.$fyers->redirectUri());
        }

        try {
            $token = $fyers->exchangeAuthCode($code);
        } catch (Throwable $e) {
            return redirect()->route('admin.settings.edit', ['tab' => 'fyers'])->withErrors(['fyers' => $e->getMessage()]);
        }

        TwConfig::set('fyers.access_token', $token);
        Setting::put('fyers.token_at', now()->toDateTimeString());
        Cache::forget('tw.fyers.token_invalid');
        Cache::forget('tw.snapshot');
        ActivityLog::record('fyers_connected');

        // Prove the new token works straight away
        try {
            $p = $fyers->profile();

            return redirect()->route('admin.settings.edit', ['tab' => 'fyers'])->with('status', 'Fyers connected as '.($p['name'] ?? $p['fy_id'] ?? 'your account').'. Live data is now flowing.');
        } catch (Throwable $e) {
            return $back('Got a token from Fyers, but using it failed: '.$e->getMessage());
        }
    }

    public function fyersDiagnose(FyersClient $fyers)
    {
        return redirect()->route('admin.settings.edit', ['tab' => 'fyers'])->with('fyers_diag', $fyers->diagnose());
    }

    public function fyersTest(FyersClient $fyers)
    {
        try {
            $q = $fyers->quotes([TwConfig::get('symbols.nifty'), FyersClient::currentNiftyFuture()]);
            $msg = collect($q)->map(fn ($x, $s) => "$s: {$x['lp']}")->implode(' · ');

            return back()->with('status', 'Fyers OK — '.($msg ?: 'connected, but no quotes returned (check symbols).'));
        } catch (Throwable $e) {
            return back()->withErrors(['fyers' => $e->getMessage()]);
        }
    }

    public function aiTest(AiClient $ai)
    {
        try {
            $reply = $ai->chat('Reply in one short sentence.', [['role' => 'user', 'content' => 'Say hello to the Tradingwise admin.']], 60);

            return back()->with('status', 'AI OK ('.$ai->provider().' / '.$ai->model().'): '.Str::limit($reply, 160));
        } catch (Throwable $e) {
            return back()->withErrors(['ai' => $e->getMessage()]);
        }
    }
}
