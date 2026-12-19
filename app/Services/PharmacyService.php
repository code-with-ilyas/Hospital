<?php

namespace App\Services;

use App\Models\Dispensation;
use App\Models\DoctorOrder;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Patient;
use App\Models\PharmacyBill;
use App\Models\PrescriptionItem;
use App\Models\StockAdjustment;
use App\Support\AllergyChecker;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pharmacy dispensing + stock rules (Phase 4A safety rules):
 *  - FEFO: earliest-expiry batch is dispensed first.
 *  - An expired batch can NEVER be dispensed (checked inside the
 *    transaction, under row lock — admin included).
 *  - Stock can never go negative: batches are locked and decremented
 *    transactionally; asking for more than available fails cleanly.
 *  - Allergy conflicts block dispensing until the pharmacist confirms
 *    with a reason (audited).
 */
class PharmacyService
{
    /**
     * Dispense $quantity of a medicine, FEFO across batches (or from one
     * pharmacist-chosen non-expired batch). Creates the pharmacy bill +
     * lines and updates the source prescription item / doctor order.
     *
     * @throws ValidationException
     */
    public function dispense(
        Medicine $medicine,
        int $quantity,
        ?Patient $patient = null,
        ?PrescriptionItem $prescriptionItem = null,
        ?DoctorOrder $doctorOrder = null,
        ?int $batchId = null,
        ?string $allergyOverrideReason = null,
        ?string $walkInName = null,
        ?string $notes = null,
    ): PharmacyBill {
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'Enter a quantity of at least 1.']);
        }

        // Allergy gate — checked before any stock moves.
        $conflict = AllergyChecker::conflict($patient, $medicine);
        if ($conflict && blank($allergyOverrideReason)) {
            throw ValidationException::withMessages([
                'allergy_override_reason' => "ALLERGY ALERT: {$patient->full_name} is allergic to {$patient->allergies}. "
                    ."{$medicine->displayName()} matches \"{$conflict}\". Confirm with the doctor, then enter the override reason to dispense.",
            ]);
        }

        return DB::transaction(function () use ($medicine, $quantity, $patient, $prescriptionItem, $doctorOrder, $batchId, $allergyOverrideReason, $walkInName, $notes, $conflict) {
            // Lock the medicine's batches in FEFO order so two pharmacists
            // dispensing at once can never drive stock negative.
            $batches = MedicineBatch::where('medicine_id', $medicine->id)
                ->lockForUpdate()
                ->orderBy('expiry_date')->orderBy('id')
                ->get();

            if ($batchId) {
                $chosen = $batches->firstWhere('id', $batchId);
                if (! $chosen) {
                    throw ValidationException::withMessages(['batch_id' => 'The selected batch does not belong to this medicine.']);
                }
                if ($chosen->isExpired()) {
                    throw ValidationException::withMessages([
                        'batch_id' => "Batch {$chosen->batch_number} expired on {$chosen->expiry_date->format('d-m-Y')} — expired medicine can never be dispensed.",
                    ]);
                }
                if ($chosen->status !== 'active') {
                    throw ValidationException::withMessages(['batch_id' => "Batch {$chosen->batch_number} is {$chosen->status} and cannot be dispensed."]);
                }
                $batches = collect([$chosen]);
            } else {
                $batches = $batches->filter(fn (MedicineBatch $b) => $b->isDispensable())->values();
            }

            $available = (int) $batches->sum('quantity');
            if ($available < $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => "Not enough stock: only {$available} {$medicine->unit}(s) of {$medicine->displayName()} are dispensable (expired batches are blocked). "
                        .'Dispense a smaller quantity for a partial dispense, or receive more stock.',
                ]);
            }

            $sourceType = $prescriptionItem ? 'opd_prescription' : ($doctorOrder ? 'ipd_order' : 'walk_in');
            $bill = PharmacyBill::create([
                'patient_id' => $patient?->id,
                'walk_in_name' => $patient ? null : $walkInName,
                'source_type' => $sourceType,
                'total_paisa' => 0,
                'status' => 'unpaid',
            ]);

            $remaining = $quantity;
            $total = 0;
            foreach ($batches as $batch) {
                if ($remaining <= 0) {
                    break;
                }
                // Re-check expiry under the lock — the hard safety rule.
                if ($batch->isExpired()) {
                    throw ValidationException::withMessages([
                        'batch_id' => "Batch {$batch->batch_number} expired on {$batch->expiry_date->format('d-m-Y')} — expired medicine can never be dispensed.",
                    ]);
                }
                $take = min($remaining, (int) $batch->quantity);
                if ($take <= 0) {
                    continue;
                }
                $batch->quantity -= $take;
                $batch->save();

                $lineTotal = $take * (int) $medicine->sale_price_paisa;
                $dispensation = Dispensation::create([
                    'pharmacy_bill_id' => $bill->id,
                    'patient_id' => $patient?->id,
                    'source_type' => $sourceType,
                    'prescription_item_id' => $prescriptionItem?->id,
                    'doctor_order_id' => $doctorOrder?->id,
                    'medicine_id' => $medicine->id,
                    'medicine_batch_id' => $batch->id,
                    'quantity' => $take,
                    'unit_price_paisa' => (int) $medicine->sale_price_paisa,
                    'total_paisa' => $lineTotal,
                    'dispensed_by' => auth()->id(),
                    'dispensed_at' => now(),
                    'allergy_warning' => (bool) $conflict,
                    'allergy_override_reason' => $conflict ? $allergyOverrideReason : null,
                    'notes' => $notes,
                ]);
                $bill->lines()->create([
                    'dispensation_id' => $dispensation->id,
                    'medicine_id' => $medicine->id,
                    'description' => $medicine->displayName().' · Batch '.$batch->batch_number,
                    'quantity' => $take,
                    'unit_price_paisa' => (int) $medicine->sale_price_paisa,
                    'total_paisa' => $lineTotal,
                ]);
                $total += $lineTotal;
                $remaining -= $take;
            }

            $bill->update(['total_paisa' => $total]);

            // Track partial dispensing on the source row.
            if ($prescriptionItem) {
                $prescriptionItem->dispensed_quantity += $quantity;
                $prescriptionItem->medicine_id ??= $medicine->id;
                $prescriptionItem->refreshDispenseStatus();
            }
            if ($doctorOrder) {
                $doctorOrder->dispensed_quantity += $quantity;
                $doctorOrder->medicine_id ??= $medicine->id;
                $doctorOrder->refreshDispenseStatus();
            }

            AuditLogger::log('pharmacy.dispensed', $bill,
                "Dispensed {$quantity} × {$medicine->displayName()} to ".($patient?->full_name ?? ($walkInName ?: 'walk-in customer'))
                ." — bill {$bill->bill_number}, {$bill->totalLabel()}",
                ['medicine_id' => $medicine->id, 'quantity' => $quantity, 'source' => $sourceType]);

            if ($conflict) {
                AuditLogger::log('pharmacy.allergy_override', $bill,
                    "Allergy override: {$medicine->displayName()} dispensed to {$patient?->full_name} despite allergy \"{$patient?->allergies}\" (matched \"{$conflict}\"). Reason: {$allergyOverrideReason}",
                    ['medicine_id' => $medicine->id, 'matched' => $conflict]);
            }

            return $bill->fresh(['lines', 'dispensations.batch', 'patient']);
        });
    }

    /**
     * Adjust a batch's stock with a mandatory reason (audited).
     * Destroy/return remove the remaining quantity and close the batch.
     *
     * @throws ValidationException
     */
    public function adjustStock(MedicineBatch $batch, string $type, int $quantity, string $reason): StockAdjustment
    {
        return DB::transaction(function () use ($batch, $type, $quantity, $reason) {
            $locked = MedicineBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            $change = match ($type) {
                'increase' => abs($quantity),
                'decrease', 'damage' => -abs($quantity),
                'return', 'destroy' => -$locked->quantity,
                default => throw ValidationException::withMessages(['type' => 'Choose a valid adjustment type.']),
            };

            $after = $locked->quantity + $change;
            if ($after < 0) {
                throw ValidationException::withMessages([
                    'quantity' => "Batch {$locked->batch_number} only has {$locked->quantity} unit(s) — stock cannot go below zero.",
                ]);
            }

            $locked->quantity = $after;
            if ($type === 'return') {
                $locked->status = 'returned';
            }
            if ($type === 'destroy') {
                $locked->status = 'destroyed';
            }
            $locked->save();

            $adjustment = StockAdjustment::create([
                'medicine_batch_id' => $locked->id,
                'type' => $type,
                'quantity_change' => $change,
                'quantity_after' => $after,
                'reason' => $reason,
                'adjusted_by' => auth()->id(),
            ]);

            AuditLogger::log('pharmacy.stock_adjusted', $locked,
                "Stock {$adjustment->typeLabel()}: batch {$locked->batch_number} ({$locked->medicine->displayName()}) "
                .($change >= 0 ? '+' : '')."{$change} → {$after}. Reason: {$reason}",
                ['type' => $type, 'change' => $change, 'after' => $after]);

            return $adjustment;
        });
    }

    /** Low-stock medicines (dispensable qty at or below reorder level). */
    public function lowStockMedicines()
    {
        return Medicine::active()->with('batches')->orderBy('name')->get()
            ->filter(fn (Medicine $m) => $m->isLowStock())->values();
    }

    /** Active batches expiring within 30 days (still dispensable). */
    public function expiringSoonBatches()
    {
        return MedicineBatch::with('medicine')
            ->where('status', 'active')->where('quantity', '>', 0)
            ->whereDate('expiry_date', '>=', now()->toDateString())
            ->whereDate('expiry_date', '<=', now()->addDays(30)->toDateString())
            ->orderBy('expiry_date')->get();
    }

    /** Expired batches still holding stock (blocked — return/destroy only). */
    public function expiredBatches()
    {
        return MedicineBatch::with('medicine')
            ->where('status', 'active')->where('quantity', '>', 0)
            ->whereDate('expiry_date', '<', now()->toDateString())
            ->orderBy('expiry_date')->get();
    }
}
