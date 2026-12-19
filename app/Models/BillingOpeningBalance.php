<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingOpeningBalance extends Model
{
    protected $fillable = ['cashier_id', 'balance_date', 'opening_paisa', 'entered_by', 'notes'];

    protected function casts(): array
    {
        return ['balance_date' => 'date', 'opening_paisa' => 'integer'];
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function openingLabel(): string
    {
        return Money::pkr((int) $this->opening_paisa);
    }
}
