<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NewsSource extends Model
{
    protected $fillable = ['name', 'url', 'category', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
