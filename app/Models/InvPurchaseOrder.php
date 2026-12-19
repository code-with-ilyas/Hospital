<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvPurchaseOrder extends Model
{
    protected $table = 'inv_purchase_orders';

    public const STATUSES = ['draft' => 'Draft', 'pending' => 'Awaiting Approval', 'approved' => 'Approved', 'partially_received' => 'Partially Received', 'received' => 'Received', 'cancelled' => 'Cancelled'];

    protected $fillable = ['po_number', 'supplier_id', 'status', 'order_date', 'expected_date', 'total_paisa', 'created_by', 'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'cancelled_by', 'cancel_reason', 'notes'];

    protected function casts(): array
    {
        return ['order_date' => 'date', 'expected_date' => 'date', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'total_paisa' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (InvPurchaseOrder $po) {
            if (empty($po->po_number)) {
                $po->po_number = static::nextNumber();
            } $po->order_date ??= now()->toDateString();
            if (empty($po->created_by) && auth()->check()) {
                $po->created_by = auth()->id();
            }
        });
    }

    public static function nextNumber(): string
    {
        $last = static::where('po_number', 'like', 'PO-%')->orderByRaw('CAST(SUBSTR(po_number,4) AS UNSIGNED) DESC')->value('po_number');
        $next = $last ? ((int) substr($last, 3)) + 1 : 1;
        do {
            $c = 'PO-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('po_number', $c)->exists());

        return $c;
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(InvSupplier::class, 'supplier_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvPurchaseOrderItem::class, 'purchase_order_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(InvGoodsReceipt::class, 'purchase_order_id')->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadgeClasses(): string
    {
        return ['draft' => 'bg-slate-100 text-slate-600 ring-slate-200 dark:bg-navy-800 dark:text-slate-300', 'pending' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300', 'approved' => 'bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200', 'partially_received' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300', 'received' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300', 'cancelled' => 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300'][$this->status] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
    }

    public function totalLabel(): string
    {
        return Money::pkr((int) $this->total_paisa);
    }

    public function isReceivable(): bool
    {
        return in_array($this->status, ['approved', 'partially_received'], true);
    }

    public function recalculateTotal(): void
    {
        $this->total_paisa = (int) $this->items()->sum('amount_paisa');
        $this->save();
    }

    public function scopeSearch($q, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $q;
        }

return $q->where(fn ($x) => $x->where('po_number', 'like', "%{$term}%")->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$term}%")));
    }
}
