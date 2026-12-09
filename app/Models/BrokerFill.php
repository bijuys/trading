<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BrokerFill extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'filled_at' => 'datetime', 'expiry' => 'date', 'qty' => 'float', 'price' => 'float',
        'charges' => 'float', 'strike' => 'float', 'side' => 'integer', 'lot_size' => 'integer',
    ];
}
