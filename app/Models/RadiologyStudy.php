<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A radiology study: requested → scheduled → performed → report writing →
 * VERIFIED (Radiologist only). Unverified reports and images are invisible
 * to doctors/patients at query level (scopeVisibleTo) and at the image
 * route — mirroring the Phase 4A verified-only lab rule.
 *
 * PACS-ready: study_number is the human Study UID (RAD-000001) and
 * dicom_uid is a DICOM UID-style identifier a future PACS can join on.
 */
class RadiologyStudy extends Model
{
    public const SOURCES = ['opd' => 'OPD', 'ipd' => 'IPD (Ward)', 'direct' => 'Direct Request'];

    public const PRIORITIES = ['routine' => 'Routine', 'urgent' => 'Urgent'];

    public const STATUSES = [
        'requested' => 'Requested',
        'scheduled' => 'Scheduled',
        'performed' => 'Performed — Awaiting Report',
        'report_writing' => 'Report Writing',
        'verified' => 'Verified',
        'cancelled' => 'Cancelled',
    ];

    /** Statuses that occupy a room slot for conflict checks. */
    public const SLOT_STATUSES = ['scheduled', 'performed', 'report_writing', 'verified'];

    protected $fillable = [
        'study_number', 'dicom_uid', 'patient_id', 'doctor_id', 'ordered_by',
        'radiology_investigation_id', 'source', 'opd_visit_id', 'admission_id',
        'priority', 'clinical_indication', 'room', 'scheduled_at',
        'duration_minutes', 'status', 'performed_at', 'performed_by',
        'price_paisa', 'notes',
    ];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'performed_at' => 'datetime', 'price_paisa' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (RadiologyStudy $study) {
            if (empty($study->study_number)) {
                $study->study_number = static::nextStudyNumber();
            }
            if (empty($study->dicom_uid)) {
                $study->dicom_uid = static::makeDicomUid($study->study_number);
            }
            if (empty($study->ordered_by) && auth()->check()) {
                $study->ordered_by = auth()->id();
            }
        });
    }

    public static function nextStudyNumber(): string
    {
        $last = static::where('study_number', 'like', 'RAD-%')
            ->orderByRaw('CAST(SUBSTR(study_number, 5) AS UNSIGNED) DESC')->value('study_number');
        $next = $last ? ((int) substr($last, 4)) + 1 : 1;
        do {
            $candidate = 'RAD-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('study_number', $candidate)->exists());

        return $candidate;
    }

    /** DICOM UID-style identifier: org root + study sequence + random suffix. */
    public static function makeDicomUid(string $studyNumber): string
    {
        $seq = (int) preg_replace('/\D/', '', $studyNumber);

        return '1.2.826.0.1.3680043.9.'.$seq.'.'.now()->format('YmdHis').'.'.random_int(100, 999);
    }

    public function investigation(): BelongsTo
    {
        return $this->belongsTo(RadiologyInvestigation::class, 'radiology_investigation_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function orderedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function opdVisit(): BelongsTo
    {
        return $this->belongsTo(OpdVisit::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(RadiologyImage::class)->orderBy('id');
    }

    public function report(): HasOne
    {
        return $this->hasOne(RadiologyReport::class);
    }

    public function isVerified(): bool
    {
        return $this->status === 'verified';
    }

    public function scheduledEnd(): ?Carbon
    {
        return $this->scheduled_at?->copy()->addMinutes((int) $this->duration_minutes);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadgeClasses(): string
    {
        return [
            'requested' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
            'scheduled' => 'bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700',
            'performed' => 'bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700',
            'report_writing' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
            'verified' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
            'cancelled' => 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-navy-800 dark:text-slate-400 dark:ring-navy-700',
        ][$this->status] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
    }

    public function priceLabel(): string
    {
        return Money::format((int) $this->price_paisa);
    }

    /**
     * Verified-only rule at query level: radiology staff (schedule /
     * perform / report / verify) see every study; everyone else (doctors,
     * reception viewing) sees only VERIFIED studies.
     */
    public function scopeVisibleTo($query, User $user)
    {
        if ($user->canAny(['radiology.schedule', 'radiology.perform', 'radiology.report', 'radiology.verify'])) {
            return $query;
        }

        return $query->where('status', 'verified');
    }

    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('study_number', 'like', "%{$term}%")
            ->orWhereHas('patient', fn ($p) => $p->where('full_name', 'like', "%{$term}%")
                ->orWhere('mr_number', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%"))
            ->orWhereHas('investigation', fn ($i) => $i->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%"))
            ->orWhere('room', 'like', "%{$term}%"));
    }
}
