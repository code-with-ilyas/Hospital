<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A doctor's medication order on an admission (free-text medicine; the
 * pharmacy link arrives in Phase 4). Scheduled doses are generated as
 * MedicationAdministration (MAR) rows.
 */
class DoctorOrder extends Model
{
    public const FREQUENCIES = [
        'once' => 'Once (single dose)',
        'once_daily' => 'Once daily',
        'twice_daily' => 'Twice daily',
        'three_times' => 'Three times daily',
        'four_times' => 'Four times daily',
        'every_6h' => 'Every 6 hours',
        'every_8h' => 'Every 8 hours',
        'every_12h' => 'Every 12 hours',
        'sos' => 'SOS (as needed)',
    ];

    /** Doses per day for each frequency (MAR generation). */
    public const DOSES_PER_DAY = [
        'once' => 1, 'once_daily' => 1, 'twice_daily' => 2, 'three_times' => 3,
        'four_times' => 4, 'every_6h' => 4, 'every_8h' => 3, 'every_12h' => 2, 'sos' => 1,
    ];

    public const STATUSES = ['active' => 'Active', 'stopped' => 'Stopped', 'completed' => 'Completed'];

    protected $fillable = [
        'admission_id', 'doctor_id', 'ordered_by', 'medicine', 'dose', 'frequency',
        'instructions', 'start_at', 'end_at', 'status',
    ];

    protected function casts(): array
    {
        return ['start_at' => 'datetime', 'end_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (DoctorOrder $order) {
            $order->start_at ??= now();
            if (empty($order->ordered_by) && auth()->check()) {
                $order->ordered_by = auth()->id();
            }
        });
    }

    public function frequencyLabel(): string
    {
        return self::FREQUENCIES[$this->frequency] ?? $this->frequency;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /**
     * Generate MAR dose rows for the next $days days from start_at.
     * 'once'/'sos' generate a single dose.
     */
    public function generateDoses(int $days = 3): int
    {
        $perDay = self::DOSES_PER_DAY[$this->frequency] ?? 1;
        $total = in_array($this->frequency, ['once', 'sos'], true) ? 1 : $perDay * $days;
        $intervalHours = $perDay > 0 ? 24 / $perDay : 24;
        $start = Carbon::parse($this->start_at);
        $created = 0;

        for ($i = 0; $i < $total; $i++) {
            $scheduled = $start->copy()->addMinutes((int) round($intervalHours * 60 * $i));
            if ($this->end_at && $scheduled->gt($this->end_at)) {
                break;
            }
            $this->administrations()->create([
                'admission_id' => $this->admission_id,
                'scheduled_at' => $scheduled,
                'status' => 'scheduled',
            ]);
            $created++;
        }

        return $created;
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function orderedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    public function administrations(): HasMany
    {
        return $this->hasMany(MedicationAdministration::class)->orderBy('scheduled_at')->orderBy('id');
    }
}
