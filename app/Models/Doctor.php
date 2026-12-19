<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Support\PublicImage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class Doctor extends Model
{
    protected $fillable = [
        'user_id', 'department_id', 'name', 'specialization', 'qualifications',
        'photo', 'consultation_fee', 'commission_percent', 'experience_years', 'bio',
        'is_featured', 'is_available', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'consultation_fee' => 'decimal:2',
            'commission_percent' => 'decimal:2',
            'is_featured' => 'boolean',
            'is_available' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Phase 5B: linked HR employee record (salary / payslips). */
    public function employee(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(HrEmployee::class);
    }

    public function photoUrl(): ?string
    {
        return PublicImage::url($this->photo);
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name));
        $initials = '';
        foreach (array_slice($parts, 0, 2) as $p) {
            $initials .= mb_strtoupper(mb_substr($p, 0, 1));
        }

        return $initials ?: 'DR';
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(DoctorSchedule::class);
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(DoctorLeave::class)->latest('from_date');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(DoctorAttendance::class)->latest('date');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class)->latest('date')->latest('slot_start');
    }

    public function opdVisits(): HasMany
    {
        return $this->hasMany(OpdVisit::class)->latest('visit_date')->latest('id');
    }

    public function isOnApprovedLeave($date = null): bool
    {
        if (! Schema::hasTable('doctor_leaves')) {
            return false;
        }

        $date = Carbon::parse($date ?? now())->toDateString();

        return $this->leaves()
            ->where('status', 'approved')
            ->whereDate('from_date', '<=', $date)
            ->whereDate('to_date', '>=', $date)
            ->exists();
    }

    public function isScheduledOn($date = null): bool
    {
        if (! Schema::hasTable('doctor_schedules')) {
            return false;
        }

        return $this->schedules()
            ->where('is_active', true)
            ->where('day_of_week', Carbon::parse($date ?? now())->dayOfWeek)
            ->exists();
    }

    /**
     * Available on a date = active doctor, scheduled that weekday,
     * not on approved leave, and not marked absent / on leave in attendance.
     */
    public function isAvailableOn($date = null): bool
    {
        if (! $this->is_active || ! $this->isScheduledOn($date) || $this->isOnApprovedLeave($date)) {
            return false;
        }

        if (Schema::hasTable('doctor_attendances')) {
            $attendance = $this->attendances()
                ->whereDate('date', Carbon::parse($date ?? now())->toDateString())
                ->first();
            if ($attendance && in_array($attendance->status, ['absent', 'leave'], true)) {
                return false;
            }
        }

        return true;
    }

    /** Count of doctors available today (dashboard KPI). */
    public static function availableTodayCount(): int
    {
        if (! Schema::hasTable('doctor_schedules')) {
            return static::active()->where('is_available', true)->count();
        }

        $today = now()->toDateString();
        $dayOfWeek = now()->dayOfWeek;

        return static::active()
            ->whereHas('schedules', fn ($q) => $q->where('is_active', true)->where('day_of_week', $dayOfWeek))
            ->whereDoesntHave('leaves', fn ($q) => $q->where('status', 'approved')
                ->whereDate('from_date', '<=', $today)->whereDate('to_date', '>=', $today))
            ->whereDoesntHave('attendances', fn ($q) => $q->whereDate('date', $today)
                ->whereIn('status', ['absent', 'leave']))
            ->count();
    }
}
