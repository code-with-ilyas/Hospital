<?php

namespace App\Services;

use App\Models\AmbulanceTrip;
use App\Models\Admission;
use App\Models\AppNotification;
use App\Models\Appointment;
use App\Models\BillingInvoice;
use App\Models\InsuranceClaim;
use App\Models\LabOrderItem;
use App\Models\NotificationMessage;
use App\Models\NotificationPreference;
use App\Models\NotificationTemplate;
use App\Models\Patient;
use App\Models\RadiologyStudy;
use App\Models\Setting;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/**
 * Phase 6B notification engine — honest delivery, never a fake "Sent".
 *
 * Channels:
 *  - in_app:   stored immediately (patient portal list; staff bell mirror).
 *  - whatsapp: queued with a wa.me link; a staff member opens WhatsApp and
 *              confirms "mark sent" (human dispatch — sent_at + actor).
 *  - sms:      HTTP gateway from Settings (sms_gateway_url/token). No
 *              gateway configured => skipped with the reason, never sent.
 *  - email:    Laravel mail when a real mailer is configured, else skipped.
 *
 * Every trigger is idempotent through notification_messages.event_key
 * (unique): re-running a trigger or the reminder command can never
 * message the same patient twice for the same event on one channel.
 * Notification failures are caught and logged as failed messages — they
 * never break the clinical/financial action that triggered them.
 */
class NotificationService
{
    /** Default template bodies (seeded by the migration, Admin-editable). */
    public static function defaultTemplates(): array
    {
        return [
            'portal_otp' => [
                'sms' => '{hospital}: your patient portal login code is {otp}. It is valid for 5 minutes. Do not share this code with anyone.',
                'whatsapp' => 'Assalam-o-Alaikum {name}, your {hospital} patient portal login code is *{otp}*. Valid for 5 minutes. Do not share this code.',
            ],
            'appointment_booked' => [
                'whatsapp' => 'Assalam-o-Alaikum {name}, your appointment at {hospital} is booked for {date} at {time} with {doctor}. Please arrive 15 minutes early.',
                'sms' => '{hospital}: appointment booked for {date} {time} with {doctor}. Please arrive 15 minutes early.',
                'in_app' => 'Your appointment with {doctor} is booked for {date} at {time}.',
            ],
            'appointment_reminder' => [
                'whatsapp' => 'Assalam-o-Alaikum {name}, reminder: your appointment at {hospital} is tomorrow, {date} at {time} with {doctor}.',
                'sms' => '{hospital} reminder: appointment tomorrow {date} {time} with {doctor}.',
                'in_app' => 'Reminder: your appointment with {doctor} is tomorrow, {date} at {time}.',
            ],
            'lab_report_ready' => [
                'whatsapp' => 'Assalam-o-Alaikum {name}, your {test} lab report is ready at {hospital}. You can download it from your patient portal or collect it from the lab.',
                'sms' => '{hospital}: your {test} lab report is ready. Download it from the patient portal or collect from the lab.',
                'in_app' => 'Your {test} lab report is verified and ready to download.',
            ],
            'radiology_report_ready' => [
                'whatsapp' => 'Assalam-o-Alaikum {name}, your {test} radiology report is ready at {hospital}. You can download it from your patient portal.',
                'sms' => '{hospital}: your {test} radiology report is ready. Download it from the patient portal.',
                'in_app' => 'Your {test} radiology report is verified and ready to download.',
            ],
            'bill_due' => [
                'whatsapp' => 'Assalam-o-Alaikum {name}, your balance of {amount} is due at {hospital} (Invoice {invoice}). Please pay at the billing counter. Thank you.',
                'sms' => '{hospital}: balance {amount} due (Invoice {invoice}). Please pay at the billing counter.',
                'in_app' => 'Your balance of {amount} is due (Invoice {invoice}).',
            ],
            'ambulance_dispatched' => [
                'sms' => '{hospital}: ambulance {ambulance} has been dispatched to your location. Our team will reach you shortly. Emergency: {hospital}.',
                'whatsapp' => 'Assalam-o-Alaikum, {hospital} ambulance {ambulance} has been dispatched to your location and is on its way.',
            ],
            'claim_approved' => [
                'whatsapp' => 'Assalam-o-Alaikum {name}, your insurance claim {claim} has been approved for {amount} at {hospital}. Your remaining payable is shown on your bill in the patient portal.',
                'in_app' => 'Your insurance claim {claim} was approved for {amount}.',
            ],
            'claim_rejected' => [
                'whatsapp' => 'Assalam-o-Alaikum {name}, your insurance claim {claim} was not approved by the company. Please contact the {hospital} billing desk for details.',
                'in_app' => 'Your insurance claim {claim} was not approved. Please contact the billing desk.',
            ],
            'claim_paid' => [
                'whatsapp' => 'Assalam-o-Alaikum {name}, the insurance company has paid {amount} against your claim {claim} at {hospital}. Thank you.',
                'in_app' => 'Insurance payment of {amount} received for claim {claim}.',
            ],
            'discharge_ready' => [
                'whatsapp' => 'Assalam-o-Alaikum {name}, your discharge summary from {hospital} is ready. You can download it from your patient portal. Get well soon.',
                'email' => 'Dear {name}, your discharge summary from {hospital} is ready. Please download it from your patient portal. Get well soon.',
                'in_app' => 'Your discharge summary is ready to download.',
            ],
            'manual' => [
                'whatsapp' => 'Assalam-o-Alaikum {name}, {message} — {hospital}',
                'sms' => '{hospital}: {message}',
                'email' => 'Dear {name}, {message} — {hospital}',
                'in_app' => '{message}',
            ],
        ];
    }

