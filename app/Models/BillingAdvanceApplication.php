<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingAdvanceApplication extends Model
{
    protected $fillable = ['billing_advance_id', 'billing_invoice_id', 'amount_paisa', 'applied_by', 'applied_at'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'applied_at' => 'datetime'];
    }

    public function advance(): BelongsTo
    {
        return $this->belongsTo(BillingAdvance::class, 'billing_advance_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }

    public function applier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }
}
