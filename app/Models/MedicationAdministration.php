<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One scheduled dose on the Medication Administration Record (MAR). */
class MedicationAdministration extends Model
{
    public const STATUSES = [
        'scheduled' => 'Scheduled',
        'given' => 'Given',
        'missed' => 'Missed',
    ];

    protected $fillable = [
        'doctor_order_id', 'admission_id', 'scheduled_at', 'status', 'given_at',
        'administered_by', 'notes',
    ];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'given_at' => 'datetime'];
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadgeClasses(): string
    {
        return [
            'scheduled' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
            'given' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
            'missed' => 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
        ][$this->status] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(DoctorOrder::class, 'doctor_order_id');
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function administeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'administered_by');
    }
}
