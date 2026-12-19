<?php

use App\Models\AuditLog;
use App\Models\BillingCharge;
use App\Models\BillingExpense;
use App\Models\BillingInvoice;
use App\Models\BillingPayment;
use App\Models\BillingRefund;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\HrAttendance;
use App\Models\HrEmployee;
use App\Models\HrPayslip;
use App\Models\HrShift;
use App\Models\InvItem;
use App\Models\InvPurchaseOrder;
use App\Models\InvStockBalance;
use App\Models\InvStore;
use App\Models\InvSupplier;
use App\Models\Patient;
use App\Models\User;
use App\Services\HrService;
use App\Services\InventoryService;
use App\Services\PayrollService;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(SettingsSeeder::class);
    $this->seed(DepartmentSeeder::class);
});

function p5bUser(string $role, ?string $suffix = null): User
{
    $suffix ??= strtolower(str_replace(' ', '.', $role));
    $user = User::create([
        'name' => $role.' User',
        'email' => $suffix.'.p5b@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $user->assignRole($role);

    return $user;
}

function p5bEmployee(array $attrs = []): HrEmployee
{
    return HrEmployee::create([
        'name' => 'Nurse Ayesha Raza',
        'designation' => 'Staff Nurse',
        'department_text' => 'Nursing',
        'joining_date' => '2026-01-01',
        'basic_salary_paisa' => 6000000, // PKR 60,000
        'house_allowance_paisa' => 1000000, // PKR 10,000
        'is_active' => true,
        ...$attrs,
    ]);
}

function p5bDoctor(string $name = 'Dr. Sara Khan', float $commission = 20, ?int $userId = null): Doctor
{
    return Doctor::create([
        'name' => $name,
        'specialization' => 'Consultant Physician',
        'department_id' => Department::first()?->id,
        'qualifications' => 'MBBS, FCPS',
        'consultation_fee' => 2000,
        'commission_percent' => $commission,
        'experience_years' => 8,
        'is_active' => true,
        'is_available' => true,
        'user_id' => $userId,
    ]);
}

/** Invoice with doctor + non-doctor charges; payments/refunds dated in Nov 2026 by default. */
function p5bInvoice(Doctor $doctor, int $doctorCharges, int $otherCharges, int $paid, int $refunded = 0, string $payDate = '2026-11-10'): BillingInvoice
{
    $patient = Patient::create([
        'full_name' => 'Ahmed Raza', 'gender' => 'male', 'date_of_birth' => '1990-05-14',
        'blood_group' => 'B+', 'phone' => '0301-2345678',
    ]);
    $total = $doctorCharges + $otherCharges;
    $invoice = BillingInvoice::create([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'invoice_date' => '2026-11-05',
        'subtotal_paisa' => $total,
        'total_paisa' => $total,
        'paid_paisa' => $paid,
        'refunded_paisa' => $refunded,
        'status' => $paid - $refunded >= $total ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),
    ]);
    BillingCharge::create([
        'billing_invoice_id' => $invoice->id, 'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
        'source' => 'opd', 'description' => 'Consultation', 'quantity' => 1,
        'unit_price_paisa' => $doctorCharges, 'charge_date' => '2026-11-05',
    ]);
    if ($otherCharges > 0) {
        BillingCharge::create([
            'billing_invoice_id' => $invoice->id, 'patient_id' => $patient->id,
            'source' => 'pharmacy', 'description' => 'Medicines', 'quantity' => 1,
            'unit_price_paisa' => $otherCharges, 'charge_date' => '2026-11-05',
        ]);
    }
    if ($paid > 0) {
        BillingPayment::create([
            'billing_invoice_id' => $invoice->id, 'amount_paisa' => $paid, 'method' => 'cash',
            'received_at' => $payDate.' 10:00:00', 'payment_date' => $payDate,
        ]);
    }
    if ($refunded > 0) {
        BillingRefund::create([
            'billing_invoice_id' => $invoice->id, 'amount_paisa' => $refunded, 'method' => 'cash',
            'reason' => 'Test refund', 'refunded_at' => '2026-11-15 10:00:00', 'payment_date' => '2026-11-15',
        ]);
    }

    return $invoice;
}

function p5bItem(array $attrs = []): InvItem
{
    return InvItem::create([
        'code' => 'SG-M-'.uniqid(), 'name' => 'Surgical Gloves (M)', 'category' => 'Surgical',
        'unit' => 'pairs', 'reorder_level' => 200, 'is_active' => true, ...$attrs,
    ]);
}

function p5bPo(User $creator, InvItem $item, int $qty = 100, int $ratePaisa = 20000): InvPurchaseOrder
{
    $supplier = InvSupplier::create(['name' => 'MedSupply Ltd', 'phone' => '0300-1112223', 'is_active' => true]);
    $po = InvPurchaseOrder::create([
        'supplier_id' => $supplier->id, 'status' => 'draft', 'order_date' => '2026-11-01', 'created_by' => $creator->id,
    ]);
    $po->items()->create(['item_id' => $item->id, 'quantity' => $qty, 'rate_paisa' => $ratePaisa]);
    $po->recalculateTotal();

    return $po->fresh();
}

// ----------------------------------------------------------------------
// Employees
// ----------------------------------------------------------------------

test('employee CRUD assigns a unique employee number and validates CNIC format + uniqueness', function () {
    $hr = p5bUser('HR Manager');

    $this->actingAs($hr)->post(route('hr.employees.store'), [
        'name' => 'Ali Hamza', 'cnic' => '3520212345671', 'designation' => 'Cashier',
        'joining_date' => '2026-01-01', 'basic_salary' => 55000, 'is_active' => 1,
    ])->assertRedirect();

    $employee = HrEmployee::first();
    expect($employee->employee_number)->toBe('EMP-000001')
        ->and($employee->cnic)->toBe('35202-1234567-1')
        ->and((int) $employee->basic_salary_paisa)->toBe(5500000);

    // Same CNIC again -> rejected.
    $this->actingAs($hr)->post(route('hr.employees.store'), [
        'name' => 'Duplicate', 'cnic' => '35202-1234567-1', 'designation' => 'Cashier',
        'joining_date' => '2026-01-01', 'basic_salary' => 1000,
    ])->assertSessionHasErrors('cnic');

    // Bad format -> rejected.
    $this->actingAs($hr)->post(route('hr.employees.store'), [
        'name' => 'Bad Cnic', 'cnic' => '12345', 'designation' => 'Cashier',
        'joining_date' => '2026-01-01', 'basic_salary' => 1000,
    ])->assertSessionHasErrors('cnic');

    expect(HrEmployee::count())->toBe(1);
});

test('bank details and salary are hidden from users without hr.salary_view', function () {
    $employee = p5bEmployee([
        'bank_name' => 'Meezan Bank', 'bank_account_number' => '01234567890123',
        'bank_iban' => 'PK36MEZN0001234567890123',
    ]);

    // A user with hr.view only (no salary_view) sees the record, never bank data.
    $viewer = User::create([
        'name' => 'HR Viewer', 'email' => 'viewer.p5b@test.local',
        'password' => Hash::make('password'), 'is_active' => true,
    ]);
    $viewer->givePermissionTo('hr.view');
    $this->actingAs($viewer)->get(route('hr.employees.show', $employee))
        ->assertOk()
        ->assertSee('Nurse Ayesha Raza')
        ->assertDontSee('PK36MEZN0001234567890123')
        ->assertDontSee('01234567890123')
        ->assertDontSee('Meezan Bank');

    // HR Manager sees bank details.
    $hr = p5bUser('HR Manager', 'hr.full');
    $this->actingAs($hr)->get(route('hr.employees.show', $employee))
        ->assertOk()->assertSee('PK36MEZN0001234567890123');
});

test('nurse and receptionist cannot view HR or payroll (403)', function () {
    $nurse = p5bUser('Nurse');
    $receptionist = p5bUser('Receptionist');

    $this->actingAs($nurse)->get(route('hr.index'))->assertForbidden();
    $this->actingAs($nurse)->get(route('hr.payroll.index'))->assertForbidden();
    $this->actingAs($nurse)->get(route('hr.my-payslips'))->assertForbidden();
    $this->actingAs($receptionist)->get(route('hr.payroll.index'))->assertForbidden();
    $this->actingAs($receptionist)->get(route('hr.index'))->assertForbidden();
});

// ----------------------------------------------------------------------
// Attendance & leave
// ----------------------------------------------------------------------

test('attendance is unique per employee per day and bulk marking + monthly summary work', function () {
    $hr = p5bUser('HR Manager');
    $e1 = p5bEmployee();
    $e2 = p5bEmployee(['name' => 'Ward Boy Imran', 'designation' => 'Ward Boy']);

    $this->actingAs($hr)->post(route('hr.attendance.store'), [
        'date' => '2026-11-03',
        'rows' => [
            $e1->id => ['status' => 'present', 'in_time' => '08:02'],
            $e2->id => ['status' => 'late', 'notes' => 'Late 25 min'],
        ],
    ])->assertRedirect();

    expect(HrAttendance::count())->toBe(2);

    // Re-marking the same day updates, never duplicates.
    $this->actingAs($hr)->post(route('hr.attendance.store'), [
        'date' => '2026-11-03',
        'rows' => [$e1->id => ['status' => 'half_day']],
    ])->assertRedirect();

    expect(HrAttendance::where('employee_id', $e1->id)->count())->toBe(1)
        ->and(HrAttendance::where('employee_id', $e1->id)->value('status'))->toBe('half_day');

    $summary = app(HrService::class)->monthlySummary($e1, 2026, 11);
    expect($summary['half_day'])->toBe(1)->and($summary['present'])->toBe(0);
});

test('approved leave decrements balance, marks attendance on_leave, and over-balance is rejected', function () {
    $hr = p5bUser('HR Manager');
    $employee = p5bEmployee(['casual_leave_days' => 2]);

    $leave = app(HrService::class)->requestLeave($employee, 'casual', '2026-12-22', '2026-12-23', 'Family work', $hr);
    app(HrService::class)->approveLeave($leave, $hr);

    expect($employee->leaveBalance('casual', 2026))->toBe(0)
        ->and(HrAttendance::where('employee_id', $employee->id)->where('status', 'on_leave')->count())->toBe(2)
        ->and(AuditLog::where('action', 'hr.leave_approved')->exists())->toBeTrue();

    // No balance left: a new casual request is rejected on the backend.
    expect(fn () => app(HrService::class)->requestLeave($employee, 'casual', '2026-12-28', '2026-12-28', 'More', $hr))
        ->toThrow(ValidationException::class);
});

test('cancelling a future approved leave restores the balance and removes on_leave attendance', function () {
    $hr = p5bUser('HR Manager');
    $employee = p5bEmployee();
    $future = now()->addDays(10)->toDateString();
    $futureEnd = now()->addDays(11)->toDateString();

    $leave = app(HrService::class)->requestLeave($employee, 'annual', $future, $futureEnd, 'Trip', $hr);
    app(HrService::class)->approveLeave($leave, $hr);
    expect($employee->leaveBalance('annual'))->toBe(12);

    app(HrService::class)->cancelLeave($leave->fresh(), $hr);

    expect($employee->leaveBalance('annual'))->toBe(14)
        ->and(HrAttendance::where('employee_id', $employee->id)->where('status', 'on_leave')->count())->toBe(0)
        ->and($leave->fresh()->status)->toBe('cancelled');
});

// ----------------------------------------------------------------------
// Payroll math + commission
// ----------------------------------------------------------------------

test('payroll math: basic + allowances + overtime − absence (absent + half) − advance − manual deduction, approved leave not deducted', function () {
    $hr = p5bUser('HR Manager');
    $employee = p5bEmployee(); // basic 6,000,000 + house 1,000,000

    // November 2026 has 30 days. 2 absent + 1 half-day + 1 approved leave day.
    foreach (['2026-11-02', '2026-11-03'] as $date) {
        HrAttendance::create(['employee_id' => $employee->id, 'date' => $date, 'status' => 'absent']);
    }
    HrAttendance::create(['employee_id' => $employee->id, 'date' => '2026-11-04', 'status' => 'half_day']);
    $leave = app(HrService::class)->requestLeave($employee, 'casual', '2026-11-05', '2026-11-05', 'Work', $hr);
    app(HrService::class)->approveLeave($leave, $hr);

    // Salary advance PKR 5,000 deducted in Nov 2026.
    app(PayrollService::class)->recordAdvance($employee, 500000, '2026-11-01', 2026, 11, 'cash', 'Advance', $hr);

    $payroll = app(PayrollService::class)->generate(2026, 11, $hr);
    $payroll->adjustments()->create([
        'employee_id' => $employee->id, 'type' => 'overtime', 'amount_paisa' => 500000,
        'description' => 'Night duty OT', 'created_by' => $hr->id,
    ]);
    $payroll->adjustments()->create([
        'employee_id' => $employee->id, 'type' => 'deduction', 'amount_paisa' => 100000,
        'description' => 'Uniform', 'created_by' => $hr->id,
    ]);
    app(PayrollService::class)->regenerate($payroll, $hr);

    $payslip = HrPayslip::where('employee_id', $employee->id)->first();
    // Absence units: 2 absent ×2 + 1 half = 5 half-days. Deduction = 7,000,000 × 5 / 60 = 583,333.
    expect((int) $payslip->absence_deduction_paisa)->toBe(583333)
        ->and((int) $payslip->advance_deduction_paisa)->toBe(500000)
        ->and((int) $payslip->overtime_paisa)->toBe(500000)
        ->and((int) $payslip->gross_paisa)->toBe(7500000)
        ->and((int) $payslip->total_deductions_paisa)->toBe(583333 + 500000 + 100000)
        ->and((int) $payslip->net_paisa)->toBe(7500000 - 1183333)
        ->and((int) $payslip->leave_days)->toBe(1);
});

test('doctor commission is only on collected amounts: partial payment is proportional, unpaid excluded, refund reduces', function () {
    $hr = p5bUser('HR Manager');
    $doctor = p5bDoctor('Dr. Sara Khan', 20);
    $employee = p5bEmployee(['name' => 'Dr. Sara Khan', 'designation' => 'Consultant', 'doctor_id' => $doctor->id, 'basic_salary_paisa' => 18000000, 'house_allowance_paisa' => 0]);

    // Invoice 1: doctor charges PKR 10,000 + pharmacy PKR 10,000; paid PKR 10,000 (50%).
    // Collected base for doctor = 1,000,000 × 1,000,000 / 2,000,000 = 500,000 → commission 100,000.
    p5bInvoice($doctor, 1000000, 1000000, 1000000);
    // Invoice 2: fully unpaid (baqaya) — earns nothing.
    p5bInvoice($doctor, 500000, 0, 0);
    // Invoice 3: paid in December — outside the November payroll period.
    p5bInvoice($doctor, 400000, 0, 400000, 0, '2026-12-05');

    $payroll = app(PayrollService::class)->generate(2026, 11, $hr);
    $payslip = HrPayslip::where('employee_id', $employee->id)->first();

    expect((int) $payslip->commission_base_paisa)->toBe(500000)
        ->and((int) $payslip->commission_paisa)->toBe(100000);

    // Refund PKR 2,000 in November reduces the collected base: collected 800,000 → base 400,000 → commission 80,000.
    $invoice = BillingInvoice::first();
    BillingRefund::create([
        'billing_invoice_id' => $invoice->id, 'amount_paisa' => 200000, 'method' => 'cash',
        'reason' => 'Correction', 'refunded_at' => '2026-11-15 10:00:00', 'payment_date' => '2026-11-15',
    ]);
    app(PayrollService::class)->regenerate($payroll, $hr);
    $payslip = HrPayslip::where('employee_id', $employee->id)->first();

    expect((int) $payslip->commission_base_paisa)->toBe(400000)
        ->and((int) $payslip->commission_paisa)->toBe(80000);
});

test('finalized payroll is locked; admin unlock needs a reason and is audited; HR manager cannot unlock', function () {
    $hr = p5bUser('HR Manager');
    $admin = p5bUser('Hospital Administrator');
    p5bEmployee();

    $payroll = app(PayrollService::class)->generate(2026, 11, $hr);
    app(PayrollService::class)->finalize($payroll, $hr);
    expect($payroll->fresh()->isFinalized())->toBeTrue();

    // Regeneration + adjustments are blocked while finalized.
    expect(fn () => app(PayrollService::class)->regenerate($payroll->fresh(), $hr))->toThrow(ValidationException::class);
    $this->actingAs($hr)->post(route('hr.payroll.adjustments.store', $payroll), [
        'employee_id' => HrEmployee::first()->id, 'type' => 'overtime', 'amount' => 100, 'description' => 'OT',
    ])->assertSessionHasErrors('payroll');

    // HR Manager has no unlock permission.
    $this->actingAs($hr)->post(route('hr.payroll.unlock', $payroll), ['unlock_reason' => 'Fix'])->assertForbidden();

    // Admin without a reason is rejected; with a reason it unlocks + audits.
    $this->actingAs($admin)->post(route('hr.payroll.unlock', $payroll), [])->assertSessionHasErrors('unlock_reason');
    $this->actingAs($admin)->post(route('hr.payroll.unlock', $payroll), ['unlock_reason' => 'Wrong overtime entered'])->assertRedirect();
    expect($payroll->fresh()->isFinalized())->toBeFalse()
        ->and(AuditLog::where('action', 'hr.payroll_unlocked')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'hr.payroll_finalized')->exists())->toBeTrue();
});