    public static function defaultSubject(string $key): ?string
    {
        return [
            'discharge_ready' => 'Your discharge summary is ready',
            'manual' => 'Message from your hospital',
        ][$key] ?? null;
    }

    /* ------------------------------------------------------------------ */
    /* Core queue + dispatch                                               */
    /* ------------------------------------------------------------------ */

    /**
     * Queue (and immediately attempt) messages to a patient on the given
     * channels. $eventKeyBase + channel forms the unique event_key.
     *
     * @return NotificationMessage[]
     */
    public function queueToPatient(Patient $patient, string $templateKey, array $data, string $eventKeyBase, ?Model $related = null, array $channels = ['whatsapp', 'in_app'], bool $bypassOptOut = false): array
    {
        $messages = [];
        foreach ($channels as $channel) {
            $messages[] = $this->queueMessage([
                'patient' => $patient,
                'template_key' => $templateKey,
                'channel' => $channel,
                'data' => $data,
                'event_key' => $eventKeyBase.':'.$channel,
                'related' => $related,
                'bypass_opt_out' => $bypassOptOut,
            ]);
        }

        return $messages;
    }

    /** Queue a message to a raw phone number (e.g. an ambulance caller). */
    public function queueToPhone(string $phone, string $templateKey, array $data, string $eventKeyBase, ?Model $related = null, ?Patient $patient = null, array $channels = ['sms']): array
    {
        $messages = [];
        foreach ($channels as $channel) {
            $messages[] = $this->queueMessage([
                'patient' => $patient,
                'recipient' => $phone,
                'template_key' => $templateKey,
                'channel' => $channel,
                'data' => $data,
                'event_key' => $eventKeyBase.':'.$channel,
                'related' => $related,
            ]);
        }

        return $messages;
    }

    /**
     * Create one message (idempotent on event_key) and attempt dispatch.
     * Never throws for delivery problems — they become failed/skipped rows.
     */
    public function queueMessage(array $attrs): NotificationMessage
    {
        $patient = $attrs['patient'] ?? null;
        $channel = $attrs['channel'];
        $templateKey = $attrs['template_key'];
        $data = $attrs['data'] ?? [];
        $related = $attrs['related'] ?? null;
        $eventKey = $attrs['event_key'] ?? null;

        if ($eventKey !== null) {
            $existing = NotificationMessage::where('event_key', $eventKey)->first();
            if ($existing) {
                return $existing; // idempotent: this event already messaged
            }
        }

        $body = $attrs['body'] ?? $this->renderBody($templateKey, $channel, $data, $patient);
        $recipient = $attrs['recipient'] ?? $this->recipientFor($channel, $patient);

        $message = new NotificationMessage([
            'patient_id' => $patient?->id,
            'user_id' => $attrs['user_id'] ?? null,
            'template_key' => $templateKey,
            'channel' => $channel,
            'recipient' => $recipient,
            'subject' => $attrs['subject'] ?? $this->renderSubject($templateKey, $data, $patient),
            'body_snapshot' => $body,
            'status' => 'queued',
            'related_type' => $related ? $related::class : null,
            'related_id' => $related?->getKey(),
            'event_key' => $eventKey,
        ]);

        // Opt-out is honoured before any dispatch attempt (OTP bypasses:
        // the patient explicitly requested that code).
        if ($patient && ! ($attrs['bypass_opt_out'] ?? false)
            && ! NotificationPreference::forPatient($patient)->allows($channel)) {
            $message->status = 'skipped';
            $message->failure_reason = 'Patient has opted out of '.NotificationTemplate::CHANNELS[$channel].' notifications.';
            $message->save();

            return $message;
        }

        if ($channel === 'email' && ! $recipient) {
            $message->status = 'skipped';
            $message->failure_reason = 'No email address on the patient record.';
            $message->save();

            return $message;
        }

        if (in_array($channel, ['sms', 'whatsapp'], true) && ! $recipient) {
            $message->status = 'skipped';
            $message->failure_reason = 'No phone number on record.';
            $message->save();

            return $message;
        }

        $message->save();
        $this->dispatch($message);

        return $message->fresh();
    }

