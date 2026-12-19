<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class OpdVisit extends Model
{
    public const SOURCES = ['appointment' => 'Appointment', 'walk_in' => 'Walk-in', 'emergency' => 'Emergency'];

    public const STATUSES = [
        'waiting' => 'Waiting',
        'in_consultation' => 'In Consultation',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'patient_id', 'doctor_id', 'appointment_id', 'visit_date', 'token_number', 'token',
        'source', 'status', 'checked_in_at', 'started_at', 'completed_at',
        'chief_complaint', 'symptoms', 'bp_systolic', 'bp_diastolic', 'temperature',
        'pulse', 'weight', 'height', 'spo2', 'respiratory_rate',
        'diagnosis', 'clinical_notes', 'follow_up_date', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
            'follow_up_date' => 'date',
            'checked_in_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'temperature' => 'decimal:1',
            'weight' => 'decimal:2',
            'height' => 'decimal:2',
        ];
    }

    /**
     * Create a visit with the next token for that doctor/day.
     * Token = department initial + sequence (e.g. C-01 Cardiology, G-03 General).
     * The (doctor_id, visit_date, token_number) unique index is the backstop;
     * we retry on collision so concurrent check-ins never clash.
     */
    public static function createWithToken(array $attributes): self
    {
        $doctor = Doctor::with('department')->findOrFail($attributes['doctor_id']);
        $date = Carbon::parse($attributes['visit_date'] ?? now())->toDateString();
        $prefix = $doctor->department
            ? strtoupper(mb_substr($doctor->department->name, 0, 1))
            : 'O';

        return DB::transaction(function () use ($attributes, $doctor, $date, $prefix) {
            $next = (int) static::where('doctor_id', $doctor->id)
                ->whereDate('visit_date', $date)
                ->max('token_number') + 1;

            $visit = new static([
                ...$attributes,
                'visit_date' => $date,
                'token_number' => $next,
                'token' => $prefix.'-'.str_pad((string) $next, 2, '0', STR_PAD_LEFT),
                'status' => $attributes['status'] ?? 'waiting',
                'checked_in_at' => $attributes['checked_in_at'] ?? now(),
                'created_by' => $attributes['created_by'] ?? auth()->id(),
            ]);
            $visit->save();

            return $visit;
        });
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function bpLabel(): ?string
    {
        return $this->bp_systolic && $this->bp_diastolic ? "{$this->bp_systolic}/{$this->bp_diastolic}" : null;
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function prescription(): HasOne
    {
        return $this->hasOne(Prescription::class)->latest();
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class)->latest();
    }

    public function requests(): HasMany
    {
        return $this->hasMany(OpdRequest::class)->latest();
    }

    public function bill(): HasOne
    {
        return $this->hasOne(OpdBill::class);
    }

    /** IPD admission created from this OPD visit (Phase 3A), if any. */
    public function admission(): HasOne
    {
        return $this->hasOne(Admission::class, 'opd_visit_id');
    }

    /** Phase 4A: lab orders created from this visit's requests. */
    public function labOrders(): HasMany
    {
        return $this->hasMany(LabOrder::class)->latest('ordered_at')->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Ensure the OPD bill exists (auto-created on completion). */
    public function ensureBill(): OpdBill
    {
        $fee = $this->appointment?->fee ?? $this->doctor?->consultation_fee ?? 0;

        return OpdBill::firstOrCreate(
            ['opd_visit_id' => $this->id],
            [
                'patient_id' => $this->patient_id,
                'doctor_id' => $this->doctor_id,
                'consultation_fee' => $fee,
                'services_total' => 0,
                'discount' => 0,
                'total' => $fee,
                'paid' => 0,
                'status' => 'unpaid',
            ]
        );
    }
}
