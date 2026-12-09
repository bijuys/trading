<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IndexConstituent extends Model
{
    protected $fillable = ['symbol', 'name', 'sector', 'weight', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'weight' => 'float'];
}
