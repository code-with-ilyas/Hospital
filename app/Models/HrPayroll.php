<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrPayroll extends Model
{
    protected $table = 'hr_payrolls';

    protected $fillable = ['year', 'month', 'period_start', 'period_end', 'status', 'total_gross_paisa', 'total_deductions_paisa', 'total_net_paisa', 'finalized_by', 'finalized_at', 'unlocked_by', 'unlocked_at', 'unlock_reason', 'created_by'];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'finalized_at' => 'datetime', 'unlocked_at' => 'datetime', 'total_gross_paisa' => 'integer', 'total_deductions_paisa' => 'integer', 'total_net_paisa' => 'integer'];
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(HrPayslip::class, 'payroll_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(HrPayrollAdjustment::class, 'payroll_id');
    }

    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    public function unlocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unlocked_by');
    }

    public function isFinalized(): bool
    {
        return $this->status === 'finalized';
    }

    public function periodLabel(): string
    {
        return $this->period_start->format('F Y');
    }

    public function netLabel(): string
    {
        return Money::pkr((int) $this->total_net_paisa);
    }

    public function statusBadgeClasses(): string
    {
        return $this->isFinalized() ? 'bg-navy-900 text-white ring-navy-900 dark:bg-white dark:text-navy-900' : 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300';
    }
}
