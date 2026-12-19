<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentWaitlist extends Model
{
    public const STATUSES = [
        'waiting' => 'Waiting',
        'notified' => 'Notified',
        'booked' => 'Booked',
        'cancelled' => 'Cancelled',
    ];

    protected $table = 'appointment_waitlist';

    protected $fillable = [
        'patient_id', 'doctor_id', 'department_id', 'preferred_date',
        'preferred_slot_start', 'note', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return ['preferred_date' => 'date'];
    }

    protected static function booted(): void
    {
        static::creating(function (AppointmentWaitlist $entry) {
            if (empty($entry->created_by) && auth()->check()) {
                $entry->created_by = auth()->id();
            }
        });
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
}
