<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Medicine extends Model
{
    public const FORMS = ['Tablet', 'Capsule', 'Syrup', 'Injection', 'Drops', 'Cream', 'Inhaler', 'Sachet', 'Other'];

    public const UNITS = ['tablet', 'capsule', 'vial', 'ampoule', 'bottle', 'sachet', 'tube', 'piece'];

    protected $fillable = [
        'name', 'generic_name', 'form', 'strength', 'unit', 'category',
        'sale_price_paisa', 'reorder_level', 'allergy_group', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sale_price_paisa' => 'integer', 'reorder_level' => 'integer'];
    }

    public function batches(): HasMany
    {
        return $this->hasMany(MedicineBatch::class)->orderBy('expiry_date')->orderBy('id');
    }

    public function dispensations(): HasMany
    {
        return $this->hasMany(Dispensation::class)->latest('dispensed_at')->latest('id');
    }

    /** Dispensable stock: active, non-expired batches only (FEFO order). */
    public function dispensableBatches()
    {
        return $this->batches()->dispensable();
    }

    public function stockQuantity(): int
    {
        if ($this->relationLoaded('batches')) {
            return (int) $this->batches->filter(fn (MedicineBatch $b) => $b->isDispensable())->sum('quantity');
        }

        return (int) $this->dispensableBatches()->sum('quantity');
    }

    public function isLowStock(): bool
    {
        return $this->stockQuantity() <= (int) $this->reorder_level;
    }

    /** The batch FEFO will pick first (earliest expiry, still dispensable). */
    public function fefoBatch(): ?MedicineBatch
    {
        if ($this->relationLoaded('batches')) {
            return $this->batches->filter(fn (MedicineBatch $b) => $b->isDispensable())->sortBy('expiry_date')->first();
        }

        return $this->dispensableBatches()->first();
    }

    public function displayName(): string
    {
        $name = $this->name;
        if ($this->generic_name && mb_strtolower($this->generic_name) !== mb_strtolower($this->name)) {
            $name .= ' ('.$this->generic_name.')';
        }
        if ($this->strength) {
            $name .= ' '.$this->strength;
        }

        return $name;
    }

    public function salePriceLabel(): string
    {
        return Money::format((int) $this->sale_price_paisa);
    }

    /** Match a free-text prescription/order medicine name to the catalog. */
    public static function matchByName(?string $name): ?self
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        $exact = static::where('is_active', true)
            ->where(fn ($q) => $q->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->orWhereRaw('LOWER(generic_name) = ?', [mb_strtolower($name)]))
            ->first();
        if ($exact) {
            return $exact;
        }

        // "Paracetamol 500mg" → generic/brand contained in the text.
        return static::where('is_active', true)->get()
            ->first(function (self $m) use ($name) {
                $haystack = mb_strtolower($name);
                foreach ([$m->generic_name, $m->name] as $candidate) {
                    $candidate = trim((string) $candidate);
                    if ($candidate !== '' && str_contains($haystack, mb_strtolower($candidate))) {
                        return true;
                    }
                }

                return false;
            });
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('name', 'like', "%{$term}%")
            ->orWhere('generic_name', 'like', "%{$term}%")
            ->orWhere('category', 'like', "%{$term}%")
            ->orWhere('form', 'like', "%{$term}%"));
    }
}
