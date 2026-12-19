<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Admin-editable message template per channel. Placeholders: {name},
 * {date}, {time}, {doctor}, {amount}, {hospital}, {test}, {invoice},
 * {otp}, {ambulance}, {claim}.
 */
class NotificationTemplate extends Model
{
    public const KEYS = [
        'portal_otp' => 'Portal Login OTP',
        'appointment_booked' => 'Appointment Booked',
        'appointment_reminder' => 'Appointment Reminder',
        'lab_report_ready' => 'Lab Report Ready',
        'radiology_report_ready' => 'Radiology Report Ready',
        'bill_due' => 'Bill Due (Baqaya)',
        'ambulance_dispatched' => 'Ambulance Dispatched',
        'claim_approved' => 'Insurance Claim Approved',
        'claim_rejected' => 'Insurance Claim Rejected',
        'claim_paid' => 'Insurance Claim Paid',
        'discharge_ready' => 'Discharge Summary Ready',
        'manual' => 'Manual Message',
    ];

    public const CHANNELS = [
        'whatsapp' => 'WhatsApp',
        'sms' => 'SMS',
        'email' => 'Email',
        'in_app' => 'In-App (Portal)',
    ];

    protected $fillable = ['key', 'channel', 'subject', 'body', 'is_active', 'updated_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function keyLabel(): string
    {
        return self::KEYS[$this->key] ?? $this->key;
    }

    public function channelLabel(): string
    {
        return self::CHANNELS[$this->channel] ?? $this->channel;
    }
}
