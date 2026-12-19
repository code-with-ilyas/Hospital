<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PharmacyBillLine extends Model
{
    protected $fillable = [
        'pharmacy_bill_id', 'dispensation_id', 'medicine_id', 'description',
        'quantity', 'unit_price_paisa', 'total_paisa',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_price_paisa' => 'integer', 'total_paisa' => 'integer'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(PharmacyBill::class, 'pharmacy_bill_id');
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function totalLabel(): string
    {
        return Money::format((int) $this->total_paisa);
    }
}
