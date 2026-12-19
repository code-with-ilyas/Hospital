<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RadiologyInvestigation extends Model
{
    public const MODALITIES = [
        'xray' => 'X-Ray',
        'ultrasound' => 'Ultrasound',
        'ct' => 'CT Scan',
        'mri' => 'MRI',
        'ecg' => 'ECG',
        'other' => 'Other',
    ];

    protected $fillable = [
        'name', 'code', 'modality', 'price_paisa', 'preparation_instructions',
        'default_room', 'duration_minutes', 'is_active',
    ];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'is_active' => 'boolean'];
    }

    public function studies(): HasMany
    {
        return $this->hasMany(RadiologyStudy::class);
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
            ->orWhere('modality', 'like', "%{$term}%"));
    }

    public function modalityLabel(): string
    {
        return self::MODALITIES[$this->modality] ?? $this->modality;
    }

    public function priceLabel(): string
    {
        return Money::format((int) $this->price_paisa);
    }

    /** Catalog match for an OPD free-text radiology request (name or code). */
    public static function matchByName(string $name): ?self
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }

        return static::active()
            ->where(fn ($q) => $q->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->orWhereRaw('LOWER(code) = ?', [mb_strtolower($name)]))
            ->first()
            ?? static::active()->where('name', 'like', "%{$name}%")->orderBy('name')->first();
    }
}
