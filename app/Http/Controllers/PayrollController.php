<?php

namespace App\Http\Controllers;

use App\Models\BillingExpense;
use App\Models\Doctor;
use App\Models\HrEmployee;
use App\Models\HrPayroll;
use App\Models\HrPayrollAdjustment;
use App\Models\HrPayslip;
use App\Models\HrSalaryAdvance;
use App\Services\PayrollService;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Payroll runs, payslips, advances and doctor performance (Phase 5B). */
class PayrollController extends Controller
{
    public function __construct(private PayrollService $payroll) {}

    public function index(Request $request): View
    {
        $payrolls = HrPayroll::withCount('payslips')->latest('year')->latest('month')->paginate(5)->withQueryString();
        $employees = HrEmployee::where('is_active', true)->orderBy('name')->get();
        $current = HrPayroll::where('year', now()->year)->where('month', now()->month)->first();
        $kpis = [
            'total_staff' => HrEmployee::where('is_active', true)->count(),
            'current_status' => $current ? ($current->isFinalized() ? 'Finalized' : 'Draft') : 'Not generated',
            'current_net' => $current ? Money::pkr((int) $current->total_net_paisa) : 'PKR 0',
            'pending_advances' => HrSalaryAdvance::where('status', 'pending')->count(),
        ];

        return view('hr.payroll.index', compact('payrolls', 'employees', 'kpis'));
    }

