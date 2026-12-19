<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Per-patient channel opt-in/out. An opted-out channel is skipped, never sent. */
class NotificationPreference extends Model
{
    protected $fillable = [
        'patient_id', 'whatsapp_opt_in', 'sms_opt_in', 'email_opt_in', 'in_app_opt_in',
    ];

    protected function casts(): array
    {
        return [
            'whatsapp_opt_in' => 'boolean',
            'sms_opt_in' => 'boolean',
            'email_opt_in' => 'boolean',
            'in_app_opt_in' => 'boolean',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function allows(string $channel): bool
    {
        return match ($channel) {
            'whatsapp' => (bool) $this->whatsapp_opt_in,
            'sms' => (bool) $this->sms_opt_in,
            'email' => (bool) $this->email_opt_in,
            'in_app' => (bool) $this->in_app_opt_in,
            default => true,
        };
    }

    public static function forPatient(Patient $patient): self
    {
        // fresh() so DB defaults (all opt-in) are loaded on a new row.
        return static::firstOrCreate(['patient_id' => $patient->id])->fresh();
    }
}
