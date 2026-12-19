<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One receipt against an invoice. Unique receipt number + idempotency key. */
class BillingPayment extends Model
{
    public const METHODS = [
        'cash' => 'Cash',
        'card' => 'Card',
        'bank' => 'Bank Transfer',
        'online' => 'Online',
        'insurance' => 'Insurance (placeholder)',
    ];

    protected $fillable = [
        'billing_invoice_id', 'receipt_number', 'amount_paisa', 'method', 'received_by',
        'received_at', 'payment_date', 'reference', 'idempotency_key', 'notes',
    ];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'received_at' => 'datetime', 'payment_date' => 'date'];
    }

    protected static function booted(): void
    {
        static::creating(function (BillingPayment $payment) {
            if (empty($payment->receipt_number)) {
                $payment->receipt_number = static::nextReceiptNumber();
            }
            $payment->received_at ??= now();
            $payment->payment_date ??= $payment->received_at->toDateString();
        });
    }

    public static function nextReceiptNumber(): string
    {
        $last = static::where('receipt_number', 'like', 'RCV-%')
            ->orderByRaw('CAST(SUBSTR(receipt_number, 5) AS UNSIGNED) DESC')->value('receipt_number');
        $next = $last ? ((int) substr($last, 4)) + 1 : 1;
        do {
            $candidate = 'RCV-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('receipt_number', $candidate)->exists());

        return $candidate;
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? $this->method;
    }

    public function amountLabel(): string
    {
        return Money::pkr((int) $this->amount_paisa);
    }
}
