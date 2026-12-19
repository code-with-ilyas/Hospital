<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoctorAttendance extends Model
{
    public const STATUSES = [
        'present' => 'Present', 'absent' => 'Absent',
        'late' => 'Late', 'leave' => 'On Leave',
    ];

    protected $fillable = [
        'doctor_id', 'date', 'check_in', 'check_out', 'status',
    ];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }
}