test('salary payment creates exactly one Salaries expense and cannot be paid twice or before finalize', function () {
    $hr = p5bUser('HR Manager');
    $employee = p5bEmployee();
    $payroll = app(PayrollService::class)->generate(2026, 11, $hr);
    $payslip = HrPayslip::where('employee_id', $employee->id)->first();

    // Paying a draft is rejected.
    expect(fn () => app(PayrollService::class)->payPayslip($payslip, 'bank', $hr))->toThrow(ValidationException::class);

    app(PayrollService::class)->finalize($payroll, $hr);
    $expense = app(PayrollService::class)->payPayslip($payslip->fresh(), 'bank', $hr);

    expect($expense->category)->toBe('Salaries')
        ->and((int) $expense->amount_paisa)->toBe((int) $payslip->net_paisa)
        ->and(BillingExpense::where('category', 'Salaries')->count())->toBe(1)
        ->and(AuditLog::where('action', 'hr.salary_paid')->exists())->toBeTrue();

    // Second payment is rejected — no duplicate expense.
    expect(fn () => app(PayrollService::class)->payPayslip($payslip->fresh(), 'bank', $hr))->toThrow(ValidationException::class);
    expect(BillingExpense::where('category', 'Salaries')->count())->toBe(1);

    // A paid payroll can no longer be unlocked.
    $admin = p5bUser('Hospital Administrator');
    expect(fn () => app(PayrollService::class)->unlock($payroll->fresh(), $admin, 'Try'))->toThrow(ValidationException::class);
});

