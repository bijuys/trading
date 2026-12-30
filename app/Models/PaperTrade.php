<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaperTrade extends Model
{
    protected $fillable = [
        'user_id', 'paper_account_id', 'journal_trade_id',
        'symbol', 'instrument_name', 'segment', 'exchange', 'underlying', 'expiry', 'strike', 'option_type', 'lot_size',
        'direction', 'lots', 'quantity', 'entry_price', 'exit_price', 'stop_loss', 'target', 'charges', 'margin_used',
        'status', 'exit_reason', 'gross_pnl', 'net_pnl', 'return_pct', 'r_multiple',
        'last_ltp', 'last_ltp_at', 'entry_at', 'exit_at', 'notes',
    ];

    protected $casts = [
        'expiry' => 'date',
        'strike' => 'float',
        'lot_size' => 'integer',
        'lots' => 'integer',
        'quantity' => 'float',
        'entry_price' => 'float',
        'exit_price' => 'float',
        'stop_loss' => 'float',
        'target' => 'float',
        'charges' => 'float',
        'margin_used' => 'float',
        'gross_pnl' => 'float',
        'net_pnl' => 'float',
        'return_pct' => 'float',
        'r_multiple' => 'float',
        'last_ltp' => 'float',
        'last_ltp_at' => 'datetime',
        'entry_at' => 'datetime',
        'exit_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(fn (PaperTrade $t) => $t->compute());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(PaperAccount::class, 'paper_account_id');
    }

    public function journalTrade(): BelongsTo
    {
        return $this->belongsTo(JournalTrade::class);
    }

    public function compute(): void
    {
        $sign = $this->direction === 'sell' ? -1 : 1;
        $this->charges = (float) ($this->charges ?? 0);

        if ($this->status === 'closed' && $this->exit_price !== null) {
            $gross = ($this->exit_price - $this->entry_price) * $this->quantity * $sign;
            $this->gross_pnl = round($gross, 2);
            $this->net_pnl = round($gross - $this->charges, 2);
            $basis = $this->margin_used > 0 ? $this->margin_used : ($this->entry_price * $this->quantity);
            $this->return_pct = $basis > 0 ? round($this->net_pnl / $basis * 100, 2) : null;
            $risk = $this->stop_loss ? abs($this->entry_price - $this->stop_loss) * $this->quantity : 0;
            $this->r_multiple = $risk > 0 ? round($gross / $risk, 2) : null;
        }
    }

    public function unrealizedPnl(?float $ltp = null): ?float
    {
        $px = $ltp ?? $this->last_ltp ?? $this->entry_price;
        if ($px === null) {
            return null;
        }
        $sign = $this->direction === 'sell' ? -1 : 1;

        return round(($px - $this->entry_price) * $this->quantity * $sign, 2);
    }

    public function toApiArray(?float $ltp = null): array
    {
        $livePrice = $ltp ?? $this->last_ltp ?? $this->entry_price;
        $isOpen = $this->status === 'open';
        $uPnl = $isOpen ? $this->unrealizedPnl($livePrice) : null;
        $basis = $this->margin_used > 0 ? $this->margin_used : ($this->entry_price * $this->quantity);

        return [
            'id' => $this->id,
            'journal_trade_id' => $this->journal_trade_id,
            'symbol' => $this->symbol,
            'instrument_name' => $this->instrument_name,
            'segment' => $this->segment,
            'underlying' => $this->underlying,
            'expiry' => $this->expiry?->format('Y-m-d'),
            'strike' => $this->strike,
            'option_type' => $this->option_type,
            'lot_size' => $this->lot_size,
            'direction' => $this->direction,
            'lots' => $this->lots,
            'quantity' => $this->quantity,
            'entry_price' => $this->entry_price,
            'exit_price' => $this->exit_price,
            'ltp' => $isOpen ? $livePrice : $this->exit_price,
            'stop_loss' => $this->stop_loss,
            'target' => $this->target,
            'charges' => $this->charges,
            'margin_used' => $this->margin_used,
            'status' => $this->status,
            'exit_reason' => $this->exit_reason,
            'gross_pnl' => $this->gross_pnl,
            'net_pnl' => $this->net_pnl,
            'unrealized_pnl' => $uPnl,
            'unrealized_pct' => ($isOpen && $uPnl !== null && $basis > 0) ? round($uPnl / $basis * 100, 2) : null,
            'return_pct' => $this->return_pct,
            'r_multiple' => $this->r_multiple,
            'entry_at' => $this->entry_at?->setTimezone('Asia/Kolkata')->format('d M, H:i'),
            'exit_at' => $this->exit_at?->setTimezone('Asia/Kolkata')->format('d M, H:i'),
            'entry_iso' => $this->entry_at?->format('Y-m-d\TH:i'),
            'notes' => $this->notes,
        ];
    }
}
