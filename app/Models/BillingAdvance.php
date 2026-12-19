<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Patient advance deposit (incl. the IPD admission deposit, imported once). */
class BillingAdvance extends Model
{
    public const SOURCES = ['manual' => 'Advance Deposit', 'ipd_deposit' => 'IPD Admission Deposit'];

    protected $fillable = [
        'advance_number', 'patient_id', 'admission_id', 'amount_paisa', 'applied_paisa',
        'method', 'received_by', 'received_at', 'payment_date', 'reference', 'source', 'source_key', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount_paisa' => 'integer', 'applied_paisa' => 'integer',
            'received_at' => 'datetime', 'payment_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (BillingAdvance $advance) {
            if (empty($advance->advance_number)) {
                $advance->advance_number = static::nextAdvanceNumber();
            }
            $advance->received_at ??= now();
            $advance->payment_date ??= $advance->received_at->toDateString();
        });
    }

    public static function nextAdvanceNumber(): string
    {
        $last = static::where('advance_number', 'like', 'ADV-%')
            ->orderByRaw('CAST(SUBSTR(advance_number, 5) AS UNSIGNED) DESC')->value('advance_number');
        $next = $last ? ((int) substr($last, 4)) + 1 : 1;
        do {
            $candidate = 'ADV-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('advance_number', $candidate)->exists());

        return $candidate;
    }

    public function applications(): HasMany
    {
        return $this->hasMany(BillingAdvanceApplication::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function remainingPaisa(): int
    {
        return max(0, (int) $this->amount_paisa - (int) $this->applied_paisa);
    }

    public function amountLabel(): string
    {
        return Money::pkr((int) $this->amount_paisa);
    }

    public function remainingLabel(): string
    {
        return Money::pkr($this->remainingPaisa());
    }
}