test('salary advance is expensed once and deducted in the chosen payroll month', function () {
    $hr = p5bUser('HR Manager');
    $employee = p5bEmployee();

    $advance = app(PayrollService::class)->recordAdvance($employee, 300000, '2026-11-01', 2026, 12, 'cash', 'Advance', $hr);
    expect(BillingExpense::where('category', 'Salaries')->count())->toBe(1)
        ->and($advance->billing_expense_id)->not->toBeNull();

    // November payroll must not deduct a December advance.
    app(PayrollService::class)->generate(2026, 11, $hr);
    expect((int) HrPayslip::where('employee_id', $employee->id)->first()->advance_deduction_paisa)->toBe(0);

    // December payroll deducts it.
    app(PayrollService::class)->generate(2026, 12, $hr);
    $dec = HrPayslip::whereHas('payroll', fn ($q) => $q->where('year', 2026)->where('month', 12))
        ->where('employee_id', $employee->id)->first();
    expect((int) $dec->advance_deduction_paisa)->toBe(300000)
        ->and($advance->fresh()->status)->toBe('deducted');
});

test('doctor can view only own finalized payslip and performance; other payslips are 403', function () {
    $hr = p5bUser('HR Manager');
    $doctorUser = p5bUser('Doctor', 'sara');
    $doctor = p5bDoctor('Dr. Sara Khan', 20, $doctorUser->id);
    $mine = p5bEmployee(['name' => 'Dr. Sara Khan', 'designation' => 'Consultant', 'doctor_id' => $doctor->id, 'user_id' => $doctorUser->id]);
    $other = p5bEmployee(['name' => 'Other Nurse']);

    $payroll = app(PayrollService::class)->generate(2026, 11, $hr);
    app(PayrollService::class)->finalize($payroll, $hr);
    $mySlip = HrPayslip::where('employee_id', $mine->id)->first();
    $otherSlip = HrPayslip::where('employee_id', $other->id)->first();

    $this->actingAs($doctorUser)->get(route('hr.my-payslips'))->assertOk()->assertSee($mySlip->netLabel());
    $this->actingAs($doctorUser)->get(route('hr.payslips.print', $mySlip))->assertOk();
    $this->actingAs($doctorUser)->get(route('hr.payslips.print', $otherSlip))->assertForbidden();
    $this->actingAs($doctorUser)->get(route('hr.doctor-performance'))->assertOk()->assertSee('Dr. Sara Khan');
    $this->actingAs($doctorUser)->get(route('hr.payroll.index'))->assertForbidden();
});

