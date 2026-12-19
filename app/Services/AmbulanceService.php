<?php

namespace App\Services;

use App\Models\Ambulance;
use App\Models\AmbulanceMaintenance;
use App\Models\AmbulanceTrip;
use App\Models\BillingCharge;
use App\Models\BillingInvoice;
use App\Models\Patient;
use App\Models\Setting;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phase 6A ambulance engine.
 *
 * Safety rules, enforced here AND at the database level:
 *  - one active trip per ambulance and per driver (rows locked, then the
 *    unique active keys as the final guard — a simultaneous second
 *    dispatch is rejected, never double-assigned);
 *  - a maintenance / inactive ambulance can never be dispatched;
 *  - trip times must stay chronological and a trip cannot complete
 *    without a hospital arrival time;
 *  - cancellation always needs a reason;
 *  - the trip charge (Settings base + per-km, integer paisa) posts to the
 *    Phase 5 bill exactly once (unique billing source_key).
 */
class AmbulanceService
{
    public function __construct(private BillingService $billing) {}

    public function baseChargePaisa(): int
    {
        return max(0, (int) Setting::get('ambulance_base_charge_paisa', 250000));
    }

    public function perKmPaisa(): int
    {
        return max(0, (int) Setting::get('ambulance_per_km_paisa', 15000));
    }

    public function quotePaisa(float $distanceKm): int
    {
        return $this->baseChargePaisa() + (int) round($this->perKmPaisa() * max(0, $distanceKm));
    }

    /** Record a trip request (no ambulance assigned yet). */
    public function requestTrip(array $data, User $user): AmbulanceTrip
    {
        $trip = AmbulanceTrip::create([
            'patient_id' => $data['patient_id'] ?? null,
            'emergency_visit_id' => $data['emergency_visit_id'] ?? null,
            'admission_id' => $data['admission_id'] ?? null,
            'source' => $data['source'] ?? 'direct_call',
            'caller_name' => $data['caller_name'] ?? null,
            'caller_phone' => $data['caller_phone'] ?? null,
            'pickup_location' => $data['pickup_location'],
            'destination' => $data['destination'] ?? null,
            'condition' => $data['condition'] ?? null,
            'distance_km' => $data['distance_km'] ?? 0,
            'status' => 'requested',
            'call_at' => $data['call_at'] ?? now(),
            'created_by' => $user->id,
        ]);

        AuditLogger::log('ambulance.trip_requested', $trip,
            "Trip {$trip->trip_number} requested — pickup: {$trip->pickup_location}".($trip->caller_phone ? ", caller {$trip->caller_phone}" : ''));

        return $trip;
    }

    /**
     * Assign an ambulance + driver. The ambulance row is locked and the
     * active-trip checks re-run under the lock; the unique active keys
     * catch any race that slips past.
     */
    public function dispatch(AmbulanceTrip $trip, int $ambulanceId, ?int $driverEmployeeId, ?int $paramedicEmployeeId, User $user, ?Carbon $at = null): AmbulanceTrip
    {
        $at ??= now();

        try {
            return DB::transaction(function () use ($trip, $ambulanceId, $driverEmployeeId, $paramedicEmployeeId, $user, $at) {
                $trip = AmbulanceTrip::lockForUpdate()->findOrFail($trip->id);
                if ($trip->status !== 'requested') {
                    throw ValidationException::withMessages(['status' => 'Only a requested trip can be dispatched. This trip is '.$trip->statusLabel().'.']);
                }
                if ($at->lt($trip->call_at)) {
                    throw ValidationException::withMessages(['dispatched_at' => 'Dispatch time cannot be before the call time.']);
                }

                $ambulance = Ambulance::lockForUpdate()->findOrFail($ambulanceId);
                if (! $ambulance->is_active) {
                    throw ValidationException::withMessages(['ambulance_id' => $ambulance->code.' is inactive and cannot be dispatched.']);
                }
                if ($ambulance->status === 'maintenance' || $ambulance->openMaintenance()->exists()) {
                    throw ValidationException::withMessages(['ambulance_id' => $ambulance->code.' is in maintenance and cannot be dispatched. An admin must mark it fit first.']);
                }
                if ($ambulance->activeTrip()->exists()) {
                    throw ValidationException::withMessages(['ambulance_id' => $ambulance->code.' is already on an active trip. One ambulance can run only one trip at a time.']);
                }
                if ($driverEmployeeId && AmbulanceTrip::where('active_driver_key', 'drv:'.$driverEmployeeId)->exists()) {
                    throw ValidationException::withMessages(['driver_employee_id' => 'This driver is already on an active trip. One driver can run only one trip at a time.']);
                }

                $trip->forceFill([
                    'ambulance_id' => $ambulance->id,
                    'driver_employee_id' => $driverEmployeeId ?? $ambulance->driver_employee_id,
                    'paramedic_employee_id' => $paramedicEmployeeId ?? $ambulance->paramedic_employee_id,
                    'status' => 'dispatched',
                    'dispatched_at' => $at,
                    'dispatched_by' => $user->id,
                ])->save();

                // Re-check the driver guard after the fallback assignment.
                if ($trip->driver_employee_id && AmbulanceTrip::where('active_driver_key', 'drv:'.$trip->driver_employee_id)->whereKeyNot($trip->id)->exists()) {
                    throw ValidationException::withMessages(['driver_employee_id' => 'This driver is already on an active trip. One driver can run only one trip at a time.']);
                }

                $ambulance->forceFill(['status' => 'on_trip'])->save();

                AuditLogger::log('ambulance.trip_dispatched', $trip,
                    "Trip {$trip->trip_number} dispatched — {$ambulance->code} ({$ambulance->plate_number}) to {$trip->pickup_location}");

                $dispatched = $trip->fresh();

                // Phase 6B: notify the caller/patient (idempotent, never blocks dispatch).
                app(NotificationService::class)->safe(fn ($n) => $n->ambulanceDispatched($dispatched));

                return $dispatched;
            });
        } catch (QueryException $e) {
            throw $this->activeKeyError($e, $ambulanceId, $driverEmployeeId);
        }
    }

