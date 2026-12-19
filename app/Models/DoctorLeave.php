<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoctorLeave extends Model
{
    public const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'];

    protected $fillable = [
        'doctor_id', 'from_date', 'to_date', 'reason', 'status', 'approved_by',
    ];

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date'];
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function covers($date): bool
    {
        $date = \Illuminate\Support\Carbon::parse($date)->toDateString();

        return $this->status === 'approved'
            && $this->from_date->toDateString() <= $date
            && $this->to_date->toDateString() >= $date;
    }
}
