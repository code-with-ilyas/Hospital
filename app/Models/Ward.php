<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ward extends Model
{
    public const TYPES = [
        'general' => 'General',
        'private' => 'Private',
        'icu' => 'ICU',
        'hdu' => 'HDU',
        'emergency' => 'Emergency',
        'ot_recovery' => 'OT Recovery',
        'paeds' => 'Paeds',
        'other' => 'Other',
    ];

    protected $fillable = [
        'name', 'type', 'floor', 'daily_charge', 'description', 'is_active',
    ];

    protected function casts(): array
    {
        return ['daily_charge' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function beds(): HasMany
    {
        return $this->hasMany(Bed::class)->orderBy('bed_number');
    }

    public function admissions(): HasMany
    {
        return $this->hasMany(Admission::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** Capacity is always derived from real beds, never typed by hand. */
    public function capacity(): int
    {
        return $this->beds_count ?? $this->beds()->count();
    }

    public function occupiedCount(): int
    {
        return $this->beds()->where('status', 'occupied')->count();
    }

    public function availableCount(): int
    {
        return $this->beds()->where('status', 'available')->where('is_active', true)->count();
    }
}
