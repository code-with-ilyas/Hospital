<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\Doctor;
use App\Models\OpdRequest;
use App\Models\Patient;
use App\Models\RadiologyImage;
use App\Models\RadiologyInvestigation;
use App\Models\RadiologyReport;
use App\Models\RadiologyStudy;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Radiology workflow (Phase 4B): requested → scheduled (room slot, conflict
 * checked) → performed (technician, private image upload) → report writing
 * (radiologist) → VERIFIED release (radiology.verify only). Unverified
 * reports/images never reach doctors or patients (RadiologyStudy::
 * scopeVisibleTo + the authorized image route).
 */
class RadiologyService
{
    public function createStudy(
        Patient $patient,
        RadiologyInvestigation $investigation,
        ?Doctor $doctor = null,
        string $source = 'direct',
        ?int $opdVisitId = null,
        ?int $admissionId = null,
        string $priority = 'routine',
        ?string $clinicalIndication = null,
        ?OpdRequest $opdRequest = null,
    ): RadiologyStudy {
        abort_unless($investigation->is_active, 422, 'This investigation is not active in the catalog.');

        return DB::transaction(function () use ($patient, $investigation, $doctor, $source, $opdVisitId, $admissionId, $priority, $clinicalIndication, $opdRequest) {
            $study = RadiologyStudy::create([
                'patient_id' => $patient->id,
                'doctor_id' => $doctor?->id,
                'radiology_investigation_id' => $investigation->id,
                'source' => $source,
                'opd_visit_id' => $opdVisitId,
                'admission_id' => $admissionId,
                'priority' => $priority,
                'clinical_indication' => $clinicalIndication,
                'room' => $investigation->default_room,
                'duration_minutes' => $investigation->duration_minutes,
                'status' => 'requested',
                'price_paisa' => (int) $investigation->price_paisa,
            ]);

            if ($opdRequest) {
                $opdRequest->update(['radiology_study_id' => $study->id, 'status' => 'ordered']);
            }

            AuditLogger::log('radiology.requested', $study,
                "Radiology study {$study->study_number} for {$patient->full_name} ({$patient->mr_number}): "
                ."{$investigation->name} — {$study->priceLabel()}".($priority === 'urgent' ? ' [URGENT]' : ''));

            if ($priority === 'urgent') {
                $this->notifyRadiologyStaff('Urgent radiology request',
                    "{$study->study_number} — {$patient->full_name}: {$investigation->name}",
                    route('radiology.studies.show', $study));
            }

            return $study->fresh(['investigation', 'patient', 'doctor']);
        });
    }

    /**
     * Book a room slot. Runs in a transaction and locks the room's studies
     * for that day, so two receptionists cannot double-book a room.
     */
    public function schedule(RadiologyStudy $study, Carbon $scheduledAt, string $room, ?int $durationMinutes = null): RadiologyStudy
    {
        abort_unless(in_array($study->status, ['requested', 'scheduled'], true), 422, 'Only a requested study can be scheduled.');

        return DB::transaction(function () use ($study, $scheduledAt, $room, $durationMinutes) {
            $duration = $durationMinutes ?: (int) $study->duration_minutes;
            $end = $scheduledAt->copy()->addMinutes($duration);

            $conflicts = RadiologyStudy::where('room', $room)
                ->whereIn('status', RadiologyStudy::SLOT_STATUSES)
                ->whereKeyNot($study->id)
                ->whereDate('scheduled_at', $scheduledAt->toDateString())
                ->lockForUpdate()->get();

            foreach ($conflicts as $other) {
                if ($scheduledAt->lt($other->scheduledEnd()) && $end->gt($other->scheduled_at)) {
                    throw ValidationException::withMessages([
                        'scheduled_at' => "Room {$room} is already booked {$other->scheduled_at->format('g:i A')}–{$other->scheduledEnd()->format('g:i A')} for {$other->study_number} ({$other->investigation->name}). Pick another time or room.",
                    ]);
                }
            }

            $study->update([
                'scheduled_at' => $scheduledAt,
                'room' => $room,
                'duration_minutes' => $duration,
                'status' => 'scheduled',
            ]);

            AuditLogger::log('radiology.scheduled', $study,
                "Study {$study->study_number} scheduled {$scheduledAt->format('d-m-Y g:i A')} in {$room}");

            return $study->fresh();
        });
    }

    /** Technician marks the study performed (images may follow). */
    public function perform(RadiologyStudy $study): RadiologyStudy
    {
        abort_unless(in_array($study->status, ['requested', 'scheduled'], true), 422, 'This study has already been performed.');

        $study->update([
            'status' => 'performed',
            'performed_at' => now(),
            'performed_by' => auth()->id(),
        ]);

        AuditLogger::log('radiology.performed', $study,
            "Study {$study->study_number} ({$study->investigation->name}) performed for {$study->patient->full_name}");

        return $study->fresh();
    }

