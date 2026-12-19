<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\Doctor;
use App\Models\LabOrder;
use App\Models\LabOrderItem;
use App\Models\LabResult;
use App\Models\LabTest;
use App\Models\OpdRequest;
use App\Models\Patient;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Laboratory workflow (Phase 4A): ordered → sample collected → processing →
 * result entered → VERIFIED (Pathologist only). Unverified results are
 * invisible to doctors/patients at query level (see LabOrder::scopeVisibleTo).
 */
class LabService
{
    /**
     * Create a lab order with one item per test (price snapshotted).
     *
     * @param  array<int>  $testIds
     */
    public function createOrder(
        Patient $patient,
        array $testIds,
        ?Doctor $doctor = null,
        string $source = 'direct',
        ?int $opdVisitId = null,
        ?int $admissionId = null,
        string $priority = 'routine',
        ?string $notes = null,
        ?OpdRequest $opdRequest = null,
    ): LabOrder {
        $tests = LabTest::whereIn('id', $testIds)->where('is_active', true)->get();
        if ($tests->isEmpty()) {
            throw ValidationException::withMessages(['test_ids' => 'Select at least one active lab test.']);
        }

        return DB::transaction(function () use ($patient, $tests, $doctor, $source, $opdVisitId, $admissionId, $priority, $notes, $opdRequest) {
            $order = LabOrder::create([
                'patient_id' => $patient->id,
                'doctor_id' => $doctor?->id,
                'source' => $source,
                'opd_visit_id' => $opdVisitId,
                'admission_id' => $admissionId,
                'priority' => $priority,
                'status' => 'ordered',
                'notes' => $notes,
                'total_paisa' => (int) $tests->sum('price_paisa'),
            ]);

            foreach ($tests as $test) {
                $order->items()->create([
                    'lab_test_id' => $test->id,
                    'status' => 'ordered',
                    'price_paisa' => (int) $test->price_paisa,
                ]);
            }

            if ($opdRequest) {
                $opdRequest->update(['lab_order_id' => $order->id, 'status' => 'ordered']);
            }

            AuditLogger::log('lab.ordered', $order,
                "Lab order {$order->order_number} for {$patient->full_name} ({$patient->mr_number}): "
                .$tests->pluck('name')->implode(', ')." — {$order->totalLabel()}".($priority === 'urgent' ? ' [URGENT]' : ''));

            if ($priority === 'urgent') {
                $this->notifyLabStaff('Urgent lab order', "{$order->order_number} — {$patient->full_name}: ".$tests->pluck('name')->implode(', '), route('lab.orders.show', $order));
            }

            return $order->fresh(['items.test', 'patient', 'doctor']);
        });
    }

    /** Collect the sample: stamps sample ID + collector + time. */
    public function collectSample(LabOrderItem $item): LabOrderItem
    {
        abort_unless($item->status === 'ordered', 422, 'This sample has already been collected.');

        $item->update([
            'status' => 'sample_collected',
            'sample_id' => $item->sample_id ?: $item->order->order_number.'-'.str_pad((string) $item->id, 3, '0', STR_PAD_LEFT),
            'sample_collected_at' => now(),
            'sample_collected_by' => auth()->id(),
        ]);
        $item->order->recomputeStatus();

        AuditLogger::log('lab.sample_collected', $item,
            "Sample {$item->sample_id} collected for {$item->test->name} — {$item->order->patient->full_name}");

        return $item->fresh();
    }

    public function startProcessing(LabOrderItem $item): LabOrderItem
    {
        abort_unless($item->status === 'sample_collected', 422, 'Collect the sample before processing.');

        $item->update(['status' => 'processing']);
        $item->order->recomputeStatus();
        AuditLogger::log('lab.processing', $item, "Processing started: {$item->test->name} (sample {$item->sample_id})");

        return $item->fresh();
    }

