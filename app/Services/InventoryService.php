<?php

namespace App\Services;

use App\Models\BillingExpense;
use App\Models\InvGoodsReceipt;
use App\Models\InvItem;
use App\Models\InvPurchaseOrder;
use App\Models\InvStockBalance;
use App\Models\InvStockIssue;
use App\Models\InvStockIssueItem;
use App\Models\InvStockMovement;
use App\Models\InvStore;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * General inventory engine (Phase 5B) — separate from Pharmacy stock.
 *
 * Stock rules:
 *  - Balances live in inv_stock_balances (item+store) and every change is a
 *    movement row written in the same transaction; the balance row is locked
 *    (lockForUpdate) before any decrement, so stock can never go negative.
 *  - Stock increases ONLY through an approved PO + GRN, an opening-stock
 *    entry, a return, or an adjustment — the last three require a reason,
 *    the inventory.adjust permission (returns: inventory.issue) and audit.
 *  - Valuation is weighted average: avg cost is recomputed on each GRN
 *    (and opening entry) across total stock; issues are costed at the
 *    current average.
 *  - Vendor bill: one Accounts expense (Inventory Purchases) per GRN,
 *    recognised when goods are received. The PO itself creates no expense,
 *    so purchasing is never double-counted.
 */
class InventoryService
{
    /** Lock (creating if needed) the balance row for item+store. */
    private function lockedBalance(int $itemId, int $storeId): InvStockBalance
    {
        $balance = InvStockBalance::lockForUpdate()->firstOrCreate(
            ['item_id' => $itemId, 'store_id' => $storeId],
            ['quantity' => 0]
        );

        return $balance;
    }

    private function move(InvItem $item, int $storeId, string $type, int $signedQty, int $unitCostPaisa, array $meta, User $user): InvStockMovement
    {
        $balance = $this->lockedBalance($item->id, $storeId);
        $newQty = (int) $balance->quantity + $signedQty;
        if ($newQty < 0) {
            throw ValidationException::withMessages(['quantity' => "Insufficient stock of {$item->name} in this store: {$balance->quantity} available, ".abs($signedQty).' requested. Stock can never go negative.']);
        }
        $balance->update(['quantity' => $newQty]);

        return InvStockMovement::create([
            'item_id' => $item->id,
            'store_id' => $storeId,
            'type' => $type,
            'quantity' => $signedQty,
            'unit_cost_paisa' => $unitCostPaisa,
            'balance_after' => $newQty,
            'reference_type' => $meta['reference_type'] ?? null,
            'reference_id' => $meta['reference_id'] ?? null,
            'reference_label' => $meta['reference_label'] ?? null,
            'issued_to' => $meta['issued_to'] ?? null,
            'reason' => $meta['reason'] ?? null,
            'moved_by' => $user->id,
            'movement_date' => $meta['date'] ?? now()->toDateString(),
        ]);
    }

    /** Recompute weighted-average cost after stock arrives at a rate. */
    private function applyWeightedAverage(InvItem $item, int $qtyBefore, int $inQty, int $ratePaisa): void
    {
        $totalQty = $qtyBefore + $inQty;
        if ($totalQty <= 0) {
            return;
        }
        $oldAvg = (int) $item->avg_cost_paisa;
        $newAvg = intdiv(($qtyBefore * $oldAvg + $inQty * $ratePaisa) * 2 + $totalQty, 2 * $totalQty);
        $item->update(['avg_cost_paisa' => $newAvg]);
    }

    // ---------------- Purchase orders ----------------

    public function submitPo(InvPurchaseOrder $po, User $user): void
    {
        if ($po->status !== 'draft') {
            throw ValidationException::withMessages(['po' => 'Only a draft purchase order can be submitted.']);
        }
        if ($po->items()->count() === 0) {
            throw ValidationException::withMessages(['po' => 'Add at least one item line before submitting.']);
        }
        $po->update(['status' => 'pending', 'submitted_by' => $user->id, 'submitted_at' => now()]);
        AuditLogger::log('inventory.po_submitted', $po, "PO {$po->po_number} submitted for approval ({$po->totalLabel()})");
    }

