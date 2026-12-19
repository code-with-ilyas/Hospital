<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One vitals reading. Readings are immutable: there are no update/delete
 * routes — a correction is recorded as a new reading (hospital record safety).
 */
class NursingVital extends Model
{
    /** Hours after which a patient with no fresh vitals is flagged overdue. */
    public const OVERDUE_HOURS = 4;

    protected $fillable = [
        'admission_id', 'recorded_by', 'recorded_at', 'bp_systolic', 'bp_diastolic',
        'temperature_f', 'pulse', 'spo2', 'respiratory_rate', 'weight_kg', 'pain_score',
        'blood_sugar', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
            'temperature_f' => 'decimal:1',
            'weight_kg' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (NursingVital $vital) {
            $vital->recorded_at ??= now();
            if (empty($vital->recorded_by) && auth()->check()) {
                $vital->recorded_by = auth()->id();
            }
        });
    }

    /** Field names whose value is outside the normal range (highlighted orange). */
    public function abnormalFields(): array
    {
        $bad = [];
        if ($this->bp_systolic !== null && ($this->bp_systolic >= 140 || $this->bp_systolic < 90)) {
            $bad[] = 'bp_systolic';
        }
        if ($this->bp_diastolic !== null && ($this->bp_diastolic >= 90 || $this->bp_diastolic < 60)) {
            $bad[] = 'bp_diastolic';
        }
        if ($this->temperature_f !== null && ((float) $this->temperature_f >= 100.4 || (float) $this->temperature_f < 97.0)) {
            $bad[] = 'temperature_f';
        }
        if ($this->pulse !== null && ($this->pulse > 100 || $this->pulse < 60)) {
            $bad[] = 'pulse';
        }
        if ($this->spo2 !== null && $this->spo2 < 95) {
            $bad[] = 'spo2';
        }
        if ($this->respiratory_rate !== null && ($this->respiratory_rate > 20 || $this->respiratory_rate < 12)) {
            $bad[] = 'respiratory_rate';
        }
        if ($this->pain_score !== null && $this->pain_score >= 7) {
            $bad[] = 'pain_score';
        }
        if ($this->blood_sugar !== null && ($this->blood_sugar > 200 || $this->blood_sugar < 70)) {
            $bad[] = 'blood_sugar';
        }

        return $bad;
    }

    public function isAbnormal(string $field): bool
    {
        return in_array($field, $this->abnormalFields(), true);
    }

    public function hasAbnormal(): bool
    {
        return $this->abnormalFields() !== [];
    }

    public function bpLabel(): ?string
    {
        return $this->bp_systolic && $this->bp_diastolic ? "{$this->bp_systolic}/{$this->bp_diastolic}" : null;
    }

    /** True when this admission has no vitals reading within the last 4 hours. */
    public static function isOverdueFor(Admission $admission): bool
    {
        if (! $admission->isActive()) {
            return false;
        }
        // Phase 8 N+1 fix: reuse the eager-loaded latestVital relation when
        // present instead of one MAX() query per admission on ward lists.
        $latest = $admission->relationLoaded('latestVital')
            ? $admission->latestVital?->recorded_at
            : static::where('admission_id', $admission->id)->max('recorded_at');
        if ($latest === null) {
            return true;
        }

        return \Illuminate\Support\Carbon::parse($latest)->lt(now()->subHours(self::OVERDUE_HOURS));
    }

    /** Active admissions whose vitals are overdue (dashboard / ward-view badge). */
    public static function overdueAdmissions()
    {
        $cutoff = now()->subHours(self::OVERDUE_HOURS);

        return Admission::active()
            ->whereDoesntHave('vitals', fn ($q) => $q->where('recorded_at', '>=', $cutoff))
            ->with(['patient', 'ward', 'bed', 'doctor'])
            ->orderBy('admitted_at')
            ->get();
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
