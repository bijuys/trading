<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OiSnapshot extends Model
{
    public $timestamps = false;

    protected $fillable = ['taken_at', 'expiry', 'spot', 'total_ce_oi', 'total_pe_oi', 'ce_oi_change', 'pe_oi_change', 'pcr', 'source'];

    protected $casts = ['taken_at' => 'datetime', 'total_ce_oi' => 'integer', 'total_pe_oi' => 'integer', 'ce_oi_change' => 'integer', 'pe_oi_change' => 'integer', 'spot' => 'float', 'pcr' => 'float'];
}
