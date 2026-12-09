<?php

namespace App\Services\Brokers;

use App\Models\BrokerConnection;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Fyers API v3. The user creates their own API app at myapi.fyers.in (redirect URL = our callback),
 * then logs in once per day; Fyers tokens are valid for the trading day only.
 * Fyers only gives today's trade book, so trades must be synced on the day.
 */
class FyersAdapter extends BaseAdapter
{
    public static function credentialFields(): array
    {
        return [
            'app_id' => ['App ID', false, 'Looks like XB12345678-100. From myapi.fyers.in → your app.'],
            'secret' => ['Secret ID', true, 'The secret shown next to the App ID.'],
        ];
    }

    private function base(): string
    {
        return rtrim(config('tradingwise.brokers.fyers_api_base'), '/');
    }

    public function authUrl(BrokerConnection $c, string $redirect, string $state): string
    {
        return $this->base().'/generate-authcode?'.http_build_query([
            'client_id' => $c->cred('app_id'), 'redirect_uri' => $redirect, 'response_type' => 'code', 'state' => $state,
        ]);
    }

    public function exchangeCode(BrokerConnection $c, string $code): void
    {
        $json = $this->call('POST', $this->base().'/validate-authcode', [], [
            'grant_type' => 'authorization_code',
            'appIdHash' => hash('sha256', $c->cred('app_id').':'.$c->cred('secret')),
            'code' => $code,
        ]);
        if (empty($json['access_token'])) {
            throw new BrokerException('Fyers did not return a token: '.($json['message'] ?? 'unknown error'), true);
        }
        $c->access_token = $json['access_token'];
        $c->token_expires_at = self::jwtExpiry($json['access_token']) ?? now('Asia/Kolkata')->addDay()->setTime(6, 0);
    }

    public function ensureToken(BrokerConnection $c): void
    {
        $this->requireToken($c);
    }

    private function get(BrokerConnection $c, string $path): array
    {
        $json = $this->call('GET', $this->base().$path, ['Authorization' => $c->cred('app_id').':'.$this->requireToken($c)]);
        $code = (int) ($json['code'] ?? 0);
        if (in_array($code, [-8, -15, -16, -17], true)) {
            throw new BrokerException('Fyers login has expired. Log in with Fyers again.', true);
        }
        if (($json['s'] ?? 'ok') === 'error') {
            throw new BrokerException('Fyers: '.($json['message'] ?? 'error '.$code));
        }

        return $json;
    }

    public function accountName(BrokerConnection $c): ?string
    {
        $d = $this->get($c, '/profile')['data'] ?? [];

        return trim(($d['fy_id'] ?? '').' '.($d['name'] ?? '')) ?: null;
    }

    public function fills(BrokerConnection $c, CarbonInterface $from, CarbonInterface $to): array
    {
        $out = [];
        foreach ($this->get($c, '/tradebook')['tradeBook'] ?? [] as $t) {
            $at = self::time($t['orderDateTime'] ?? null);
            if (! $at || $at->lt($from->copy()->startOfDay()) || $at->gt($to->copy()->endOfDay())) {
                continue;
            }
            $sym = (string) $t['symbol'];
            $out[] = [
                'uid' => 'T'.($t['tradeNumber'] ?? md5(json_encode($t))),
                'order_id' => (string) ($t['orderNumber'] ?? ''),
                'side' => (int) $t['side'] === -1 ? -1 : 1,
                'qty' => (float) $t['tradedQty'],
                'price' => (float) $t['tradePrice'],
                'filled_at' => $at,
                'product' => $t['productType'] ?? null,
                'exchange' => explode(':', $sym)[0],
                'charges' => null,
                'raw_symbol' => $sym,
                'hint' => ['fyers_symbol' => $sym],
                'parsed' => SymbolParser::parse($sym),
            ];
        }

        return $out;
    }

    public function orders(BrokerConnection $c): array
    {
        $out = [];
        foreach ($this->get($c, '/orders')['orderBook'] ?? [] as $o) {
            $sym = (string) $o['symbol'];
            $out[] = [
                'order_id' => (string) $o['id'],
                'side' => (int) $o['side'] === -1 ? -1 : 1,
                'type' => [1 => 'limit', 2 => 'market', 3 => 'slm', 4 => 'sl'][(int) ($o['type'] ?? 2)] ?? 'market',
                'status' => [2 => 'filled', 1 => 'cancelled', 5 => 'rejected', 6 => 'open', 4 => 'open'][(int) ($o['status'] ?? 0)] ?? 'open',
                'qty' => (float) ($o['qty'] ?? 0),
                'price' => (float) ($o['limitPrice'] ?? 0),
                'trigger' => (float) ($o['stopPrice'] ?? 0),
                'placed_at' => self::time($o['orderDateTime'] ?? null),
                'raw_symbol' => $sym,
            ];
        }

        return $out;
    }

    /** Fyers sends "09-Dec-2026 09:20:15" (IST). */
    private static function time(?string $s): ?Carbon
    {
        if (! $s) {
            return null;
        }
        try {
            return Carbon::createFromFormat('d-M-Y H:i:s', $s, 'Asia/Kolkata');
        } catch (Throwable) {
            try {
                return Carbon::parse($s, 'Asia/Kolkata');
            } catch (Throwable) {
                return null;
            }
        }
    }
}
