<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Quote extends Model
{
    protected $fillable = ['text', 'author', 'meaning', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public static function random(): ?self
    {
        return static::where('is_active', true)->inRandomOrder()->first();
    }
}
