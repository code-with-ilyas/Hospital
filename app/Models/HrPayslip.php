<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrPayslip extends Model
{
    protected $table = 'hr_payslips';

    protected $fillable = ['payroll_id', 'employee_id', 'basic_paisa', 'allowances_paisa', 'commission_paisa', 'commission_base_paisa', 'overtime_paisa', 'additions_paisa', 'gross_paisa', 'absence_deduction_paisa', 'advance_deduction_paisa', 'manual_deduction_paisa', 'total_deductions_paisa', 'net_paisa', 'working_days', 'present_days', 'absent_days', 'late_days', 'half_days', 'leave_days', 'paid_at', 'paid_method', 'paid_by', 'billing_expense_id', 'notes'];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime', 'basic_paisa' => 'integer', 'allowances_paisa' => 'integer', 'commission_paisa' => 'integer', 'commission_base_paisa' => 'integer', 'overtime_paisa' => 'integer', 'additions_paisa' => 'integer', 'gross_paisa' => 'integer', 'absence_deduction_paisa' => 'integer', 'advance_deduction_paisa' => 'integer', 'manual_deduction_paisa' => 'integer', 'total_deductions_paisa' => 'integer', 'net_paisa' => 'integer'];
    }

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(HrPayroll::class, 'payroll_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(BillingExpense::class, 'billing_expense_id');
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    public function netLabel(): string
    {
        return Money::pkr((int) $this->net_paisa);
    }
}