test('employee list is live-searchable and paginated 5 per page', function () {
    $hr = p5bUser('HR Manager');
    foreach (range(1, 7) as $i) {
        p5bEmployee(['name' => "Staff Member {$i}"]);
    }

    $this->actingAs($hr)->get(route('hr.index'))->assertOk()->assertViewHas('employees', fn ($p) => $p->count() === 5 && $p->total() === 7);
    $this->actingAs($hr)->get(route('hr.index', ['partial' => 1, 'q' => 'Staff Member 3']))
        ->assertOk()->assertSee('Staff Member 3')->assertDontSee('Staff Member 4');
});

// ----------------------------------------------------------------------
// Inventory + procurement
// ----------------------------------------------------------------------

test('GRN requires an approved PO; creator cannot approve own PO; partial GRN keeps PO open and over-receiving is rejected', function () {
    $inventoryManager = p5bUser('Inventory Manager');
    $admin = p5bUser('Hospital Administrator');
    $item = p5bItem();
    $store = InvStore::where('name', 'Main Store')->first();
    $po = p5bPo($inventoryManager, $item, 100);
    $lineId = $po->items->first()->id;

    // Draft PO: GRN rejected, no stock.
    expect(fn () => app(InventoryService::class)->receiveGoods($po, $store->id, [$lineId => 10], $inventoryManager))
        ->toThrow(ValidationException::class);
    expect($item->totalQuantity())->toBe(0);

    app(InventoryService::class)->submitPo($po, $inventoryManager);

    // Creator cannot approve own PO.
    expect(fn () => app(InventoryService::class)->approvePo($po->fresh(), $inventoryManager))
        ->toThrow(ValidationException::class);
    expect($po->fresh()->status)->toBe('pending');

    // Admin approves; approval itself creates no expense and no stock.
    app(InventoryService::class)->approvePo($po->fresh(), $admin);
    expect(BillingExpense::count())->toBe(0)->and($item->totalQuantity())->toBe(0);

    // Partial GRN: 40 of 100.
    $grn = app(InventoryService::class)->receiveGoods($po->fresh(), $store->id, [$lineId => 40], $inventoryManager, ['vendor_bill_number' => 'VB-77']);
    expect($po->fresh()->status)->toBe('partially_received')
        ->and($item->totalQuantity())->toBe(40)
        ->and($grn->billing_expense_id)->not->toBeNull()
        ->and(BillingExpense::where('category', 'Inventory Purchases')->count())->toBe(1)
        ->and((int) BillingExpense::first()->amount_paisa)->toBe(40 * 20000);

    // Over-receiving the remaining 60 is rejected.
    expect(fn () => app(InventoryService::class)->receiveGoods($po->fresh(), $store->id, [$lineId => 61], $inventoryManager))
        ->toThrow(ValidationException::class);
    expect($item->totalQuantity())->toBe(40);

    // Receiving the rest closes the PO.
    app(InventoryService::class)->receiveGoods($po->fresh(), $store->id, [$lineId => 60], $inventoryManager);
    expect($po->fresh()->status)->toBe('received')
        ->and($item->totalQuantity())->toBe(100)
        ->and(BillingExpense::where('category', 'Inventory Purchases')->count())->toBe(2);
});

