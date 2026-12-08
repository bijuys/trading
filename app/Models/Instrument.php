<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Instrument extends Model
{
    protected $fillable = ['symbol', 'name', 'exchange', 'segment', 'underlying', 'expiry', 'strike', 'option_type', 'lot_size', 'tick_size', 'last_used_at'];

    protected $casts = ['expiry' => 'date', 'strike' => 'float', 'lot_size' => 'integer', 'tick_size' => 'float', 'last_used_at' => 'datetime'];

    public function toSuggestion(): array
    {
        return [
            'id' => $this->id,
            'symbol' => $this->symbol,
            'name' => $this->name,
            'exchange' => $this->exchange,
            'segment' => $this->segment,
            'underlying' => $this->underlying,
            'expiry' => $this->expiry?->format('Y-m-d'),
            'expiry_label' => $this->expiry?->format('d M Y'),
            'strike' => $this->strike,
            'option_type' => $this->option_type,
            'lot_size' => $this->lot_size,
        ];
    }
}
