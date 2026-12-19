<?php

namespace App\Http\Controllers;

use App\Models\NotificationMessage;
use App\Models\NotificationPreference;
use App\Models\NotificationTemplate;
use App\Models\Patient;
use App\Services\NotificationService;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Phase 6B Notification Center (staff): honest message log with live
 * search + status/channel filters, retry, WhatsApp human-dispatch
 * confirmation, manual send, Admin-only templates, and per-patient
 * channel preferences. The Phase 1 bell (notifications.index) is
 * untouched.
 */
class NotificationCenterController extends Controller
{
    public function __construct(private NotificationService $notifications) {}

    public function index(Request $request): View
    {
        $messages = NotificationMessage::with(['patient', 'sentBy'])
            ->search($request->input('q'))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('channel'), fn ($q) => $q->where('channel', $request->channel))
            ->latest('id')
            ->paginate(5)->withQueryString();

        $today = now()->toDateString();
        $kpis = [
            'sent_today' => NotificationMessage::where('status', 'sent')->whereDate('sent_at', $today)->count(),
            'sent_whatsapp' => NotificationMessage::where('status', 'sent')->where('channel', 'whatsapp')->whereDate('sent_at', $today)->count(),
            'sent_sms' => NotificationMessage::where('status', 'sent')->where('channel', 'sms')->whereDate('sent_at', $today)->count(),
            'sent_email' => NotificationMessage::where('status', 'sent')->where('channel', 'email')->whereDate('sent_at', $today)->count(),
            'queued' => NotificationMessage::where('status', 'queued')->count(),
            'failed' => NotificationMessage::where('status', 'failed')->count(),
            'reminders_tomorrow' => \App\Models\Appointment::active()->whereDate('date', now()->addDay()->toDateString())->count(),
        ];

        $patients = Patient::where('status', 'active')->orderBy('full_name')->limit(100)->get(['id', 'full_name', 'mr_number', 'phone']);

        return view('notifications.center', compact('messages', 'kpis', 'patients'));
    }

    /** Manual send: patient + template/channel (audited). */
    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'template_key' => ['required', 'string', 'max:60'],
            'channel' => ['required', 'in:whatsapp,sms,email,in_app'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        $patient = Patient::findOrFail($data['patient_id']);

        $message = $this->notifications->queueMessage([
            'patient' => $patient,
            'template_key' => $data['template_key'],
            'channel' => $data['channel'],
            'data' => ['message' => $data['message'] ?? ''],
            'event_key' => 'manual:'.Str::uuid(),
        ]);

        AuditLogger::log('notifications.manual_sent', $message,
            "Manual {$message->channelLabel()} message to {$patient->full_name} ({$patient->mr_number}) — status {$message->statusLabel()}");

        return back()->with('success', "Message to {$patient->full_name} is now {$message->statusLabel()}".($message->failure_reason ? ' — '.$message->failure_reason : '.'));
    }

    public function retry(NotificationMessage $message): RedirectResponse
    {
        $result = $this->notifications->retry($message, auth()->user());

        return back()->with('success', "Message #{$result->id} retried — now {$result->statusLabel()} (attempt {$result->attempts}).".($result->failure_reason ? ' '.$result->failure_reason : ''));
    }

    /** Staff opened WhatsApp and sent — record the human dispatch. */
    public function whatsappSent(NotificationMessage $message): RedirectResponse
    {
        $result = $this->notifications->markWhatsappSent($message, auth()->user());

        return back()->with('success', "WhatsApp message #{$result->id} marked sent at ".$result->sent_at->format('d-m-Y h:i A').'.');
    }

    /** Per-patient channel opt-in/out (audited). */
    public function updatePreference(Request $request, Patient $patient): RedirectResponse
    {
        $preference = NotificationPreference::forPatient($patient);
        $preference->update([
            'whatsapp_opt_in' => $request->boolean('whatsapp_opt_in'),
            'sms_opt_in' => $request->boolean('sms_opt_in'),
            'email_opt_in' => $request->boolean('email_opt_in'),
            'in_app_opt_in' => $request->boolean('in_app_opt_in'),
        ]);

        AuditLogger::log('notifications.preference_updated', $patient,
            "Notification preferences updated for {$patient->full_name} ({$patient->mr_number}): WhatsApp ".($preference->whatsapp_opt_in ? 'on' : 'off').', SMS '.($preference->sms_opt_in ? 'on' : 'off').', Email '.($preference->email_opt_in ? 'on' : 'off').', In-App '.($preference->in_app_opt_in ? 'on' : 'off'));

        return back()->with('success', "Notification preferences saved for {$patient->full_name}.");
    }

    /* ------------------------------------------------------------------ */
    /* Templates (Admin only — notifications.templates)                    */
    /* ------------------------------------------------------------------ */

    public function templates(Request $request): View
    {
        $templates = NotificationTemplate::with('updatedBy')
            ->when($request->filled('q'), fn ($q) => $q->where('key', 'like', '%'.$request->q.'%')->orWhere('body', 'like', '%'.$request->q.'%'))
            ->orderBy('key')->orderBy('channel')
            ->paginate(5)->withQueryString();

        return view('notifications.templates', compact('templates'));
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:60'],
            'channel' => ['required', 'in:whatsapp,sms,email,in_app'],
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $template = NotificationTemplate::updateOrCreate(
            ['key' => $data['key'], 'channel' => $data['channel']],
            ['subject' => $data['subject'] ?? null, 'body' => $data['body'], 'is_active' => true, 'updated_by' => auth()->id()]
        );

        AuditLogger::log('notifications.template_saved', $template,
            "Notification template saved: {$template->keyLabel()} ({$template->channelLabel()})");

        return back()->with('success', "Template {$template->keyLabel()} ({$template->channelLabel()}) saved.");
    }

    public function updateTemplate(Request $request, NotificationTemplate $template): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $template->update([
            'subject' => $data['subject'] ?? null,
            'body' => $data['body'],
            'is_active' => $request->boolean('is_active', true),
            'updated_by' => auth()->id(),
        ]);

        AuditLogger::log('notifications.template_updated', $template,
            "Notification template edited: {$template->keyLabel()} ({$template->channelLabel()})");

        return back()->with('success', "Template {$template->keyLabel()} updated.");
    }

    public function destroyTemplate(NotificationTemplate $template): RedirectResponse
    {
        AuditLogger::log('notifications.template_deleted', $template,
            "Notification template deleted: {$template->keyLabel()} ({$template->channelLabel()}) — built-in default will be used");
        $template->delete();

        return back()->with('success', 'Template deleted. The built-in default text will be used for this message.');
    }
}
