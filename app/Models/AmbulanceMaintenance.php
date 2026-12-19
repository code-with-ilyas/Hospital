<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AmbulanceMaintenance extends Model
{
    protected $fillable = [
        'ambulance_id', 'description', 'from_date', 'expected_back_date',
        'cost_paisa', 'marked_fit_by', 'marked_fit_at', 'created_by',
    ];

    protected function casts(): array
    {
        return ['from_date' => 'date', 'expected_back_date' => 'date', 'marked_fit_at' => 'datetime', 'cost_paisa' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (AmbulanceMaintenance $record) {
            if (empty($record->created_by) && auth()->check()) {
                $record->created_by = auth()->id();
            }
        });
    }

    public function ambulance(): BelongsTo
    {
        return $this->belongsTo(Ambulance::class);
    }

    public function markedFitBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_fit_by');
    }

    public function isOpen(): bool
    {
        return $this->marked_fit_at === null;
    }

    public function costLabel(): string
    {
        return Money::pkr((int) $this->cost_paisa);
    }
}