    /**
     * Move a trip one step forward (en_route → picked_up → arrived →
     * completed). Times must stay chronological; completion needs arrival.
     */
    public function progress(AmbulanceTrip $trip, string $to, User $user, ?Carbon $at = null, ?float $distanceKm = null): AmbulanceTrip
    {
        $at ??= now();

        return DB::transaction(function () use ($trip, $to, $user, $at, $distanceKm) {
            $trip = AmbulanceTrip::lockForUpdate()->findOrFail($trip->id);

            if ($trip->isFinal()) {
                throw ValidationException::withMessages(['status' => 'This trip is already '.$trip->statusLabel().' — its times can no longer change.']);
            }
            if ($trip->nextStatus() !== $to) {
                throw ValidationException::withMessages(['status' => 'Trip steps must happen in order. The next step for this trip is '.(AmbulanceTrip::STATUSES[$trip->nextStatus()] ?? '—').', not '.(AmbulanceTrip::STATUSES[$to] ?? $to).'.']);
            }

            $field = match ($to) {
                'en_route' => 'en_route_at',
                'picked_up' => 'pickup_at',
                'arrived' => 'arrival_at',
                'completed' => 'completed_at',
                default => null,
            };
            if ($field === null) {
                throw ValidationException::withMessages(['status' => 'Unknown trip step.']);
            }

            $previous = $trip->arrival_at ?? $trip->pickup_at ?? $trip->en_route_at ?? $trip->dispatched_at ?? $trip->call_at;
            if ($at->lt($previous)) {
                throw ValidationException::withMessages(['at' => 'This time is before the previous trip step ('.$previous->format('d-m-Y H:i').'). Trip times must stay in order — arrival cannot be before pickup.']);
            }

            if ($to === 'completed') {
                if (! $trip->arrival_at) {
                    throw ValidationException::withMessages(['status' => 'A trip cannot be completed without a hospital arrival time. Record the arrival first.']);
                }
                if ($distanceKm !== null) {
                    $trip->distance_km = max(0, $distanceKm);
                }
                $trip->charge_base_paisa = $this->baseChargePaisa();
                $trip->charge_per_km_paisa = $this->perKmPaisa();
                $trip->charge_paisa = $this->quotePaisa((float) $trip->distance_km);
            }

            $trip->forceFill(['status' => $to, $field => $at])->save();

            if ($to === 'completed') {
                $this->releaseAmbulance($trip);
                $this->postCharge($trip, $user);
                AuditLogger::log('ambulance.trip_completed', $trip,
                    "Trip {$trip->trip_number} completed — charge {$trip->chargeLabel()} ({$trip->chargeStatusLabel()})");
            } else {
                AuditLogger::log('ambulance.trip_'.$to, $trip, "Trip {$trip->trip_number} — {$trip->statusLabel()} at ".$at->format('d-m-Y H:i'));
            }

            return $trip->fresh();
        });
    }

