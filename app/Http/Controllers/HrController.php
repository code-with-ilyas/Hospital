<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\HrAttendance;
use App\Models\HrEmployee;
use App\Models\HrLeaveRequest;
use App\Models\HrShift;
use App\Models\User;
use App\Services\HrService;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** HR & Staff (Phase 5B): employees, shifts, attendance, leave. */
class HrController extends Controller
{
    public function __construct(private HrService $hr) {}

    public function index(Request $request): View
    {
        $employees = HrEmployee::search($request->input('q'))
            ->when($request->input('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->input('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->with(['department', 'shift', 'doctor'])
            ->orderBy('name')->paginate(5)->withQueryString();

        if ($request->boolean('partial')) {
            return view('hr._employees_list', compact('employees'));
        }

        $today = now()->toDateString();
        $kpis = [
            'total_staff' => HrEmployee::where('is_active', true)->count(),
            'present_today' => HrAttendance::whereDate('date', $today)->whereIn('status', ['present', 'late', 'half_day'])->count(),
            'on_leave_today' => HrAttendance::whereDate('date', $today)->where('status', 'on_leave')->count(),
            'pending_leaves' => HrLeaveRequest::where('status', 'pending')->count(),
        ];
        $pendingLeaves = HrLeaveRequest::where('status', 'pending')->with('employee')->latest('id')->limit(5)->get();
        $todayAttendance = HrAttendance::whereDate('date', $today)->with('employee')->orderBy('id')->limit(5)->get();

        return view('hr.index', compact('employees', 'kpis', 'pendingLeaves', 'todayAttendance'));
    }

    public function create(): View
    {
        return view('hr.employees.form', $this->formData(new HrEmployee));
    }

    public function store(Request $request): RedirectResponse
    {
        $employee = HrEmployee::create($this->validated($request));
        AuditLogger::log('hr.employee_created', $employee, "Employee created: {$employee->name} ({$employee->employee_number})");

        return redirect()->route('hr.employees.show', $employee)->with('success', 'Employee added.');
    }

    public function show(HrEmployee $employee): View
    {
        $employee->load(['department', 'shift', 'doctor', 'user']);
        $summary = $this->hr->monthlySummary($employee, now()->year, now()->month);
        $balances = collect(array_keys(HrLeaveRequest::TYPES))->mapWithKeys(fn ($type) => [$type => [
            'allowance' => $employee->leaveAllowance($type),
            'used' => $employee->leaveUsed($type, now()->year),
            'balance' => $employee->leaveBalance($type),
        ]]);
        $leaves = $employee->leaveRequests()->paginate(5, ['*'], 'leaves_page')->withQueryString();
        $advances = $employee->advances()->paginate(5, ['*'], 'advances_page')->withQueryString();
        $canSeeSalary = auth()->user()->can('hr.salary_view');

        return view('hr.employees.show', compact('employee', 'summary', 'balances', 'leaves', 'advances', 'canSeeSalary'));
    }

    public function edit(HrEmployee $employee): View
    {
        return view('hr.employees.form', $this->formData($employee));
    }

    public function update(Request $request, HrEmployee $employee): RedirectResponse
    {
        $employee->update($this->validated($request, $employee));
        AuditLogger::log('hr.employee_updated', $employee, "Employee updated: {$employee->name} ({$employee->employee_number})");

        return redirect()->route('hr.employees.show', $employee)->with('success', 'Employee updated.');
    }

    public function destroy(HrEmployee $employee): RedirectResponse
    {
        // Employees with payroll history are deactivated, never hard-deleted.
        if ($employee->payslips()->exists() || $employee->attendances()->exists()) {
            $employee->update(['is_active' => false]);

            return redirect()->route('hr.index')->with('success', 'Employee deactivated (payroll/attendance history kept).');
        }
        $employee->delete();

        return redirect()->route('hr.index')->with('success', 'Employee deleted.');
    }

    // ---------------- Shifts ----------------

    public function shifts(): View
    {
        $shifts = HrShift::withCount('employees')->orderBy('name')->paginate(5);

        return view('hr.shifts', compact('shifts'));
    }

    public function storeShift(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('hr_shifts', 'name')],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
        ]);
        HrShift::create($data + ['is_active' => true]);

