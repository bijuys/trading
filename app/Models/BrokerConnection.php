<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BrokerConnection extends Model
{
    public const BROKERS = ['fyers' => 'Fyers', 'dhan' => 'Dhan', 'sahi' => 'Sahi'];

    protected $fillable = ['broker', 'auto_sync'];

    protected $hidden = ['credentials', 'access_token'];

    protected $casts = [
        'credentials' => 'encrypted:array',
        'access_token' => 'encrypted',
        'token_expires_at' => 'datetime',
        'last_synced_at' => 'datetime',
        'auto_sync' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fills(): HasMany
    {
        return $this->hasMany(BrokerFill::class);
    }

    public function label(): string
    {
        return self::BROKERS[$this->broker] ?? ucfirst($this->broker);
    }

    public function cred(string $key): ?string
    {
        $v = $this->credentials[$key] ?? null;

        return $v === null || $v === '' ? null : (string) $v;
    }

    public function hasValidToken(): bool
    {
        return $this->access_token && (! $this->token_expires_at || $this->token_expires_at->isFuture());
    }
}
