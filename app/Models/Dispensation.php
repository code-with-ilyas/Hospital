<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Dispensation extends Model
{
    protected $fillable = [
        'pharmacy_bill_id', 'patient_id', 'source_type', 'prescription_item_id',
        'doctor_order_id', 'medicine_id', 'medicine_batch_id', 'quantity',
        'unit_price_paisa', 'total_paisa', 'dispensed_by', 'dispensed_at',
        'allergy_warning', 'allergy_override_reason', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'dispensed_at' => 'datetime', 'allergy_warning' => 'boolean',
            'quantity' => 'integer', 'unit_price_paisa' => 'integer', 'total_paisa' => 'integer',
        ];
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MedicineBatch::class, 'medicine_batch_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function dispenser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispensed_by');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(PharmacyBill::class, 'pharmacy_bill_id');
    }

    public function prescriptionItem(): BelongsTo
    {
        return $this->belongsTo(PrescriptionItem::class);
    }

    public function doctorOrder(): BelongsTo
    {
        return $this->belongsTo(DoctorOrder::class);
    }

    public function totalLabel(): string
    {
        return Money::format((int) $this->total_paisa);
    }

    public function sourceLabel(): string
    {
        return PharmacyBill::SOURCES[$this->source_type] ?? $this->source_type;
    }
}
