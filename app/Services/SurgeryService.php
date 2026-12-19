<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\OperationTheatre;
use App\Models\Surgery;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * OT scheduling + surgery record (Phase 4B).
 *
 * Double-booking prevention: scheduling runs in one DB transaction that
 * locks the theatre row (and that day's blocking surgeries), then checks
 * time overlap for the theatre AND the surgeon/anaesthetist. Cancelled,
 * postponed and completed surgeries free the slot. Two staff booking the
 * same slot at the same moment: exactly one wins.
 *
 * A surgery cannot start until every pre-op checklist item is ticked.
 * Completing a surgery links/creates the post-op IPD admission through
 * AdmissionService (Phase 3A bed safety).
 */
class SurgeryService
{
    public function __construct(private AdmissionService $admissions) {}

    public function schedule(array $data): Surgery
    {
        return DB::transaction(function () use ($data) {
            $theatre = OperationTheatre::lockForUpdate()->findOrFail($data['operation_theatre_id']);
            if ($theatre->status !== 'active') {
                throw ValidationException::withMessages([
                    'operation_theatre_id' => "{$theatre->name} is under maintenance and cannot be booked.",
                ]);
            }

            $start = Carbon::parse($data['scheduled_at']);
            $minutes = (int) ($data['expected_minutes'] ?? 60);
            $end = $start->copy()->addMinutes($minutes);

            $this->assertNoOverlap($theatre, $start, $end, $data);

            $surgery = Surgery::create([
                'patient_id' => $data['patient_id'],
                'admission_id' => $data['admission_id'] ?? null,
                'operation_theatre_id' => $theatre->id,
                'procedure_name' => $data['procedure_name'],
                'price_paisa' => (int) ($data['price_paisa'] ?? 0),
                'surgeon_id' => $data['surgeon_id'],
                'anaesthetist_id' => $data['anaesthetist_id'] ?? null,
                'assistant_id' => $data['assistant_id'] ?? null,
                'scrub_nurse_id' => $data['scrub_nurse_id'] ?? null,
                'type' => $data['type'] ?? 'elective',
                'scheduled_at' => $start,
                'expected_minutes' => $minutes,
                'status' => 'scheduled',
                'notes' => $data['notes'] ?? null,
            ]);

            AuditLogger::log('ot.scheduled', $surgery,
                "Surgery {$surgery->surgery_number} scheduled: {$surgery->procedure_name} for {$surgery->patient->full_name} "
                ."in {$theatre->name} on {$start->format('d-m-Y g:i A')} ({$minutes} min)"
                .($surgery->type === 'emergency' ? ' [EMERGENCY]' : ''));

            if ($surgery->type === 'emergency') {
                $this->notifyOtTeam($surgery, 'Emergency surgery scheduled',
                    "{$surgery->surgery_number} — {$surgery->procedure_name} for {$surgery->patient->full_name} in {$theatre->name} at {$start->format('g:i A')}");
            }

            return $surgery->fresh(['patient', 'theatre', 'surgeon', 'anaesthetist', 'checklistItems']);
        });
    }

    /** Reschedule = re-run the overlap guard against the new slot. */
    public function reschedule(Surgery $surgery, Carbon $start, int $minutes, ?int $theatreId = null): Surgery
    {
        abort_unless(in_array($surgery->status, ['scheduled', 'postponed'], true), 422, 'Only a scheduled or postponed surgery can be rescheduled.');

        return DB::transaction(function () use ($surgery, $start, $minutes, $theatreId) {
            $theatre = OperationTheatre::lockForUpdate()->findOrFail($theatreId ?: $surgery->operation_theatre_id);
            $end = $start->copy()->addMinutes($minutes);

            $this->assertNoOverlap($theatre, $start, $end, [
                'surgeon_id' => $surgery->surgeon_id,
                'anaesthetist_id' => $surgery->anaesthetist_id,
            ], ignoreSurgeryId: $surgery->id);

            $surgery->update([
                'operation_theatre_id' => $theatre->id,
                'scheduled_at' => $start,
                'expected_minutes' => $minutes,
                'status' => 'scheduled',
                'cancel_reason' => null,
            ]);

            AuditLogger::log('ot.rescheduled', $surgery,
                "Surgery {$surgery->surgery_number} rescheduled to {$start->format('d-m-Y g:i A')} in {$theatre->name}");

            return $surgery->fresh();
        });
    }

    public function tickChecklist(Surgery $surgery, string $itemKey, bool $done, ?string $notes = null): Surgery
    {
        abort_unless(in_array($surgery->status, ['scheduled', 'postponed'], true), 422, 'The checklist can only change before the surgery starts.');
        $item = $surgery->checklistItems()->where('item_key', $itemKey)->firstOrFail();

        $item->update([
            'is_done' => $done,
            'done_by' => $done ? auth()->id() : null,
            'done_at' => $done ? now() : null,
            'notes' => $notes,
        ]);

        AuditLogger::log('ot.checklist', $surgery,
            "Pre-op checklist: '{$item->label}' ".($done ? 'ticked' : 'unticked')." for {$surgery->surgery_number} ({$surgery->checklistDoneCount()}/".count(Surgery::CHECKLIST).')');

        return $surgery->fresh(['checklistItems.doneBy']);
    }

    /** Start is blocked until the pre-op checklist is 100% complete. */
    public function start(Surgery $surgery): Surgery
    {
        abort_unless($surgery->status === 'scheduled', 422, 'Only a scheduled surgery can start.');

        if (! $surgery->checklistComplete()) {
            $pending = $surgery->checklistItems()->where('is_done', false)->pluck('label')->implode(', ');
            throw ValidationException::withMessages([
                'checklist' => "Pre-op checklist incomplete ({$surgery->checklistDoneCount()}/".count(Surgery::CHECKLIST).") — still pending: {$pending}. The surgery cannot start until every item is ticked.",
            ]);
        }

        $surgery->update(['status' => 'in_progress', 'started_at' => now()]);

        AuditLogger::log('ot.started', $surgery,
            "Surgery {$surgery->surgery_number} started: {$surgery->procedure_name} for {$surgery->patient->full_name} in {$surgery->theatre->name}");

        return $surgery->fresh();
    }

    /**
     * Complete the surgery record and settle the post-op bed:
     * - patient already admitted → that admission becomes the post-op
     *   admission (transferred to the chosen recovery/ward bed if given);
     * - no admission + bed chosen → a post-op admission is created through
     *   AdmissionService (bed locked, active_bed_key guard);
     * - no bed chosen → post-op admission link stays pending for the ward.
     */
    public function complete(Surgery $surgery, array $data): Surgery
    {
        abort_unless($surgery->status === 'in_progress', 422, 'Only a surgery in progress can be completed.');

        return DB::transaction(function () use ($surgery, $data) {
            $surgery->update([
                'status' => 'completed',
                'ended_at' => now(),
                'findings' => $data['findings'] ?? null,
                'complications' => $data['complications'] ?? null,
                'post_op_instructions' => $data['post_op_instructions'] ?? null,
            ]);

            $bedId = ! empty($data['post_op_bed_id']) ? (int) $data['post_op_bed_id'] : null;
            $admission = $surgery->admission;

            if ($admission && $admission->isActive()) {
                if ($bedId && $bedId !== (int) $admission->bed_id) {
                    $admission = $this->admissions->transfer($admission, $bedId, "Post-op transfer after {$surgery->procedure_name} ({$surgery->surgery_number})");
                }
                $surgery->update([
                    'post_op_admission_id' => $admission->id,
                    'post_op_bed_id' => $admission->bed_id,
                ]);
            } elseif ($bedId) {
                $admission = $this->admissions->admit([
                    'patient_id' => $surgery->patient_id,
                    'doctor_id' => $surgery->surgeon_id,
                    'bed_id' => $bedId,
                    'admitted_at' => now(),
                    'admission_type' => 'elective',
                    'source' => 'direct',
                    'diagnosis' => $surgery->procedure_name,
                    'reason' => "Post-op recovery after {$surgery->procedure_name} ({$surgery->surgery_number})",
                    'status' => 'admitted',
                ]);
                $surgery->update([
                    'admission_id' => $admission->id,
                    'post_op_admission_id' => $admission->id,
                    'post_op_bed_id' => $admission->bed_id,
                ]);
            }

            AuditLogger::log('ot.completed', $surgery,
                "Surgery {$surgery->surgery_number} completed: {$surgery->procedure_name} for {$surgery->patient->full_name}"
                .($surgery->post_op_admission_id ? " — post-op admission {$surgery->postOpAdmission->admission_number}, bed {$surgery->postOpBed?->bed_number}" : ' — post-op bed pending'));

            return $surgery->fresh(['postOpAdmission', 'postOpBed']);
        });
    }

    public function cancel(Surgery $surgery, string $reason, bool $postpone = false): Surgery
    {
        abort_unless(in_array($surgery->status, ['scheduled', 'postponed'], true), 422, 'Only a scheduled surgery can be cancelled or postponed.');

        $surgery->update([
            'status' => $postpone ? 'postponed' : 'cancelled',
            'cancel_reason' => $reason,
        ]);

        AuditLogger::log($postpone ? 'ot.postponed' : 'ot.cancelled', $surgery,
            "Surgery {$surgery->surgery_number} ".($postpone ? 'postponed' : 'cancelled').": {$reason} — the {$surgery->theatre->name} slot is free again");

        return $surgery->fresh();
    }

    /**
     * Overlap guard. Caller must already hold the theatre lock inside a
     * transaction. Checks the theatre slot and the surgeon/anaesthetist.
     */
    private function assertNoOverlap(OperationTheatre $theatre, Carbon $start, Carbon $end, array $data, ?int $ignoreSurgeryId = null): void
    {
        $blocking = Surgery::whereIn('status', Surgery::BLOCKING_STATUSES)
            ->whereDate('scheduled_at', $start->toDateString())
            ->when($ignoreSurgeryId, fn ($q) => $q->whereKeyNot($ignoreSurgeryId))
            ->lockForUpdate()->get();

        foreach ($blocking as $other) {
            $overlaps = $start->lt($other->scheduledEnd()) && $end->gt($other->scheduled_at);
            if (! $overlaps) {
                continue;
            }

            if ((int) $other->operation_theatre_id === (int) $theatre->id) {
                throw ValidationException::withMessages([
                    'scheduled_at' => "{$theatre->name} is already booked {$other->scheduled_at->format('g:i A')}–{$other->scheduledEnd()->format('g:i A')} for {$other->procedure_name} ({$other->surgery_number}). Choose a free slot — the OT board shows today's blocks.",
                ]);
            }
            if (! empty($data['surgeon_id']) && (int) $other->surgeon_id === (int) $data['surgeon_id']) {
                throw ValidationException::withMessages([
                    'surgeon_id' => "The surgeon is already operating {$other->scheduled_at->format('g:i A')}–{$other->scheduledEnd()->format('g:i A')} ({$other->procedure_name}, {$other->surgery_number}).",
                ]);
            }
            if (! empty($data['anaesthetist_id']) && (int) $other->anaesthetist_id === (int) $data['anaesthetist_id']) {
                throw ValidationException::withMessages([
                    'anaesthetist_id' => "The anaesthetist is already booked {$other->scheduled_at->format('g:i A')}–{$other->scheduledEnd()->format('g:i A')} ({$other->procedure_name}, {$other->surgery_number}).",
                ]);
            }
        }
    }

    private function notifyOtTeam(Surgery $surgery, string $title, string $message): void
    {
        $userIds = collect([
            $surgery->surgeon?->user_id,
            $surgery->anaesthetist?->user_id,
            $surgery->scrub_nurse_id,
        ])->filter()->merge(User::permission('ot.schedule')->pluck('id'))->unique();

        $userIds->each(fn ($id) => AppNotification::create([
            'user_id' => $id, 'type' => 'ot', 'title' => $title, 'message' => $message,
            'url' => route('ot.surgeries.show', $surgery),
        ]));
    }
}