    public function approvePo(InvPurchaseOrder $po, User $user): void
    {
        if ($po->status !== 'pending') {
            throw ValidationException::withMessages(['po' => 'Only a pending purchase order can be approved.']);
        }
        // Separation of duties: the creator cannot approve their own PO
        // (Super Admin may override, recorded in the audit log).
        if ((int) $po->created_by === (int) $user->id && ! $user->hasRole('Super Admin')) {
            throw ValidationException::withMessages(['po' => 'You created this purchase order, so you cannot approve it. Another approver (Inventory Manager / Admin) must approve it.']);
        }
        $po->update(['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now()]);
        AuditLogger::log('inventory.po_approved', $po, "PO {$po->po_number} approved by {$user->name} ({$po->totalLabel()})");
    }

    public function cancelPo(InvPurchaseOrder $po, User $user, string $reason): void
    {
        if (in_array($po->status, ['received', 'cancelled'], true)) {
            throw ValidationException::withMessages(['po' => 'This purchase order can no longer be cancelled.']);
        }
        if ($po->receipts()->exists()) {
            throw ValidationException::withMessages(['po' => 'Goods have already been received against this PO; it cannot be cancelled.']);
        }
        $po->update(['status' => 'cancelled', 'cancelled_by' => $user->id, 'cancel_reason' => $reason]);
        AuditLogger::log('inventory.po_cancelled', $po, "PO {$po->po_number} cancelled by {$user->name}: {$reason}");
    }

    // ---------------- Goods receiving ----------------

    /**
     * Receive goods against an approved PO. Partial receiving is allowed;
     * a line can never receive more than its remaining PO quantity.
     * $lines: [po_item_id => qty]. Creates one vendor-bill expense.
     */
    public function receiveGoods(InvPurchaseOrder $po, int $storeId, array $lines, User $user, array $meta = []): InvGoodsReceipt
    {
        return DB::transaction(function () use ($po, $storeId, $lines, $user, $meta) {
            $po = InvPurchaseOrder::lockForUpdate()->findOrFail($po->id);
            if (! $po->isReceivable()) {
                throw ValidationException::withMessages(['po' => 'Goods can only be received against an approved purchase order. This PO is '.$po->statusLabel().'.']);
            }

            $receiptItems = [];
            foreach ($lines as $poItemId => $qty) {
                $qty = (int) $qty;
                if ($qty <= 0) {
                    continue;
                }
                $poItem = $po->items()->lockForUpdate()->find($poItemId);
                if (! $poItem) {
                    throw ValidationException::withMessages(['lines' => 'A receiving line does not belong to this purchase order.']);
                }
                if ($qty > $poItem->remainingQuantity()) {
                    throw ValidationException::withMessages(['lines' => "Cannot receive {$qty} × {$poItem->item->name}: only {$poItem->remainingQuantity()} remain on {$po->po_number}."]);
                }
                $receiptItems[] = [$poItem, $qty];
            }
            if ($receiptItems === []) {
                throw ValidationException::withMessages(['lines' => 'Enter a received quantity for at least one line.']);
            }

            $grn = InvGoodsReceipt::create([
                'purchase_order_id' => $po->id,
                'store_id' => $storeId,
                'received_date' => $meta['received_date'] ?? now()->toDateString(),
                'received_by' => $user->id,
                'vendor_bill_number' => $meta['vendor_bill_number'] ?? null,
                'notes' => $meta['notes'] ?? null,
            ]);

            $receivedValue = 0;
            foreach ($receiptItems as [$poItem, $qty]) {
                $item = InvItem::lockForUpdate()->findOrFail($poItem->item_id);
                $qtyBefore = $item->totalQuantity();
                $grn->items()->create([
                    'purchase_order_item_id' => $poItem->id,
                    'item_id' => $item->id,
                    'quantity' => $qty,
                    'rate_paisa' => (int) $poItem->rate_paisa,
                ]);
                $poItem->increment('received_quantity', $qty);
                $this->move($item, $storeId, 'receipt', $qty, (int) $poItem->rate_paisa, [
                    'reference_type' => InvGoodsReceipt::class,
                    'reference_id' => $grn->id,
                    'reference_label' => $grn->grn_number.' / '.$po->po_number,
                    'date' => $grn->received_date->toDateString(),
                ], $user);
                $this->applyWeightedAverage($item, $qtyBefore, $qty, (int) $poItem->rate_paisa);
                $receivedValue += $qty * (int) $poItem->rate_paisa;
            }

            $fullyReceived = $po->items()->get()->every(fn ($i) => $i->remainingQuantity() === 0);
            $po->update(['status' => $fullyReceived ? 'received' : 'partially_received']);

            // Vendor bill → exactly one Accounts expense for this GRN.
            $billAmount = isset($meta['vendor_bill_amount_paisa']) && (int) $meta['vendor_bill_amount_paisa'] > 0
                ? (int) $meta['vendor_bill_amount_paisa'] : $receivedValue;
            $expense = BillingExpense::create([
                'category' => 'Inventory Purchases',
                'description' => "Vendor bill {$grn->grn_number} — {$po->supplier->name} ({$po->po_number})".(! empty($meta['vendor_bill_number']) ? ' bill '.$meta['vendor_bill_number'] : ''),
                'amount_paisa' => $billAmount,
                'paid_by' => $user->id,
                'expense_date' => $grn->received_date->toDateString(),
                'method' => $meta['method'] ?? 'bank',
                'reference' => $grn->grn_number,
                'created_by' => $user->id,
            ]);
            $grn->update(['vendor_bill_amount_paisa' => $billAmount, 'billing_expense_id' => $expense->id]);

            AuditLogger::log('inventory.grn_received', $grn, "GRN {$grn->grn_number} received against {$po->po_number} by {$user->name} — vendor bill ".Money::pkr($billAmount)." (expense {$expense->expense_number})");

            return $grn->fresh();
        });
    }

    // ---------------- Issues / returns / adjustments ----------------

    /** Issue stock to a department/ward/OT/ER. $lines: [item_id => qty]. */
    public function issueStock(int $storeId, string $toType, string $toName, ?int $departmentId, array $lines, User $user, ?string $notes = null, ?string $date = null): InvStockIssue
    {
        return DB::transaction(function () use ($storeId, $toType, $toName, $departmentId, $lines, $user, $notes, $date) {
            $issue = InvStockIssue::create([
                'store_id' => $storeId,
                'issued_to_type' => $toType,
                'issued_to_name' => $toName,
                'department_id' => $departmentId,
                'issue_date' => $date ?? now()->toDateString(),
                'status' => 'issued',
                'issued_by' => $user->id,
                'notes' => $notes,
            ]);
            $any = false;
            foreach ($lines as $itemId => $qty) {
                $qty = (int) $qty;
                if ($qty <= 0) {
                    continue;
                }
                $item = InvItem::lockForUpdate()->findOrFail($itemId);
                $this->move($item, $storeId, 'issue', -$qty, (int) $item->avg_cost_paisa, [
                    'reference_type' => InvStockIssue::class,
                    'reference_id' => $issue->id,
                    'reference_label' => $issue->issue_number,
                    'issued_to' => $issue->toLabel(),
                    'date' => $issue->issue_date->toDateString(),
                ], $user);
                $issue->items()->create([
                    'item_id' => $item->id,
                    'quantity' => $qty,
                    'unit_cost_paisa' => (int) $item->avg_cost_paisa,
                ]);
                $any = true;
            }
            if (! $any) {
                throw ValidationException::withMessages(['lines' => 'Enter an issue quantity for at least one item.']);
            }
            AuditLogger::log('inventory.stock_issued', $issue, "Stock issued {$issue->issue_number} to {$issue->toLabel()} by {$user->name}");

            return $issue->fresh();
        });
    }

    public function returnStock(int $issueItemId, int $qty, User $user, ?string $reason = null): void
    {
        DB::transaction(function () use ($issueItemId, $qty, $user, $reason) {
            $issueItem = InvStockIssueItem::lockForUpdate()->findOrFail($issueItemId);
            if ($qty <= 0 || $qty > $issueItem->outstandingQuantity()) {
                throw ValidationException::withMessages(['quantity' => "Return quantity must be between 1 and {$issueItem->outstandingQuantity()} (the outstanding issued quantity)."]);
            }
            $issue = $issueItem->stockIssue;
            $item = InvItem::lockForUpdate()->findOrFail($issueItem->item_id);
            $this->move($item, (int) $issue->store_id, 'return', $qty, (int) $issueItem->unit_cost_paisa, [
                'reference_type' => InvStockIssue::class,
                'reference_id' => $issue->id,
                'reference_label' => $issue->issue_number,
                'issued_to' => $issue->toLabel(),
                'reason' => $reason,
            ], $user);
            $issueItem->increment('returned_quantity', $qty);
            $issue->refresh();
            $allReturned = $issue->items->every(fn ($i) => $i->outstandingQuantity() === 0);
            $anyReturned = $issue->items->sum('returned_quantity') > 0;
            $issue->update(['status' => $allReturned ? 'returned' : ($anyReturned ? 'partially_returned' : 'issued')]);
            AuditLogger::log('inventory.stock_returned', $issue, "Stock returned: {$qty} × {$item->name} against {$issue->issue_number} by {$user->name}");
        });
    }

    /** Opening stock entry (separate from purchasing; reason + audit required). */
    public function openingStock(InvItem $item, int $storeId, int $qty, int $ratePaisa, string $reason, User $user): void
    {
        if ($qty <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Opening quantity must be greater than zero.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required for opening stock.']);
        }
        DB::transaction(function () use ($item, $storeId, $qty, $ratePaisa, $reason, $user) {
            $item = InvItem::lockForUpdate()->findOrFail($item->id);
            $qtyBefore = $item->totalQuantity();
            $this->move($item, $storeId, 'opening', $qty, $ratePaisa, ['reason' => $reason], $user);
            $this->applyWeightedAverage($item, $qtyBefore, $qty, $ratePaisa);
        });
        AuditLogger::log('inventory.opening_stock', $item, "Opening stock: {$qty} × {$item->name} by {$user->name}: {$reason}");
    }

    /** Manual adjustment (+/−) with a mandatory reason; never below zero. */
    public function adjustStock(InvItem $item, int $storeId, int $signedQty, string $reason, User $user): void
    {
        if ($signedQty === 0) {
            throw ValidationException::withMessages(['quantity' => 'Adjustment quantity cannot be zero.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required for a stock adjustment.']);
        }
        DB::transaction(function () use ($item, $storeId, $signedQty, $reason, $user) {
            $item = InvItem::lockForUpdate()->findOrFail($item->id);
            $this->move($item, $storeId, 'adjustment', $signedQty, (int) $item->avg_cost_paisa, ['reason' => $reason], $user);
        });
        AuditLogger::log('inventory.stock_adjusted', $item, "Stock adjusted {$signedQty} × {$item->name} by {$user->name}: {$reason}");
    }

    // ---------------- Reports ----------------

    public function lowStockItems()
    {
        return InvItem::where('is_active', true)->with('balances')->orderBy('name')->get()
            ->filter(fn (InvItem $i) => $i->isLowStock())->values();
    }

    /** Store-wise stock + valuation rows. */
    public function storeWiseStock(): array
    {
        $rows = [];
        $grandTotal = 0;
        foreach (InvStore::active()->get() as $store) {
            $balances = InvStockBalance::where('store_id', $store->id)->where('quantity', '>', 0)->with('item')->get();
            $value = (int) $balances->sum(fn ($b) => (int) $b->quantity * (int) $b->item->avg_cost_paisa);
            $rows[] = ['store' => $store, 'balances' => $balances, 'value_paisa' => $value, 'items' => $balances->count()];
            $grandTotal += $value;
        }

        return ['stores' => $rows, 'grand_total_paisa' => $grandTotal];
    }
}
