<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Strategy extends Model
{
    protected $fillable = ['user_id', 'name', 'description', 'is_active', 'sort'];

    protected $casts = ['is_active' => 'boolean'];

    /** Predefined (admin) strategies. */
    public function scopeGlobal(Builder $q): Builder
    {
        return $q->whereNull('user_id');
    }

    /** Everything a user may pick: active predefined + their own. */
    public function scopeAvailableTo(Builder $q, User $user): Builder
    {
        return $q->where('is_active', true)
            ->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', $user->id))
            ->orderByRaw('CASE WHEN user_id IS NULL THEN 0 ELSE 1 END')->orderBy('sort')->orderBy('name');
    }
}
