<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LabReferenceRange extends Model
{
    protected $fillable = ['lab_test_parameter_id', 'gender', 'age_from', 'age_to', 'min_value', 'max_value', 'unit'];

    protected function casts(): array
    {
        return ['min_value' => 'decimal:3', 'max_value' => 'decimal:3'];
    }

    public function parameter(): BelongsTo
    {
        return $this->belongsTo(LabTestParameter::class, 'lab_test_parameter_id');
    }

    public function rangeLabel(): string
    {
        $fmt = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
        $label = $fmt($this->min_value).' – '.$fmt($this->max_value);
        if ($this->unit) {
            $label .= ' '.$this->unit;
        }

        return $label;
    }

    public function appliesLabel(): string
    {
        $gender = ['male' => 'Male', 'female' => 'Female', 'any' => 'All'][$this->gender] ?? 'All';
        if ($this->age_from !== null || $this->age_to !== null) {
            $gender .= ', '.($this->age_from ?? 0).'–'.($this->age_to ?? '∞').' yrs';
        }

        return $gender;
    }
}
