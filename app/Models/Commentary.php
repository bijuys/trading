<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Commentary extends Model
{
    protected $fillable = ['candle_time', 'price', 'change_pct', 'bias', 'body', 'context', 'source'];

    protected $casts = [
        'candle_time' => 'datetime',
        'context' => 'array',
        'price' => 'float',
        'change_pct' => 'float',
    ];
}
