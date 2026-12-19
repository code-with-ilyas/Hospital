<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One billable charge with a price snapshot. Source charges (OPD / IPD bed /
 * doctor visit / pharmacy / lab / radiology / OT) carry a unique source_key,
 * so the same source record can never be charged — or invoiced — twice.
 */
class BillingCharge extends Model
{
    public const SOURCES = [
        'opd' => 'OPD',
        'ipd_bed' => 'IPD Bed',
        'ipd_visit' => 'Doctor Visit',
        'pharmacy' => 'Pharmacy',
        'lab' => 'Lab',
        'radiology' => 'Radiology',
        'ot' => 'OT',
        'ambulance' => 'Ambulance',
        'manual' => 'Manual',
        'service' => 'Service',
    ];

    protected $fillable = [
        'billing_invoice_id', 'patient_id', 'admission_id', 'opd_visit_id', 'doctor_id',
        'billing_service_id', 'source', 'source_type', 'source_id', 'source_key',
        'description', 'quantity', 'unit_price_paisa', 'amount_paisa', 'charge_date', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer', 'unit_price_paisa' => 'integer', 'amount_paisa' => 'integer',
            'charge_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (BillingCharge $charge) {
            $charge->amount_paisa = (int) $charge->quantity * (int) $charge->unit_price_paisa;
            $charge->charge_date ??= now()->toDateString();
            if (empty($charge->created_by) && auth()->check()) {
                $charge->created_by = auth()->id();
            }
        });
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function opdVisit(): BelongsTo
    {
        return $this->belongsTo(OpdVisit::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(BillingService::class, 'billing_service_id');
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? $this->source;
    }

    public function sourceBadgeClasses(): string
    {
        return [
            'opd' => 'bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700',
            'ipd_bed' => 'bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700',
            'ipd_visit' => 'bg-tealmed-50 text-tealmed-700 ring-tealmed-100 dark:bg-tealmed-950/40 dark:text-tealmed-300 dark:ring-tealmed-900',
            'pharmacy' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
            'lab' => 'bg-tealmed-50 text-tealmed-700 ring-tealmed-100 dark:bg-tealmed-950/40 dark:text-tealmed-300 dark:ring-tealmed-900',
            'radiology' => 'bg-purple-50 text-purple-700 ring-purple-100 dark:bg-purple-950/40 dark:text-purple-300 dark:ring-purple-900',
            'ot' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
            'ambulance' => 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
            'manual' => 'bg-slate-100 text-slate-600 ring-slate-200 dark:bg-navy-800 dark:text-slate-300 dark:ring-navy-700',
            'service' => 'bg-slate-100 text-slate-600 ring-slate-200 dark:bg-navy-800 dark:text-slate-300 dark:ring-navy-700',
        ][$this->source] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
    }

    public function isManual(): bool
    {
        return in_array($this->source, ['manual', 'service'], true);
    }

    public function unitPriceLabel(): string
    {
        return Money::pkr((int) $this->unit_price_paisa);
    }

    public function amountLabel(): string
    {
        return Money::pkr((int) $this->amount_paisa);
    }
}
