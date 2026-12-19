<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One insurance claim against one finalized Phase 5 invoice. The unique
 * active_invoice_key is the database guard: while a claim is draft …
 * paid, no second claim can be opened on the same invoice. A rejected or
 * cancelled claim frees the key, and the next claim links back through
 * previous_claim_id so the history is never lost.
 */
class InsuranceClaim extends Model
{
    public const STATUSES = [
        'draft' => 'Draft',
        'submitted' => 'Submitted — Awaiting Company',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'paid' => 'Paid',
        'cancelled' => 'Cancelled',
    ];

    /** Statuses that hold the invoice's single claim slot. */
    public const ACTIVE_STATUSES = ['draft', 'submitted', 'approved', 'paid'];

    protected $fillable = [
        'claim_number', 'billing_invoice_id', 'patient_policy_id', 'patient_id',
        'previous_claim_id', 'claimed_paisa', 'approved_paisa', 'paid_paisa',
        'status', 'rejection_reason', 'submitted_at', 'decided_at', 'decided_by',
        'paid_at', 'notes', 'active_invoice_key', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime', 'decided_at' => 'datetime', 'paid_at' => 'datetime',
            'claimed_paisa' => 'integer', 'approved_paisa' => 'integer', 'paid_paisa' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (InsuranceClaim $claim) {
            if (empty($claim->claim_number)) {
                $claim->claim_number = static::nextClaimNumber();
            }
            if (empty($claim->created_by) && auth()->check()) {
                $claim->created_by = auth()->id();
            }
        });

        static::saving(function (InsuranceClaim $claim) {
            $claim->active_invoice_key = $claim->computeActiveInvoiceKey();
        });
    }

    public static function nextClaimNumber(): string
    {
        $last = static::where('claim_number', 'like', 'CLM-%')
            ->orderByRaw('CAST(SUBSTR(claim_number, 5) AS UNSIGNED) DESC')->value('claim_number');
        $next = $last ? ((int) substr($last, 4)) + 1 : 1;
        do {
            $candidate = 'CLM-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('claim_number', $candidate)->exists());

        return $candidate;
    }

    public function computeActiveInvoiceKey(): ?string
    {
        return $this->isActive() ? 'inv:'.$this->billing_invoice_id : null;
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(PatientPolicy::class, 'patient_policy_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function previousClaim(): BelongsTo
    {
        return $this->belongsTo(InsuranceClaim::class, 'previous_claim_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ClaimDocument::class)->latest('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ClaimPayment::class)->latest('payment_date')->latest('id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Short badge label for tight list columns. */
    public function statusShortLabel(): string
    {
        return [
            'draft' => 'Draft',
            'submitted' => 'Submitted',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'paid' => 'Paid',
            'cancelled' => 'Cancelled',
        ][$this->status] ?? $this->status;
    }

    public function statusBadgeClasses(): string
    {
        return [
            'draft' => 'bg-slate-100 text-slate-600 ring-slate-200 dark:bg-navy-800 dark:text-slate-300 dark:ring-navy-700',
            'submitted' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
            'approved' => 'bg-tealmed-50 text-tealmed-700 ring-tealmed-100 dark:bg-tealmed-950/40 dark:text-tealmed-300 dark:ring-tealmed-900',
            'rejected' => 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
            'paid' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
            'cancelled' => 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-navy-800 dark:text-slate-400 dark:ring-navy-700',
        ][$this->status] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
    }

    /** Patient payable = invoice total − approved amount (server-side paisa math). */
    public function patientPayablePaisa(): int
    {
        $total = (int) ($this->invoice?->total_paisa ?? 0);

        return max(0, $total - (int) ($this->approved_paisa ?? 0));
    }

    public function notCoveredPaisa(): int
    {
        return max(0, (int) $this->claimed_paisa - (int) ($this->approved_paisa ?? 0));
    }

    public function companyOutstandingPaisa(): int
    {
        return max(0, (int) ($this->approved_paisa ?? 0) - (int) $this->paid_paisa);
    }

    /** Days the claim has been sitting with the company (aging). */
    public function agingDays(): ?int
    {
        if (! $this->submitted_at) {
            return null;
        }
        $end = $this->decided_at ?? now();

        return max(0, (int) $this->submitted_at->startOfDay()->diffInDays($end->copy()->startOfDay()));
    }

    public function claimedLabel(): string
    {
        return Money::pkr((int) $this->claimed_paisa);
    }

    public function approvedLabel(): string
    {
        return $this->approved_paisa === null ? '—' : Money::pkr((int) $this->approved_paisa);
    }

    public function patientPayableLabel(): string
    {
        return Money::pkr($this->patientPayablePaisa());
    }

    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('claim_number', 'like', "%{$term}%")
            ->orWhereHas('patient', fn ($p) => $p->where('full_name', 'like', "%{$term}%")
                ->orWhere('mr_number', 'like', "%{$term}%"))
            ->orWhereHas('invoice', fn ($i) => $i->where('invoice_number', 'like', "%{$term}%"))
            ->orWhereHas('policy', fn ($p) => $p->where('policy_number', 'like', "%{$term}%")
                ->orWhereHas('company', fn ($c) => $c->where('name', 'like', "%{$term}%"))));
    }
}