    /**
     * Store an image on the PRIVATE disk. JPEG/PNG are previewable;
     * DICOM (.dcm) files are stored for download (PACS-ready).
     */
    public function uploadImage(RadiologyStudy $study, UploadedFile $file): RadiologyImage
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'dcm'], true)) {
            throw ValidationException::withMessages(['image' => 'Only JPG, PNG or DICOM (.dcm) images can be uploaded.']);
        }
        if ($file->getSize() > 50 * 1024 * 1024) {
            throw ValidationException::withMessages(['image' => 'The image is larger than 50 MB.']);
        }

        $isDicom = $extension === 'dcm';
        $mime = $isDicom ? 'application/dicom' : $file->getMimeType();
        if (! $isDicom && ! in_array($mime, ['image/jpeg', 'image/png'], true)) {
            throw ValidationException::withMessages(['image' => 'That file is not a valid JPG/PNG image.']);
        }

        // Private disk (storage/app/private) — never reachable by public URL.
        $path = $file->store("radiology/{$study->id}", 'private');

        $image = $study->images()->create([
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $mime,
            'file_size' => $file->getSize(),
            'is_dicom' => $isDicom,
            'uploaded_by' => auth()->id(),
        ]);

        AuditLogger::log('radiology.image_uploaded', $study,
            "Image {$image->original_name} attached to study {$study->study_number}");

        return $image;
    }

    public function deleteImage(RadiologyImage $image): void
    {
        Storage::disk('private')->delete($image->file_path);
        AuditLogger::log('radiology.image_deleted', $image->study,
            "Image {$image->original_name} removed from study {$image->study->study_number}");
        $image->delete();
    }

    /**
     * Radiologist writes/edits the draft report. A critical flag notifies
     * the ordering doctor immediately (the report content itself stays
     * hidden until verification, like the 4A lab critical rule).
     */
    public function saveReport(RadiologyStudy $study, string $findings, string $impression, bool $isCritical = false, ?string $criticalNote = null): RadiologyReport
    {
        abort_unless(in_array($study->status, ['performed', 'report_writing'], true), 422, 'Perform the study before writing the report.');

        $wasCritical = (bool) $study->report?->is_critical;

        $report = RadiologyReport::updateOrCreate(
            ['radiology_study_id' => $study->id],
            [
                'findings' => $findings,
                'impression' => $impression,
                'is_critical' => $isCritical,
                'critical_note' => $isCritical ? $criticalNote : null,
                'reported_by' => auth()->id(),
                'status' => 'draft',
                'sent_back_reason' => null,
            ]
        );

        $study->update(['status' => 'report_writing']);

        AuditLogger::log('radiology.report_draft', $study,
            "Draft report saved for study {$study->study_number} ({$study->investigation->name})"
            .($isCritical ? ' [CRITICAL FINDING]' : ''));

        if ($isCritical && ! $wasCritical) {
            AuditLogger::log('radiology.critical', $study,
                "CRITICAL finding flagged on study {$study->study_number} for {$study->patient->full_name}"
                .($criticalNote ? ": {$criticalNote}" : ''));
            $this->notifyOrderingDoctor($study, 'Critical radiology finding',
                "{$study->study_number} — {$study->patient->full_name}: critical finding on {$study->investigation->name}. The verified report will follow shortly.");
        }

        return $report->fresh();
    }

    /** Verify & release — radiology.verify permission is enforced at the route. */
    public function verify(RadiologyStudy $study): RadiologyStudy
    {
        $report = $study->report;
        abort_unless($report && filled($report->findings) && filled($report->impression), 422, 'Write the findings and impression before verifying.');
        abort_unless($study->status === 'report_writing', 422, 'This report is not awaiting verification.');

        $report->update([
            'status' => 'verified',
            'verified_by' => auth()->id(),
            'verified_at' => now(),
        ]);
        $study->update(['status' => 'verified']);

        AuditLogger::log('radiology.verified', $study,
            "Report verified & released: {$study->study_number} ({$study->investigation->name}) for {$study->patient->full_name}"
            .($report->is_critical ? ' [CRITICAL]' : ''));

        // Phase 6B: tell the patient their report is ready (idempotent).
        app(NotificationService::class)->safe(fn ($n) => $n->radiologyReportReady($study));

        $this->notifyOrderingDoctor($study,
            $report->is_critical ? 'Critical radiology report verified' : 'Radiology report ready',
            "{$study->study_number} — {$study->patient->full_name}: {$study->investigation->name} report verified. Impression: ".\Illuminate\Support\Str::limit($report->impression, 120));

        return $study->fresh(['report']);
    }

    public function sendBack(RadiologyStudy $study, string $reason): RadiologyStudy
    {
        abort_unless($study->status === 'report_writing', 422, 'Only a report in writing can be sent back.');

        $study->report?->update(['sent_back_reason' => $reason]);
        $study->update(['status' => 'performed']);

        AuditLogger::log('radiology.sent_back', $study, "Report sent back for study {$study->study_number}: {$reason}");

        return $study->fresh();
    }

    public function cancel(RadiologyStudy $study): RadiologyStudy
    {
        abort_if($study->status === 'verified', 422, 'A verified study cannot be cancelled.');

        $study->update(['status' => 'cancelled']);
        AuditLogger::log('radiology.cancelled', $study, "Study {$study->study_number} cancelled");

        return $study->fresh();
    }

    /** Verified studies for the patient record / consultation / IPD detail. */
    public function verifiedStudiesForPatient(Patient $patient, int $limit = 10): \Illuminate\Support\Collection
    {
        return RadiologyStudy::where('patient_id', $patient->id)
            ->where('status', 'verified')
            ->with(['investigation', 'doctor', 'report.verifier', 'images'])
            ->latest('id')->limit($limit)->get();
    }

    private function notifyOrderingDoctor(RadiologyStudy $study, string $title, string $message): void
    {
        $userId = $study->doctor?->user_id ?: $study->ordered_by;
        if (! $userId) {
            return;
        }
        AppNotification::create([
            'user_id' => $userId,
            'type' => 'radiology',
            'title' => $title,
            'message' => $message,
            'url' => route('radiology.studies.show', $study),
        ]);
    }

    private function notifyRadiologyStaff(string $title, string $message, string $url): void
    {
        User::permission(['radiology.perform', 'radiology.report', 'radiology.verify'])
            ->pluck('id')->unique()->each(fn ($id) => AppNotification::create([
                'user_id' => $id, 'type' => 'radiology', 'title' => $title, 'message' => $message, 'url' => $url,
            ]));
    }
}