test('stock issue decrements transactionally, over-issue is rejected with no negative stock, returns add back', function () {
    $inventoryManager = p5bUser('Inventory Manager');
    $item = p5bItem();
    $store = InvStore::where('name', 'Main Store')->first();
    app(InventoryService::class)->openingStock($item, $store->id, 50, 10000, 'Initial count', $inventoryManager);

    $issue = app(InventoryService::class)->issueStock($store->id, 'ward', 'Ward A', null, [$item->id => 20], $inventoryManager);
    expect($item->totalQuantity())->toBe(30)
        ->and(InvStockBalance::where('item_id', $item->id)->value('quantity'))->toBe(30);

    // Over-issue rejected; balance untouched.
    expect(fn () => app(InventoryService::class)->issueStock($store->id, 'ot', 'OT-1', null, [$item->id => 31], $inventoryManager))
        ->toThrow(ValidationException::class);
    expect($item->totalQuantity())->toBe(30);

    // Return 5 of the 20 issued.
    $issueItem = $issue->items->first();
    app(InventoryService::class)->returnStock($issueItem->id, 5, $inventoryManager, 'Unused');
    expect($item->totalQuantity())->toBe(35)
        ->and($issue->fresh()->status)->toBe('partially_returned');

    // Returning more than outstanding is rejected.
    expect(fn () => app(InventoryService::class)->returnStock($issueItem->id, 16, $inventoryManager))
        ->toThrow(ValidationException::class);
});

