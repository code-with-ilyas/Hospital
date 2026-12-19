<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrLeaveRequest extends Model
{
    protected $table = 'hr_leave_requests';

    public const TYPES = ['casual' => 'Casual', 'sick' => 'Sick', 'annual' => 'Annual'];

    public const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];

    protected $fillable = ['employee_id', 'leave_type', 'from_date', 'to_date', 'days', 'reason', 'status', 'decided_by', 'decided_at', 'decision_notes', 'created_by'];

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date', 'decided_at' => 'datetime', 'days' => 'integer'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->leave_type] ?? $this->leave_type;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadgeClasses(): string
    {
        return ['pending' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300', 'approved' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300', 'rejected' => 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300', 'cancelled' => 'bg-slate-100 text-slate-600 ring-slate-200 dark:bg-navy-800 dark:text-slate-300'][$this->status] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
    }

    public function datesLabel(): string
    {
        return $this->from_date->format('d-m-Y').' → '.$this->to_date->format('d-m-Y').' ('.$this->days.'d)';
    }

    public function scopeSearch($q, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $q;
        }

return $q->where(fn ($x) => $x->where('reason', 'like', "%{$term}%")->orWhereHas('employee', fn ($e) => $e->search($term)));
    }
}
