<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvItem extends Model
{
    protected $table = 'inv_items';

    public const CATEGORIES = ['Surgical', 'Medical Supplies', 'Lab Supplies', 'Stationery', 'Equipment', 'Housekeeping', 'General'];

    protected $fillable = ['code', 'name', 'category', 'unit', 'reorder_level', 'avg_cost_paisa', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'reorder_level' => 'integer', 'avg_cost_paisa' => 'integer'];
    }

    public function balances(): HasMany
    {
        return $this->hasMany(InvStockBalance::class, 'item_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InvStockMovement::class, 'item_id')->latest('movement_date')->latest('id');
    }

    public function totalQuantity(): int
    {
        return (int) $this->balances()->sum('quantity');
    }

    public function quantityInStore(int $storeId): int
    {
        return (int) ($this->balances()->where('store_id', $storeId)->value('quantity') ?? 0);
    }

    public function isLowStock(): bool
    {
        return $this->is_active && $this->totalQuantity() <= (int) $this->reorder_level;
    }

    public function stockLabel(): string
    {
        return $this->totalQuantity().' '.$this->unit;
    }

    public function avgCostLabel(): string
    {
        return Money::pkr((int) $this->avg_cost_paisa);
    }

    public function valuationPaisa(): int
    {
        return $this->totalQuantity() * (int) $this->avg_cost_paisa;
    }

    public function scopeSearch($q, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $q;
        }

return $q->where(fn ($x) => $x->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%")->orWhere('category', 'like', "%{$term}%"));
    }
}
