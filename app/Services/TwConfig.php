<?php

namespace App\Services;

use App\Models\Setting;

/**
 * Single place to read Tradingwise settings: admin (database) value first, .env / config second.
 * Keys mirror config/tradingwise.php, e.g. TwConfig::get('fyers.app_id').
 */
class TwConfig
{
    /** Keys holding credentials: encrypted in the DB and never echoed back to the browser. */
    public const SECRET_KEYS = ['fyers.secret_key', 'fyers.access_token', 'ai.api_key', 'feed.key'];

    public static function get(string $key, mixed $default = null): mixed
    {
        return Setting::get($key, config('tradingwise.'.$key, $default));
    }

    public static function bool(string $key): bool
    {
        return filter_var(static::get($key, false), FILTER_VALIDATE_BOOLEAN);
    }

    public static function int(string $key, int $default = 0): int
    {
        return (int) static::get($key, $default);
    }

    public static function set(string $key, mixed $value): void
    {
        Setting::put($key, $value, in_array($key, self::SECRET_KEYS, true));
    }

    public static function isSet(string $key): bool
    {
        $v = static::get($key);

        return $v !== null && $v !== '';
    }
}
