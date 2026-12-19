<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A scheduled surgery. Scheduling uses free time + expected duration
 * (Phase 4 plan decision #4); SurgeryService prevents theatre and
 * surgeon/anaesthetist double-booking inside a transaction. A surgery
 * cannot start until its pre-op checklist is complete.
 */
class Surgery extends Model
{
    public const TYPES = ['elective' => 'Elective', 'emergency' => 'Emergency'];

    public const STATUSES = [
        'scheduled' => 'Scheduled',
        'in_progress' => 'In Surgery',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'postponed' => 'Postponed',
    ];

    /** Statuses that occupy the theatre slot (cancelled/completed free it). */
    public const BLOCKING_STATUSES = ['scheduled', 'in_progress'];

    /** Pre-op checklist: key => label. All must be ticked before start. */
    public const CHECKLIST = [
        'consent_signed' => 'Consent signed',
        'fasting_confirmed' => 'Fasting confirmed (NPO 6 hours)',
        'blood_arranged' => 'Blood arranged',
        'allergy_checked' => 'Allergy checked',
        'lab_reports_verified' => 'Lab reports verified',
        'anaesthesia_assessment' => 'Anaesthesia assessment done',
    ];

    protected $fillable = [
        'surgery_number', 'patient_id', 'admission_id', 'operation_theatre_id',
        'procedure_name', 'surgeon_id', 'anaesthetist_id', 'assistant_id',
        'scrub_nurse_id', 'type', 'scheduled_at', 'expected_minutes', 'status',
        'started_at', 'ended_at', 'findings', 'complications',
        'post_op_instructions', 'post_op_admission_id', 'post_op_bed_id',
        'cancel_reason', 'scheduled_by', 'notes', 'price_paisa',
    ];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'started_at' => 'datetime', 'ended_at' => 'datetime', 'price_paisa' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (Surgery $surgery) {
            if (empty($surgery->surgery_number)) {
                $surgery->surgery_number = static::nextSurgeryNumber();
            }
            if (empty($surgery->scheduled_by) && auth()->check()) {
                $surgery->scheduled_by = auth()->id();
            }
        });

        static::created(function (Surgery $surgery) {
            foreach (self::CHECKLIST as $key => $label) {
                $surgery->checklistItems()->create(['item_key' => $key, 'label' => $label]);
            }
        });
    }

    public static function nextSurgeryNumber(): string
    {
        $last = static::where('surgery_number', 'like', 'SURG-%')
            ->orderByRaw('CAST(SUBSTR(surgery_number, 6) AS UNSIGNED) DESC')->value('surgery_number');
        $next = $last ? ((int) substr($last, 5)) + 1 : 1;
        do {
            $candidate = 'SURG-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('surgery_number', $candidate)->exists());

        return $candidate;
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function theatre(): BelongsTo
    {
        return $this->belongsTo(OperationTheatre::class, 'operation_theatre_id');
    }

    public function surgeon(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'surgeon_id');
    }

    public function anaesthetist(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'anaesthetist_id');
    }

    public function assistant(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'assistant_id');
    }

    public function scrubNurse(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scrub_nurse_id');
    }

    public function scheduledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scheduled_by');
    }

    public function postOpAdmission(): BelongsTo
    {
        return $this->belongsTo(Admission::class, 'post_op_admission_id');
    }

    public function postOpBed(): BelongsTo
    {
        return $this->belongsTo(Bed::class, 'post_op_bed_id');
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(SurgeryChecklistItem::class)->orderBy('id');
    }

    public function scheduledEnd(): Carbon
    {
        return $this->scheduled_at->copy()->addMinutes((int) $this->expected_minutes);
    }

    public function checklistComplete(): bool
    {
        // Always query fresh: a loaded relation can be stale after ticks
        // in the same request, and start() must never trust stale state.
        $items = $this->checklistItems()->get();

        return $items->count() >= count(self::CHECKLIST) && $items->every(fn ($i) => $i->is_done);
    }

    public function checklistDoneCount(): int
    {
        return $this->checklistItems()->where('is_done', true)->count();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadgeClasses(): string
    {
        return [
            'scheduled' => 'bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700',
            'in_progress' => 'bg-tealmed-50 text-tealmed-700 ring-tealmed-100 dark:bg-tealmed-950/40 dark:text-tealmed-300 dark:ring-tealmed-900',
            'completed' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
            'cancelled' => 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-navy-800 dark:text-slate-400 dark:ring-navy-700',
            'postponed' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
        ][$this->status] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
    }

    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('surgery_number', 'like', "%{$term}%")
            ->orWhere('procedure_name', 'like', "%{$term}%")
            ->orWhereHas('patient', fn ($p) => $p->where('full_name', 'like', "%{$term}%")
                ->orWhere('mr_number', 'like', "%{$term}%"))
            ->orWhereHas('surgeon', fn ($d) => $d->where('name', 'like', "%{$term}%")));
    }
}
