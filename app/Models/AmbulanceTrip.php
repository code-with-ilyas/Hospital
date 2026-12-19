<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One ambulance trip. The unique active_ambulance_key / active_driver_key
 * columns are the database-level guard: while a trip is dispatched …
 * arrived, its ambulance and driver cannot be assigned to another trip.
 * Completion or cancellation clears both keys.
 */
class AmbulanceTrip extends Model
{
    public const SOURCES = [
        'er' => 'Emergency (ER)',
        'ipd' => 'IPD Ward',
        'direct_call' => 'Direct Call',
        'transfer' => 'Inter-Hospital Transfer',
        'discharge' => 'Discharge Drop',
    ];

    public const STATUSES = [
        'requested' => 'Requested',
        'dispatched' => 'Dispatched',
        'en_route' => 'En Route',
        'picked_up' => 'Picked Up',
        'arrived' => 'Arrived at Hospital',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    /** Statuses that hold the ambulance + driver. */
    public const ACTIVE_STATUSES = ['dispatched', 'en_route', 'picked_up', 'arrived'];

    /** Forward lifecycle order (cancel is possible from any non-final state). */
    public const FLOW = ['requested', 'dispatched', 'en_route', 'picked_up', 'arrived', 'completed'];

    public const CHARGE_STATUSES = [
        'pending' => 'Charge Pending',
        'posted' => 'Posted to Bill',
        'waived' => 'Waived',
        'none' => 'Free (No Charge)',
    ];

    protected $fillable = [
        'trip_number', 'ambulance_id', 'driver_employee_id', 'paramedic_employee_id',
        'patient_id', 'emergency_visit_id', 'admission_id', 'source', 'caller_name',
        'caller_phone', 'pickup_location', 'destination', 'condition', 'status',
        'call_at', 'dispatched_at', 'en_route_at', 'pickup_at', 'arrival_at',
        'completed_at', 'cancelled_at', 'cancel_reason', 'distance_km',
        'charge_base_paisa', 'charge_per_km_paisa', 'charge_paisa', 'charge_status',
        'waive_reason', 'billing_invoice_id', 'billing_charge_id',
        'active_ambulance_key', 'active_driver_key', 'dispatched_by', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'call_at' => 'datetime', 'dispatched_at' => 'datetime', 'en_route_at' => 'datetime',
            'pickup_at' => 'datetime', 'arrival_at' => 'datetime', 'completed_at' => 'datetime',
            'cancelled_at' => 'datetime', 'distance_km' => 'decimal:2',
            'charge_base_paisa' => 'integer', 'charge_per_km_paisa' => 'integer', 'charge_paisa' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AmbulanceTrip $trip) {
            if (empty($trip->trip_number)) {
                $trip->trip_number = static::nextTripNumber();
            }
            $trip->call_at ??= now();
            if (empty($trip->created_by) && auth()->check()) {
                $trip->created_by = auth()->id();
            }
        });

        static::saving(function (AmbulanceTrip $trip) {
            $trip->active_ambulance_key = $trip->computeActiveAmbulanceKey();
            $trip->active_driver_key = $trip->computeActiveDriverKey();
        });
    }

    public static function nextTripNumber(): string
    {
        $last = static::where('trip_number', 'like', 'TRP-%')
            ->orderByRaw('CAST(SUBSTR(trip_number, 5) AS UNSIGNED) DESC')->value('trip_number');
        $next = $last ? ((int) substr($last, 4)) + 1 : 1;
        do {
            $candidate = 'TRP-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('trip_number', $candidate)->exists());

        return $candidate;
    }

    public function computeActiveAmbulanceKey(): ?string
    {
        return $this->isActive() && $this->ambulance_id ? 'amb:'.$this->ambulance_id : null;
    }

    public function computeActiveDriverKey(): ?string
    {
        return $this->isActive() && $this->driver_employee_id ? 'drv:'.$this->driver_employee_id : null;
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function isFinal(): bool
    {
        return in_array($this->status, ['completed', 'cancelled'], true);
    }

    /** Next lifecycle status, or null when final. */
    public function nextStatus(): ?string
    {
        $index = array_search($this->status, self::FLOW, true);

        return $index === false ? null : (self::FLOW[$index + 1] ?? null);
    }

    public function ambulance(): BelongsTo
    {
        return $this->belongsTo(Ambulance::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'driver_employee_id');
    }

    public function paramedic(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'paramedic_employee_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function emergencyVisit(): BelongsTo
    {
        return $this->belongsTo(EmergencyVisit::class);
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }

    public function billingCharge(): BelongsTo
    {
        return $this->belongsTo(BillingCharge::class, 'billing_charge_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadgeClasses(): string
    {
        return [
            'requested' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
            'dispatched' => 'bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700',
            'en_route' => 'bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700',
            'picked_up' => 'bg-tealmed-50 text-tealmed-700 ring-tealmed-100 dark:bg-tealmed-950/40 dark:text-tealmed-300 dark:ring-tealmed-900',
            'arrived' => 'bg-tealmed-50 text-tealmed-700 ring-tealmed-100 dark:bg-tealmed-950/40 dark:text-tealmed-300 dark:ring-tealmed-900',
            'completed' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
            'cancelled' => 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-navy-800 dark:text-slate-400 dark:ring-navy-700',
        ][$this->status] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? $this->source;
    }

    public function chargeStatusLabel(): string
    {
        return self::CHARGE_STATUSES[$this->charge_status] ?? $this->charge_status;
    }

    public function chargeLabel(): string
    {
        return Money::pkr((int) $this->charge_paisa);
    }

    /** Minutes from call to pickup (response time), when both are known. */
    public function responseMinutes(): ?int
    {
        if (! $this->call_at || ! $this->pickup_at) {
            return null;
        }

        return max(0, (int) $this->call_at->diffInMinutes($this->pickup_at));
    }

    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('trip_number', 'like', "%{$term}%")
            ->orWhere('caller_phone', 'like', "%{$term}%")
            ->orWhere('pickup_location', 'like', "%{$term}%")
            ->orWhereHas('patient', fn ($p) => $p->where('full_name', 'like', "%{$term}%")
                ->orWhere('mr_number', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%"))
            ->orWhereHas('ambulance', fn ($a) => $a->where('code', 'like', "%{$term}%")
                ->orWhere('plate_number', 'like', "%{$term}%")));
    }
}
