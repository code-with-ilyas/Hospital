<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One outbound message with an HONEST status: "sent" only after a real
 * dispatch (gateway 2xx, mail handed to the mailer, in-app stored, or a
 * staff member confirming the WhatsApp send). Queued/failed/skipped
 * always carry their reason. event_key (unique) makes every trigger
 * idempotent — the same event can never message twice on one channel.
 */
class NotificationMessage extends Model
{
    public const STATUSES = [
        'queued' => 'Queued',
        'sent' => 'Sent',
        'failed' => 'Failed — Retry',
        'skipped' => 'Skipped',
    ];

    protected $fillable = [
        'patient_id', 'user_id', 'template_key', 'channel', 'recipient',
        'subject', 'body_snapshot', 'status', 'failure_reason', 'attempts',
        'sent_at', 'sent_by', 'wa_url', 'related_type', 'related_id', 'event_key',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'attempts' => 'integer'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadgeClasses(): string
    {
        return [
            'sent' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
            'queued' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
            'failed' => 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
            'skipped' => 'bg-slate-100 text-slate-600 ring-slate-200 dark:bg-navy-800 dark:text-slate-300 dark:ring-navy-700',
        ][$this->status] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
    }

    public function channelLabel(): string
    {
        return NotificationTemplate::CHANNELS[$this->channel] ?? $this->channel;
    }

    public function channelBadgeClasses(): string
    {
        return [
            'whatsapp' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300',
            'sms' => 'bg-medical-50 text-medical-700 ring-medical-100 dark:bg-navy-800 dark:text-slate-200',
            'email' => 'bg-violet-50 text-violet-700 ring-violet-100 dark:bg-violet-950/40 dark:text-violet-300',
            'in_app' => 'bg-tealmed-50 text-tealmed-700 ring-tealmed-100 dark:bg-tealmed-950/40 dark:text-tealmed-300',
        ][$this->channel] ?? 'bg-slate-100 text-slate-600';
    }

    public function templateLabel(): string
    {
        return NotificationTemplate::KEYS[$this->template_key] ?? $this->template_key;
    }

    /**
     * Body safe for the admin log: OTP codes are visible only in
     * local/testing (so the hospital can test the portal); in production
     * the 6-digit code is masked everywhere.
     */
    public function displayBody(): string
    {
        if ($this->template_key === 'portal_otp' && ! app()->environment(['local', 'testing'])) {
            return preg_replace('/\b\d{6}\b/', '••••••', $this->body_snapshot);
        }

        return $this->body_snapshot;
    }

    /** Live search: patient name/MR/phone, recipient, template, body. */
    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(function ($q) use ($term) {
            $q->where('recipient', 'like', "%{$term}%")
                ->orWhere('template_key', 'like', "%{$term}%")
                ->orWhere('body_snapshot', 'like', "%{$term}%")
                ->orWhereHas('patient', fn ($p) => $p->where('full_name', 'like', "%{$term}%")
                    ->orWhere('mr_number', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%"));
        });
    }
}
