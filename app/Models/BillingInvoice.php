<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Unified patient invoice. Totals are always recomputed server-side from
 * charges / payments / advances / refunds in integer paisa. A paid invoice
 * is immutable — corrections happen through Void or Refund only.
 */
class BillingInvoice extends Model
{
    public const STATUSES = [
        'unpaid' => 'Unpaid',
        'partial' => 'Partial',
        'paid' => 'Paid',
        'void' => 'Void',
    ];

    public const DISCOUNT_STATUSES = [
        'none' => 'No discount',
        'direct' => 'Cashier discount',
        'pending' => 'Approval pending',
        'approved' => 'Admin approved',
        'rejected' => 'Rejected',
    ];

    protected $fillable = [
        'invoice_number', 'patient_id', 'admission_id', 'opd_visit_id', 'doctor_id',
        'encounter_key', 'invoice_date', 'subtotal_paisa', 'discount_paisa', 'discount_percent',
        'discount_status', 'discount_reason', 'discount_requested_by', 'discount_approved_by',
        'discount_approved_at', 'tax_percent', 'tax_paisa', 'total_paisa', 'paid_paisa',
        'refunded_paisa', 'status', 'void_reason', 'voided_by', 'voided_at', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date', 'discount_approved_at' => 'datetime', 'voided_at' => 'datetime',
            'subtotal_paisa' => 'integer', 'discount_paisa' => 'integer', 'tax_paisa' => 'integer',
            'total_paisa' => 'integer', 'paid_paisa' => 'integer', 'refunded_paisa' => 'integer',
            'discount_percent' => 'decimal:2', 'tax_percent' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (BillingInvoice $invoice) {
            if (empty($invoice->invoice_number)) {
                $invoice->invoice_number = static::nextInvoiceNumber();
            }
            $invoice->invoice_date ??= now()->toDateString();
            if (empty($invoice->created_by) && auth()->check()) {
                $invoice->created_by = auth()->id();
            }
        });
    }

    /** Sequential, DB-unique invoice number: INV-000001, INV-000002, … */
    public static function nextInvoiceNumber(): string
    {
        $last = static::where('invoice_number', 'like', 'INV-%')
            ->orderByRaw('CAST(SUBSTR(invoice_number, 5) AS UNSIGNED) DESC')->value('invoice_number');
        $next = $last ? ((int) substr($last, 4)) + 1 : 1;
        do {
            $candidate = 'INV-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('invoice_number', $candidate)->exists());

        return $candidate;
    }

    public function charges(): HasMany
    {
        return $this->hasMany(BillingCharge::class)->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BillingPayment::class)->orderBy('received_at')->orderBy('id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(BillingRefund::class)->orderBy('refunded_at')->orderBy('id');
    }

    public function advanceApplications(): HasMany
    {
        return $this->hasMany(BillingAdvanceApplication::class)->orderBy('id');
    }

    public function discountRequests(): HasMany
    {
        return $this->hasMany(BillingDiscountRequest::class)->latest('id');
    }

    public function insuranceClaims(): HasMany
    {
        return $this->hasMany(InsuranceClaim::class)->latest('id');
    }

    /** The invoice's single active insurance claim, if any (Phase 6A). */
    public function insuranceClaimActive(): HasMany
    {
        return $this->hasMany(InsuranceClaim::class)->whereNotNull('active_invoice_key');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function opdVisit(): BelongsTo
    {
        return $this->belongsTo(OpdVisit::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function discountApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discount_approved_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /** Gross collected (payments + applied advances), before refunds. */
    public function grossCollectedPaisa(): int
    {
        return (int) $this->paid_paisa;
    }

    /** Money actually kept: gross collected minus refunds. */
    public function netCollectedPaisa(): int
    {
        return (int) $this->paid_paisa - (int) $this->refunded_paisa;
    }

    public function balancePaisa(): int
    {
        if ($this->status === 'void') {
            return 0;
        }

        return max(0, (int) $this->total_paisa - $this->netCollectedPaisa());
    }

    public function isVoid(): bool
    {
        return $this->status === 'void';
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    /** Charges / discount may change only while money is still outstanding. */
    public function isEditable(): bool
    {
        return in_array($this->status, ['unpaid', 'partial'], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadgeClasses(): string
    {
        return [
            'unpaid' => 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
            'partial' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
            'paid' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
            'void' => 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-navy-800 dark:text-slate-400 dark:ring-navy-700',
        ][$this->status] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
    }

    public function encounterLabel(): string
    {
        if ($this->admission) {
            return 'IPD '.$this->admission->admission_number;
        }
        if ($this->opdVisit) {
            return 'OPD '.$this->opdVisit->token.' · '.$this->opdVisit->visit_date->format('d-m-Y');
        }

        return 'General';
    }

    public function ageDays(): int
    {
        return max(0, (int) $this->invoice_date->startOfDay()->diffInDays(now()->startOfDay()));
    }

    public function agingBucket(): string
    {
        $days = $this->ageDays();

        return match (true) {
            $days <= 30 => '0-30',
            $days <= 60 => '31-60',
            $days <= 90 => '61-90',
            default => '90+',
        };
    }

    public function totalLabel(): string
    {
        return Money::pkr((int) $this->total_paisa);
    }

    public function balanceLabel(): string
    {
        return Money::pkr($this->balancePaisa());
    }

    public function receivedLabel(): string
    {
        return Money::pkr($this->netCollectedPaisa());
    }

    /** wa.me link with a polite baqaya reminder (phone normalised to +92…). */
    public function whatsappReminderUrl(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->patient?->phone);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '92'.substr($digits, 1);
        } elseif (! str_starts_with($digits, '92') && strlen($digits) === 10) {
            $digits = '92'.$digits;
        }

        $text = 'Assalam-o-Alaikum '.$this->patient->full_name.', your hospital bill '
            .$this->invoice_number.' has a balance due of '.$this->balanceLabel()
            .'. Please pay at your earliest convenience. Thank you. — '
            .Setting::get('hospital_name');

        return 'https://wa.me/'.$digits.'?text='.urlencode($text);
    }

    public function scopeOutstanding($query)
    {
        return $query->whereIn('status', ['unpaid', 'partial']);
    }

    /** Doctor scoping: a linked doctor sees only their own patients' invoices. */
    public function scopeVisibleTo($query, User $user)
    {
        $doctor = $user->doctorProfile;
        if ($doctor && ! $user->canAny(['billing.manage', 'billing.collect'])) {
            return $query->where('doctor_id', $doctor->id);
        }

        return $query;
    }

    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('invoice_number', 'like', "%{$term}%")
            ->orWhereHas('patient', fn ($p) => $p->where('full_name', 'like', "%{$term}%")
                ->orWhere('mr_number', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%"))
            ->orWhereHas('admission', fn ($a) => $a->where('admission_number', 'like', "%{$term}%")));
    }
}
