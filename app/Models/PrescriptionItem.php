<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrescriptionItem extends Model
{
    public const DISPENSE_STATUSES = [
        'pending' => 'Ready to Dispense',
        'partial' => 'Partially Dispensed',
        'dispensed' => 'Dispensed',
    ];

    protected $fillable = [
        'prescription_id', 'medicine_name', 'dosage', 'frequency',
        'duration_days', 'instructions', 'sort_order',
        // Phase 4A pharmacy link + partial-dispense tracking
        'medicine_id', 'quantity', 'dispensed_quantity', 'dispense_status',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'dispensed_quantity' => 'integer'];
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function dispensations(): HasMany
    {
        return $this->hasMany(Dispensation::class)->latest('dispensed_at')->latest('id');
    }

    /** Catalog medicine: the linked one, else a name match (free-text rows). */
    public function catalogMedicine(): ?Medicine
    {
        return $this->medicine ?? Medicine::matchByName($this->medicine_name);
    }

    /**
     * Total quantity the doctor prescribed: the explicit quantity when set,
     * else doses-per-day (parsed from frequency like "1+0+1") × days.
     */
    public function prescribedQuantity(): int
    {
        if ($this->quantity) {
            return (int) $this->quantity;
        }

        $frequency = mb_strtolower(trim((string) $this->frequency));
        $perDay = 1;
        if (str_contains($frequency, '+')) {
            $perDay = max(1, array_sum(array_map('intval', explode('+', $frequency))));
        } elseif (preg_match('/four|qid|4\s*times/', $frequency)) {
            $perDay = 4;
        } elseif (preg_match('/three|tds|tid|3\s*times/', $frequency)) {
            $perDay = 3;
        } elseif (preg_match('/twice|bd|bid|2\s*times/', $frequency)) {
            $perDay = 2;
        }

        return $perDay * max(1, (int) ($this->duration_days ?: 1));
    }

    public function pendingQuantity(): int
    {
        return max(0, $this->prescribedQuantity() - (int) $this->dispensed_quantity);
    }

    public function dispenseStatusLabel(): string
    {
        return self::DISPENSE_STATUSES[$this->dispense_status] ?? $this->dispense_status;
    }

    /** Recompute pending/partial/dispensed from the dispensed quantity. */
    public function refreshDispenseStatus(): void
    {
        $this->dispense_status = match (true) {
            $this->dispensed_quantity <= 0 => 'pending',
            $this->dispensed_quantity >= $this->prescribedQuantity() => 'dispensed',
            default => 'partial',
        };
        $this->save();
    }
}