    /** Attempt delivery of a queued/failed message. Honest outcomes only. */
    public function dispatch(NotificationMessage $message): NotificationMessage
    {
        if ($message->status === 'sent') {
            return $message;
        }

        try {
            match ($message->channel) {
                'in_app' => $this->dispatchInApp($message),
                'whatsapp' => $this->dispatchWhatsapp($message),
                'sms' => $this->dispatchSms($message),
                'email' => $this->dispatchEmail($message),
                default => $this->fail($message, 'Unknown channel: '.$message->channel),
            };
        } catch (\Throwable $e) {
            $this->fail($message, 'Dispatch error: '.$e->getMessage());
        }

        return $message->fresh();
    }

    /** Retry a failed/skipped message — attempts grow, history is kept. */
    public function retry(NotificationMessage $message, ?User $actor = null): NotificationMessage
    {
        if ($message->status === 'sent') {
            return $message;
        }

        $message->forceFill(['status' => 'queued', 'failure_reason' => null])->save();
        $result = $this->dispatch($message);

        AuditLogger::log('notifications.retried', $message,
            "Notification #{$message->id} ({$message->templateLabel()} / {$message->channelLabel()}) retried — now {$result->statusLabel()} (attempt {$result->attempts})");

        return $result;
    }

    /**
     * Staff confirms the WhatsApp message was actually sent from the
     * hospital WhatsApp (human dispatch). This is the ONLY way a WhatsApp
     * message becomes "sent".
     */
    public function markWhatsappSent(NotificationMessage $message, User $actor): NotificationMessage
    {
        abort_unless($message->channel === 'whatsapp', 422, 'Only WhatsApp messages can be marked sent this way.');
        abort_if($message->status === 'sent', 422, 'This message is already marked sent.');

        $message->forceFill([
            'status' => 'sent',
            'sent_at' => now(),
            'sent_by' => $actor->id,
            'attempts' => $message->attempts + 1,
            'failure_reason' => null,
        ])->save();

        AuditLogger::log('notifications.whatsapp_sent', $message,
            "WhatsApp message #{$message->id} ({$message->templateLabel()}) marked sent by {$actor->name}");

        return $message->fresh();
    }

    private function dispatchInApp(NotificationMessage $message): void
    {
        $message->forceFill([
            'status' => 'sent',
            'sent_at' => now(),
            'attempts' => $message->attempts + 1,
            'failure_reason' => null,
        ])->save();

        // Mirror staff-targeted in-app messages into the Phase 1 bell.
        if ($message->user_id) {
            AppNotification::create([
                'user_id' => $message->user_id,
                'type' => 'info',
                'title' => $message->templateLabel(),
                'message' => $message->body_snapshot,
                'url' => null,
            ]);
        }
    }

    private function dispatchWhatsapp(NotificationMessage $message): void
    {
        // Human dispatch: stay honestly "queued" with a ready wa.me link
        // until staff confirms the send. Attempts count confirmations.
        $number = self::internationalNumber((string) $message->recipient);
        $message->forceFill([
            'status' => 'queued',
            'wa_url' => 'https://wa.me/'.$number.'?text='.rawurlencode($message->body_snapshot),
            'failure_reason' => null,
        ])->save();
    }

    private function dispatchSms(NotificationMessage $message): void
    {
        $url = trim((string) Setting::get('sms_gateway_url', ''));
        if ($url === '') {
            $message->forceFill([
                'status' => 'skipped',
                'attempts' => $message->attempts + 1,
                'failure_reason' => 'SMS gateway not configured (Settings → SMS Gateway URL). Message not sent.',
            ])->save();

            return;
        }

        $message->forceFill(['attempts' => $message->attempts + 1])->save();

        $response = Http::timeout(15)
            ->withHeaders(array_filter(['Authorization' => 'Bearer '.trim((string) Setting::get('sms_gateway_token', ''))]))
            ->post($url, [
                'to' => self::internationalNumber((string) $message->recipient),
                'message' => $message->body_snapshot,
            ]);

        if ($response->successful()) {
            $message->forceFill(['status' => 'sent', 'sent_at' => now(), 'failure_reason' => null])->save();
        } else {
            $this->fail($message, 'SMS gateway returned HTTP '.$response->status().' — '.trim(substr($response->body(), 0, 160)));
        }
    }

