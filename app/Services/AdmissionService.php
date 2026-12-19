<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\Bed;
use App\Models\BedTransfer;
use App\Models\Patient;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * All bed-allocation writes go through here: one DB transaction, the bed row
 * locked, active-allocation checks re-done under the lock, and the UNIQUE
 * active_bed_key / active_patient_key indexes as the final DB-level guard.
 * Two staff admitting to the same bed at the same moment: exactly one wins.
 */
class AdmissionService
{
    public function admit(array $data): Admission
    {
        try {
            return DB::transaction(function () use ($data) {
                $bed = Bed::with('ward')->lockForUpdate()->findOrFail($data['bed_id']);

                $existing = Admission::active()->where('patient_id', $data['patient_id'])
                    ->with(['ward', 'bed'])->first();
                if ($existing) {
                    throw ValidationException::withMessages([
                        'patient_id' => "This patient is already admitted at {$existing->ward->name} Bed {$existing->bed->bed_number} ({$existing->admission_number}). Discharge that admission first.",
                    ]);
                }

                $this->assertBedAllocatable($bed);

                $admission = Admission::create([
                    'patient_id' => $data['patient_id'],
                    'doctor_id' => $data['doctor_id'],
                    'department_id' => $data['department_id'] ?? null,
                    'ward_id' => $bed->ward_id,
                    'bed_id' => $bed->id,
                    'opd_visit_id' => $data['opd_visit_id'] ?? null,
                    'emergency_visit_id' => $data['emergency_visit_id'] ?? null,
                    'admitted_at' => $data['admitted_at'] ?? now(),
                    'admission_type' => $data['admission_type'] ?? 'elective',
                    'source' => $data['source'] ?? 'direct',
                    'diagnosis' => $data['diagnosis'] ?? null,
                    'reason' => $data['reason'] ?? null,
                    'attendant_name' => $data['attendant_name'] ?? null,
                    'attendant_phone' => $data['attendant_phone'] ?? null,
                    'attendant_relation' => $data['attendant_relation'] ?? null,
                    'expected_discharge_at' => $data['expected_discharge_at'] ?? null,
                    'deposit_amount' => $data['deposit_amount'] ?? 0,
                    'deposit_method' => $data['deposit_method'] ?? null,
                    'status' => $data['status'] ?? 'admitted',
                ]);

                $bed->update(['status' => 'occupied']);

                BedTransfer::create([
                    'admission_id' => $admission->id,
                    'from_bed_id' => null,
                    'to_bed_id' => $bed->id,
                    'from_ward_id' => null,
                    'to_ward_id' => $bed->ward_id,
                    'transferred_at' => $admission->admitted_at,
                    'transferred_by' => auth()->id(),
                    'reason' => 'Initial bed allocation on admission',
                ]);

                return $admission->fresh(['patient', 'doctor', 'ward', 'bed']);
            });
        } catch (QueryException $e) {
            throw $this->friendlyAllocationError($e, $data['patient_id'] ?? null);
        }
    }

    public function transfer(Admission $admission, int $toBedId, ?string $reason = null): Admission
    {
        abort_unless($admission->isActive(), 422, 'Only an active admission can be transferred.');

        try {
            return DB::transaction(function () use ($admission, $toBedId, $reason) {
                // Lock both beds in id order so concurrent transfers cannot deadlock.
                $beds = Bed::with('ward')->whereIn('id', [$admission->bed_id, $toBedId])
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $oldBed = $beds[$admission->bed_id];
                $newBed = $beds[$toBedId];

                if ($newBed->id === $oldBed->id) {
                    throw ValidationException::withMessages(['bed_id' => 'The patient is already on this bed.']);
                }

                $this->assertBedAllocatable($newBed);

                $fromWardId = $admission->ward_id;
                $admission->update(['bed_id' => $newBed->id, 'ward_id' => $newBed->ward_id]);

                // Old bed goes to Cleaning (approved plan decision #4); new bed occupied.
                $oldBed->update(['status' => 'cleaning']);
                $newBed->update(['status' => 'occupied']);

                BedTransfer::create([
                    'admission_id' => $admission->id,
                    'from_bed_id' => $oldBed->id,
                    'to_bed_id' => $newBed->id,
                    'from_ward_id' => $fromWardId,
                    'to_ward_id' => $newBed->ward_id,
                    'transferred_at' => now(),
                    'transferred_by' => auth()->id(),
                    'reason' => $reason,
                ]);

                return $admission->fresh(['patient', 'doctor', 'ward', 'bed']);
            });
        } catch (QueryException $e) {
            throw $this->friendlyAllocationError($e, $admission->patient_id);
        }
    }

