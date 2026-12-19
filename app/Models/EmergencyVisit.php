<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmergencyVisit extends Model
{
    public const TRIAGE = [
        'critical' => 'Critical',
        'urgent' => 'Urgent',
        'stable' => 'Stable',
    ];

    public const ARRIVAL_MODES = [
        'walk_in' => 'Walk-in',
        'ambulance' => 'Ambulance',
        'police' => 'Police',
    ];

    public const STATUSES = [
        'waiting' => 'Waiting',
        'in_treatment' => 'In Treatment',
        'admitted' => 'Admitted to IPD',
        'sent_to_opd' => 'Sent to OPD',
        'discharged' => 'Discharged',
        'transferred_out' => 'Transferred Out',
        'deceased' => 'Deceased',
    ];

    public const ACTIVE_STATUSES = ['waiting', 'in_treatment'];

    protected $fillable = [
        'visit_number', 'patient_id', 'arrived_at', 'arrival_mode', 'chief_complaint',
        'triage_level', 'status', 'outcome', 'er_doctor_id', 'admission_id', 'opd_visit_id',
        'age_approx', 'bp_systolic', 'bp_diastolic', 'temperature_f', 'pulse', 'spo2',
        'respiratory_rate', 'disposition_notes', 'disposed_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'arrived_at' => 'datetime',
            'disposed_at' => 'datetime',
            'temperature_f' => 'decimal:1',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (EmergencyVisit $visit) {
            if (empty($visit->visit_number)) {
                $visit->visit_number = static::nextVisitNumber();
            }
            if (empty($visit->created_by) && auth()->check()) {
                $visit->created_by = auth()->id();
            }
        });
    }

    public static function nextVisitNumber(): string
    {
        $last = static::where('visit_number', 'like', 'ER-%')
            ->orderByRaw('CAST(SUBSTR(visit_number, 4) AS UNSIGNED) DESC')
            ->value('visit_number');
        $next = $last ? ((int) substr($last, 3)) + 1 : 1;
        do {
            $candidate = 'ER-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('visit_number', $candidate)->exists());

        return $candidate;
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function triageLabel(): string
    {
        return self::TRIAGE[$this->triage_level] ?? $this->triage_level;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function triageBadgeClasses(): string
    {
        return [
            'critical' => 'bg-red-600 text-white ring-red-600',
            'urgent' => 'bg-orange-500 text-white ring-orange-500',
            'stable' => 'bg-emerald-600 text-white ring-emerald-600',
        ][$this->triage_level] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
    }

    public function triageDotClasses(): string
    {
        return [
            'critical' => 'bg-red-600',
            'urgent' => 'bg-orange-500',
            'stable' => 'bg-emerald-500',
        ][$this->triage_level] ?? 'bg-slate-400';
    }

    /** Live waiting time label, e.g. "12 min" / "1h 05m". */
    public function waitingLabel(): string
    {
        $end = $this->disposed_at ?? now();
        $minutes = max(0, (int) $this->arrived_at->diffInMinutes($end));
        if ($minutes < 60) {
            return $minutes.' min';
        }

        return intdiv($minutes, 60).'h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'m';
    }

    public function waitingMinutes(): int
    {
        return max(0, (int) $this->arrived_at->diffInMinutes(now()));
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function erDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'er_doctor_id');
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function opdVisit(): BelongsTo
    {
        return $this->belongsTo(OpdVisit::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(EmergencyNote::class)->orderBy('recorded_at')->orderBy('id');
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    /** Triage queue order: Critical first, then Urgent, then Stable; earliest arrival first. */
    public function scopeQueueOrder($query)
    {
        return $query->orderByRaw("CASE triage_level WHEN 'critical' THEN 0 WHEN 'urgent' THEN 1 ELSE 2 END")
            ->orderBy('arrived_at')->orderBy('id');
    }
}
