<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpdBill extends Model
{
    public const STATUSES = ['unpaid' => 'Unpaid', 'partial' => 'Partial', 'paid' => 'Paid'];

    public const METHODS = ['cash' => 'Cash', 'card' => 'Card', 'bank' => 'Bank Transfer'];

    protected $fillable = [
        'opd_visit_id', 'patient_id', 'doctor_id', 'consultation_fee', 'services_total',
        'discount', 'total', 'paid', 'status', 'payment_method', 'paid_at', 'collected_by',
    ];

    protected function casts(): array
    {
        return [
            'consultation_fee' => 'decimal:2',
            'services_total' => 'decimal:2',
            'discount' => 'decimal:2',
            'total' => 'decimal:2',
            'paid' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function balance(): float
    {
        return max(0, (float) $this->total - (float) $this->paid);
    }

    public function recalculateStatus(): void
    {
        $this->total = max(0, (float) $this->consultation_fee + (float) $this->services_total - (float) $this->discount);
        $this->status = $this->paid >= $this->total && $this->total > 0 ? 'paid' : ($this->paid > 0 ? 'partial' : 'unpaid');
        if ($this->total <= 0) {
            $this->status = 'paid';
        }
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(OpdVisit::class, 'opd_visit_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }
}
