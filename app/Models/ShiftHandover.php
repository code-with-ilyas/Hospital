<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Basic shift handover note — per admission or per ward. */
class ShiftHandover extends Model
{
    protected $fillable = ['ward_id', 'admission_id', 'recorded_by', 'recorded_at', 'shift', 'note'];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (ShiftHandover $handover) {
            $handover->recorded_at ??= now();
            if (empty($handover->recorded_by) && auth()->check()) {
                $handover->recorded_by = auth()->id();
            }
        });
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
