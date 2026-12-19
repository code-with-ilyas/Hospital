<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoctorSchedule extends Model
{
    /** Carbon dayOfWeek: 0 = Sunday … 6 = Saturday */
    public const DAYS = [
        1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday',
        5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday',
    ];

    protected $fillable = [
        'doctor_id', 'day_of_week', 'start_time', 'end_time',
        'slot_duration_minutes', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'day_of_week' => 'integer'];
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function dayName(): string
    {
        return self::DAYS[$this->day_of_week] ?? '—';
    }

    public function timeRange(): string
    {
        $fmt = fn ($t) => $t ? \Illuminate\Support\Carbon::parse($t)->format('g:i A') : '—';

        return $fmt($this->start_time).' – '.$fmt($this->end_time);
    }

    /** True when another active schedule for the same doctor/day overlaps this window. */
    public static function overlaps(int $doctorId, int $dayOfWeek, string $start, string $end, ?int $ignoreId = null): bool
    {
        return static::query()
            ->where('doctor_id', $doctorId)
            ->where('day_of_week', $dayOfWeek)
            ->where('is_active', true)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->exists();
    }
}
