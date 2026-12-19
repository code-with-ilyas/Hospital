<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class Appointment extends Model
{
    public const TYPES = [
        'consultation' => 'Consultation',
        'follow_up' => 'Follow-up',
        'procedure' => 'Procedure',
        'review' => 'Review',
    ];

    public const STATUSES = [
        'scheduled' => 'Scheduled',
        'confirmed' => 'Confirmed',
        'checked_in' => 'Checked In',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'no_show' => 'No Show',
    ];

    /** Statuses that hold the slot (active_slot_key set). */
    public const ACTIVE_STATUSES = ['scheduled', 'confirmed', 'checked_in'];

    protected $fillable = [
        'patient_id', 'doctor_id', 'department_id', 'date', 'slot_start', 'slot_end',
        'type', 'fee', 'status', 'active_slot_key', 'notes', 'cancelled_reason',
        'rescheduled_from_id', 'created_by',
    ];

    protected function casts(): array
    {
        return ['date' => 'date', 'fee' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::saving(function (Appointment $appointment) {
            $appointment->active_slot_key = $appointment->computeActiveSlotKey();
            if (empty($appointment->created_by) && auth()->check()) {
                $appointment->created_by = auth()->id();
            }
        });
    }

    public function computeActiveSlotKey(): ?string
    {
        if (! in_array($this->status, self::ACTIVE_STATUSES, true)) {
            return null;
        }

        $date = Carbon::parse($this->date)->toDateString();
        $start = Carbon::parse($this->slot_start)->format('H:i:s');

        return "{$this->doctor_id}|{$date}|{$start}";
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function slotLabel(): string
    {
        return Carbon::parse($this->slot_start)->format('g:i A').' – '.Carbon::parse($this->slot_end)->format('g:i A');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function rescheduledFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rescheduled_from_id');
    }

    public function opdVisit(): HasOne
    {
        return $this->hasOne(OpdVisit::class);
    }

    public function scopeForDate($query, $date)
    {
        return $query->whereDate('date', Carbon::parse($date)->toDateString());
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES);
    }
}
