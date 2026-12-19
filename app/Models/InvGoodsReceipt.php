<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvGoodsReceipt extends Model
{
    protected $table = 'inv_goods_receipts';

    protected $fillable = ['grn_number', 'purchase_order_id', 'store_id', 'received_date', 'received_by', 'vendor_bill_number', 'vendor_bill_amount_paisa', 'billing_expense_id', 'notes'];

    protected function casts(): array
    {
        return ['received_date' => 'date', 'vendor_bill_amount_paisa' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (InvGoodsReceipt $g) {
            if (empty($g->grn_number)) {
                $g->grn_number = static::nextNumber();
            } $g->received_date ??= now()->toDateString();
            if (empty($g->received_by) && auth()->check()) {
                $g->received_by = auth()->id();
            }
        });
    }

    public static function nextNumber(): string
    {
        $last = static::where('grn_number', 'like', 'GRN-%')->orderByRaw('CAST(SUBSTR(grn_number,5) AS UNSIGNED) DESC')->value('grn_number');
        $next = $last ? ((int) substr($last, 4)) + 1 : 1;
        do {
            $c = 'GRN-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('grn_number', $c)->exists());

        return $c;
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(InvPurchaseOrder::class, 'purchase_order_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(InvStore::class, 'store_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(BillingExpense::class, 'billing_expense_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvGoodsReceiptItem::class, 'goods_receipt_id');
    }

    public function receivedValuePaisa(): int
    {
        return (int) $this->items->sum(fn ($i) => (int) $i->quantity * (int) $i->rate_paisa);
    }

    public function billLabel(): string
    {
        return Money::pkr((int) ($this->vendor_bill_amount_paisa ?? 0));
    }
}
