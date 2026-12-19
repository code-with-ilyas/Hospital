<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Hospital expense. Receipt files live on the private disk only. */
class BillingExpense extends Model
{
    public const CATEGORIES = ['Utilities', 'Medical Supplies', 'Inventory Purchases', 'Office', 'Fuel', 'Maintenance', 'Salaries', 'Other'];

    public const METHODS = ['cash' => 'Cash', 'card' => 'Card', 'bank' => 'Bank Transfer', 'online' => 'Online'];

    protected $fillable = [
        'expense_number', 'category', 'description', 'amount_paisa', 'paid_by', 'created_by',
        'expense_date', 'method', 'receipt_path', 'receipt_name', 'reference',
    ];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'expense_date' => 'date'];
    }

    protected static function booted(): void
    {
        static::creating(function (BillingExpense $expense) {
            if (empty($expense->expense_number)) {
                $expense->expense_number = static::nextExpenseNumber();
            }
            $expense->expense_date ??= now()->toDateString();
            if (empty($expense->created_by) && auth()->check()) {
                $expense->created_by = auth()->id();
            }
        });
    }

    public static function nextExpenseNumber(): string
    {
        $last = static::where('expense_number', 'like', 'EXP-%')
            ->orderByRaw('CAST(SUBSTR(expense_number, 5) AS UNSIGNED) DESC')->value('expense_number');
        $next = $last ? ((int) substr($last, 4)) + 1 : 1;
        do {
            $candidate = 'EXP-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('expense_number', $candidate)->exists());

        return $candidate;
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? $this->method;
    }

    public function amountLabel(): string
    {
        return Money::pkr((int) $this->amount_paisa);
    }

    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('description', 'like', "%{$term}%")
            ->orWhere('category', 'like', "%{$term}%")
            ->orWhere('expense_number', 'like', "%{$term}%"));
    }
}
