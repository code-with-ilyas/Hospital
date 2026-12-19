<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LabOrderItem extends Model
{
    public const STATUSES = [
        'ordered' => 'Sample Pending',
        'sample_collected' => 'Sample Collected',
        'processing' => 'Processing',
        'result_entered' => 'Result Entered — Verify',
        'sent_back' => 'Sent Back for Correction',
        'verified' => 'Verified',
    ];

    protected $fillable = [
        'lab_order_id', 'lab_test_id', 'status', 'sample_id',
        'sample_collected_at', 'sample_collected_by', 'result_entered_by',
        'result_entered_at', 'verified_by', 'verified_at', 'sent_back_reason',
        'has_critical', 'price_paisa',
    ];

    protected function casts(): array
    {
        return [
            'sample_collected_at' => 'datetime', 'result_entered_at' => 'datetime',
            'verified_at' => 'datetime', 'has_critical' => 'boolean', 'price_paisa' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LabOrder::class, 'lab_order_id');
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(LabTest::class, 'lab_test_id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(LabResult::class)->orderBy('id');
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sample_collected_by');
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'result_entered_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function isVerified(): bool
    {
        return $this->status === 'verified';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadgeClasses(): string
    {
        return [
            'ordered' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
            'sample_collected' => 'bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700',
            'processing' => 'bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700',
            'result_entered' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
            'sent_back' => 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
            'verified' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
        ][$this->status] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
    }

    public function priceLabel(): string
    {
        return Money::format((int) $this->price_paisa);
    }

    /** Verified-only rule: unverified items are invisible outside lab staff. */
    public function scopeVisibleTo($query, User $user)
    {
        if ($user->canAny(['lab.collect', 'lab.results', 'lab.verify'])) {
            return $query;
        }

        return $query->where('status', 'verified');
    }

    public function scopeVerified($query)
    {
        return $query->where('status', 'verified');
    }
}