    /**
     * Enter per-parameter results. Values are auto-flagged against the
     * patient's reference ranges; critical values notify the ordering doctor.
     *
     * @param  array<int, string>  $values  parameter id => value
     */
    public function enterResults(LabOrderItem $item, array $values): LabOrderItem
    {
        abort_if($item->isVerified(), 422, 'This report is verified and locked. Verified results cannot be edited.');
        abort_unless(in_array($item->status, ['sample_collected', 'processing', 'result_entered', 'sent_back'], true), 422, 'Collect the sample before entering results.');

        $patient = $item->order->patient;
        $parameters = $item->test->parameters()->with('ranges')->get();

        return DB::transaction(function () use ($item, $values, $patient, $parameters) {
            $hasCritical = false;
            $entered = 0;

            foreach ($parameters as $parameter) {
                $raw = $values[$parameter->id] ?? null;
                if ($raw === null || trim((string) $raw) === '') {
                    continue;
                }
                $numeric = $parameter->is_numeric && is_numeric($raw) ? (float) $raw : null;
                [$flag, $isCritical, $range] = $parameter->flagFor($numeric, $patient);
                if (! $parameter->is_numeric) {
                    $flag = 'none';
                }

                LabResult::updateOrCreate(
                    ['lab_order_item_id' => $item->id, 'lab_test_parameter_id' => $parameter->id],
                    [
                        'parameter_name' => $parameter->name,
                        'value' => trim((string) $raw),
                        'numeric_value' => $numeric,
                        'unit' => $range?->unit ?? $parameter->unit,
                        'reference_min' => $range?->min_value,
                        'reference_max' => $range?->max_value,
                        'flag' => $flag,
                        'is_critical' => $isCritical,
                        'entered_by' => auth()->id(),
                    ]
                );
                $hasCritical = $hasCritical || $isCritical;
                $entered++;
            }

            // Tests without defined parameters take one free-text result.
            if ($parameters->isEmpty()) {
                $raw = trim((string) ($values['result'] ?? ''));
                if ($raw !== '') {
                    LabResult::updateOrCreate(
                        ['lab_order_item_id' => $item->id, 'lab_test_parameter_id' => null],
                        [
                            'parameter_name' => $item->test->name.' Result',
                            'value' => $raw,
                            'numeric_value' => is_numeric($raw) ? (float) $raw : null,
                            'flag' => 'none',
                            'is_critical' => false,
                            'entered_by' => auth()->id(),
                        ]
                    );
                    $entered++;
                }
            }

            if ($entered === 0) {
                throw ValidationException::withMessages(['results' => 'Enter at least one result value.']);
            }

            $item->update([
                'status' => 'result_entered',
                'result_entered_by' => auth()->id(),
                'result_entered_at' => now(),
                'sent_back_reason' => null,
                'has_critical' => $hasCritical,
            ]);
            $item->order->recomputeStatus();

            AuditLogger::log('lab.results_entered', $item,
                "Results entered for {$item->test->name} — {$patient->full_name} (sample {$item->sample_id})"
                .($hasCritical ? ' [CRITICAL VALUE]' : ''));

            if ($hasCritical) {
                $this->notifyOrderingDoctor($item,
                    'CRITICAL lab value',
                    "{$item->test->name} for {$patient->full_name} ({$patient->mr_number}) has a critical value. Report is awaiting Pathologist verification.");
                AuditLogger::log('lab.critical_value', $item,
                    "Critical value flagged on {$item->test->name} for {$patient->full_name} — ordering doctor notified");
            }

            return $item->fresh(['results', 'test']);
        });
    }

    /** Verify & release (lab.verify — Pathologist only, enforced by route). */
    public function verify(LabOrderItem $item): LabOrderItem
    {
        abort_unless($item->status === 'result_entered', 422, 'Only entered results can be verified.');

        $item->update([
            'status' => 'verified',
            'verified_by' => auth()->id(),
            'verified_at' => now(),
        ]);
        $item->order->recomputeStatus();

        AuditLogger::log('lab.verified', $item,
            "Report verified & released: {$item->test->name} — {$item->order->patient->full_name} (sample {$item->sample_id})");

        // Phase 6B: tell the patient their report is ready (idempotent).
        app(NotificationService::class)->safe(fn ($n) => $n->labReportReady($item));

        $this->notifyOrderingDoctor($item,
            'Lab report verified',
            "{$item->test->name} report for {$item->order->patient->full_name} ({$item->order->patient->mr_number}) is verified and ready to view.");

        return $item->fresh();
    }

    /** Send results back to the technician for correction (stays invisible). */
    public function sendBack(LabOrderItem $item, string $reason): LabOrderItem
    {
        abort_unless($item->status === 'result_entered', 422, 'Only entered results can be sent back.');

        $item->update(['status' => 'sent_back', 'sent_back_reason' => $reason]);
        $item->order->recomputeStatus();

        AuditLogger::log('lab.sent_back', $item,
            "Results sent back for correction: {$item->test->name} — {$item->order->patient->full_name}. Reason: {$reason}");

        return $item->fresh();
    }

    /** Verified lab items for a patient (doctor-facing views). */
    public function verifiedItemsForPatient(Patient $patient, int $limit = 10): Collection
    {
        return LabOrderItem::verified()
            ->whereHas('order', fn ($q) => $q->where('patient_id', $patient->id))
            ->with(['test', 'order.doctor', 'results', 'verifier'])
            ->latest('verified_at')->limit($limit)->get();
    }

    private function notifyOrderingDoctor(LabOrderItem $item, string $title, string $message): void
    {
        $doctorUserId = $item->order->doctor?->user_id ?? $item->order->ordered_by;
        if (! $doctorUserId) {
            return;
        }
        AppNotification::create([
            'user_id' => $doctorUserId,
            'type' => str_contains($title, 'CRITICAL') ? 'warning' : 'success',
            'title' => $title.' — '.$item->order->order_number,
            'message' => $message,
            'url' => route('lab.orders.show', $item->order),
        ]);
    }

    private function notifyLabStaff(string $title, string $message, string $url): void
    {
        $staff = User::permission(['lab.collect', 'lab.verify'])->get();
        foreach ($staff as $user) {
            AppNotification::create([
                'user_id' => $user->id,
                'type' => 'warning',
                'title' => $title,
                'message' => $message,
                'url' => $url,
            ]);
        }
    }
}
