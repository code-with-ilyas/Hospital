<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvStockIssueItem extends Model
{
    protected $table = 'inv_stock_issue_items';

    protected $fillable = ['stock_issue_id', 'item_id', 'quantity', 'returned_quantity', 'unit_cost_paisa'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'returned_quantity' => 'integer', 'unit_cost_paisa' => 'integer'];
    }

    public function stockIssue(): BelongsTo
    {
        return $this->belongsTo(InvStockIssue::class, 'stock_issue_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InvItem::class, 'item_id');
    }

    public function outstandingQuantity(): int
    {
        return max(0, (int) $this->quantity - (int) $this->returned_quantity);
    }
}
