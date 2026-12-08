<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Admin-editable settings. A value saved here overrides the matching .env value.
 * Secret values (API keys, tokens) are encrypted at rest with the APP_KEY.
 */
class Setting extends Model
{
    protected $fillable = ['key', 'value', 'is_secret'];

    protected $casts = ['is_secret' => 'boolean'];

    private const CACHE_KEY = 'tw.settings.all';

    public static function allValues(): array
    {
        return Cache::remember(self::CACHE_KEY, 300, function () {
            try {
                if (! Schema::hasTable('settings')) {
                    return [];
                }
            } catch (Throwable) {
                return [];
            }

            return static::query()->get()->mapWithKeys(function (Setting $s) {
                $value = $s->value;
                if ($s->is_secret && $value !== null && $value !== '') {
                    try {
                        $value = Crypt::decryptString($value);
                    } catch (Throwable) {
                        $value = null;
                    }
                }

                return [$s->key => $value];
            })->all();
        });
    }

    /** Read a setting; falls back to $default (usually the .env-backed config value). */
    public static function get(string $key, mixed $default = null): mixed
    {
        $all = static::allValues();
        $value = $all[$key] ?? null;

        return ($value === null || $value === '') ? $default : $value;
    }

    public static function put(string $key, mixed $value, bool $secret = false): void
    {
        $stored = $value;
        if ($secret && $value !== null && $value !== '') {
            $stored = Crypt::encryptString((string) $value);
        }

        static::query()->updateOrCreate(['key' => $key], ['value' => $stored, 'is_secret' => $secret]);
        Cache::forget(self::CACHE_KEY);
    }

    public static function forget(string $key): void
    {
        static::query()->where('key', $key)->delete();
        Cache::forget(self::CACHE_KEY);
    }

    public static function bool(string $key, bool $default = false): bool
    {
        return filter_var(static::get($key, $default), FILTER_VALIDATE_BOOLEAN);
    }
}
