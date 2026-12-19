<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Support\PublicImage;
use Illuminate\Support\Carbon;

class Patient extends Model
{
    use HasFactory, SoftDeletes;

    public const GENDERS = ['male' => 'Male', 'female' => 'Female', 'other' => 'Other'];

    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    public const STATUSES = ['active' => 'Active', 'inactive' => 'Inactive'];

    protected $fillable = [
        'mr_number', 'photo', 'full_name', 'gender', 'date_of_birth', 'blood_group',
        'phone', 'email', 'cnic', 'address',
        'emergency_contact_name', 'emergency_contact_phone', 'emergency_contact_relation',
        'guardian_name', 'guardian_phone', 'guardian_relation',
        'medical_history', 'allergies', 'existing_diseases', 'previous_operations',
        'status', 'is_unknown', 'created_by',
    ];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'is_unknown' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (Patient $patient) {
            if (empty($patient->mr_number)) {
                $patient->mr_number = static::nextMrNumber();
            }
            if (empty($patient->created_by) && auth()->check()) {
                $patient->created_by = auth()->id();
            }
        });
    }

    /**
     * Sequential, DB-unique MR number: MR-000001, MR-000002, …
     * Soft-deleted records keep their numbers (withTrashed) so numbers never repeat.
     */
    public static function nextMrNumber(): string
    {
        $last = static::withTrashed()
            ->where('mr_number', 'like', 'MR-%')
            ->orderByRaw('CAST(SUBSTR(mr_number, 4) AS UNSIGNED) DESC')
            ->value('mr_number');

        $next = $last ? ((int) substr($last, 3)) + 1 : 1;

        do {
            $candidate = 'MR-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::withTrashed()->where('mr_number', $candidate)->exists());

        return $candidate;
    }

    /** Computed age in years from date of birth (null when DOB is unknown). */
    public function getAgeAttribute(): ?int
    {
        return $this->date_of_birth ? Carbon::parse($this->date_of_birth)->age : null;
    }

    public function getAgeLabelAttribute(): string
    {
        return $this->age !== null ? $this->age.' years' : '—';
    }

    public function documents(): HasMany
    {
        return $this->hasMany(PatientDocument::class)->latest();
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class)->latest('date')->latest('slot_start');
    }

    public function opdVisits(): HasMany
    {
        return $this->hasMany(OpdVisit::class)->latest('visit_date')->latest('id');
    }

    public function admissions(): HasMany
    {
        return $this->hasMany(Admission::class)->latest('admitted_at')->latest('id');
    }

    /** The patient's current IPD admission, if they are admitted right now. */
    public function activeAdmission()
    {
        return $this->hasOne(Admission::class)->whereNotNull('active_patient_key');
    }

    public function emergencyVisits(): HasMany
    {
        return $this->hasMany(EmergencyVisit::class)->latest('arrived_at')->latest('id');
    }

    /** Next placeholder name for an unidentified emergency patient: Unknown-0001, … */
    public static function nextUnknownName(): string
    {
        $last = static::withTrashed()->where('full_name', 'like', 'Unknown-%')
            ->orderByRaw('CAST(SUBSTR(full_name, 9) AS UNSIGNED) DESC')->value('full_name');
        $next = $last ? ((int) substr($last, 8)) + 1 : 1;
        do {
            $candidate = 'Unknown-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $next++;
        } while (static::withTrashed()->where('full_name', $candidate)->exists());

        return $candidate;
    }

    /** Find an existing patient by phone (digits compared, format-insensitive). */
    public static function findByPhone(?string $phone): ?self
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (strlen($digits) < 7) {
            return null;
        }
        // Compare on the last 10 digits so 03xx… and +92 3xx… match.
        $tail = substr($digits, -10);

        return static::where('phone', 'like', '%'.substr($tail, -7).'%')->get()
            ->first(fn (self $p) => substr(preg_replace('/\D+/', '', $p->phone), -10) === $tail);
    }

    /** Phase 4A: pharmacy dispensing history for this patient. */
    public function dispensations(): HasMany
    {
        return $this->hasMany(Dispensation::class)->latest('dispensed_at')->latest('id');
    }

    /** Phase 4A: laboratory orders for this patient. */
    public function labOrders(): HasMany
    {
        return $this->hasMany(LabOrder::class)->latest('ordered_at')->latest('id');
    }

    /** Phase 4B: radiology studies for this patient. */
    public function radiologyStudies(): HasMany
    {
        return $this->hasMany(RadiologyStudy::class)->latest('id');
    }

    /** Phase 4B: surgeries for this patient. */
    public function surgeries(): HasMany
    {
        return $this->hasMany(Surgery::class)->latest('scheduled_at')->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Phase 6B: notification channel opt-in/out for this patient. */
    public function notificationPreference(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(NotificationPreference::class);
    }

    /** Phase 6B: outbound notification messages for this patient. */
    public function notificationMessages(): HasMany
    {
        return $this->hasMany(NotificationMessage::class)->latest('id');
    }

    /** Phase 6B: portal OTP challenges for this patient. */
    public function portalOtps(): HasMany
    {
        return $this->hasMany(PatientPortalOtp::class)->latest('id');
    }

    public function photoUrl(): ?string
    {
        return PublicImage::url($this->photo);
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->full_name));
        $initials = '';
        foreach (array_slice($parts, 0, 2) as $p) {
            $initials .= mb_strtoupper(mb_substr($p, 0, 1));
        }

        return $initials ?: 'P';
    }

    /** Live search across MR number, name, phone and CNIC. */
    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        $digits = preg_replace('/\D+/', '', $term);

        return $query->where(function ($q) use ($term, $digits) {
            $q->where('mr_number', 'like', "%{$term}%")
                ->orWhere('full_name', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%")
                ->orWhere('cnic', 'like', "%{$term}%");

            if ($digits !== '' && $digits !== $term) {
                $q->orWhere('phone', 'like', "%{$digits}%")
                    ->orWhereRaw("REPLACE(cnic, '-', '') LIKE ?", ["%{$digits}%"]);
            }
        });
    }
}