    public function cancel(AmbulanceTrip $trip, string $reason, User $user): AmbulanceTrip
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['cancel_reason' => 'A cancellation reason is required — the record must say why this trip did not run.']);
        }

        return DB::transaction(function () use ($trip, $reason, $user) {
            $trip = AmbulanceTrip::lockForUpdate()->findOrFail($trip->id);
            if ($trip->isFinal()) {
                throw ValidationException::withMessages(['status' => 'This trip is already '.$trip->statusLabel().' and cannot be cancelled.']);
            }

            $trip->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
                'charge_status' => $trip->charge_status === 'posted' ? 'posted' : 'none',
            ])->save();

            $this->releaseAmbulance($trip);
            AuditLogger::log('ambulance.trip_cancelled', $trip, "Trip {$trip->trip_number} cancelled — {$reason}");

            return $trip->fresh();
        });
    }

    /** Link a patient to a trip; a pending completed-trip charge posts now. */
    public function attachPatient(AmbulanceTrip $trip, Patient $patient, User $user): AmbulanceTrip
    {
        return DB::transaction(function () use ($trip, $patient, $user) {
            $trip = AmbulanceTrip::lockForUpdate()->findOrFail($trip->id);
            $trip->forceFill(['patient_id' => $patient->id])->save();

            if ($trip->status === 'completed' && $trip->charge_status === 'pending') {
                $this->postCharge($trip, $user);
            }

            AuditLogger::log('ambulance.trip_patient_linked', $trip,
                "Trip {$trip->trip_number} linked to patient {$patient->mr_number} ({$patient->full_name})");

            return $trip->fresh();
        });
    }

    /**
     * Post the trip charge to the Phase 5 bill exactly once. The billing
     * charge carries the unique source_key ambulance_trip:{id}, so a
     * repeat call can never double-charge. Without a patient the charge
     * stays pending until one is linked.
     */
    public function postCharge(AmbulanceTrip $trip, User $user): void
    {
        if ($trip->charge_status === 'posted' || $trip->charge_status === 'waived') {
            return;
        }
        if ((int) $trip->charge_paisa <= 0) {
            $trip->forceFill(['charge_status' => 'none'])->save();

            return;
        }
        if (! $trip->patient_id) {
            $trip->forceFill(['charge_status' => 'pending'])->save();

            return;
        }

        $invoice = $this->openInvoiceFor($trip, $user);

        $charge = BillingCharge::firstOrCreate(
            ['source_key' => 'ambulance_trip:'.$trip->id],
            [
                'patient_id' => $trip->patient_id,
                'admission_id' => $trip->admission_id ?? $invoice->admission_id,
                'opd_visit_id' => $invoice->opd_visit_id,
                'doctor_id' => $invoice->doctor_id,
                'source' => 'ambulance',
                'source_type' => AmbulanceTrip::class,
                'source_id' => $trip->id,
                'description' => 'Ambulance '.$trip->trip_number
                    .($trip->ambulance ? ' ('.$trip->ambulance->code.')' : '')
                    .' — base '.Money::pkr((int) $trip->charge_base_paisa)
                    .((float) $trip->distance_km > 0 ? ' + '.rtrim(rtrim(number_format((float) $trip->distance_km, 2), '0'), '.').' km × '.Money::pkr((int) $trip->charge_per_km_paisa) : ''),
                'quantity' => 1,
                'unit_price_paisa' => (int) $trip->charge_paisa,
                'charge_date' => ($trip->completed_at ?? now())->toDateString(),
                'created_by' => $user->id,
            ],
        );

        BillingCharge::whereKey($charge->id)
            ->where(fn ($q) => $q->whereNull('billing_invoice_id')
                ->orWhereHas('invoice', fn ($i) => $i->where('status', 'void')))
            ->update(['billing_invoice_id' => $invoice->id]);

        $charge->refresh();
        $this->billing->recalculate($invoice);

        $trip->forceFill([
            'charge_status' => 'posted',
            'billing_invoice_id' => $charge->billing_invoice_id,
            'billing_charge_id' => $charge->id,
        ])->save();

        AuditLogger::log('ambulance.charge_posted', $trip,
            "Ambulance charge {$trip->chargeLabel()} for trip {$trip->trip_number} posted to invoice {$invoice->invoice_number}");
    }

    /** Cashier/admin welfare waiver: remove the posted charge with a reason. */
    public function waiveCharge(AmbulanceTrip $trip, string $reason, User $user): AmbulanceTrip
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['waive_reason' => 'A reason is required to waive an ambulance charge.']);
        }

        return DB::transaction(function () use ($trip, $reason, $user) {
            $trip = AmbulanceTrip::lockForUpdate()->findOrFail($trip->id);
            if ($trip->charge_status !== 'posted' || ! $trip->billing_charge_id) {
                throw ValidationException::withMessages(['charge' => 'Only a charge already posted to a bill can be waived.']);
            }

            $invoice = BillingInvoice::lockForUpdate()->find($trip->billing_invoice_id);
            if ($invoice && ! $invoice->isEditable()) {
                throw ValidationException::withMessages(['charge' => 'Invoice '.$invoice->invoice_number.' is '.$invoice->statusLabel().' — a settled bill cannot be edited. Use a refund instead.']);
            }

            BillingCharge::whereKey($trip->billing_charge_id)->delete();
            if ($invoice) {
                $this->billing->recalculate($invoice);
            }

            $trip->forceFill(['charge_status' => 'waived', 'waive_reason' => $reason, 'billing_charge_id' => null])->save();
            AuditLogger::log('ambulance.charge_waived', $trip,
                "Ambulance charge {$trip->chargeLabel()} for trip {$trip->trip_number} waived — {$reason}");

            return $trip->fresh();
        });
    }

    /** Send an ambulance to maintenance (blocks dispatch until marked fit). */
    public function startMaintenance(Ambulance $ambulance, array $data, User $user): AmbulanceMaintenance
    {
        return DB::transaction(function () use ($ambulance, $data, $user) {
            $ambulance = Ambulance::lockForUpdate()->findOrFail($ambulance->id);
            if ($ambulance->activeTrip()->exists()) {
                throw ValidationException::withMessages(['ambulance_id' => $ambulance->code.' is on an active trip — it can go to maintenance only after the trip ends.']);
            }

            $record = AmbulanceMaintenance::create([
                'ambulance_id' => $ambulance->id,
                'description' => $data['description'],
                'from_date' => $data['from_date'] ?? now()->toDateString(),
                'expected_back_date' => $data['expected_back_date'] ?? null,
                'cost_paisa' => $data['cost_paisa'] ?? 0,
                'created_by' => $user->id,
            ]);

            $ambulance->forceFill(['status' => 'maintenance'])->save();
            AuditLogger::log('ambulance.maintenance_started', $ambulance,
                "{$ambulance->code} sent to maintenance — {$record->description}");

            return $record;
        });
    }

    /** Admin marks the ambulance fit again; dispatch unblocks. */
    public function markFit(AmbulanceMaintenance $record, User $user): AmbulanceMaintenance
    {
        return DB::transaction(function () use ($record, $user) {
            $record = AmbulanceMaintenance::lockForUpdate()->findOrFail($record->id);
            if (! $record->isOpen()) {
                throw ValidationException::withMessages(['maintenance' => 'This maintenance record is already closed.']);
            }

            $record->forceFill(['marked_fit_by' => $user->id, 'marked_fit_at' => now()])->save();

            $ambulance = $record->ambulance;
            if (! $ambulance->openMaintenance()->exists() && ! $ambulance->activeTrip()->exists()) {
                $ambulance->forceFill(['status' => 'available'])->save();
            }

            AuditLogger::log('ambulance.maintenance_fit', $ambulance,
                "{$ambulance->code} marked fit after maintenance — {$record->description}");

            return $record->fresh();
        });
    }

    private function releaseAmbulance(AmbulanceTrip $trip): void
    {
        if (! $trip->ambulance_id) {
            return;
        }
        $ambulance = Ambulance::lockForUpdate()->find($trip->ambulance_id);
        if ($ambulance && $ambulance->status === 'on_trip' && ! $ambulance->activeTrip()->whereKeyNot($trip->id)->exists()) {
            $ambulance->forceFill(['status' => $ambulance->openMaintenance()->exists() ? 'maintenance' : 'available'])->save();
        }
    }

    /** Open invoice for the trip's patient/encounter, creating one if needed. */
    private function openInvoiceFor(AmbulanceTrip $trip, User $user): BillingInvoice
    {
        $query = BillingInvoice::where('patient_id', $trip->patient_id)
            ->whereIn('status', ['unpaid', 'partial']);
        if ($trip->admission_id) {
            $invoice = (clone $query)->where('admission_id', $trip->admission_id)->lockForUpdate()->latest('id')->first();
            if ($invoice) {
                return $invoice;
            }
        }
        $invoice = $query->lockForUpdate()->latest('id')->first();
        if ($invoice) {
            return $invoice;
        }

        // No open bill (none yet, or the last one is paid): the Phase 5
        // engine issues the encounter invoice / a supplementary one.
        return $this->billing->createInvoice($trip->patient, $trip->admission, null, $user);
    }

    private function activeKeyError(QueryException $e, int $ambulanceId, ?int $driverEmployeeId): ValidationException
    {
        $message = $e->getMessage();
        if (str_contains($message, 'active_driver_key') && $driverEmployeeId) {
            return ValidationException::withMessages(['driver_employee_id' => 'This driver is already on an active trip. One driver can run only one trip at a time.']);
        }
        if (str_contains($message, 'active_ambulance_key')) {
            $code = Ambulance::whereKey($ambulanceId)->value('code') ?? 'This ambulance';

            return ValidationException::withMessages(['ambulance_id' => $code.' is already on an active trip. One ambulance can run only one trip at a time.']);
        }

        return ValidationException::withMessages(['ambulance_id' => 'Dispatch could not be completed — the ambulance or driver was just assigned to another trip. Please refresh and try again.']);
    }
}
