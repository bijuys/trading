<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TweetHandle extends Model
{
    protected $fillable = ['handle', 'display_name', 'is_active', 'sort'];

    protected $casts = ['is_active' => 'boolean'];
}
