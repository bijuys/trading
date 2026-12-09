<?php

namespace App\Services\Brokers;

use App\Models\BrokerConnection;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Throwable;

/**
 * DhanHQ API v2. The user pastes their Client ID and an access token generated on web.dhan.co
 * (Profile → Access DhanHQ APIs). Dhan reports charges per trade in Trade History, and keeps history,
 * so past days can be imported too.
 */
class DhanAdapter extends BaseAdapter
{
    public static function credentialFields(): array
    {
        return [
            'client_id' => ['Client ID', false, 'Your Dhan client ID (numbers), shown on web.dhan.co.'],
            'access_token' => ['Access token', true, 'web.dhan.co → Profile → Access DhanHQ APIs → Generate token. Paste a new one when it expires.'],
        ];
    }

    private function base(): string
    {
        return rtrim(config('tradingwise.brokers.dhan_api_base'), '/');
    }

    public function ensureToken(BrokerConnection $c): void
    {
        $token = $c->cred('access_token');
        if (! $token || ! $c->cred('client_id')) {
            throw new BrokerException('Enter your Dhan client ID and access token.', true);
        }
        if ($c->access_token !== $token) {
            $c->access_token = $token;
            $c->token_expires_at = self::jwtExpiry($token);
        }
        $this->requireToken($c);
    }

    private function get(BrokerConnection $c, string $path): array
    {
        $json = $this->call('GET', $this->base().$path, [
            'access-token' => $this->requireToken($c),
            'client-id' => $c->cred('client_id'),
        ]);
        if (($json['status'] ?? null) === 'failure' || isset($json['errorCode'])) {
            $msg = $json['errorMessage'] ?? $json['remarks']['error_message'] ?? 'error';
            $auth = in_array($json['errorCode'] ?? '', ['DH-901', 'DH-902', 'DH-808', 'DH-809'], true);
            throw new BrokerException('Dhan: '.$msg, $auth);
        }

        return $json;
    }

    public function accountName(BrokerConnection $c): ?string
    {
        $p = $this->get($c, '/profile');

        return isset($p['dhanClientId']) ? 'Client '.$p['dhanClientId'] : null;
    }

    public function fills(BrokerConnection $c, CarbonInterface $from, CarbonInterface $to): array
    {
        $today = now('Asia/Kolkata')->toDateString();
        $rows = [];
        // Past days from Trade History (has charges), paged
        if ($from->toDateString() < $today) {
            $end = min($to->toDateString(), now('Asia/Kolkata')->subDay()->toDateString());
            for ($page = 0; $page < 25; $page++) {
                $batch = $this->get($c, "/trades/{$from->toDateString()}/{$end}/{$page}");
                $batch = array_is_list($batch) ? $batch : ($batch['data'] ?? []);
                if (! $batch) {
                    break;
                }
                array_push($rows, ...$batch);
            }
        }
        if ($to->toDateString() >= $today) {
            $now = $this->get($c, '/trades');
            array_push($rows, ...(array_is_list($now) ? $now : ($now['data'] ?? [])));
        }

        $out = [];
        foreach ($rows as $t) {
            $at = self::time($t['exchangeTime'] ?? null) ?? self::time($t['updateTime'] ?? null) ?? self::time($t['createTime'] ?? null);
            if (! $at) {
                continue;
            }
            [$parsed, $exchange] = $this->contract($t);
            $charges = null;
            foreach (['sebiTax', 'stt', 'brokerageCharges', 'serviceTax', 'exchangeTransactionCharges', 'stampDuty'] as $k) {
                if (isset($t[$k]) && is_numeric($t[$k])) {
                    $charges = ($charges ?? 0) + (float) $t[$k];
                }
            }
            $out[] = [
                'uid' => 'T'.($t['exchangeTradeId'] ?? '').'-'.($t['orderId'] ?? ''),
                'order_id' => (string) ($t['orderId'] ?? ''),
                'side' => strtoupper($t['transactionType'] ?? 'BUY') === 'SELL' ? -1 : 1,
                'qty' => (float) $t['tradedQuantity'],
                'price' => (float) $t['tradedPrice'],
                'filled_at' => $at,
                'product' => $t['productType'] ?? null,
                'exchange' => $exchange,
                'charges' => $charges,
                'raw_symbol' => (string) ($t['tradingSymbol'] ?? $t['customSymbol'] ?? $t['securityId'] ?? ''),
                'display' => $t['customSymbol'] ?? null,
                'hint' => ['exchange' => $exchange] + $parsed,
                'parsed' => $parsed,
            ];
        }

        return $out;
    }

