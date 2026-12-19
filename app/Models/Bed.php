<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Bed extends Model
{
    public const TYPES = [
        'general' => 'General',
        'semi_private' => 'Semi-Private',
        'private' => 'Private',
        'icu' => 'ICU',
        'ventilator' => 'Ventilator',
        'paediatric' => 'Paediatric',
        'other' => 'Other',
    ];

    public const STATUSES = [
        'available' => 'Available',
        'occupied' => 'Occupied',
        'reserved' => 'Reserved',
        'cleaning' => 'Cleaning',
        'maintenance' => 'Maintenance',
    ];

    protected $fillable = [
        'ward_id', 'bed_number', 'bed_type', 'status', 'daily_charge', 'notes', 'is_active',
    ];

    protected function casts(): array
    {
        return ['daily_charge' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }

    public function admissions(): HasMany
    {
        return $this->hasMany(Admission::class)->latest('admitted_at');
    }

    /** The admission currently holding this bed (active_bed_key set), if any. */
    public function activeAdmission(): HasOne
    {
        return $this->hasOne(Admission::class)->whereNotNull('active_bed_key');
    }

    public function scopeAvailable($query)
    {
        return $query->where('status', 'available')->where('is_active', true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->bed_type] ?? $this->bed_type;
    }

    /** Effective daily charge: bed override, else the ward rate (billed in Phase 5). */
    public function effectiveDailyCharge(): float
    {
        return (float) ($this->daily_charge ?? $this->ward?->daily_charge ?? 0);
    }

    public function label(): string
    {
        return ($this->ward?->name ? $this->ward->name.' · ' : '').'Bed '.$this->bed_number;
    }
}