test('weighted average valuation: GRN recomputes average cost and issues use the current average', function () {
    $inventoryManager = p5bUser('Inventory Manager');
    $admin = p5bUser('Hospital Administrator');
    $item = p5bItem();
    $store = InvStore::where('name', 'Main Store')->first();

    // Opening: 10 @ PKR 100 → avg 10000 paisa.
    app(InventoryService::class)->openingStock($item, $store->id, 10, 10000, 'Opening', $inventoryManager);
    expect((int) $item->fresh()->avg_cost_paisa)->toBe(10000);

    // GRN: 10 @ PKR 200 → avg (10×100 + 10×200) / 20 = PKR 150 → 15000 paisa.
    $po = p5bPo($inventoryManager, $item, 10, 20000);
    app(InventoryService::class)->submitPo($po, $inventoryManager);
    app(InventoryService::class)->approvePo($po->fresh(), $admin);
    app(InventoryService::class)->receiveGoods($po->fresh(), $store->id, [$po->items->first()->id => 10], $inventoryManager);

    expect((int) $item->fresh()->avg_cost_paisa)->toBe(15000)
        ->and($item->fresh()->valuationPaisa())->toBe(20 * 15000);

    $issue = app(InventoryService::class)->issueStock($store->id, 'er', 'Emergency', null, [$item->id => 4], $inventoryManager);
    expect((int) $issue->items->first()->unit_cost_paisa)->toBe(15000)
        ->and(app(InventoryService::class)->storeWiseStock()['grand_total_paisa'])->toBe(16 * 15000);
});

