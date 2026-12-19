<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvStore extends Model
{
    protected $table = 'inv_stores';

    protected $fillable = ['name', 'code', 'location', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function balances(): HasMany
    {
        return $this->hasMany(InvStockBalance::class, 'store_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true)->orderBy('name');
    }
}
