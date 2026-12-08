<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Heavyweight extends Model
{
    protected $fillable = ['symbol', 'name', 'weight', 'sort', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'weight' => 'float'];
}
