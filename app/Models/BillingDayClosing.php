<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cashier day closing. Expected = opening + cash receipts (payments +
 * advances) − cash refunds − cash expenses. Once closed, that cashier/date
 * rejects backdated cash entries.
 */
class BillingDayClosing extends Model
{
    protected $fillable = [
        'cashier_id', 'closing_date', 'opening_paisa', 'cash_receipts_paisa', 'cash_refunds_paisa',
        'cash_expenses_paisa', 'expected_paisa', 'counted_paisa', 'difference_paisa',
        'difference_reason', 'closed_by', 'closed_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'closing_date' => 'date', 'closed_at' => 'datetime',
            'opening_paisa' => 'integer', 'cash_receipts_paisa' => 'integer',
            'cash_refunds_paisa' => 'integer', 'cash_expenses_paisa' => 'integer',
            'expected_paisa' => 'integer', 'counted_paisa' => 'integer', 'difference_paisa' => 'integer',
        ];
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isMatched(): bool
    {
        return (int) $this->difference_paisa === 0;
    }

    public function expectedLabel(): string
    {
        return Money::pkr((int) $this->expected_paisa);
    }

    public function countedLabel(): string
    {
        return Money::pkr((int) $this->counted_paisa);
    }

    public function differenceLabel(): string
    {
        return Money::pkr((int) $this->difference_paisa);
    }
}
