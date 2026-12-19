<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class MedicineBatch extends Model
{
    public const STATUSES = ['active' => 'Active', 'returned' => 'Returned', 'destroyed' => 'Destroyed'];

    protected $fillable = [
        'medicine_id', 'batch_number', 'expiry_date', 'quantity', 'initial_quantity',
        'purchase_price_paisa', 'supplier', 'received_at', 'status',
    ];

    protected function casts(): array
    {
        return ['expiry_date' => 'date', 'received_at' => 'date', 'quantity' => 'integer'];
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(StockAdjustment::class)->latest('id');
    }

    public function isExpired(): bool
    {
        return $this->expiry_date->lt(Carbon::today());
    }

    public function isExpiringSoon(): bool
    {
        return ! $this->isExpired() && $this->expiry_date->lte(Carbon::today()->addDays(30));
    }

    public function daysToExpiry(): int
    {
        return (int) Carbon::today()->diffInDays($this->expiry_date, false);
    }

    /** An expired batch can NEVER be dispensed — by anyone, admin included. */
    public function isDispensable(): bool
    {
        return $this->status === 'active' && ! $this->isExpired() && $this->quantity > 0;
    }

    public function statusLabel(): string
    {
        if ($this->status === 'destroyed') {
            return 'Destroyed';
        }
        if ($this->status === 'returned') {
            return 'Returned';
        }
        if ($this->isExpired()) {
            return 'BLOCKED — Expired';
        }
        if ($this->quantity <= 0) {
            return 'Out of Stock';
        }
        if ($this->isExpiringSoon()) {
            return $this->daysToExpiry().' days left';
        }

        return 'In Stock';
    }

    public function statusBadgeClasses(): string
    {
        if ($this->status !== 'active') {
            return 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-navy-800 dark:text-slate-400 dark:ring-navy-700';
        }
        if ($this->isExpired()) {
            return 'bg-red-600 text-white ring-red-600';
        }
        if ($this->quantity <= 0) {
            return 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-navy-800 dark:text-slate-400 dark:ring-navy-700';
        }
        if ($this->isExpiringSoon()) {
            return 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900';
        }

        return 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900';
    }

    public function purchasePriceLabel(): string
    {
        return Money::format((int) $this->purchase_price_paisa);
    }

    /** Dispensable batches in FEFO order (earliest expiry first). */
    public function scopeDispensable($query)
    {
        return $query->where('status', 'active')
            ->where('quantity', '>', 0)
            ->whereDate('expiry_date', '>=', Carbon::today()->toDateString())
            ->orderBy('expiry_date')->orderBy('id');
    }

    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('batch_number', 'like', "%{$term}%")
            ->orWhere('supplier', 'like', "%{$term}%")
            ->orWhereHas('medicine', fn ($m) => $m->where('name', 'like', "%{$term}%")->orWhere('generic_name', 'like', "%{$term}%")));
    }
}