    private function dispatchEmail(NotificationMessage $message): void
    {
        $mailer = (string) config('mail.default', 'log');
        if ($mailer === 'log') {
            $message->forceFill([
                'status' => 'skipped',
                'attempts' => $message->attempts + 1,
                'failure_reason' => 'Email is not configured (log mailer). Message not sent.',
            ])->save();

            return;
        }

        $message->forceFill(['attempts' => $message->attempts + 1])->save();

        Mail::raw($message->body_snapshot, function ($mail) use ($message) {
            $mail->to($message->recipient)
                ->subject($message->subject ?: (Setting::get('hospital_name').' — notification'));
        });

        $message->forceFill(['status' => 'sent', 'sent_at' => now(), 'failure_reason' => null])->save();
    }

    private function fail(NotificationMessage $message, string $reason): void
    {
        $message->forceFill([
            'status' => 'failed',
            'failure_reason' => $reason,
        ])->save();
    }

    /* ------------------------------------------------------------------ */
    /* Rendering + recipients                                              */
    /* ------------------------------------------------------------------ */

    public function renderBody(string $templateKey, string $channel, array $data, ?Patient $patient = null): string
    {
        $template = NotificationTemplate::where('key', $templateKey)
            ->where('channel', $channel)->where('is_active', true)->first();

        $body = $template?->body
            ?? static::defaultTemplates()[$templateKey][$channel]
            ?? static::defaultTemplates()[$templateKey]['in_app']
            ?? '{message}';

        return $this->fill($body, $data, $patient);
    }

    public function renderSubject(string $templateKey, array $data, ?Patient $patient = null): ?string
    {
        $template = NotificationTemplate::where('key', $templateKey)
            ->where('channel', 'email')->where('is_active', true)->first();

        $subject = $template?->subject ?? static::defaultSubject($templateKey);

        return $subject ? $this->fill($subject, $data, $patient) : null;
    }

    private function fill(string $text, array $data, ?Patient $patient): string
    {
        $values = array_merge([
            'name' => $patient?->full_name ?? ($data['name'] ?? 'Patient'),
            'hospital' => (string) Setting::get('hospital_name'),
            'date' => '', 'time' => '', 'doctor' => '', 'amount' => '',
            'test' => '', 'invoice' => '', 'otp' => '', 'ambulance' => '',
            'claim' => '', 'message' => '',
        ], $data);

        foreach ($values as $key => $value) {
            $text = str_replace('{'.$key.'}', (string) $value, $text);
        }

        return trim(preg_replace('/\s+/', ' ', $text));
    }

    private function recipientFor(string $channel, ?Patient $patient): ?string
    {
        if (! $patient) {
            return null;
        }

        return match ($channel) {
            'sms', 'whatsapp' => $patient->phone,
            'email' => $patient->email,
            'in_app' => 'portal:'.$patient->mr_number,
            default => null,
        };
    }

