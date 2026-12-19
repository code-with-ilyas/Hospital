<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvPurchaseOrderItem extends Model
{
    protected $table = 'inv_purchase_order_items';

    protected $fillable = ['purchase_order_id', 'item_id', 'quantity', 'rate_paisa', 'amount_paisa', 'received_quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'rate_paisa' => 'integer', 'amount_paisa' => 'integer', 'received_quantity' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(fn (InvPurchaseOrderItem $i) => $i->amount_paisa = (int) $i->quantity * (int) $i->rate_paisa);
        static::updating(fn (InvPurchaseOrderItem $i) => $i->amount_paisa = (int) $i->quantity * (int) $i->rate_paisa);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(InvPurchaseOrder::class, 'purchase_order_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InvItem::class, 'item_id');
    }

    public function remainingQuantity(): int
    {
        return max(0, (int) $this->quantity - (int) $this->received_quantity);
    }

    public function amountLabel(): string
    {
        return Money::pkr((int) $this->amount_paisa);
    }
}