    public function orders(BrokerConnection $c): array
    {
        $rows = $this->get($c, '/orders');
        $out = [];
        foreach (array_is_list($rows) ? $rows : ($rows['data'] ?? []) as $o) {
            $out[] = [
                'order_id' => (string) $o['orderId'],
                'side' => strtoupper($o['transactionType'] ?? 'BUY') === 'SELL' ? -1 : 1,
                'type' => ['LIMIT' => 'limit', 'MARKET' => 'market', 'STOP_LOSS' => 'sl', 'STOP_LOSS_MARKET' => 'slm'][$o['orderType'] ?? ''] ?? 'market',
                'status' => match ($o['orderStatus'] ?? '') {
                    'TRADED' => 'filled', 'CANCELLED', 'EXPIRED' => 'cancelled', 'REJECTED' => 'rejected', default => 'open',
                },
                'qty' => (float) ($o['quantity'] ?? 0),
                'price' => (float) ($o['price'] ?? 0),
                'trigger' => (float) ($o['triggerPrice'] ?? 0),
                'placed_at' => self::time($o['createTime'] ?? null),
                'raw_symbol' => (string) ($o['tradingSymbol'] ?? ''),
                'bo_target' => (float) ($o['boProfitValue'] ?? 0),
                'bo_stop' => (float) ($o['boStopLossValue'] ?? 0),
            ];
        }

        return $out;
    }

    /** Contract fields from Dhan's drv* columns, falling back to the trading symbol. */
    private function contract(array $t): array
    {
        $seg = strtoupper($t['exchangeSegment'] ?? 'NSE_EQ');
        $exchange = str_starts_with($seg, 'BSE') ? 'BSE' : 'NSE';
        $parsed = SymbolParser::parse((string) ($t['tradingSymbol'] ?? $t['customSymbol'] ?? ''));
        if (! str_contains($seg, 'FNO')) {
            return [['segment' => 'equity', 'underlying' => $parsed['underlying'], 'expiry' => null, 'strike' => null, 'option_type' => null, 'month_only' => false], $exchange];
        }
        $opt = strtoupper((string) ($t['drvOptionType'] ?? 'NA'));
        $opt = ['CALL' => 'CE', 'PUT' => 'PE', 'CE' => 'CE', 'PE' => 'PE'][$opt] ?? null;
        $expiry = null;
        if (! empty($t['drvExpiryDate']) && strtoupper($t['drvExpiryDate']) !== 'NA') {
            try {
                $expiry = Carbon::parse($t['drvExpiryDate'])->toDateString();
            } catch (Throwable) {
            }
        }
        $und = $parsed['underlying'];
        if ($und === '' || $parsed['segment'] === 'equity') {
            $und = strtoupper(preg_split('/[\s\-]/', (string) ($t['tradingSymbol'] ?? $t['customSymbol'] ?? ''))[0] ?? '');
        }

        return [[
            'segment' => $opt ? 'options' : 'futures',
            'underlying' => $und,
            'expiry' => $expiry ?? $parsed['expiry'],
            'strike' => $opt ? (float) ($t['drvStrikePrice'] ?? 0) ?: $parsed['strike'] : null,
            'option_type' => $opt,
            'month_only' => $expiry ? false : $parsed['month_only'],
        ], $exchange];
    }

    /** Dhan times are IST "2026-12-09 09:15:03". */
    private static function time(?string $s): ?Carbon
    {
        if (! $s || $s === 'NA') {
            return null;
        }
        try {
            return Carbon::parse($s, 'Asia/Kolkata');
        } catch (Throwable) {
            return null;
        }
    }
}
