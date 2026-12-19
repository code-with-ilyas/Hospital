<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvGoodsReceiptItem extends Model
{
    protected $table = 'inv_goods_receipt_items';

    protected $fillable = ['goods_receipt_id', 'purchase_order_item_id', 'item_id', 'quantity', 'rate_paisa'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'rate_paisa' => 'integer'];
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(InvGoodsReceipt::class, 'goods_receipt_id');
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(InvPurchaseOrderItem::class, 'purchase_order_item_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InvItem::class, 'item_id');
    }
}