    public function generate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);
        $payroll = $this->payroll->generate((int) $data['year'], (int) $data['month'], $request->user());

        return redirect()->route('hr.payroll.show', $payroll)->with('success', 'Payroll generated (draft).');
    }

    public function show(Request $request, HrPayroll $payroll): View
    {
        $payslips = $payroll->payslips()->with('employee.department')
            ->when($request->input('q'), fn ($q) => $q->whereHas('employee', fn ($e) => $e->search($request->input('q'))))
            ->orderBy('id')->paginate(5)->withQueryString();
        $adjustments = $payroll->adjustments()->with('employee')->latest('id')->paginate(5, ['*'], 'adj_page')->withQueryString();
        $employees = HrEmployee::where('is_active', true)->orderBy('name')->get();

        if ($request->boolean('partial')) {
            return view('hr.payroll._payslips_list', compact('payroll', 'payslips'));
        }

        return view('hr.payroll.show', compact('payroll', 'payslips', 'adjustments', 'employees'));
    }

    public function regenerate(Request $request, HrPayroll $payroll): RedirectResponse
    {
        $this->payroll->regenerate($payroll, $request->user());

        return redirect()->route('hr.payroll.show', $payroll)->with('success', 'Draft payroll regenerated.');
    }

    public function storeAdjustment(Request $request, HrPayroll $payroll): RedirectResponse
    {
        if ($payroll->isFinalized()) {
            return back()->withErrors(['payroll' => 'This payroll is finalized and locked; adjustments are not allowed.']);
        }
        $data = $request->validate([
            'employee_id' => ['required', 'exists:hr_employees,id'],
            'type' => ['required', Rule::in(array_keys(HrPayrollAdjustment::TYPES))],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'description' => ['required', 'string', 'max:255'],
        ]);
        HrPayrollAdjustment::create([
            'payroll_id' => $payroll->id,
            'employee_id' => $data['employee_id'],
            'type' => $data['type'],
            'amount_paisa' => Money::toPaisa($data['amount']),
            'description' => $data['description'],
            'created_by' => $request->user()->id,
        ]);
        $this->payroll->regenerate($payroll, $request->user());

        return redirect()->route('hr.payroll.show', $payroll)->with('success', 'Adjustment added and payslips recalculated.');
    }

    public function destroyAdjustment(HrPayroll $payroll, HrPayrollAdjustment $adjustment): RedirectResponse
    {
        if ($payroll->isFinalized()) {
            return back()->withErrors(['payroll' => 'This payroll is finalized and locked.']);
        }
        abort_unless($adjustment->payroll_id === $payroll->id, 404);
        $adjustment->delete();
        $this->payroll->regenerate($payroll, request()->user());

        return redirect()->route('hr.payroll.show', $payroll)->with('success', 'Adjustment removed.');
    }

    public function finalize(Request $request, HrPayroll $payroll): RedirectResponse
    {
        $this->payroll->finalize($payroll, $request->user());

        return redirect()->route('hr.payroll.show', $payroll)->with('success', 'Payroll finalized and locked.');
    }

    public function unlock(Request $request, HrPayroll $payroll): RedirectResponse
    {
        $data = $request->validate(['unlock_reason' => ['required', 'string', 'max:1000']]);
        $this->payroll->unlock($payroll, $request->user(), $data['unlock_reason']);

        return redirect()->route('hr.payroll.show', $payroll)->with('success', 'Payroll unlocked (recorded in Audit Log).');
    }

    public function pay(Request $request, HrPayslip $payslip): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(array_keys(BillingExpense::METHODS))],
            'paid_date' => ['nullable', 'date'],
        ]);
        $this->payroll->payPayslip($payslip, $data['method'], $request->user(), $data['paid_date'] ?? null);

        return redirect()->route('hr.payroll.show', $payslip->payroll)->with('success', 'Salary paid — expense recorded in Accounts.');
    }

    public function storeAdvance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'exists:hr_employees,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'advance_date' => ['required', 'date'],
            'deduct_year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'deduct_month' => ['required', 'integer', 'min:1', 'max:12'],
            'method' => ['required', Rule::in(array_keys(BillingExpense::METHODS))],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->payroll->recordAdvance(
            HrEmployee::findOrFail($data['employee_id']),
            Money::toPaisa($data['amount']),
            $data['advance_date'],
            (int) $data['deduct_year'],
            (int) $data['deduct_month'],
            $data['method'],
            $data['reason'] ?? null,
            $request->user()
        );

        return redirect()->back()->with('success', 'Salary advance recorded.');
    }

    public function payslipPrint(HrPayslip $payslip): View
    {
        $this->authorizePayslipView($payslip);
        $payslip->load(['employee.department', 'employee.shift', 'payroll']);

        return view('hr.payroll.payslip-print', compact('payslip'));
    }

    public function payslipPdf(HrPayslip $payslip): Response
    {
        $this->authorizePayslipView($payslip);
        $payslip->load(['employee.department', 'employee.shift', 'payroll']);
        $pdf = Pdf::loadView('hr.payroll.payslip-pdf', compact('payslip'))->setPaper('a4');

        return $pdf->download('payslip-'.$payslip->employee->employee_number.'-'.$payslip->payroll->period_start->format('Y-m').'.pdf');
    }

    /** Doctors see only their own payslips; HR/Admin (hr.payroll) see all. */
    public function myPayslips(Request $request): View
    {
        $employee = $this->ownEmployee($request);
        abort_unless($employee, 403, 'No employee record is linked to your account.');
        $payslips = $employee->payslips()->with('payroll')->whereHas('payroll', fn ($q) => $q->where('status', 'finalized'))
            ->latest('id')->paginate(5)->withQueryString();

        return view('hr.payroll.my-payslips', compact('employee', 'payslips'));
    }

    public function doctorPerformance(Request $request): View
    {
        $start = Carbon::parse($request->input('from', now()->startOfMonth()->toDateString()))->startOfDay();
        $end = Carbon::parse($request->input('to', now()->endOfMonth()->toDateString()))->endOfDay();
        $own = $this->ownEmployee($request);
        $canAll = $request->user()->can('hr.payroll') || $request->user()->can('reports.view');
        abort_unless($canAll || $own?->doctor_id, 403);

        $doctors = Doctor::active()->orderBy('name')->get();
        if (! $canAll) {
            $doctors = $doctors->where('id', $own->doctor_id)->values();
        } elseif ($request->input('doctor_id')) {
            $doctors = $doctors->where('id', (int) $request->input('doctor_id'))->values();
        }
        $rows = $doctors->map(fn ($d) => $this->payroll->doctorPerformance($d, $start, $end));

        return view('hr.payroll.doctor-performance', [
            'rows' => $rows,
            'doctors' => Doctor::active()->orderBy('name')->get(),
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
        ]);
    }

    private function authorizePayslipView(HrPayslip $payslip): void
    {
        $user = auth()->user();
        if ($user->can('hr.payroll') || $user->can('hr.salary_view')) {
            return;
        }
        $own = $this->ownEmployee(request());
        abort_unless($own && $own->id === $payslip->employee_id && $payslip->payroll->isFinalized(), 403);
    }

    private function ownEmployee(Request $request): ?HrEmployee
    {
        $user = $request->user();
        if (! $user) {
            return null;
        }
        $employee = HrEmployee::where('user_id', $user->id)->first();
        if (! $employee) {
            $doctor = Doctor::where('user_id', $user->id)->first();
            $employee = $doctor ? HrEmployee::where('doctor_id', $doctor->id)->first() : null;
        }
        // Own-payslip access is for doctors (spec); other roles use HR screens.
        if ($employee && ! $user->hasAnyRole(['Doctor', 'Consultant']) && ! $employee->doctor_id) {
            return null;
        }

        return $employee;
    }
}
