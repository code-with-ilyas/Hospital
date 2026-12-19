<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAdjustment extends Model
{
    public const TYPES = [
        'increase' => 'Stock Increase',
        'decrease' => 'Stock Decrease',
        'damage' => 'Damaged',
        'return' => 'Returned to Supplier',
        'destroy' => 'Destroyed (expired/unusable)',
    ];

    protected $fillable = ['medicine_batch_id', 'type', 'quantity_change', 'quantity_after', 'reason', 'adjusted_by'];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MedicineBatch::class, 'medicine_batch_id');
    }

    public function adjuster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