    /** Pakistani number → international digits for wa.me / SMS gateways. */
    public static function internationalNumber(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '92')) {
            return $digits;
        }
        if (str_starts_with($digits, '0')) {
            return '92'.substr($digits, 1);
        }

        return '92'.$digits;
    }

    /* ------------------------------------------------------------------ */
    /* Triggers (called from clinical/financial services, always safe)     */
    /* ------------------------------------------------------------------ */

    /** Run a trigger; a notification problem must never break the action. */
    public function safe(callable $trigger): void
    {
        try {
            $trigger($this);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function appointmentBooked(Appointment $appointment): void
    {
        $appointment->loadMissing(['patient', 'doctor']);
        if (! $appointment->patient) {
            return;
        }

        $this->queueToPatient($appointment->patient, 'appointment_booked', [
            'date' => $appointment->date->format('d-m-Y'),
            'time' => $appointment->slotLabel(),
            'doctor' => $appointment->doctor?->name ?? 'your doctor',
        ], 'appt_booked:'.$appointment->id, $appointment, ['whatsapp', 'sms', 'in_app']);
    }

    public function appointmentReminder(Appointment $appointment): void
    {
        $appointment->loadMissing(['patient', 'doctor']);
        if (! $appointment->patient) {
            return;
        }

        $this->queueToPatient($appointment->patient, 'appointment_reminder', [
            'date' => $appointment->date->format('d-m-Y'),
            'time' => $appointment->slotLabel(),
            'doctor' => $appointment->doctor?->name ?? 'your doctor',
        ], 'appt_reminder:'.$appointment->id.':'.$appointment->date->toDateString(), $appointment, ['whatsapp', 'sms', 'in_app']);
    }

    public function labReportReady(LabOrderItem $item): void
    {
        $item->loadMissing(['order.patient', 'test']);
        $patient = $item->order?->patient;
        if (! $patient) {
            return;
        }

        $this->queueToPatient($patient, 'lab_report_ready', [
            'test' => $item->test?->name ?? 'lab',
            'date' => now()->format('d-m-Y'),
        ], 'lab_verified:'.$item->id, $item, ['whatsapp', 'in_app']);
    }

    public function radiologyReportReady(RadiologyStudy $study): void
    {
        $study->loadMissing(['patient', 'investigation']);
        if (! $study->patient) {
            return;
        }

        $this->queueToPatient($study->patient, 'radiology_report_ready', [
            'test' => $study->investigation?->name ?? 'radiology',
            'date' => now()->format('d-m-Y'),
        ], 'rad_verified:'.$study->id, $study, ['whatsapp', 'in_app']);
    }

    public function billDue(BillingInvoice $invoice): void
    {
        $invoice->loadMissing('patient');
        if (! $invoice->patient || $invoice->balancePaisa() <= 0) {
            return;
        }

        $this->queueToPatient($invoice->patient, 'bill_due', [
            'amount' => Money::pkr($invoice->balancePaisa()),
            'invoice' => $invoice->invoice_number,
        ], 'bill_due:'.$invoice->id.':'.now()->toDateString(), $invoice, ['whatsapp', 'sms', 'in_app']);
    }

    public function ambulanceDispatched(AmbulanceTrip $trip): void
    {
        $trip->loadMissing(['ambulance', 'patient']);
        $phone = $trip->caller_phone ?: $trip->patient?->phone;
        if (! $phone) {
            return;
        }

        $this->queueToPhone($phone, 'ambulance_dispatched', [
            'ambulance' => $trip->ambulance?->code ?? '',
            'name' => $trip->caller_name ?: ($trip->patient?->full_name ?? 'Caller'),
        ], 'amb_dispatched:'.$trip->id, $trip, $trip->patient, ['sms', 'whatsapp']);
    }

    public function claimDecided(InsuranceClaim $claim): void
    {
        $claim->loadMissing(['invoice.patient']);
        $patient = $claim->invoice?->patient;
        if (! $patient) {
            return;
        }

        if ($claim->status === 'approved') {
            $this->queueToPatient($patient, 'claim_approved', [
                'claim' => $claim->claim_number,
                'amount' => Money::pkr((int) $claim->approved_paisa),
            ], 'claim_approved:'.$claim->id, $claim, ['whatsapp', 'in_app']);
        } elseif ($claim->status === 'rejected') {
            $this->queueToPatient($patient, 'claim_rejected', [
                'claim' => $claim->claim_number,
            ], 'claim_rejected:'.$claim->id, $claim, ['whatsapp', 'in_app']);
        }
    }

    public function claimPaid(InsuranceClaim $claim): void
    {
        $claim->loadMissing(['invoice.patient']);
        $patient = $claim->invoice?->patient;
        if (! $patient) {
            return;
        }

        $this->queueToPatient($patient, 'claim_paid', [
            'claim' => $claim->claim_number,
            'amount' => Money::pkr((int) $claim->approved_paisa),
        ], 'claim_paid:'.$claim->id, $claim, ['whatsapp', 'in_app']);
    }

    public function dischargeReady(Admission $admission): void
    {
        $admission->loadMissing('patient');
        if (! $admission->patient || ! $admission->discharge_summary) {
            return;
        }

        $this->queueToPatient($admission->patient, 'discharge_ready', [
            'date' => $admission->discharged_at?->format('d-m-Y') ?? now()->format('d-m-Y'),
        ], 'discharge_ready:'.$admission->id, $admission, ['whatsapp', 'email', 'in_app']);
    }

    /** OTP delivery goes through this same honest pipeline. */
    public function sendPortalOtp(Patient $patient, string $plainCode, int $otpId, string $recipientPhone): void
    {
        foreach (['sms', 'whatsapp'] as $channel) {
            $this->queueMessage([
                'patient' => $patient,
                'recipient' => $recipientPhone,
                'template_key' => 'portal_otp',
                'channel' => $channel,
                'data' => ['otp' => $plainCode],
                'event_key' => 'otp:'.$otpId.':'.$channel,
                'bypass_opt_out' => true, // the patient just asked for this code
            ]);
        }
    }
}
