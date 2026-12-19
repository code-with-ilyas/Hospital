<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrPayrollAdjustment extends Model
{
    protected $table = 'hr_payroll_adjustments';

    public const TYPES = ['overtime' => 'Overtime', 'addition' => 'Addition', 'deduction' => 'Deduction'];

    protected $fillable = ['payroll_id', 'employee_id', 'type', 'amount_paisa', 'description', 'created_by'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer'];
    }

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(HrPayroll::class, 'payroll_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function amountLabel(): string
    {
        return Money::pkr((int) $this->amount_paisa);
    }
}
