<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaperAccount extends Model
{
    public const DEFAULT_CAPITAL = 1000000.00;

    protected $fillable = [
        'user_id', 'starting_capital', 'cash_balance', 'realized_pnl',
        'total_charges', 'reset_count', 'last_reset_at',
    ];

    protected $casts = [
        'starting_capital' => 'float',
        'cash_balance' => 'float',
        'realized_pnl' => 'float',
        'total_charges' => 'float',
        'reset_count' => 'integer',
        'last_reset_at' => 'datetime',
    ];

    public static function forUser(User $user): self
    {
        return self::firstOrCreate(
            ['user_id' => $user->id],
            [
                'starting_capital' => self::DEFAULT_CAPITAL,
                'cash_balance' => self::DEFAULT_CAPITAL,
                'realized_pnl' => 0,
                'total_charges' => 0,
            ]
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function trades(): HasMany
    {
        return $this->hasMany(PaperTrade::class);
    }

    public function openTrades(): HasMany
    {
        return $this->hasMany(PaperTrade::class)->where('status', 'open');
    }
}
