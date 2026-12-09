<?php

namespace App\Services\Brokers;

use App\Models\BrokerConnection;
use Carbon\Carbon;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

abstract class BaseAdapter implements BrokerAdapter
{
    protected function call(string $method, string $url, array $headers, array $data = []): array
    {
        try {
            $req = Http::timeout(20)->acceptJson()->withHeaders($headers);
            $res = $method === 'POST' ? $req->asJson()->post($url, $data) : $req->get($url, $data);
        } catch (Throwable $e) {
            throw new BrokerException('Could not reach '.parse_url($url, PHP_URL_HOST).': '.mb_substr($e->getMessage(), 0, 160));
        }

        return $this->check($res, $url);
    }

    protected function check(Response $res, string $url): array
    {
        $json = $res->json();
        if (! is_array($json)) {
            $json = [];
        }
        if (in_array($res->status(), [401, 403], true)) {
            throw new BrokerException($this->errorText($json, $res) ?: 'The broker rejected the credentials.', true);
        }
        if (! $res->successful()) {
            throw new BrokerException(sprintf('%s returned HTTP %d: %s', parse_url($url, PHP_URL_PATH), $res->status(), $this->errorText($json, $res)));
        }

        return $json;
    }

    protected function errorText(array $json, Response $res): string
    {
        $m = $json['message'] ?? $json['errorMessage'] ?? $json['error']['message'] ?? $json['error'] ?? $json['remarks'] ?? null;
        if (is_array($m)) {
            $m = json_encode($m);
        }

        return mb_substr((string) ($m ?: strip_tags($res->body())), 0, 200);
    }

    /** Expiry from a JWT's "exp" claim, if it has one. */
    protected static function jwtExpiry(?string $token): ?Carbon
    {
        $parts = explode('.', (string) $token);
        $claims = count($parts) >= 2 ? (json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true) ?: []) : [];

        return isset($claims['exp']) && is_numeric($claims['exp']) ? Carbon::createFromTimestamp((int) $claims['exp'], 'Asia/Kolkata') : null;
    }

    protected function requireToken(BrokerConnection $c): string
    {
        if (! $c->access_token) {
            throw new BrokerException('Not logged in to '.$c->label().'.', true);
        }
        if ($c->token_expires_at && $c->token_expires_at->isPast()) {
            throw new BrokerException($c->label().' login has expired.', true);
        }

        return $c->access_token;
    }
}
