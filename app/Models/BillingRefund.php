<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money returned against an invoice. The original payment is never deleted. */
class BillingRefund extends Model
{
    protected $fillable = [
        'refund_number', 'billing_invoice_id', 'billing_payment_id', 'amount_paisa', 'method',
        'reason', 'refunded_by', 'refunded_at', 'payment_date', 'idempotency_key',
    ];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'refunded_at' => 'datetime', 'payment_date' => 'date'];
    }

    protected static function booted(): void
    {
        static::creating(function (BillingRefund $refund) {
            if (empty($refund->refund_number)) {
                $refund->refund_number = static::nextRefundNumber();
            }
            $refund->refunded_at ??= now();
            $refund->payment_date ??= $refund->refunded_at->toDateString();
        });
    }

    public static function nextRefundNumber(): string
    {
        $last = static::where('refund_number', 'like', 'REF-%')
            ->orderByRaw('CAST(SUBSTR(refund_number, 5) AS UNSIGNED) DESC')->value('refund_number');
        $next = $last ? ((int) substr($last, 4)) + 1 : 1;
        do {
            $candidate = 'REF-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('refund_number', $candidate)->exists());

        return $candidate;
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(BillingPayment::class, 'billing_payment_id');
    }

    public function refunder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    public function amountLabel(): string
    {
        return Money::pkr((int) $this->amount_paisa);
    }
}
