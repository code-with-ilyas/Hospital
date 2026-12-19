<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Admission extends Model
{
    public const TYPES = [
        'elective' => 'Elective',
        'emergency' => 'Emergency',
        'transfer_in' => 'Transfer-In',
    ];

    public const SOURCES = [
        'opd' => 'OPD',
        'emergency' => 'Emergency',
        'direct' => 'Direct',
    ];

    public const STATUSES = [
        'admitted' => 'Admitted',
        'under_observation' => 'Under Observation',
        'under_treatment' => 'Under Treatment',
        'discharge_planned' => 'Discharge Planned',
        'discharged' => 'Discharged',
        'transferred' => 'Transferred Out',
        'deceased' => 'Deceased',
        'absconded' => 'Absconded',
        'cancelled' => 'Cancelled',
    ];

    /** Statuses that hold the bed + the patient's single active admission. */
    public const ACTIVE_STATUSES = ['admitted', 'under_observation', 'under_treatment', 'discharge_planned'];

    /** Final outcomes a discharge can record. */
    public const OUTCOMES = ['discharged', 'transferred', 'deceased', 'absconded'];

    public const DISCHARGE_CONDITIONS = [
        'stable' => 'Stable',
        'improved' => 'Improved',
        'referred' => 'Referred',
        'critical' => 'Critical',
        'deceased' => 'Deceased',
    ];

    protected $fillable = [
        'admission_number', 'patient_id', 'doctor_id', 'department_id', 'ward_id', 'bed_id',
        'opd_visit_id', 'emergency_visit_id', 'admitted_at', 'admission_type', 'source', 'diagnosis', 'reason',
        'attendant_name', 'attendant_phone', 'attendant_relation', 'expected_discharge_at',
        'deposit_amount', 'deposit_method', 'status', 'active_bed_key', 'active_patient_key',
        'discharged_at', 'discharge_summary', 'discharge_condition', 'follow_up_date',
        'discharged_by', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'admitted_at' => 'datetime',
            'discharged_at' => 'datetime',
            'expected_discharge_at' => 'date',
            'follow_up_date' => 'date',
            'deposit_amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Admission $admission) {
            if (empty($admission->admission_number)) {
                $admission->admission_number = static::nextAdmissionNumber();
            }
            if (empty($admission->created_by) && auth()->check()) {
                $admission->created_by = auth()->id();
            }
        });

        static::saving(function (Admission $admission) {
            $admission->active_bed_key = $admission->computeActiveBedKey();
            $admission->active_patient_key = $admission->computeActivePatientKey();
        });
    }

    /** Sequential, DB-unique admission number: ADM-000001, ADM-000002, … */
    public static function nextAdmissionNumber(): string
    {
        $last = static::where('admission_number', 'like', 'ADM-%')
            ->orderByRaw('CAST(SUBSTR(admission_number, 5) AS UNSIGNED) DESC')
            ->value('admission_number');

        $next = $last ? ((int) substr($last, 4)) + 1 : 1;

        do {
            $candidate = 'ADM-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('admission_number', $candidate)->exists());

        return $candidate;
    }

    public function computeActiveBedKey(): ?string
    {
        return $this->isActive() && $this->bed_id ? 'bed:'.$this->bed_id : null;
    }

    public function computeActivePatientKey(): ?string
    {
        return $this->isActive() ? 'patient:'.$this->patient_id : null;
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Preview status colors: Admitted blue, Observation amber, Discharge Planned green… */
    public function statusBadgeClasses(): string
    {
        return [
            'admitted' => 'bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700',
            'under_observation' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
            'under_treatment' => 'bg-purple-50 text-purple-700 ring-purple-100 dark:bg-purple-950/40 dark:text-purple-300 dark:ring-purple-900',
            'discharge_planned' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
            'discharged' => 'bg-tealmed-50 text-tealmed-700 ring-tealmed-100 dark:bg-tealmed-950/40 dark:text-tealmed-300 dark:ring-tealmed-900',
            'transferred' => 'bg-slate-100 text-slate-600 ring-slate-200 dark:bg-navy-800 dark:text-slate-300 dark:ring-navy-700',
            'deceased' => 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
            'absconded' => 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
            'cancelled' => 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-navy-800 dark:text-slate-400 dark:ring-navy-700',
        ][$this->status] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
    }

    /** Day N of stay (admission day = Day 1), frozen at discharge. */
    public function dayOfStay(): int
    {
        $end = $this->discharged_at ?? now();

        return max(1, Carbon::parse($this->admitted_at)->startOfDay()->diffInDays(Carbon::parse($end)->startOfDay()) + 1);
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

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }

    public function bed(): BelongsTo
    {
        return $this->belongsTo(Bed::class);
    }

    public function opdVisit(): BelongsTo
    {
        return $this->belongsTo(OpdVisit::class);
    }

    public function bedTransfers(): HasMany
    {
        return $this->hasMany(BedTransfer::class)->orderBy('transferred_at')->orderBy('id');
    }

    public function emergencyVisit(): BelongsTo
    {
        return $this->belongsTo(EmergencyVisit::class);
    }

    public function vitals(): HasMany
    {
        return $this->hasMany(NursingVital::class)->orderBy('recorded_at')->orderBy('id');
    }

    public function latestVital()
    {
        return $this->hasOne(NursingVital::class)->latest('recorded_at')->latest('id');
    }

    public function nursingNotes(): HasMany
    {
        return $this->hasMany(NursingNote::class)->orderByDesc('recorded_at')->orderByDesc('id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(DoctorOrder::class)->latest('start_at')->latest('id');
    }

    public function administrations(): HasMany
    {
        return $this->hasMany(MedicationAdministration::class)->orderBy('scheduled_at')->orderBy('id');
    }

    public function intakeOutputs(): HasMany
    {
        return $this->hasMany(IntakeOutputRecord::class)->orderByDesc('recorded_at')->orderByDesc('id');
    }

    public function progressNotes(): HasMany
    {
        return $this->hasMany(ProgressNote::class)->orderByDesc('recorded_at')->orderByDesc('id');
    }

    public function handovers(): HasMany
    {
        return $this->hasMany(ShiftHandover::class)->orderByDesc('recorded_at')->orderByDesc('id');
    }

    /** Phase 4A: lab orders placed during this admission. */
    public function labOrders(): HasMany
    {
        return $this->hasMany(LabOrder::class)->latest('ordered_at')->latest('id');
    }

    /** Phase 4B: radiology studies requested during this admission. */
    public function radiologyStudies(): HasMany
    {
        return $this->hasMany(RadiologyStudy::class)->latest('id');
    }

    /** Phase 4B: surgeries booked for / completed into this admission. */
    public function surgeries(): HasMany
    {
        return $this->hasMany(Surgery::class)->latest('scheduled_at')->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function dischargedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discharged_by');
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    /** Live search: patient name / MR / phone, admission number, bed number, ward. */
    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(function ($q) use ($term) {
            $q->where('admission_number', 'like', "%{$term}%")
                ->orWhereHas('patient', fn ($p) => $p->where('full_name', 'like', "%{$term}%")
                    ->orWhere('mr_number', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%"))
                ->orWhereHas('bed', fn ($b) => $b->where('bed_number', 'like', "%{$term}%"))
                ->orWhereHas('ward', fn ($w) => $w->where('name', 'like', "%{$term}%"));
        });
    }
}
