<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalTrade extends Model
{
    public const SEGMENTS = ['equity' => 'Equity', 'futures' => 'Futures', 'options' => 'Options'];

    public const EMOTIONS = ['calm' => 'Calm', 'confident' => 'Confident', 'excited' => 'Excited', 'anxious' => 'Anxious', 'fearful' => 'Fearful', 'greedy' => 'Greedy', 'frustrated' => 'Frustrated', 'bored' => 'Bored'];

    public const MISTAKES = [
        'fomo' => 'FOMO entry', 'no_sl' => 'No stop-loss', 'moved_sl' => 'Moved stop-loss', 'early_exit' => 'Exited too early',
        'late_exit' => 'Held loser too long', 'oversized' => 'Position too big', 'revenge' => 'Revenge trade', 'overtrading' => 'Overtrading',
        'chased' => 'Chased price', 'against_trend' => 'Against the trend', 'no_plan' => 'No clear plan', 'averaged_loser' => 'Averaged a loser',
    ];

    protected $fillable = [
        'instrument_id', 'symbol', 'instrument_name', 'segment', 'exchange', 'underlying', 'expiry', 'strike', 'option_type', 'lot_size',
        'direction', 'product', 'entry_at', 'exit_at', 'quantity', 'entry_price', 'exit_price', 'stop_loss', 'target', 'charges',
        'strategy_id', 'emotion', 'confidence', 'execution_rating', 'followed_plan', 'mistakes', 'thoughts', 'lessons',
    ];

    protected $casts = [
        'entry_at' => 'datetime', 'exit_at' => 'datetime', 'expiry' => 'date',
        'quantity' => 'float', 'entry_price' => 'float', 'exit_price' => 'float', 'stop_loss' => 'float', 'target' => 'float',
        'charges' => 'float', 'gross_pnl' => 'float', 'net_pnl' => 'float', 'return_pct' => 'float', 'r_multiple' => 'float',
        'strike' => 'float', 'lot_size' => 'integer', 'followed_plan' => 'boolean', 'mistakes' => 'array', 'screenshots' => 'array',
        'ai_reviewed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(fn (JournalTrade $t) => $t->compute());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function strategy(): BelongsTo
    {
        return $this->belongsTo(Strategy::class);
    }

    public function brokerConnection(): BelongsTo
    {
        return $this->belongsTo(BrokerConnection::class);
    }

    public function isImported(): bool
    {
        return $this->source !== null && $this->source !== 'manual';
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(Instrument::class);
    }

    /** P&L maths. Quantity is in units (lots × lot size). */
    public function compute(): void
    {
        $sign = $this->direction === 'sell' ? -1 : 1;
        $this->charges = (float) ($this->charges ?? 0);

        if ($this->exit_price !== null && $this->exit_at !== null) {
            $this->status = 'closed';
            $gross = ($this->exit_price - $this->entry_price) * $this->quantity * $sign;
            $this->gross_pnl = round($gross, 2);
            $this->net_pnl = round($gross - $this->charges, 2);
            $deployed = $this->entry_price * $this->quantity;
            $this->return_pct = $deployed > 0 ? round($this->net_pnl / $deployed * 100, 2) : null;
            $this->holding_minutes = max(0, (int) round($this->entry_at->diffInMinutes($this->exit_at, true)));
            $risk = $this->stop_loss ? abs($this->entry_price - $this->stop_loss) * $this->quantity : 0;
            $this->r_multiple = $risk > 0 ? round($gross / $risk, 2) : null;
        } else {
            $this->status = 'open';
            $this->gross_pnl = $this->net_pnl = $this->return_pct = $this->r_multiple = $this->holding_minutes = null;
        }

        if (! $this->product && $this->entry_at) {
            $this->product = ($this->exit_at && $this->exit_at->isSameDay($this->entry_at)) ? 'intraday' : ($this->exit_at ? 'positional' : null);
        }
    }

    public function plannedRR(): ?float
    {
        if (! $this->stop_loss || ! $this->target) {
            return null;
        }
        $risk = abs($this->entry_price - $this->stop_loss);

        return $risk > 0 ? round(abs($this->target - $this->entry_price) / $risk, 2) : null;
    }

    public function lots(): ?float
    {
        return $this->lot_size > 1 ? round($this->quantity / $this->lot_size, 2) : null;
    }

    public function toFormArray(): array
    {
        return [
            'id' => $this->id,
            'instrument_id' => $this->instrument_id,
            'symbol' => $this->symbol,
            'instrument_name' => $this->instrument_name,
            'segment' => $this->segment,
            'exchange' => $this->exchange,
            'underlying' => $this->underlying,
            'expiry' => $this->expiry?->format('Y-m-d'),
            'strike' => $this->strike,
            'option_type' => $this->option_type,
            'lot_size' => $this->lot_size,
            'direction' => $this->direction,
            'product' => $this->product,
            'entry_at' => $this->entry_at?->format('Y-m-d\TH:i'),
            'exit_at' => $this->exit_at?->format('Y-m-d\TH:i'),
            'quantity' => $this->quantity,
            'entry_price' => $this->entry_price,
            'exit_price' => $this->exit_price,
            'stop_loss' => $this->stop_loss,
            'target' => $this->target,
            'charges' => $this->charges,
            'strategy_id' => $this->strategy_id,
            'emotion' => $this->emotion,
            'confidence' => $this->confidence,
            'execution_rating' => $this->execution_rating,
            'followed_plan' => $this->followed_plan,
            'mistakes' => $this->mistakes ?? [],
            'thoughts' => $this->thoughts,
            'lessons' => $this->lessons,
            'screenshots' => collect($this->screenshots ?? [])->values()->map(fn ($s, $i) => [
                'index' => $i, 'name' => $s['name'] ?? 'screenshot',
                'url' => route('journal.screenshot', [$this->id, $i]),
            ])->all(),
            'ai_review' => $this->ai_review,
            'source' => $this->source ?? 'manual',
            'imported' => $this->isImported(),
        ];
    }
}
