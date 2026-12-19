<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AmbulanceFuelLog extends Model
{
    protected $fillable = [
        'ambulance_id', 'fuel_date', 'litres', 'cost_paisa', 'odometer_km', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return ['fuel_date' => 'date', 'litres' => 'decimal:2', 'cost_paisa' => 'integer', 'odometer_km' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (AmbulanceFuelLog $log) {
            if (empty($log->created_by) && auth()->check()) {
                $log->created_by = auth()->id();
            }
        });
    }

    public function ambulance(): BelongsTo
    {
        return $this->belongsTo(Ambulance::class);
    }

    public function costLabel(): string
    {
        return Money::pkr((int) $this->cost_paisa);
    }
}
