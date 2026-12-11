<?php

namespace App\Services\Market;

use App\Services\TwConfig;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Thin client for the Fyers API v3 (https://myapi.fyers.in/docsv3).
 *
 * Auth: Fyers access tokens are valid for one trading day. The admin connects once per
 * morning from Admin → Settings → Fyers (OAuth redirect), or pastes a token manually.
 */
class FyersClient
{
    public function appId(): ?string
    {
        $id = trim((string) TwConfig::get('fyers.app_id'), " \t\n\r\"'");

        return $id === '' ? null : $id;
    }

    public function token(): ?string
    {
        return self::cleanToken(TwConfig::get('fyers.access_token'));
    }

    /**
     * Accepts what people commonly paste: quotes, "Bearer …", or the full "APPID-100:token"
     * header value, and returns just the JWT access token.
     */
    public static function cleanToken(?string $raw): ?string
    {
        $t = trim((string) $raw, " \t\n\r\"'");
        $t = preg_replace('/^Bearer\s+/i', '', $t);
        if (str_contains($t, ':')) {
            $t = substr($t, strrpos($t, ':') + 1); // drop "APPID-100:" prefix
        }

        return $t === '' ? null : $t;
    }

    /** Expiry time of the token (JWT "exp"), if readable. */
    public static function tokenExpiry(?string $token): ?Carbon
    {
        $parts = explode('.', (string) $token);
        $claims = count($parts) >= 2 ? (json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true) ?: []) : [];

        return isset($claims['exp']) ? Carbon::createFromTimestamp((int) $claims['exp'], 'Asia/Kolkata') : null;
    }

    /** Where the token currently in use comes from. */
    public function tokenSource(): string
    {
        return \App\Models\Setting::get('fyers.access_token') ? 'Admin → Settings (database)' : (config('tradingwise.fyers.access_token') ? '.env FYERS_ACCESS_TOKEN' : 'none');
    }

    public function isConfigured(): bool
    {
        return TwConfig::isSet('fyers.app_id') && TwConfig::isSet('fyers.secret_key');
    }

    /** True when we hold a token that has not been rejected recently. */
    public function isConnected(): bool
    {
        return $this->appId() && $this->token() && ! Cache::get('tw.fyers.token_invalid');
    }

    public function redirectUri(): string
    {
        return TwConfig::get('fyers.redirect_uri') ?: url('/admin/fyers/callback');
    }

    public function authUrl(string $state): string
    {
        return rtrim(TwConfig::get('fyers.api_base'), '/').'/generate-authcode?'.http_build_query([
            'client_id' => $this->appId(),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'state' => $state,
        ]);
    }

    /** Exchange the auth_code from the OAuth callback for an access token. */
    public function exchangeAuthCode(string $authCode): string
    {
        $hash = hash('sha256', $this->appId().':'.TwConfig::get('fyers.secret_key'));

        $res = Http::timeout(15)->acceptJson()->post(rtrim(TwConfig::get('fyers.api_base'), '/').'/validate-authcode', [
            'grant_type' => 'authorization_code',
            'appIdHash' => $hash,
            'code' => $authCode,
        ]);

        $token = $res->json('access_token');
        if (! $res->successful() || ! $token) {
            throw new RuntimeException('Fyers rejected the auth code: '.($res->json('message') ?? $res->body()));
        }

        return $token;
    }

    /**
     * @param  array<int,string>  $symbols
     * @return array<string,array> keyed by symbol: lp, ch, chp, open, high, low, prev_close, volume
     */
    public function quotes(array $symbols): array
    {
        // Live WebSocket ticks first; only symbols the feed doesn't carry go to the REST API
        $out = LiveFeed::quotes($symbols);
        $missing = array_values(array_diff(array_unique($symbols), array_keys($out)));
        foreach (array_chunk($missing, 50) as $chunk) {
            $json = $this->get('/quotes', ['symbols' => implode(',', $chunk)]);
            foreach ($json['d'] ?? [] as $row) {
                $v = $row['v'] ?? [];
                if (($row['s'] ?? 'ok') !== 'ok' || ! isset($v['lp'])) {
                    continue;
                }
                $out[$row['n']] = [
                    'symbol' => $row['n'],
                    'lp' => (float) $v['lp'],
                    'ch' => (float) ($v['ch'] ?? 0),
                    'chp' => (float) ($v['chp'] ?? 0),
                    'open' => (float) ($v['open_price'] ?? 0),
                    'high' => (float) ($v['high_price'] ?? 0),
                    'low' => (float) ($v['low_price'] ?? 0),
                    'prev_close' => (float) ($v['prev_close_price'] ?? 0),
                    'volume' => (float) ($v['volume'] ?? 0),
                ];
            }
        }

        return $out;
    }

    /**
     * Candles: [[epoch, open, high, low, close, volume], ...]
     * $resolution: 1,2,3,5,10,15,20,30,60,120,240,D
     */
    public function history(string $symbol, string $resolution, Carbon $from, Carbon $to): array
    {
        $json = $this->get('/history', [
            'symbol' => $symbol,
            'resolution' => $resolution,
            'date_format' => 1,
            'range_from' => $from->format('Y-m-d'),
            'range_to' => $to->format('Y-m-d'),
            'cont_flag' => 1,
        ]);

        return $json['candles'] ?? [];
    }

    /** Market depth (top 5 bids/asks + total buy/sell quantity). */
    public function depth(string $symbol): ?array
    {
        $live = LiveFeed::depth($symbol);
        $q = $live ? (LiveFeed::quotes([$symbol])[$symbol] ?? null) : null;
        if ($live && $q) {
            // The socket has no open interest: take it from REST at most once a minute
            $oi = null;
            try {
                $rest = $this->restDepth($symbol, 60);
                $oi = $rest['oi'] ?? null;
            } catch (Throwable) {
                // OI is optional
            }

            return [
                'ltp' => $q['lp'], 'v' => $q['volume'], 'oi' => $oi,
                'totalbuyqty' => $q['tbq'], 'totalsellqty' => $q['tsq'],
                'bids' => array_map(fn ($b) => ['price' => $b[0], 'volume' => $b[1], 'ord' => $b[2] ?? 0], $live['bids']),
                'ask' => array_map(fn ($b) => ['price' => $b[0], 'volume' => $b[1], 'ord' => $b[2] ?? 0], $live['asks']),
                'live' => true,
            ];
        }

        return $this->restDepth($symbol);
    }

    private function restDepth(string $symbol, ?int $ttl = null): ?array
    {
        $json = $this->get('/depth', ['symbol' => $symbol, 'ohlcv_flag' => 1], $ttl);

        return $json['d'][$symbol] ?? (is_array($json['d'] ?? null) ? reset($json['d']) : null) ?: null;
    }

    /** Option chain around ATM for the nearest expiry. */
    public function optionChain(string $symbol, int $strikeCount = 20, string $expiryTs = ''): ?array
    {
        $params = ['symbol' => $symbol, 'strikecount' => $strikeCount];
        if ($expiryTs !== '') {
            $params['timestamp'] = $expiryTs;
        }
        $json = $this->get('/options-chain-v3', $params);

        return $json['data'] ?? null;
    }

    public function profile(): ?array
    {
        $res = $this->request(rtrim(TwConfig::get('fyers.api_base'), '/').'/profile', []);

        return $res['data'] ?? null;
    }

    /**
     * Data-API GET with a short memory: the same request within $ttl seconds is answered from cache,
     * and when the budget is used up the last good answer is returned instead of calling Fyers.
     */
    private function get(string $path, array $params, ?int $ttl = null): array
    {
        $ttl ??= match ($path) {
            '/history' => match ((string) ($params['resolution'] ?? '')) { '1' => 30, '2', '3', '5' => 60, default => 180 },
            '/options-chain-v3' => 120,
            '/quotes', '/depth' => 20,
            default => 0,
        };
        $ttl = (int) round($ttl * self::pressure());
        $key = 'tw.fyers.memo.'.md5($path.'|'.json_encode($params));
        if ($ttl > 0 && ($hit = Cache::get($key)) !== null) {
            return $hit;
        }
        try {
            $json = $this->request(rtrim(TwConfig::get('fyers.data_base'), '/').$path, $params, true);
        } catch (FyersRateLimited $e) {
            if (($stale = Cache::get($key.'.last')) !== null) {
                return $stale; // keep showing the last data rather than an error
            }
            throw $e;
        }
        if ($ttl > 0) {
            Cache::put($key, $json, $ttl);
            Cache::put($key.'.last', $json, now()->addHours(12));
        }

        return $json;
    }

    /** 1 normally; stretches cache times as the day's data budget runs low. */
    public static function pressure(): float
    {
        $used = (int) Cache::get('tw.fyers.rl.d.'.now('Asia/Kolkata')->format('Ymd'), 0);
        $f = $used / max(1, TwConfig::int('fyers.limit_day', 4500));

        return $f < 0.6 ? 1.0 : ($f < 0.8 ? 2.0 : 4.0);
    }

    /** Requests used today / this minute (for the admin page). */
    public static function usage(): array
    {
        $t = time();

        return [
            'day' => (int) Cache::get('tw.fyers.rl.d.'.now('Asia/Kolkata')->format('Ymd'), 0),
            'minute' => (int) Cache::get('tw.fyers.rl.m.'.intdiv($t, 60), 0),
            'limit_day' => TwConfig::int('fyers.limit_day', 4500),
            'limit_min' => TwConfig::int('fyers.limit_min', 40),
            'cooldown' => Cache::has('tw.fyers.cooldown'),
            'pressure' => self::pressure(),
        ];
    }

    /** Count one data-API call against the per-second / per-minute / per-day budget, or refuse it. */
    private function takeBudget(): void
    {
        if (Cache::has('tw.fyers.cooldown')) {
            throw new FyersRateLimited('Fyers data limit reached — calls paused for a minute; showing the last data received.');
        }
        $day = 'tw.fyers.rl.d.'.now('Asia/Kolkata')->format('Ymd');
        if ((int) Cache::get($day, 0) >= TwConfig::int('fyers.limit_day', 4500)) {
            throw new FyersRateLimited('Today\'s Fyers data budget is used up — showing the last data received. Connect the live feed to avoid this.');
        }
        $min = 'tw.fyers.rl.m.'.intdiv(time(), 60);
        if ((int) Cache::get($min, 0) >= TwConfig::int('fyers.limit_min', 40)) {
            throw new FyersRateLimited('Fyers per-minute budget reached — showing the last data received.');
        }
        $sec = 'tw.fyers.rl.s.'.time();
        if ((int) Cache::get($sec, 0) >= TwConfig::int('fyers.limit_sec', 4)) {
            usleep((int) ((1 - fmod(microtime(true), 1)) * 1e6) + 30000); // wait for the next second
            $sec = 'tw.fyers.rl.s.'.time();
        }
        foreach ([[$sec, 5], [$min, 120], [$day, 90000]] as [$k, $ttl]) {
            Cache::add($k, 0, $ttl);
            Cache::increment($k);
        }
    }

    private function request(string $url, array $params, bool $dataApi = false): array
    {
        if (! $this->appId() || ! $this->token()) {
            throw new RuntimeException('Fyers is not connected.');
        }
        if ($dataApi) {
            $this->takeBudget();
        }

        try {
            $res = Http::timeout(TwConfig::int('http_timeout', 8))
                ->withHeaders(['Authorization' => trim($this->appId()).':'.trim($this->token())])
                ->acceptJson()
                ->get($url, $params);
        } catch (Throwable $e) {
            $msg = self::explainConnectionError($e->getMessage());
            Log::warning('Fyers connection failed', ['url' => $url, 'error' => $e->getMessage()]);
            Cache::put('tw.fyers.last_error', $msg, now()->addHours(12));
            throw new RuntimeException($msg, 0, $e);
        }

        $json = $res->json() ?? [];
        $code = (int) ($json['code'] ?? 0);
        $fyersMsg = (string) ($json['message'] ?? '');

        // Rate limited: stop calling for 70 s (three per-minute breaches in a day get the account blocked until tomorrow)
        if ($res->status() === 429 || $code === -429) {
            Cache::put('tw.fyers.cooldown', true, 70);
            Log::warning('Fyers rate limit hit', ['url' => $url, 'usage' => self::usage()]);
            $msg = 'Fyers rate limit reached (code -429) — Tradingwise paused data calls for a minute. Connect the live feed (Admin → Settings) to stop polling quotes.';
            Cache::put('tw.fyers.last_error', $msg, now()->addHours(12));
            throw new FyersRateLimited($msg);
        }

        // -8 / -15 / -16 / -17 / 401 => token expired or invalid
        if ($res->status() === 401 || in_array($code, [-8, -15, -16, -17], true)) {
            Cache::put('tw.fyers.token_invalid', true, now()->addMinutes(10));
            $msg = "Fyers rejected the access token (code $code: ".($fyersMsg ?: 'unauthorised').'). Reconnect from Admin → Settings → Fyers.';
            Cache::put('tw.fyers.last_error', $msg, now()->addHours(12));
            throw new RuntimeException($msg);
        }

        if (! $res->successful() || ($json['s'] ?? 'ok') === 'error') {
            Log::warning('Fyers API error', ['url' => $url, 'params' => $params, 'status' => $res->status(), 'body' => mb_substr($res->body(), 0, 500)]);
            $msg = sprintf('Fyers API error on %s (HTTP %d%s): %s', parse_url($url, PHP_URL_PATH), $res->status(),
                $code ? ", code $code" : '', $fyersMsg ?: mb_substr(strip_tags($res->body()), 0, 200));
            Cache::put('tw.fyers.last_error', $msg, now()->addHours(12));
            throw new RuntimeException($msg);
        }

        Cache::forget('tw.fyers.last_error');

        return $json;
    }

    /** Turn low-level cURL errors into something an admin can act on. */
    public static function explainConnectionError(string $raw): string
    {
        if (preg_match('/cURL error 60|cURL error 77|SSL certificate|unable to get local issuer/i', $raw)) {
            return 'PHP cannot verify HTTPS certificates (cURL error 60). Download https://curl.se/ca/cacert.pem, save it '
                .'(e.g. C:\\php\\extras\\ssl\\cacert.pem) and set curl.cainfo and openssl.cafile to that path in php.ini, then restart "php artisan serve".';
        }
        if (preg_match('/cURL error 6|Could not resolve host/i', $raw)) {
            return 'Could not resolve api-t1.fyers.in — check the internet connection / DNS / proxy on this computer.';
        }
        if (preg_match('/cURL error 28|timed out/i', $raw)) {
            return 'Connection to Fyers timed out — check firewall/antivirus/proxy, or raise MARKET_HTTP_TIMEOUT in .env.';
        }
        if (preg_match('/cURL error 7|Failed to connect/i', $raw)) {
            return 'Could not connect to Fyers — a firewall, antivirus or proxy may be blocking PHP. ('.mb_substr($raw, 0, 160).')';
        }

        return 'Fyers request failed: '.mb_substr($raw, 0, 300);
    }

    /**
     * Step-by-step health check used by Admin → Settings → Fyers → "Run diagnostics"
     * and `php artisan tradingwise:fyers-check`.
     *
     * @return array<int,array{step:string,ok:bool|null,detail:string}>
     */
    public function diagnose(): array
    {
        $out = [];
        $add = function (string $step, ?bool $ok, string $detail) use (&$out) {
            $out[] = ['step' => $step, 'ok' => $ok, 'detail' => $detail];
        };

        // 1. Configuration
        $appId = trim((string) $this->appId());
        $add('App ID', $appId !== '' && preg_match('/^[A-Z0-9]+-\d{3}$/i', $appId) === 1,
            $appId === '' ? 'Missing. Add it in Admin → Settings → Fyers or FYERS_APP_ID in .env.'
                : ($appId.(preg_match('/^[A-Z0-9]+-\d{3}$/i', $appId) ? '' : ' — expected format like XXXXXXXXXX-100 (include the -100 suffix).')));
        $add('Secret key', TwConfig::isSet('fyers.secret_key'), TwConfig::isSet('fyers.secret_key') ? 'Saved.' : 'Missing.');

        $redirect = $this->redirectUri();
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST).':'.(parse_url((string) config('app.url'), PHP_URL_PORT) ?? '80');
        $redirHost = parse_url($redirect, PHP_URL_HOST).':'.(parse_url($redirect, PHP_URL_PORT) ?? '80');
        $add('Redirect URL', null, $redirect.' — this must be EXACTLY the redirect URL saved in your app on myapi.fyers.in, and you must open Tradingwise on the same host'
            .($appHost !== $redirHost ? " (warning: APP_URL is $appHost but the redirect uses $redirHost)." : '.'));

        // 2. Can PHP reach Fyers over HTTPS at all?
        try {
            $r = Http::timeout(10)->acceptJson()->get(rtrim(TwConfig::get('fyers.api_base'), '/').'/profile');
            $add('HTTPS to api-t1.fyers.in', true, 'Reachable (HTTP '.$r->status().' without a token is expected).');
        } catch (Throwable $e) {
            $add('HTTPS to api-t1.fyers.in', false, self::explainConnectionError($e->getMessage()));

            return $out; // nothing else can work
        }

        // 3. Token
        if (! $this->token()) {
            $add('Access token', false, 'No token stored. Click "Connect Fyers" (or paste a token) after saving App ID + Secret.');

            return $out;
        }
        $at = \App\Models\Setting::get('fyers.token_at');
        $exp = self::tokenExpiry($this->token());
        $add('Access token', $exp && $exp->isPast() ? false : null,
            'Source: '.$this->tokenSource().($at ? ', saved '.$at : '')
            .($exp ? ', expires '.$exp->format('d M Y H:i').' IST'.($exp->isPast() ? ' — EXPIRED, click Connect Fyers' : '') : '')
            .'. Fyers tokens expire daily — reconnect each morning.');

        Cache::forget('tw.fyers.token_invalid');
        $nifty = TwConfig::get('symbols.nifty');
        $fut = self::currentNiftyFuture();
        $checks = [
            'Profile (token valid?)' => fn () => 'Logged in as '.(($p = $this->profile()) ? ($p['name'] ?? $p['fy_id'] ?? 'OK') : 'unknown'),
            "Quotes ($nifty, $fut)" => function () use ($nifty, $fut) {
                $q = $this->quotes([$nifty, $fut]);
                if (! $q) {
                    throw new RuntimeException('No quotes returned — check the symbols in Admin → Settings → General.');
                }

                return collect($q)->map(fn ($x, $s) => "$s = {$x['lp']}")->implode(', ').(isset($q[$fut]) ? '' : " (future $fut not returned — set the override symbol)");
            },
            'History (5-min candles)' => fn () => count($this->history($nifty, '5', now('Asia/Kolkata')->subDays(5), now('Asia/Kolkata'))).' candles',
            'Option chain' => fn () => count(($this->optionChain($nifty, 10) ?? [])['optionsChain'] ?? []).' rows',
            "Market depth ($fut)" => fn () => ($d = $this->depth($fut)) ? 'Total buy '.($d['totalbuyqty'] ?? '?').' / sell '.($d['totalsellqty'] ?? '?') : 'No depth returned',
        ];
        foreach ($checks as $step => $fn) {
            try {
                $add($step, true, $fn());
            } catch (Throwable $e) {
                $add($step, false, $e->getMessage());
                if (str_contains($e->getMessage(), 'rejected the access token')) {
                    break;
                }
            }
        }
        Cache::forget('tw.snapshot');

        return $out;
    }

    /** Current monthly Nifty futures symbol, e.g. NSE:NIFTY26DECFUT (expiry = last Tuesday of month). */
    public static function currentNiftyFuture(?Carbon $now = null): string
    {
        $override = TwConfig::get('symbols.nifty_fut');
        if ($override) {
            return $override;
        }

        return self::currentFuture('NIFTY', $now);
    }

    /** Current-month index future (NSE monthly expiry = last Tuesday), e.g. NSE:BANKNIFTY26DECFUT. */
    public static function currentFuture(string $underlying, ?Carbon $now = null): string
    {
        $now = ($now ?? now('Asia/Kolkata'))->copy();
        $expiry = $now->copy()->lastOfMonth(Carbon::TUESDAY)->setTime(15, 30);
        if ($now->gt($expiry)) {
            $now = $now->copy()->startOfMonth()->addMonth();
        }

        return 'NSE:'.$underlying.$now->format('y').strtoupper($now->format('M')).'FUT';
    }
}
