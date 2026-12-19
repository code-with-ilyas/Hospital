<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LabTest extends Model
{
    public const CATEGORIES = ['Haematology', 'Biochemistry', 'Microbiology', 'Serology', 'Hormones', 'Urinalysis', 'Other'];

    public const SAMPLE_TYPES = ['Blood', 'Urine', 'Sputum', 'Stool', 'Swab', 'CSF', 'Other'];

    protected $fillable = ['name', 'code', 'category', 'sample_type', 'price_paisa', 'turnaround_hours', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'price_paisa' => 'integer', 'turnaround_hours' => 'integer'];
    }

    public function parameters(): HasMany
    {
        return $this->hasMany(LabTestParameter::class)->orderBy('sort_order')->orderBy('id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(LabOrderItem::class);
    }

    public function priceLabel(): string
    {
        return Money::format((int) $this->price_paisa);
    }

    public function turnaroundLabel(): string
    {
        if (! $this->turnaround_hours) {
            return '—';
        }

        return $this->turnaround_hours >= 24
            ? round($this->turnaround_hours / 24, 1).' day(s)'
            : $this->turnaround_hours.' hour(s)';
    }

    /** Match a free-text OPD lab request name to the catalog. */
    public static function matchByName(?string $name): ?self
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        return static::where('is_active', true)
            ->where(fn ($q) => $q->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->orWhereRaw('LOWER(code) = ?', [mb_strtolower($name)]))
            ->first()
            ?? static::where('is_active', true)->get()
                ->first(fn (self $t) => str_contains(mb_strtolower($name), mb_strtolower($t->code))
                    || str_contains(mb_strtolower($t->name), mb_strtolower($name)));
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
            ->orWhere('code', 'like', "%{$term}%")
            ->orWhere('category', 'like', "%{$term}%"));
    }
}
