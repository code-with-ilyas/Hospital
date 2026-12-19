<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LabTestParameter extends Model
{
    protected $fillable = ['lab_test_id', 'name', 'unit', 'is_numeric', 'critical_low', 'critical_high', 'sort_order'];

    protected function casts(): array
    {
        return ['is_numeric' => 'boolean', 'critical_low' => 'decimal:3', 'critical_high' => 'decimal:3'];
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(LabTest::class, 'lab_test_id');
    }

    public function ranges(): HasMany
    {
        return $this->hasMany(LabReferenceRange::class);
    }

    /**
     * The reference range that applies to this patient: exact gender beats
     * "any", and an age-bounded range containing the patient's age beats an
     * unbounded one.
     */
    public function referenceRangeFor(?Patient $patient): ?LabReferenceRange
    {
        $ranges = $this->relationLoaded('ranges') ? $this->ranges : $this->ranges()->get();
        if ($ranges->isEmpty()) {
            return null;
        }

        $gender = $patient?->gender;
        $age = $patient?->age;

        return $ranges->sortByDesc(function (LabReferenceRange $r) use ($gender, $age) {
            $score = 0;
            if ($gender && $r->gender === $gender) {
                $score += 4;
            } elseif ($r->gender === 'any') {
                $score += 1;
            } else {
                return -1; // wrong gender — never applies
            }
            if ($age !== null && $r->age_from !== null && $r->age_to !== null) {
                $score += ($age >= $r->age_from && $age <= $r->age_to) ? 2 : -10;
            }

            return $score;
        })->first(fn (LabReferenceRange $r) => ! $gender || $r->gender === $gender || $r->gender === 'any');
    }

    /**
     * Flag a numeric result against the patient's reference range.
     * Returns [flag, is_critical, range].
     */
    public function flagFor(?float $value, ?Patient $patient): array
    {
        $range = $this->referenceRangeFor($patient);
        if ($value === null || ! $this->is_numeric) {
            return ['none', false, $range];
        }

        if ($this->critical_low !== null && $value <= (float) $this->critical_low) {
            return ['critical_low', true, $range];
        }
        if ($this->critical_high !== null && $value >= (float) $this->critical_high) {
            return ['critical_high', true, $range];
        }
        if ($range) {
            if ($range->min_value !== null && $value < (float) $range->min_value) {
                return ['low', false, $range];
            }
            if ($range->max_value !== null && $value > (float) $range->max_value) {
                return ['high', false, $range];
            }
        }

        return ['normal', false, $range];
    }
}
