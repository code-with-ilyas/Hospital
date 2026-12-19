<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One portal OTP challenge. The code itself is never stored — only its
 * bcrypt hash. Single-use (consumed_at), 5-minute expiry, and after 5
 * failed attempts the challenge locks for 15 minutes (locked_until).
 */
class PatientPortalOtp extends Model
{
    public const PURPOSES = ['login' => 'Portal Login', 'phone_update' => 'Phone Update'];

    public const MAX_ATTEMPTS = 5;

    public const LOCK_MINUTES = 15;

    public const VALID_MINUTES = 5;

    protected $fillable = [
        'patient_id', 'mr_number', 'phone', 'purpose', 'otp_hash',
        'expires_at', 'attempts', 'consumed_at', 'locked_until', 'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'locked_until' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function isUsable(): bool
    {
        return $this->consumed_at === null
            && $this->expires_at->isFuture()
            && ($this->locked_until === null || $this->locked_until->isPast());
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }
}