        return redirect()->route('hr.shifts')->with('success', 'Shift added.');
    }

    public function updateShift(Request $request, HrShift $shift): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('hr_shifts', 'name')->ignore($shift->id)],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $shift->update($data);

        return redirect()->route('hr.shifts')->with('success', 'Shift updated.');
    }

    // ---------------- Attendance ----------------

    public function attendance(Request $request): View
    {
        $date = $request->input('date', now()->toDateString());
        $employees = HrEmployee::where('is_active', true)->with(['department', 'shift'])
            ->orderBy('name')->get();
        $marked = HrAttendance::whereDate('date', $date)->get()->keyBy('employee_id');
        $year = (int) $request->input('year', now()->year);
        $month = (int) $request->input('month', now()->month);
        $summaries = $employees->map(fn ($e) => ['employee' => $e, 'summary' => $this->hr->monthlySummary($e, $year, $month)]);

        return view('hr.attendance', compact('date', 'employees', 'marked', 'summaries', 'year', 'month'));
    }

    public function storeAttendance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'rows' => ['required', 'array'],
            'rows.*.status' => ['nullable', Rule::in(array_keys(HrAttendance::STATUSES))],
            'rows.*.in_time' => ['nullable', 'date_format:H:i'],
            'rows.*.notes' => ['nullable', 'string', 'max:255'],
        ]);
        $count = $this->hr->markAttendance($data['date'], $data['rows'], $request->user());

        return redirect()->route('hr.attendance', ['date' => $data['date']])->with('success', "Attendance saved for {$count} employee(s).");
    }

    // ---------------- Leave ----------------

    public function leaves(Request $request): View
    {
        $leaves = HrLeaveRequest::search($request->input('q'))
            ->when($request->input('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->with(['employee.department', 'decider'])->latest('id')->paginate(5)->withQueryString();
        $employees = HrEmployee::where('is_active', true)->orderBy('name')->get();

        if ($request->boolean('partial')) {
            return view('hr._leaves_list', compact('leaves'));
        }

        return view('hr.leaves', compact('leaves', 'employees'));
    }

    public function storeLeave(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'exists:hr_employees,id'],
            'leave_type' => ['required', Rule::in(array_keys(HrLeaveRequest::TYPES))],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $this->hr->requestLeave(HrEmployee::findOrFail($data['employee_id']), $data['leave_type'], $data['from_date'], $data['to_date'], $data['reason'], $request->user());

        return redirect()->route('hr.leaves')->with('success', 'Leave request recorded.');
    }

    public function approveLeave(Request $request, HrLeaveRequest $leave): RedirectResponse
    {
        $this->hr->approveLeave($leave, $request->user(), $request->input('decision_notes'));

        return redirect()->route('hr.leaves')->with('success', 'Leave approved — attendance marked on leave.');
    }

    public function rejectLeave(Request $request, HrLeaveRequest $leave): RedirectResponse
    {
        $this->hr->rejectLeave($leave, $request->user(), $request->input('decision_notes'));

        return redirect()->route('hr.leaves')->with('success', 'Leave rejected.');
    }

    public function cancelLeave(Request $request, HrLeaveRequest $leave): RedirectResponse
    {
        $this->hr->cancelLeave($leave, $request->user());

        return redirect()->route('hr.leaves')->with('success', 'Leave cancelled — balance restored.');
    }

    // ---------------- helpers ----------------

    private function formData(HrEmployee $employee): array
    {
        return [
            'employee' => $employee,
            'departments' => Department::active()->get(),
            'shifts' => HrShift::active()->get(),
            'doctors' => Doctor::active()->orderBy('name')->get(),
            'users' => User::where('is_active', true)->orderBy('name')->get(),
            'canSeeSalary' => auth()->user()->can('hr.salary_view'),
        ];
    }

    private function validated(Request $request, ?HrEmployee $employee = null): array
    {
        // CNIC: same normalization + format as patient registration.
        $cnic = preg_replace('/\D+/', '', (string) $request->input('cnic', ''));
        $request->merge(['cnic' => strlen($cnic) === 13
            ? substr($cnic, 0, 5).'-'.substr($cnic, 5, 7).'-'.substr($cnic, 12, 1)
            : ($request->input('cnic') ?: null)]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'cnic' => ['nullable', 'regex:/^\d{5}-\d{7}-\d{1}$/', Rule::unique('hr_employees', 'cnic')->ignore($employee?->id)],
            'user_id' => ['nullable', 'exists:users,id', Rule::unique('hr_employees', 'user_id')->ignore($employee?->id)],
            'doctor_id' => ['nullable', 'exists:doctors,id', Rule::unique('hr_employees', 'doctor_id')->ignore($employee?->id)],
            'department_id' => ['nullable', 'exists:departments,id'],
            'department_text' => ['nullable', 'string', 'max:80'],
            'designation' => ['required', 'string', 'max:80'],
            'joining_date' => ['required', 'date'],
            'shift_id' => ['nullable', 'exists:hr_shifts,id'],
            'basic_salary' => ['required', 'numeric', 'min:0'],
            'house_allowance' => ['nullable', 'numeric', 'min:0'],
            'medical_allowance' => ['nullable', 'numeric', 'min:0'],
            'transport_allowance' => ['nullable', 'numeric', 'min:0'],
            'other_allowance' => ['nullable', 'numeric', 'min:0'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'bank_account_title' => ['nullable', 'string', 'max:120'],
            'bank_account_number' => ['nullable', 'string', 'max:60'],
            'bank_iban' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:1000'],
            'casual_leave_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'sick_leave_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'annual_leave_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'is_active' => ['nullable', 'boolean'],
        ], ['cnic.regex' => 'CNIC must be in the format 35202-1234567-1.', 'cnic.unique' => 'An employee with this CNIC already exists.']);

        // Salary/bank fields can only be written by hr.salary_view holders.
        $canSalary = $request->user()->can('hr.salary_view');
        if (! $canSalary && $employee) {
            foreach (['bank_name', 'bank_account_title', 'bank_account_number', 'bank_iban'] as $field) {
                $data[$field] = $employee->{$field};
            }
        }

        return [
            'name' => $data['name'],
            'cnic' => $data['cnic'] ?? null,
            'user_id' => $data['user_id'] ?? null,
            'doctor_id' => $data['doctor_id'] ?? null,
            'department_id' => $data['department_id'] ?? null,
            'department_text' => $data['department_text'] ?? null,
            'designation' => $data['designation'],
            'joining_date' => $data['joining_date'],
            'shift_id' => $data['shift_id'] ?? null,
            'basic_salary_paisa' => Money::toPaisa($data['basic_salary']),
            'house_allowance_paisa' => Money::toPaisa($data['house_allowance'] ?? 0),
            'medical_allowance_paisa' => Money::toPaisa($data['medical_allowance'] ?? 0),
            'transport_allowance_paisa' => Money::toPaisa($data['transport_allowance'] ?? 0),
            'other_allowance_paisa' => Money::toPaisa($data['other_allowance'] ?? 0),
            'bank_name' => $data['bank_name'] ?? null,
            'bank_account_title' => $data['bank_account_title'] ?? null,
            'bank_account_number' => $data['bank_account_number'] ?? null,
            'bank_iban' => $data['bank_iban'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'casual_leave_days' => $data['casual_leave_days'] ?? 10,
            'sick_leave_days' => $data['sick_leave_days'] ?? 8,
            'annual_leave_days' => $data['annual_leave_days'] ?? 14,
            'is_active' => $request->boolean('is_active', true),
        ];
    }
}