test('adjustments and opening stock require a reason and are audited; adjustment cannot go below zero', function () {
    $inventoryManager = p5bUser('Inventory Manager');
    $item = p5bItem();
    $store = InvStore::where('name', 'Main Store')->first();
    app(InventoryService::class)->openingStock($item, $store->id, 10, 10000, 'Count', $inventoryManager);

    expect(fn () => app(InventoryService::class)->adjustStock($item, $store->id, -3, '', $inventoryManager))
        ->toThrow(ValidationException::class);
    expect(fn () => app(InventoryService::class)->adjustStock($item, $store->id, -11, 'Damage', $inventoryManager))
        ->toThrow(ValidationException::class);
    expect($item->totalQuantity())->toBe(10);

    app(InventoryService::class)->adjustStock($item, $store->id, -3, 'Damaged packs', $inventoryManager);
    expect($item->totalQuantity())->toBe(7)
        ->and(AuditLog::where('action', 'inventory.stock_adjusted')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'inventory.opening_stock')->exists())->toBeTrue();
});

test('low stock alerts and inventory permission boundaries hold', function () {
    $inventoryManager = p5bUser('Inventory Manager');
    $receptionist = p5bUser('Receptionist');
    $nurse = p5bUser('Nurse');
    $item = p5bItem(['reorder_level' => 200]);
    $store = InvStore::where('name', 'Main Store')->first();
    app(InventoryService::class)->openingStock($item, $store->id, 40, 10000, 'Count', $inventoryManager);

    expect(app(InventoryService::class)->lowStockItems()->pluck('id')->all())->toContain($item->id);

    $po = p5bPo($inventoryManager, $item, 10);
    app(InventoryService::class)->submitPo($po, $inventoryManager);

    // Receptionist / Nurse cannot approve POs or adjust stock.
    $this->actingAs($receptionist)->post(route('inventory.purchase-orders.approve', $po))->assertForbidden();
    $this->actingAs($nurse)->post(route('inventory.items.adjust', $item), [
        'store_id' => $store->id, 'quantity' => 5, 'reason' => 'x',
    ])->assertForbidden();
    $this->actingAs($nurse)->post(route('inventory.purchase-orders.receive', $po), [
        'store_id' => $store->id, 'lines' => [$po->items->first()->id => 1],
    ])->assertForbidden();

    // Inventory Manager (not the creator — admin created this one) can approve via UI.
    $admin = p5bUser('Hospital Administrator');
    $po2 = p5bPo($admin, $item, 5);
    app(InventoryService::class)->submitPo($po2, $admin);
    $this->actingAs($inventoryManager)->post(route('inventory.purchase-orders.approve', $po2))->assertRedirect();
    expect($po2->fresh()->status)->toBe('approved');
});

