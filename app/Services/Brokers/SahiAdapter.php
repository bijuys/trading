<?php

namespace App\Services\Brokers;

use App\Models\BrokerConnection;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Sahi Direct API (docs.sahi.com). The user creates an API key (pk_… + sahi_sk_… secret) in the Sahi API
 * dashboard; we mint a read-only token (scope orders.read) that lasts until 06:00 IST.
 * The key must be approved in Sahi's dashboard each trading day (TOTP keys: by typing the code here).
 * Sahi only exposes today's orders and trades, and sends prices in paise and times in epoch milliseconds.
 */
class SahiAdapter extends BaseAdapter
{
    public static function credentialFields(): array
    {
        return [
            'key_id' => ['API key ID', false, 'Starts with pk_. Sahi → profile → API dashboard → Create API key (Market data or Full access).'],
            'secret' => ['API secret', true, 'Starts with sahi_sk_. Sahi shows it only once when the key is created.'],
        ];
    }

    public ?string $totp = null; // set for TOTP keys, from the "Sync now" form; never stored

    public function ensureToken(BrokerConnection $c): void
    {
        if ($c->hasValidToken()) {
            return;
        }
        if (! $c->cred('key_id') || ! $c->cred('secret')) {
            throw new BrokerException('Enter your Sahi API key ID and secret.', true);
        }
        $body = ['key_id' => $c->cred('key_id'), 'secret' => $c->cred('secret'), 'scopes' => ['orders.read']];
        if ($this->totp) {
            $body['totp'] = $this->totp;
        }
        try {
            $json = $this->call('POST', rtrim(config('tradingwise.brokers.sahi_auth_base'), '/').'/api/v1/apikeys/token', [], $body);
        } catch (BrokerException $e) {
            throw new BrokerException('Sahi did not issue a token. Approve the key for today in Sahi\'s API dashboard (or enter the TOTP code for a TOTP key). '.$e->getMessage(), true);
        }
        if (empty($json['access_token'])) {
            throw new BrokerException('Sahi did not return an access token.', true);
        }
        $c->access_token = $json['access_token'];
        $c->token_expires_at = ! empty($json['expires_at']) ? Carbon::parse($json['expires_at'])->setTimezone('Asia/Kolkata')
            : (isset($json['expires_in']) ? now()->addSeconds((int) $json['expires_in']) : self::nextSixAm());
    }

    private static function nextSixAm(): Carbon
    {
        $t = now('Asia/Kolkata')->setTime(6, 0);

        return $t->isPast() ? $t->addDay() : $t;
    }

    private function get(BrokerConnection $c, string $path): array
    {
        return $this->call('GET', rtrim(config('tradingwise.brokers.sahi_api_base'), '/').$path, ['Authorization' => 'Bearer '.$this->requireToken($c)]);
    }

    public function accountName(BrokerConnection $c): ?string
    {
        return 'Key '.substr((string) $c->cred('key_id'), 0, 10).'…';
    }

    public function fills(BrokerConnection $c, CarbonInterface $from, CarbonInterface $to): array
    {
        $out = [];
        foreach ($this->get($c, '/v1/orders')['orders'] ?? [] as $o) {
            if ((int) ($o['filled_qty'] ?? 0) <= 0) {
                continue;
            }
            $trades = $this->get($c, '/v1/orders/'.rawurlencode($o['order_id']).'/trades')['trades'] ?? [];
            foreach ($trades as $t) {
                $at = Carbon::createFromTimestampMs((int) $t['traded_at'], 'Asia/Kolkata');
                if ($at->lt($from->copy()->startOfDay()) || $at->gt($to->copy()->endOfDay())) {
                    continue;
                }
                $sym = (string) ($t['symbol'] ?? $o['symbol']);
                $segCode = strtoupper($t['exchange_segment'] ?? $o['exchange_segment'] ?? 'NSE');
                $exchange = str_starts_with($segCode, 'B') ? 'BSE' : 'NSE';
                $parsed = SymbolParser::parse($sym);
                if (in_array($segCode, ['NFO', 'BFO'], true) && $parsed['segment'] === 'equity') {
                    $parsed['segment'] = 'futures';
                }
                $out[] = [
                    'uid' => 'T'.$t['exchange_trade_id'].'-'.$o['order_id'],
                    'order_id' => (string) $o['order_id'],
                    'side' => strtoupper($t['txn_type'] ?? $o['txn_type'] ?? 'B') === 'S' ? -1 : 1,
                    'qty' => (float) $t['qty'],
                    'price' => ((int) $t['price']) / 100,
                    'filled_at' => $at,
                    'product' => $t['product'] ?? $o['product'] ?? null,
                    'exchange' => $exchange,
                    'charges' => null,
                    'raw_symbol' => $sym,
                    'hint' => ['fyers_symbol' => $exchange.':'.preg_replace('/\s+/', '', $sym).($parsed['segment'] === 'equity' ? '-EQ' : '')],
                    'fallback_hint' => ['exchange' => $exchange] + $parsed,
                    'parsed' => $parsed,
                ];
            }
        }
        usort($out, fn ($a, $b) => $a['filled_at'] <=> $b['filled_at']);

        return $out;
    }

    public function orders(BrokerConnection $c): array
    {
        $out = [];
        foreach ($this->get($c, '/v1/orders')['orders'] ?? [] as $o) {
            $out[] = [
                'order_id' => (string) $o['order_id'],
                'side' => strtoupper($o['txn_type'] ?? 'B') === 'S' ? -1 : 1,
                'type' => ['LMT' => 'limit', 'MKT' => 'market', 'SL-LMT' => 'sl', 'SL-MKT' => 'slm'][$o['order_type'] ?? ''] ?? 'market',
                'status' => match ($o['status'] ?? '') {
                    'Completed' => 'filled', 'Cancelled' => 'cancelled', 'Rejected' => 'rejected', default => 'open',
                },
                'qty' => (float) ($o['qty'] ?? 0),
                'price' => ((int) ($o['price'] ?? 0)) / 100,
                'trigger' => ((int) ($o['trigger_price'] ?? 0)) / 100,
                'placed_at' => isset($o['placed_at']) ? Carbon::createFromTimestampMs((int) $o['placed_at'], 'Asia/Kolkata') : null,
                'raw_symbol' => (string) $o['symbol'],
            ];
        }

        return $out;
    }
}
