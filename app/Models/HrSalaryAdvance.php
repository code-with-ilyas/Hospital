<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrSalaryAdvance extends Model
{
    protected $table = 'hr_salary_advances';

    protected $fillable = ['employee_id', 'amount_paisa', 'deducted_amount_paisa', 'advance_date', 'deduct_year', 'deduct_month', 'status', 'deducted_payslip_id', 'billing_expense_id', 'reason', 'created_by'];

    protected function casts(): array
    {
        return ['advance_date' => 'date', 'amount_paisa' => 'integer', 'deducted_amount_paisa' => 'integer'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(HrPayslip::class, 'deducted_payslip_id');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(BillingExpense::class, 'billing_expense_id');
    }

    public function remainingPaisa(): int
    {
        return max(0, (int) $this->amount_paisa - (int) $this->deducted_amount_paisa);
    }

    public function amountLabel(): string
    {
        return Money::pkr((int) $this->amount_paisa);
    }
}