test('HR and inventory screens render with live search and seeded stores/shifts', function () {
    $hr = p5bUser('HR Manager');
    $inventoryManager = p5bUser('Inventory Manager');
    p5bEmployee();
    p5bItem();

    expect(InvStore::pluck('name')->all())->toContain('Main Store', 'Ward Store', 'OT Store')
        ->and(HrShift::count())->toBeGreaterThanOrEqual(3);

    $this->actingAs($hr)->get(route('hr.index'))->assertOk()->assertSee('Employees, Attendance');
    $this->actingAs($hr)->get(route('hr.attendance'))->assertOk()->assertSee('Daily Attendance');
    $this->actingAs($hr)->get(route('hr.leaves'))->assertOk()->assertSee('Leave Requests');
    $this->actingAs($hr)->get(route('hr.payroll.index'))->assertOk()->assertSee('Monthly Payroll');
    $this->actingAs($inventoryManager)->get(route('inventory.index'))->assertOk()->assertSee('General Inventory');
    $this->actingAs($inventoryManager)->get(route('inventory.purchase-orders.index'))->assertOk()->assertSee('Purchase Orders');
    $this->actingAs($inventoryManager)->get(route('inventory.index', ['partial' => 1, 'q' => 'Gloves']))
        ->assertOk()->assertSee('Surgical Gloves (M)');
    $this->actingAs($inventoryManager)->get(route('dashboard'))->assertOk();
});

test('payslip PDF and PO PDF download successfully', function () {
    $hr = p5bUser('HR Manager');
    $inventoryManager = p5bUser('Inventory Manager');
    $employee = p5bEmployee();
    $payroll = app(PayrollService::class)->generate(2026, 11, $hr);
    $payslip = HrPayslip::where('employee_id', $employee->id)->first();

    $this->actingAs($hr)->get(route('hr.payslips.pdf', $payslip))
        ->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($hr)->get(route('hr.payslips.print', $payslip))->assertOk()->assertSee('SALARY SLIP');

    $po = p5bPo($inventoryManager, p5bItem(), 5);
    $this->actingAs($inventoryManager)->get(route('inventory.purchase-orders.pdf', $po))
        ->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($inventoryManager)->get(route('inventory.purchase-orders.print', $po))->assertOk()->assertSee('PURCHASE ORDER');
});
