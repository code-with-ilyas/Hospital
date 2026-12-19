<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PharmacyBill extends Model
{
    public const SOURCES = [
        'opd_prescription' => 'OPD Prescription',
        'ipd_order' => 'IPD Order',
        'walk_in' => 'Walk-in Counter Sale',
    ];

    protected $fillable = ['bill_number', 'patient_id', 'walk_in_name', 'source_type', 'total_paisa', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['total_paisa' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (PharmacyBill $bill) {
            if (empty($bill->bill_number)) {
                $bill->bill_number = static::nextBillNumber();
            }
            if (empty($bill->created_by) && auth()->check()) {
                $bill->created_by = auth()->id();
            }
        });
    }

    public static function nextBillNumber(): string
    {
        $last = static::where('bill_number', 'like', 'PHB-%')
            ->orderByRaw('CAST(SUBSTR(bill_number, 5) AS UNSIGNED) DESC')->value('bill_number');
        $next = $last ? ((int) substr($last, 4)) + 1 : 1;
        do {
            $candidate = 'PHB-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('bill_number', $candidate)->exists());

        return $candidate;
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PharmacyBillLine::class);
    }

    public function dispensations(): HasMany
    {
        return $this->hasMany(Dispensation::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function totalLabel(): string
    {
        return Money::format((int) $this->total_paisa);
    }

    public function customerLabel(): string
    {
        return $this->patient?->full_name ?? ($this->walk_in_name ?: 'Walk-in Customer');
    }
}
