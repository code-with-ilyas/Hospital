<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LabResult extends Model
{
    public const FLAGS = [
        'normal' => 'Normal',
        'high' => 'HIGH',
        'low' => 'LOW',
        'critical_high' => 'CRITICAL HIGH',
        'critical_low' => 'CRITICAL LOW',
        'abnormal' => 'Abnormal',
        'none' => '—',
    ];

    protected $fillable = [
        'lab_order_item_id', 'lab_test_parameter_id', 'parameter_name', 'value',
        'numeric_value', 'unit', 'reference_min', 'reference_max', 'flag',
        'is_critical', 'entered_by',
    ];

    protected function casts(): array
    {
        return [
            'numeric_value' => 'decimal:3', 'reference_min' => 'decimal:3',
            'reference_max' => 'decimal:3', 'is_critical' => 'boolean',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(LabOrderItem::class, 'lab_order_item_id');
    }

    public function parameter(): BelongsTo
    {
        return $this->belongsTo(LabTestParameter::class, 'lab_test_parameter_id');
    }

    public function isAbnormal(): bool
    {
        return in_array($this->flag, ['high', 'low', 'critical_high', 'critical_low', 'abnormal'], true);
    }

    public function flagLabel(): string
    {
        return self::FLAGS[$this->flag] ?? $this->flag;
    }

    public function flagBadgeClasses(): string
    {
        return match ($this->flag) {
            'critical_high', 'critical_low' => 'bg-red-600 text-white ring-red-600',
            'high', 'low', 'abnormal' => 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
            'normal' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
            default => 'bg-slate-100 text-slate-500 ring-slate-200',
        };
    }

    public function referenceLabel(): string
    {
        if ($this->reference_min === null && $this->reference_max === null) {
            return '—';
        }
        $fmt = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');

        return $fmt($this->reference_min).' – '.$fmt($this->reference_max).($this->unit ? ' '.$this->unit : '');
    }
}
