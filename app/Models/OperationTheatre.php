<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OperationTheatre extends Model
{
    public const STATUSES = ['active' => 'Active', 'maintenance' => 'Under Maintenance'];

    protected $fillable = ['name', 'type', 'status'];

    public function surgeries(): HasMany
    {
        return $this->hasMany(Surgery::class)->orderBy('scheduled_at');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
