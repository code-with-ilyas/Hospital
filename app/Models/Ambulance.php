<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Ambulance extends Model
{
    public const TYPES = [
        'bls' => 'Basic Life Support (BLS)',
        'als' => 'Advanced Life Support (ALS)',
        'transport' => 'Patient Transport',
        'neonatal' => 'Neonatal',
    ];

    public const STATUSES = [
        'available' => 'Available',
        'on_trip' => 'On Trip',
        'maintenance' => 'Maintenance',
    ];

    protected $fillable = [
        'code', 'plate_number', 'type', 'status', 'driver_employee_id', 'paramedic_employee_id',
        'fuel_notes', 'oxygen_notes', 'notes', 'is_active', 'created_by',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (Ambulance $ambulance) {
            if (empty($ambulance->created_by) && auth()->check()) {
                $ambulance->created_by = auth()->id();
            }
        });
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'driver_employee_id');
    }

    public function paramedic(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'paramedic_employee_id');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(AmbulanceTrip::class)->latest('call_at');
    }

    public function activeTrip(): HasOne
    {
        return $this->hasOne(AmbulanceTrip::class)->whereNotNull('active_ambulance_key');
    }

    public function maintenances(): HasMany
    {
        return $this->hasMany(AmbulanceMaintenance::class)->latest('from_date');
    }

    public function openMaintenance(): HasOne
    {
        return $this->hasOne(AmbulanceMaintenance::class)->whereNull('marked_fit_at')->latest('from_date');
    }

    public function fuelLogs(): HasMany
    {
        return $this->hasMany(AmbulanceFuelLog::class)->latest('fuel_date');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadgeClasses(): string
    {
        return [
            'available' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
            'on_trip' => 'bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700',
            'maintenance' => 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
        ][$this->status] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
    }

    public function isDispatchable(): bool
    {
        return $this->is_active && $this->status === 'available';
    }

    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('code', 'like', "%{$term}%")
            ->orWhere('plate_number', 'like', "%{$term}%"));
    }
}