    /** Discharge / transfer-out / deceased / absconded: frees the bed to Cleaning. */
    public function discharge(Admission $admission, array $data): Admission
    {
        abort_unless($admission->isActive(), 422, 'This admission is already closed.');

        $discharged = DB::transaction(function () use ($admission, $data) {
            $bed = $admission->bed_id ? Bed::lockForUpdate()->find($admission->bed_id) : null;

            $admission->update([
                'status' => $data['outcome'] ?? 'discharged',
                'discharged_at' => $data['discharged_at'] ?? now(),
                'discharge_summary' => $data['discharge_summary'] ?? null,
                'discharge_condition' => $data['discharge_condition'] ?? null,
                'follow_up_date' => $data['follow_up_date'] ?? null,
                'discharged_by' => auth()->id(),
            ]);

            $bed?->update(['status' => 'cleaning']);

            return $admission->fresh(['patient', 'doctor', 'ward', 'bed']);
        });

        // Phase 6B: discharge summary ready notification (idempotent).
        app(NotificationService::class)->safe(fn ($n) => $n->dischargeReady($discharged));

        return $discharged;
    }

    /** Cancel a mistaken admission: frees the bed to Cleaning, keeps the record. */
    public function cancel(Admission $admission): Admission
    {
        abort_unless($admission->isActive(), 422, 'This admission is already closed.');

        return DB::transaction(function () use ($admission) {
            $bed = $admission->bed_id ? Bed::lockForUpdate()->find($admission->bed_id) : null;
            $admission->update(['status' => 'cancelled', 'discharged_at' => now(), 'discharged_by' => auth()->id()]);
            $bed?->update(['status' => 'cleaning']);

            return $admission->fresh();
        });
    }

    private function assertBedAllocatable(Bed $bed): void
    {
        $held = Admission::where('active_bed_key', 'bed:'.$bed->id)->with('patient')->first();
        if ($held) {
            throw ValidationException::withMessages([
                'bed_id' => "Bed {$bed->bed_number} in {$bed->ward->name} is already occupied by {$held->patient->full_name} ({$held->patient->mr_number}). Choose another bed.",
            ]);
        }

        if (! $bed->is_active || ! $bed->ward->is_active) {
            throw ValidationException::withMessages(['bed_id' => 'This bed is inactive and cannot be allocated.']);
        }

        if ($bed->status !== 'available') {
            throw ValidationException::withMessages([
                'bed_id' => "Bed {$bed->bed_number} is currently {$bed->statusLabel()} and cannot be allocated. Choose an available bed.",
            ]);
        }
    }

    /** Turn a UNIQUE active-key collision into a clear, user-facing error. */
    private function friendlyAllocationError(QueryException $e, ?int $patientId): ValidationException
    {
        $message = $e->getMessage();

        if (str_contains($message, 'active_patient_key') && $patientId) {
            $existing = Admission::active()->where('patient_id', $patientId)->with(['ward', 'bed'])->first();
            if ($existing) {
                return ValidationException::withMessages([
                    'patient_id' => "This patient is already admitted at {$existing->ward->name} Bed {$existing->bed->bed_number} ({$existing->admission_number}).",
                ]);
            }
        }

        if (str_contains($message, 'active_bed_key')) {
            return ValidationException::withMessages([
                'bed_id' => 'This bed was just allocated to another patient. Please choose another bed.',
            ]);
        }

        if (str_contains($message, 'admission_number')) {
            return ValidationException::withMessages([
                'patient_id' => 'Admission number conflict — please try saving again.',
            ]);
        }

        throw $e;
    }
}
