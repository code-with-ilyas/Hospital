<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Billable service catalog entry (name + paisa price). Charges snapshot the price. */
class BillingService extends Model
{
    public const CATEGORIES = ['General', 'Consultation', 'Procedure', 'Ward', 'Diagnostics', 'OT', 'Other'];

    protected $fillable = ['name', 'code', 'category', 'price_paisa', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (BillingService $service) {
            if (empty($service->created_by) && auth()->check()) {
                $service->created_by = auth()->id();
            }
        });
    }

    public function charges(): HasMany
    {
        return $this->hasMany(BillingCharge::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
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

    public function priceLabel(): string
    {
        return Money::pkr((int) $this->price_paisa);
    }
}
