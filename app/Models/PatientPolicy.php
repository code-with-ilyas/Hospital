<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class PatientPolicy extends Model
{
    public const STATUSES = [
        'active' => 'Active',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'patient_id', 'insurance_company_id', 'policy_number', 'coverage_percent',
        'coverage_limit_paisa', 'start_date', 'expiry_date', 'status', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date', 'expiry_date' => 'date',
            'coverage_percent' => 'decimal:2', 'coverage_limit_paisa' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PatientPolicy $policy) {
            if (empty($policy->created_by) && auth()->check()) {
                $policy->created_by = auth()->id();
            }
        });
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(InsuranceCompany::class, 'insurance_company_id');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(InsuranceClaim::class)->latest('id');
    }

    /** Expired = cancelled, or the expiry date has passed. */
    public function isExpired(?Carbon $on = null): bool
    {
        $on ??= now();

        return $this->status !== 'active' || $this->expiry_date->lt($on->copy()->startOfDay());
    }

    public function isUsable(?Carbon $on = null): bool
    {
        $on ??= now();

        return ! $this->isExpired($on) && $this->start_date->lte($on->copy()->startOfDay());
    }

    public function daysToExpiry(): int
    {
        return (int) now()->startOfDay()->diffInDays($this->expiry_date->copy()->startOfDay(), false);
    }

    public function expiryBadge(): array
    {
        if ($this->status !== 'active') {
            return ['Cancelled', 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-navy-800 dark:text-slate-400 dark:ring-navy-700'];
        }
        $days = $this->daysToExpiry();
        if ($days < 0) {
            return ['Expired', 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900'];
        }
        if ($days <= 30) {
            return ['Expiring in '.$days.' day(s)', 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900'];
        }

        return ['Active', 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900'];
    }

    public function coverageLabel(): string
    {
        $parts = [];
        if ($this->coverage_percent !== null) {
            $parts[] = rtrim(rtrim(number_format((float) $this->coverage_percent, 2), '0'), '.').'%';
        }
        if ($this->coverage_limit_paisa !== null) {
            $parts[] = 'up to '.Money::pkr((int) $this->coverage_limit_paisa);
        }

        return $parts ? implode(' · ', $parts) : 'Full invoice (no cap recorded)';
    }

    /** Suggested claim ceiling for an invoice total, from percent and/or limit. */
    public function eligiblePaisa(int $invoiceTotalPaisa): int
    {
        $eligible = $invoiceTotalPaisa;
        if ($this->coverage_percent !== null) {
            $eligible = min($eligible, (int) floor($invoiceTotalPaisa * ((float) $this->coverage_percent) / 100));
        }
        if ($this->coverage_limit_paisa !== null) {
            $eligible = min($eligible, (int) $this->coverage_limit_paisa);
        }

        return max(0, $eligible);
    }

    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('policy_number', 'like', "%{$term}%")
            ->orWhereHas('patient', fn ($p) => $p->where('full_name', 'like', "%{$term}%")
                ->orWhere('mr_number', 'like', "%{$term}%"))
            ->orWhereHas('company', fn ($c) => $c->where('name', 'like', "%{$term}%")));
    }
}
