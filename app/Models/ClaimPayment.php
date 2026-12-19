<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money received from the insurance company for one claim. Each row links
 * to the Phase 5 billing payment it created; the shared idempotency key
 * makes a double submit harmless.
 */
class ClaimPayment extends Model
{
    protected $fillable = [
        'insurance_claim_id', 'billing_payment_id', 'amount_paisa', 'payment_date',
        'reference', 'idempotency_key', 'received_by', 'notes',
    ];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'payment_date' => 'date'];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(InsuranceClaim::class, 'insurance_claim_id');
    }

    public function billingPayment(): BelongsTo
    {
        return $this->belongsTo(BillingPayment::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function amountLabel(): string
    {
        return Money::pkr((int) $this->amount_paisa);
    }
}
