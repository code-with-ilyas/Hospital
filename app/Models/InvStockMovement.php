<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvStockMovement extends Model
{
    protected $table = 'inv_stock_movements';

    public const TYPES = ['opening' => 'Opening Stock', 'receipt' => 'GRN Receipt', 'issue' => 'Issue', 'return' => 'Return', 'adjustment' => 'Adjustment'];

    protected $fillable = ['item_id', 'store_id', 'type', 'quantity', 'unit_cost_paisa', 'balance_after', 'reference_type', 'reference_id', 'reference_label', 'issued_to', 'reason', 'moved_by', 'movement_date'];

    protected function casts(): array
    {
        return ['movement_date' => 'date', 'quantity' => 'integer', 'unit_cost_paisa' => 'integer', 'balance_after' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InvItem::class, 'item_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(InvStore::class, 'store_id');
    }

    public function mover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moved_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function quantityLabel(): string
    {
        return ($this->quantity > 0 ? '+' : '').$this->quantity;
    }

    public function valueLabel(): string
    {
        return Money::pkr(abs((int) $this->quantity) * (int) $this->unit_cost_paisa);
    }
}
