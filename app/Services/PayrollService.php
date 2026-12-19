<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\BillingCharge;
use App\Models\BillingExpense;
use App\Models\BillingInvoice;
use App\Models\Doctor;
use App\Models\HrEmployee;
use App\Models\HrLeaveRequest;
use App\Models\HrPayroll;
use App\Models\HrPayslip;
use App\Models\HrSalaryAdvance;
use App\Models\OpdVisit;
use App\Models\Surgery;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payroll engine (Phase 5B). All math is integer paisa, server-side.
 *
 * Net = Basic + Allowances + Overtime + Manual additions + Doctor commission
 *       − Absence deduction − Salary advances − Manual deductions.
 *
 * Doctor commission attribution (documented method):
 *  - Only money actually COLLECTED in the payroll period counts: invoice
 *    payments + applied advances − refunds, each by its own date. Unpaid
 *    baqaya earns nothing; a refund reduces the base in the refund's month.
 *  - Each invoice's period collection is allocated to a doctor in
 *    proportion to that doctor's charges on the invoice:
 *        allocated = period_net_collected × doctor_charges ÷ invoice_total
 *    (integer floor division, deterministic; a partial payment therefore
 *    earns commission only on the collected portion of the doctor's charges).
 *  - commission = allocated base × commission_percent, rounded half-up to
 *    the paisa (basis-point integer math).
 *
 * Absence deduction: (basic + allowances) ÷ days-in-month per unapproved
 * absent day; half-days count 0.5. on_leave days covered by an approved
 * leave are never deducted; on_leave without approved leave is deducted.
 * Mid-month joiners are pro-rated by employed days in the month.
 *
 * A finalized payroll is locked: no regeneration, no adjustments. An Admin
 * (hr.payroll_unlock) may unlock with a reason (audited) only while no
 * payslip is paid. Salary payment creates exactly one Accounts expense
 * (category Salaries) per payslip — re-paying is rejected.
 */
class PayrollService
{
    /** Collected base + commission for one doctor in a period. */
    public function doctorCommission(Doctor $doctor, Carbon $start, Carbon $end): array
    {
        $percent = (float) ($doctor->commission_percent ?? 0);
        $base = $this->doctorCollectedBase((int) $doctor->id, $start, $end);
        $basisPoints = (int) round($percent * 100);
        $commission = $basisPoints > 0 ? intdiv($base * $basisPoints + 5000, 10000) : 0;

        return ['base_paisa' => $base, 'commission_paisa' => $commission, 'percent' => $percent];
    }

    /** Proportional collected base attributable to a doctor's charges. */
    public function doctorCollectedBase(int $doctorId, Carbon $start, Carbon $end): int
    {
        $invoiceIds = BillingCharge::where('doctor_id', $doctorId)
            ->whereNotNull('billing_invoice_id')
            ->distinct()->pluck('billing_invoice_id');

        if ($invoiceIds->isEmpty()) {
            return 0;
        }

        $invoices = BillingInvoice::whereIn('id', $invoiceIds)
            ->where('status', '!=', 'void')
            ->with(['payments', 'refunds', 'advanceApplications', 'charges'])
            ->get();

        $base = 0;
        foreach ($invoices as $invoice) {
            $total = (int) $invoice->total_paisa;
            if ($total <= 0) {
                continue;
            }
            $doctorCharges = (int) $invoice->charges->where('doctor_id', $doctorId)->sum('amount_paisa');
            if ($doctorCharges <= 0) {
                continue;
            }
            $collected = 0;
            foreach ($invoice->payments as $payment) {
                $date = $payment->payment_date ?? $payment->received_at;
                if ($date && $date->betweenIncluded($start, $end)) {
                    $collected += (int) $payment->amount_paisa;
                }
            }
            foreach ($invoice->advanceApplications as $application) {
                if ($application->applied_at && $application->applied_at->betweenIncluded($start, $end)) {
                    $collected += (int) $application->amount_paisa;
                }
            }
            foreach ($invoice->refunds as $refund) {
                $date = $refund->payment_date ?? $refund->refunded_at;
                if ($date && $date->betweenIncluded($start, $end)) {
                    $collected -= (int) $refund->amount_paisa;
                }
            }
            if ($collected <= 0) {
                continue;
            }
            // Cap at the invoice total so over-collection can never inflate the base.
            $collected = min($collected, $total);
            $base += intdiv($collected * $doctorCharges, $total);
        }

        return $base;
    }

    /** Create (or fetch) the draft payroll run for a month and generate payslips. */
    public function generate(int $year, int $month, User $user): HrPayroll
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        return DB::transaction(function () use ($year, $month, $start, $end, $user) {
            $payroll = HrPayroll::lockForUpdate()->firstOrCreate(
                ['year' => $year, 'month' => $month],
                ['period_start' => $start->toDateString(), 'period_end' => $end->toDateString(), 'status' => 'draft', 'created_by' => $user->id]
            );
            if ($payroll->isFinalized()) {
                throw ValidationException::withMessages(['payroll' => 'This payroll is finalized and locked. An Admin must unlock it before regeneration.']);
            }
            $this->buildPayslips($payroll, $user);

            return $payroll->fresh();
        });
    }

    /** Regenerate payslips of a draft payroll (adjustments are preserved). */
    public function regenerate(HrPayroll $payroll, User $user): void
    {
        if ($payroll->isFinalized()) {
            throw ValidationException::withMessages(['payroll' => 'This payroll is finalized and locked.']);
        }
        DB::transaction(fn () => $this->buildPayslips($payroll, $user));
    }

    private function buildPayslips(HrPayroll $payroll, User $user): void
    {
        $start = $payroll->period_start->copy()->startOfDay();
        $end = $payroll->period_end->copy()->endOfDay();
        $daysInMonth = (int) $start->daysInMonth;

        // Undo advance deductions applied by the previous draft build.
        $oldPayslipIds = $payroll->payslips()->pluck('id');
        if ($oldPayslipIds->isNotEmpty()) {
            foreach (HrSalaryAdvance::whereIn('deducted_payslip_id', $oldPayslipIds)->lockForUpdate()->get() as $advance) {
                $advance->update([
                    'deducted_amount_paisa' => 0,
                    'status' => 'pending',
                    'deducted_payslip_id' => null,
                ]);
            }
            $payroll->payslips()->delete();
        }

        $employees = HrEmployee::where('is_active', true)
            ->whereDate('joining_date', '<=', $end->toDateString())
            ->with('doctor')->orderBy('name')->get();

        $totalGross = 0;
        $totalDeductions = 0;
        $totalNet = 0;

        foreach ($employees as $employee) {
            // Pro-rate mid-month joiners by employed days.
            $employedFrom = $employee->joining_date->greaterThan($start) ? $employee->joining_date->copy() : $start->copy();
            $employedDays = $employedFrom->diffInDays($end) + 1;
            $basic = $this->proRate((int) $employee->basic_salary_paisa, $employedDays, $daysInMonth);
            $allowances = $this->proRate($employee->allowancesPaisa(), $employedDays, $daysInMonth);

            $summary = app(HrService::class)->monthlySummary($employee, (int) $payroll->year, (int) $payroll->month);
            $approvedLeaveDays = $this->approvedLeaveDaysInPeriod($employee, $start, $end);
            $unapprovedLeaveDays = max(0, $summary['on_leave'] - $approvedLeaveDays);
            $absentUnits = ($summary['absent'] + $unapprovedLeaveDays) * 2 + $summary['half_day']; // half-day units
            $absenceDeduction = $absentUnits > 0
                ? $this->roundHalfUpDiv(($basic + $allowances) * $absentUnits, 2 * $daysInMonth)
                : 0;

            $commission = 0;
            $commissionBase = 0;
            if ($employee->doctor) {
                $result = $this->doctorCommission($employee->doctor, $start, $end);
                $commission = $result['commission_paisa'];
                $commissionBase = $result['base_paisa'];
            }

            $adjustments = $payroll->adjustments()->where('employee_id', $employee->id)->get();
            $overtime = (int) $adjustments->where('type', 'overtime')->sum('amount_paisa');
            $additions = (int) $adjustments->where('type', 'addition')->sum('amount_paisa');
            $manualDeduction = (int) $adjustments->where('type', 'deduction')->sum('amount_paisa');

            $gross = $basic + $allowances + $commission + $overtime + $additions;
            $payableBeforeAdvance = max(0, $gross - $absenceDeduction - $manualDeduction);

            $payslip = HrPayslip::create([
                'payroll_id' => $payroll->id,
                'employee_id' => $employee->id,
                'basic_paisa' => $basic,
                'allowances_paisa' => $allowances,
                'commission_paisa' => $commission,
                'commission_base_paisa' => $commissionBase,
                'overtime_paisa' => $overtime,
                'additions_paisa' => $additions,
                'gross_paisa' => $gross,
                'absence_deduction_paisa' => $absenceDeduction,
                'manual_deduction_paisa' => $manualDeduction,
                'working_days' => $daysInMonth,
                'present_days' => $summary['present'] + $summary['late'],
                'absent_days' => $summary['absent'],
                'late_days' => $summary['late'],
                'half_days' => $summary['half_day'],
                'leave_days' => $summary['on_leave'],
            ]);

            // Salary advances due this month (or earlier, still pending) are
            // deducted up to the payable amount; any remainder carries forward.
            $advanceDeduction = 0;
            $remaining = $payableBeforeAdvance;
            $advances = HrSalaryAdvance::where('employee_id', $employee->id)
                ->where('status', 'pending')
                ->where(fn ($q) => $q->where('deduct_year', '<', $payroll->year)
                    ->orWhere(fn ($q2) => $q2->where('deduct_year', $payroll->year)->where('deduct_month', '<=', $payroll->month)))
                ->orderBy('advance_date')->lockForUpdate()->get();
            foreach ($advances as $advance) {
                if ($remaining <= 0) {
                    break;
                }
                $deduct = min($advance->remainingPaisa(), $remaining);
                if ($deduct <= 0) {
                    continue;
                }
                $advanceDeduction += $deduct;
                $remaining -= $deduct;
                $newDeducted = (int) $advance->deducted_amount_paisa + $deduct;
                $advance->update([
                    'deducted_amount_paisa' => $newDeducted,
                    'status' => $newDeducted >= (int) $advance->amount_paisa ? 'deducted' : 'pending',
                    'deducted_payslip_id' => $payslip->id,
                ]);
            }

            $totalDed = $absenceDeduction + $manualDeduction + $advanceDeduction;
            $net = max(0, $gross - $totalDed);
            $payslip->update([
                'advance_deduction_paisa' => $advanceDeduction,
                'total_deductions_paisa' => $totalDed,
                'net_paisa' => $net,
            ]);

            $totalGross += $gross;
            $totalDeductions += $totalDed;
            $totalNet += $net;
        }

        $payroll->update([
            'total_gross_paisa' => $totalGross,
            'total_deductions_paisa' => $totalDeductions,
            'total_net_paisa' => $totalNet,
        ]);
        AuditLogger::log('hr.payroll_generated', $payroll, "Payroll {$payroll->periodLabel()} generated: ".Money::pkr($totalNet)." net for {$employees->count()} employee(s) by {$user->name}");
    }

    private function approvedLeaveDaysInPeriod(HrEmployee $employee, Carbon $start, Carbon $end): int
    {
        $days = 0;
        $leaves = HrLeaveRequest::where('employee_id', $employee->id)->where('status', 'approved')
            ->whereDate('from_date', '<=', $end->toDateString())->whereDate('to_date', '>=', $start->toDateString())->get();
        foreach ($leaves as $leave) {
            $from = $leave->from_date->greaterThan($start) ? $leave->from_date : $start;
            $to = $leave->to_date->lessThan($end) ? $leave->to_date : $end;
            if ($to->gte($from)) {
                $days += $from->diffInDays($to) + 1;
            }
        }

        return $days;
    }

    private function proRate(int $amount, int $employedDays, int $daysInMonth): int
    {
        return $employedDays >= $daysInMonth ? $amount : $this->roundHalfUpDiv($amount * $employedDays, $daysInMonth);
    }

    private function roundHalfUpDiv(int $numerator, int $denominator): int
    {
        return intdiv($numerator * 2 + $denominator, 2 * $denominator);
    }

    public function finalize(HrPayroll $payroll, User $user): void
    {
        if ($payroll->isFinalized()) {
            throw ValidationException::withMessages(['payroll' => 'This payroll is already finalized.']);
        }
        if ($payroll->payslips()->count() === 0) {
            throw ValidationException::withMessages(['payroll' => 'Generate payslips before finalizing.']);
        }
        $payroll->update(['status' => 'finalized', 'finalized_by' => $user->id, 'finalized_at' => now()]);
        AuditLogger::log('hr.payroll_finalized', $payroll, "Payroll {$payroll->periodLabel()} finalized and locked by {$user->name} — net ".Money::pkr((int) $payroll->total_net_paisa));
    }

    public function unlock(HrPayroll $payroll, User $user, string $reason): void
    {
        if (! $payroll->isFinalized()) {
            throw ValidationException::withMessages(['payroll' => 'Only a finalized payroll can be unlocked.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['unlock_reason' => 'A reason is required to unlock a finalized payroll.']);
        }
        if ($payroll->payslips()->whereNotNull('paid_at')->exists()) {
            throw ValidationException::withMessages(['payroll' => 'A payslip in this payroll is already paid; it cannot be unlocked. Correct it with a next-month adjustment.']);
        }
        $payroll->update([
            'status' => 'draft',
            'unlocked_by' => $user->id,
            'unlocked_at' => now(),
            'unlock_reason' => $reason,
            'finalized_by' => null,
            'finalized_at' => null,
        ]);
        AuditLogger::log('hr.payroll_unlocked', $payroll, "Payroll {$payroll->periodLabel()} unlocked by {$user->name}: {$reason}");
    }

    /** Record salary payment: exactly one Salaries expense per payslip. */
    public function payPayslip(HrPayslip $payslip, string $method, User $user, ?string $paidDate = null): BillingExpense
    {
        return DB::transaction(function () use ($payslip, $method, $user, $paidDate) {
            $payslip = HrPayslip::lockForUpdate()->findOrFail($payslip->id);
            if (! $payslip->payroll->isFinalized()) {
                throw ValidationException::withMessages(['payroll' => 'Finalize the payroll before paying salaries.']);
            }
            if ($payslip->isPaid() || $payslip->billing_expense_id) {
                throw ValidationException::withMessages(['payslip' => 'This payslip is already paid — a duplicate expense was prevented.']);
            }
            $expense = BillingExpense::create([
                'category' => 'Salaries',
                'description' => "Salary {$payslip->payroll->periodLabel()} — {$payslip->employee->name} ({$payslip->employee->employee_number})",
                'amount_paisa' => (int) $payslip->net_paisa,
                'paid_by' => $user->id,
                'expense_date' => $paidDate ?? now()->toDateString(),
                'method' => $method,
                'reference' => 'PAYSLIP-'.$payslip->id,
                'created_by' => $user->id,
            ]);
            $payslip->update([
                'paid_at' => now(),
                'paid_method' => $method,
                'paid_by' => $user->id,
                'billing_expense_id' => $expense->id,
            ]);
            AuditLogger::log('hr.salary_paid', $payslip, "Salary paid: {$payslip->employee->name} ".Money::pkr((int) $payslip->net_paisa)." ({$payslip->payroll->periodLabel()}) expense {$expense->expense_number}");

            return $expense;
        });
    }

    /**
     * Salary advance: the cash going out is expensed immediately (Salaries);
     * the later payroll deduction only reduces the net salary expense, so the
     * advance is never counted twice.
     */
    public function recordAdvance(HrEmployee $employee, int $amountPaisa, string $date, int $deductYear, int $deductMonth, string $method, ?string $reason, User $user): HrSalaryAdvance
    {
        return DB::transaction(function () use ($employee, $amountPaisa, $date, $deductYear, $deductMonth, $method, $reason, $user) {
            $expense = BillingExpense::create([
                'category' => 'Salaries',
                'description' => "Salary advance — {$employee->name} ({$employee->employee_number})",
                'amount_paisa' => $amountPaisa,
                'paid_by' => $user->id,
                'expense_date' => $date,
                'method' => $method,
                'reference' => 'ADVANCE-'.$employee->employee_number,
                'created_by' => $user->id,
            ]);
            $advance = HrSalaryAdvance::create([
                'employee_id' => $employee->id,
                'amount_paisa' => $amountPaisa,
                'advance_date' => $date,
                'deduct_year' => $deductYear,
                'deduct_month' => $deductMonth,
                'status' => 'pending',
                'billing_expense_id' => $expense->id,
                'reason' => $reason,
                'created_by' => $user->id,
            ]);
            AuditLogger::log('hr.salary_advance', $advance, 'Salary advance '.Money::pkr($amountPaisa)." to {$employee->name}, deduct {$deductMonth}/{$deductYear}, expense {$expense->expense_number}");

            return $advance;
        });
    }

    /** Doctor performance for a period: activity + collected revenue + commission. */
    public function doctorPerformance(Doctor $doctor, Carbon $start, Carbon $end): array
    {
        $consultations = OpdVisit::where('doctor_id', $doctor->id)
            ->whereBetween('visit_date', [$start->toDateString(), $end->toDateString()])
            ->where('status', 'completed')->count();
        $admissions = Admission::where('doctor_id', $doctor->id)
            ->whereBetween('admitted_at', [$start, $end])->count();
        $surgeries = Surgery::where('surgeon_id', $doctor->id)
            ->whereBetween('scheduled_at', [$start, $end])
            ->whereNotIn('status', ['cancelled'])->count();
        $commission = $this->doctorCommission($doctor, $start, $end);

        return [
            'doctor' => $doctor,
            'consultations' => $consultations,
            'admissions' => $admissions,
            'surgeries' => $surgeries,
            'collected_base_paisa' => $commission['base_paisa'],
            'commission_paisa' => $commission['commission_paisa'],
            'commission_percent' => $commission['percent'],
        ];
    }
}
