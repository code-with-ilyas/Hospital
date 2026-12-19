<?php

use App\Models\Admission;
use App\Models\AuditLog;
use App\Models\Bed;
use App\Models\BillingAdvance;
use App\Models\BillingCharge;
use App\Models\BillingDayClosing;
use App\Models\BillingDiscountRequest;
use App\Models\BillingExpense;
use App\Models\BillingInvoice;
use App\Models\BillingPayment;
use App\Models\BillingRefund;
use App\Models\BillingService;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\LabOrder;
use App\Models\LabTest;
use App\Models\Medicine;
use App\Models\OperationTheatre;
use App\Models\OpdVisit;
use App\Models\Patient;
use App\Models\PharmacyBill;
use App\Models\ProgressNote;
use App\Models\RadiologyInvestigation;
use App\Models\RadiologyStudy;
use App\Models\Setting;
use App\Models\Surgery;
use App\Models\User;
use App\Models\Ward;
use App\Services\AccountsService;
use App\Services\BillingService as BillingEngine;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(SettingsSeeder::class);
    $this->seed(DepartmentSeeder::class);
});

function p5aUser(string $role, ?string $suffix = null): User
{
    $suffix ??= strtolower(str_replace(' ', '.', $role));
    $user = User::create([
        'name' => $role.' User',
        'email' => $suffix.'.p5a@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $user->assignRole($role);

    return $user;
}

function p5aPatient(array $attrs = []): Patient
{
    return Patient::create([
        'full_name' => 'Ahmed Raza',
        'gender' => 'male',
        'date_of_birth' => '1990-05-14',
        'blood_group' => 'B+',
        'phone' => '0301-2345678',
        ...$attrs,
    ]);
}

function p5aDoctor(string $name = 'Dr. Sara Khan', int $fee = 2000, ?int $userId = null): Doctor
{
    return Doctor::create([
        'name' => $name,
        'specialization' => 'General Physician',
        'department_id' => Department::first()?->id,
        'qualifications' => 'MBBS',
        'consultation_fee' => $fee,
        'experience_years' => 5,
        'is_active' => true,
        'is_available' => true,
        'user_id' => $userId,
    ]);
}

function p5aOpdVisit(Patient $patient, Doctor $doctor): OpdVisit
{
    $visit = OpdVisit::createWithToken([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'visit_date' => now()->toDateString(),
        'source' => 'walk_in',
        'status' => 'completed',
        'completed_at' => now(),
    ]);
    $visit->ensureBill();

    return $visit;
}

function p5aLabOrder(Patient $patient, ?Doctor $doctor, ?OpdVisit $visit, ?Admission $admission, int $pricePaisa = 180000, string $name = 'CBC'): LabOrder
{
    $test = LabTest::firstOrCreate(['code' => 'CBC-'.uniqid()], [
        'name' => $name, 'code' => 'CBC-'.uniqid(), 'category' => 'Hematology',
        'sample_type' => 'Blood', 'price_paisa' => $pricePaisa, 'is_active' => true,
    ]);
    $order = LabOrder::create([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor?->id,
        'source' => $admission ? 'ipd' : 'opd',
        'opd_visit_id' => $visit?->id,
        'admission_id' => $admission?->id,
        'status' => 'ordered',
        'total_paisa' => $pricePaisa,
    ]);
    $order->items()->create(['lab_test_id' => $test->id, 'status' => 'ordered', 'price_paisa' => $pricePaisa]);

    return $order;
}

function p5aPharmacyBill(Patient $patient, int $totalPaisa = 428000): PharmacyBill
{
    $medicine = Medicine::firstOrCreate(['name' => 'Paracetamol 500mg'], [
        'generic_name' => 'Paracetamol', 'unit' => 'tablet', 'sale_price_paisa' => 214000, 'is_active' => true,
    ]);
    $bill = PharmacyBill::create([
        'patient_id' => $patient->id, 'source_type' => 'opd_prescription',
        'total_paisa' => $totalPaisa, 'status' => 'unpaid',
    ]);
    $bill->lines()->create([
        'medicine_id' => $medicine->id, 'description' => 'Paracetamol 500mg',
        'quantity' => 2, 'unit_price_paisa' => intdiv($totalPaisa, 2), 'total_paisa' => $totalPaisa,
    ]);

    return $bill;
}

function p5aAdmission(Patient $patient, Doctor $doctor, array $attrs = []): Admission
{
    $ward = Ward::create(['name' => 'General Ward '.uniqid(), 'type' => 'general', 'daily_charge' => 4500, 'is_active' => true]);
    $bed = Bed::create(['ward_id' => $ward->id, 'bed_number' => '4', 'status' => 'occupied', 'is_active' => true]);

    return Admission::create([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'department_id' => $doctor->department_id,
        'ward_id' => $ward->id,
        'bed_id' => $bed->id,
        'admitted_at' => now()->subDays(2)->setTime(9, 0),
        'admission_type' => 'elective',
        'source' => 'direct',
        'diagnosis' => 'Pneumonia',
        'status' => 'admitted',
        ...$attrs,
    ]);
}

function p5aEngine(): BillingEngine
{
    return app(BillingEngine::class);
}

// ----------------------------------------------------------------------
// Aggregation
// ----------------------------------------------------------------------

test('OPD + pharmacy + lab charges aggregate into one invoice with a correct server total', function () {
    $cashier = p5aUser('Cashier');
    $patient = p5aPatient();
    $doctor = p5aDoctor('Dr. Sara Khan', 2000);
    $visit = p5aOpdVisit($patient, $doctor);          // OPD fee PKR 2,000
    p5aLabOrder($patient, $doctor, $visit, null, 180000); // Lab PKR 1,800
    p5aPharmacyBill($patient, 428000);                    // Pharmacy PKR 4,280

    $invoice = p5aEngine()->createInvoice($patient, null, $visit, $cashier);

    expect($invoice->invoice_number)->toBe('INV-000001')
        ->and($invoice->charges()->count())->toBe(3)
        ->and($invoice->charges()->pluck('source')->sort()->values()->all())->toBe(['lab', 'opd', 'pharmacy'])
        ->and((int) $invoice->subtotal_paisa)->toBe(200000 + 180000 + 428000)
        ->and((int) $invoice->total_paisa)->toBe(808000)
        ->and($invoice->balancePaisa())->toBe(808000)
        ->and($invoice->status)->toBe('unpaid')
        ->and($invoice->doctor_id)->toBe($doctor->id);
});

test('IPD invoice charges bed days × ward rate, doctor visits, radiology and OT surgery', function () {
    $cashier = p5aUser('Cashier');
    $patient = p5aPatient();
    $doctor = p5aDoctor('Dr. Sara Khan', 2000);
    $admission = p5aAdmission($patient, $doctor); // admitted 2 days ago = 3 occupied days × PKR 4,500

    ProgressNote::create(['admission_id' => $admission->id, 'doctor_id' => $doctor->id, 'note' => 'Round 1']);
    ProgressNote::create(['admission_id' => $admission->id, 'doctor_id' => $doctor->id, 'note' => 'Round 2']);

    $investigation = RadiologyInvestigation::create([
        'name' => 'X-Ray Chest PA', 'code' => 'XR-CHEST', 'modality' => 'xray',
        'price_paisa' => 250000, 'is_active' => true,
    ]);
    RadiologyStudy::create([
        'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
        'radiology_investigation_id' => $investigation->id, 'source' => 'ipd',
        'admission_id' => $admission->id, 'status' => 'performed',
        'performed_at' => now(), 'price_paisa' => 250000,
    ]);

    $theatre = OperationTheatre::create(['name' => 'OT-1', 'type' => 'General', 'status' => 'active']);
    Surgery::create([
        'patient_id' => $patient->id, 'admission_id' => $admission->id,
        'operation_theatre_id' => $theatre->id, 'procedure_name' => 'Appendectomy',
        'surgeon_id' => $doctor->id, 'type' => 'elective',
        'scheduled_at' => now()->subDay(), 'expected_minutes' => 60,
        'status' => 'completed', 'started_at' => now()->subDay(), 'ended_at' => now()->subDay()->addHour(),
        'price_paisa' => 5000000,
    ]);

    $invoice = p5aEngine()->createInvoice($patient, $admission, null, $cashier);

    $bed = $invoice->charges()->where('source', 'ipd_bed')->first();
    expect($bed)->not->toBeNull()
        ->and((int) $bed->quantity)->toBe(3)
        ->and((int) $bed->unit_price_paisa)->toBe(450000)
        ->and((int) $bed->amount_paisa)->toBe(1350000)
        ->and($invoice->charges()->where('source', 'ipd_visit')->count())->toBe(2)
        ->and($invoice->charges()->where('source', 'radiology')->count())->toBe(1)
        ->and($invoice->charges()->where('source', 'ot')->count())->toBe(1)
        ->and((int) $invoice->total_paisa)->toBe(1350000 + 400000 + 250000 + 5000000);
});

test('a source charge can never be invoiced twice, and a paid invoice spawns a supplementary one', function () {
    $cashier = p5aUser('Cashier');
    $patient = p5aPatient();
    $doctor = p5aDoctor();
    $visit = p5aOpdVisit($patient, $doctor);
    p5aLabOrder($patient, $doctor, $visit, null, 100000);

    $first = p5aEngine()->createInvoice($patient, null, $visit, $cashier);
    $again = p5aEngine()->createInvoice($patient, null, $visit, $cashier);

    expect($again->id)->toBe($first->id)
        ->and(BillingInvoice::count())->toBe(1)
        ->and(BillingCharge::where('source', 'lab')->count())->toBe(1)
        ->and(p5aEngine()->collectCharges($first, $cashier))->toBe(0);

    // Pay it off, then a new lab charge arrives: the paid invoice stays
    // untouched and a supplementary invoice carries only the new charge.
    p5aEngine()->recordPayment($first, $first->balancePaisa(), 'cash', $cashier);
    expect($first->fresh()->status)->toBe('paid');

    p5aLabOrder($patient, $doctor, $visit, null, 50000, 'LFTs');
    $supplementary = p5aEngine()->createInvoice($patient, null, $visit, $cashier);

    expect($supplementary->id)->not->toBe($first->id)
        ->and($supplementary->charges()->count())->toBe(1)
        ->and((int) $supplementary->total_paisa)->toBe(50000)
        ->and((int) $first->fresh()->total_paisa)->toBe(300000)
        ->and(BillingCharge::where('source', 'lab')->whereNotNull('billing_invoice_id')->count())->toBe(2);
});

test('Settings tax percent is snapshotted onto the invoice total', function () {
    Setting::set('tax_percent', '10');
    $cashier = p5aUser('Cashier');
    $patient = p5aPatient();
    $doctor = p5aDoctor('Dr. Tax', 1000);
    $visit = p5aOpdVisit($patient, $doctor);

    $invoice = p5aEngine()->createInvoice($patient, null, $visit, $cashier);

    expect((int) $invoice->subtotal_paisa)->toBe(100000)
        ->and((int) $invoice->tax_paisa)->toBe(10000)
        ->and((int) $invoice->total_paisa)->toBe(110000);
});

test('money already collected at the OPD desk is honoured, never double-charged', function () {
    $reception = p5aUser('Receptionist');
    $cashier = p5aUser('Cashier');
    $patient = p5aPatient();
    $doctor = p5aDoctor('Dr. Desk', 2000);
    $visit = p5aOpdVisit($patient, $doctor);
    $bill = $visit->bill;
    $bill->update(['paid' => 1500, 'status' => 'partial', 'payment_method' => 'cash', 'paid_at' => now(), 'collected_by' => $reception->id]);

    $invoice = p5aEngine()->createInvoice($patient, null, $visit, $cashier);

    expect((int) $invoice->total_paisa)->toBe(200000)
        ->and($invoice->payments()->count())->toBe(1)
        ->and($invoice->balancePaisa())->toBe(50000)
        ->and($invoice->status)->toBe('partial');

    // Re-collecting must not duplicate the legacy receipt.
    p5aEngine()->collectCharges($invoice, $cashier);
    expect($invoice->payments()->count())->toBe(1);
});

// ----------------------------------------------------------------------
// Discounts
// ----------------------------------------------------------------------

test('cashier discount up to 5% applies directly; above 5% waits for Admin approval', function () {
    $cashier = p5aUser('Cashier');
    $admin = p5aUser('Hospital Administrator');
    $patient = p5aPatient();
    $doctor = p5aDoctor('Dr. Discount', 10000);
    $visit = p5aOpdVisit($patient, $doctor);
    $invoice = p5aEngine()->createInvoice($patient, null, $visit, $cashier); // PKR 10,000

    $result = p5aEngine()->applyDiscount($invoice, 5, 'Regular patient', $cashier);
    expect($result['applied'])->toBeTrue()
        ->and((int) $invoice->fresh()->discount_paisa)->toBe(50000)
        ->and((int) $invoice->fresh()->total_paisa)->toBe(950000);

    $result = p5aEngine()->applyDiscount($invoice, 20, 'Welfare case', $cashier);
    expect($result['applied'])->toBeFalse()
        ->and($result['request'])->not->toBeNull()
        ->and($result['request']->status)->toBe('pending')
        ->and((int) $invoice->fresh()->total_paisa)->toBe(950000); // unchanged until approved

    p5aEngine()->decideDiscountRequest($result['request'], true, 'Verified welfare', $admin);
    expect((int) $invoice->fresh()->discount_paisa)->toBe(200000)
        ->and((int) $invoice->fresh()->total_paisa)->toBe(800000)
        ->and($invoice->fresh()->discount_status)->toBe('approved')
        ->and(AuditLog::where('action', 'billing.discount_approved')->exists())->toBeTrue();
});

test('rejected discount leaves the total unchanged and a discount needs a reason', function () {
    $cashier = p5aUser('Cashier');
    $admin = p5aUser('Hospital Administrator');
    $patient = p5aPatient();
    $doctor = p5aDoctor('Dr. Reject', 10000);
    $visit = p5aOpdVisit($patient, $doctor);
    $invoice = p5aEngine()->createInvoice($patient, null, $visit, $cashier);

    $result = p5aEngine()->applyDiscount($invoice, 30, 'Please', $cashier);
    p5aEngine()->decideDiscountRequest($result['request'], false, 'Not eligible', $admin);

    expect($result['request']->fresh()->status)->toBe('rejected')
        ->and((int) $invoice->fresh()->total_paisa)->toBe(1000000);

    $this->actingAs($cashier)
        ->post(route('billing.discount.store', $invoice), ['discount_percent' => 3, 'discount_reason' => ''])
        ->assertSessionHasErrors('discount_reason');
});

// ----------------------------------------------------------------------
// Payments / advances / refunds / void
// ----------------------------------------------------------------------

test('partial payments keep exact baqaya math, overpayment is rejected and double-submit is idempotent', function () {
    $cashier = p5aUser('Cashier');
    $patient = p5aPatient();
    $doctor = p5aDoctor('Dr. Pay', 27000);
    $visit = p5aOpdVisit($patient, $doctor);
    $invoice = p5aEngine()->createInvoice($patient, null, $visit, $cashier);

    $payment = p5aEngine()->recordPayment($invoice, 1500000, 'cash', $cashier, null, null, 'key-1');
    $duplicate = p5aEngine()->recordPayment($invoice, 1500000, 'cash', $cashier, null, null, 'key-1');
    expect($duplicate->id)->toBe($payment->id)
        ->and(BillingPayment::count())->toBe(1)
        ->and($invoice->fresh()->balancePaisa())->toBe(1200000)
        ->and($invoice->fresh()->status)->toBe('partial');

    p5aEngine()->recordPayment($invoice, 700000, 'card', $cashier);
    expect($invoice->fresh()->balancePaisa())->toBe(500000);

    $this->actingAs($cashier)
        ->post(route('billing.payments.store', $invoice), ['amount' => 6000, 'method' => 'cash'])
        ->assertSessionHasErrors('amount');
    expect($invoice->fresh()->balancePaisa())->toBe(500000);

    p5aEngine()->recordPayment($invoice, 500000, 'bank', $cashier);
    expect($invoice->fresh()->status)->toBe('paid')
        ->and($invoice->fresh()->balancePaisa())->toBe(0);
});

test('IPD deposit becomes an advance once and applying it reduces the balance', function () {
    $cashier = p5aUser('Cashier');
    $patient = p5aPatient();
    $doctor = p5aDoctor();
    $admission = p5aAdmission($patient, $doctor, ['deposit_amount' => 10000, 'deposit_method' => 'cash']);

    $invoice = p5aEngine()->createInvoice($patient, $admission, null, $cashier);
    $advance = BillingAdvance::where('source_key', 'ipd_deposit:'.$admission->id)->first();

    expect($advance)->not->toBeNull()
        ->and((int) $advance->amount_paisa)->toBe(1000000);

    p5aEngine()->collectCharges($invoice, $cashier);
    expect(BillingAdvance::where('source_key', 'ipd_deposit:'.$admission->id)->count())->toBe(1);

    $before = $invoice->fresh()->balancePaisa();
    p5aEngine()->applyAdvance($invoice, $advance, 1000000, $cashier);
    expect($invoice->fresh()->balancePaisa())->toBe($before - 1000000)
        ->and($advance->fresh()->remainingPaisa())->toBe(0);
});

test('a paid invoice is immutable; refund reopens the balance and void releases charges', function () {
    $cashier = p5aUser('Cashier');
    $accountant = p5aUser('Accountant');
    $admin = p5aUser('Hospital Administrator');
    $patient = p5aPatient();
    $doctor = p5aDoctor('Dr. Immutable', 5000);
    $visit = p5aOpdVisit($patient, $doctor);
    $invoice = p5aEngine()->createInvoice($patient, null, $visit, $cashier);
    p5aEngine()->recordPayment($invoice, 500000, 'cash', $cashier);
    expect($invoice->fresh()->status)->toBe('paid');

    $this->actingAs($cashier)
        ->post(route('billing.charges.store', $invoice), ['description' => 'Extra', 'quantity' => 1, 'price' => 100])
        ->assertSessionHasErrors('invoice');
    $this->actingAs($cashier)
        ->post(route('billing.discount.store', $invoice), ['discount_percent' => 5, 'discount_reason' => 'Late discount'])
        ->assertSessionHasErrors('invoice');

    // Void is blocked while money is held.
    $this->actingAs($admin)
        ->post(route('billing.void', $invoice), ['void_reason' => 'Wrong patient'])
        ->assertSessionHasErrors('void_reason');

    // Partial refund: balance returns, original receipt stays.
    $refund = p5aEngine()->recordRefund($invoice, 200000, 'cash', 'Test not performed', $accountant);
    expect($refund->refund_number)->toBe('REF-000001')
        ->and($invoice->fresh()->balancePaisa())->toBe(200000)
        ->and($invoice->fresh()->status)->toBe('partial')
        ->and(BillingPayment::count())->toBe(1);

    p5aEngine()->recordRefund($invoice, 300000, 'cash', 'Full reversal', $accountant);
    p5aEngine()->voidInvoice($invoice, 'Wrong patient billed', $admin);

    expect($invoice->fresh()->status)->toBe('void')
        ->and($invoice->fresh()->balancePaisa())->toBe(0)
        ->and(BillingCharge::where('billing_invoice_id', $invoice->id)->count())->toBe(0)
        ->and(AuditLog::where('action', 'billing.invoice_voided')->exists())->toBeTrue();

    // Released charges bill again on a fresh invoice.
    $rebilled = p5aEngine()->createInvoice($patient, null, $visit, $cashier);
    expect($rebilled->id)->not->toBe($invoice->id)
        ->and((int) $rebilled->total_paisa)->toBe(500000);
});

test('manual and catalog charges snapshot prices; changing the catalog never rewrites billed charges', function () {
    $accountant = p5aUser('Accountant');
    $cashier = p5aUser('Cashier');
    $patient = p5aPatient();
    $doctor = p5aDoctor('Dr. Snapshot', 1000);
    $visit = p5aOpdVisit($patient, $doctor);
    $invoice = p5aEngine()->createInvoice($patient, null, $visit, $cashier);

    $service = BillingService::create(['name' => 'ECG', 'code' => 'ECG', 'category' => 'Diagnostics', 'price_paisa' => 150000, 'is_active' => true]);
    $charge = p5aEngine()->addManualCharge($invoice, '', 2, 0, $service, $cashier);
    $manual = p5aEngine()->addManualCharge($invoice, 'Dressing change', 1, 50000, null, $cashier);

    expect((int) $charge->amount_paisa)->toBe(300000)
        ->and((int) $invoice->fresh()->total_paisa)->toBe(100000 + 300000 + 50000);

    $this->actingAs($accountant)->put(route('billing.services.update', $service), [
        'name' => 'ECG', 'code' => 'ECG', 'category' => 'Diagnostics', 'price' => 2000, 'is_active' => 1,
    ])->assertRedirect();

    expect((int) $charge->fresh()->unit_price_paisa)->toBe(150000)
        ->and((int) $invoice->fresh()->total_paisa)->toBe(450000);

    // Removing the manual charge lowers the total; the source charge detaches.
    p5aEngine()->removeCharge($invoice, $manual, $cashier);
    expect((int) $invoice->fresh()->total_paisa)->toBe(400000);
});

// ----------------------------------------------------------------------
// Accounts: closing, expenses, locking
// ----------------------------------------------------------------------

test('day closing math is server-side, difference needs a reason, and the closed day locks backdated cash', function () {
    $cashier = p5aUser('Cashier');
    $accountant = p5aUser('Accountant');
    $patient = p5aPatient();
    $doctor = p5aDoctor('Dr. Closing', 10000);
    $visit = p5aOpdVisit($patient, $doctor);
    $invoice = p5aEngine()->createInvoice($patient, null, $visit, $cashier);

    app(AccountsService::class)->setOpeningBalance($cashier, now()->toDateString(), 1000000, $cashier);
    p5aEngine()->recordPayment($invoice, 600000, 'cash', $cashier);   // cash receipt
    p5aEngine()->recordPayment($invoice, 100000, 'card', $cashier);   // not cash
    p5aEngine()->recordAdvance($patient, null, 200000, 'cash', $cashier); // cash advance
    app(AccountsService::class)->recordExpense([
        'category' => 'Utilities', 'description' => 'Generator diesel', 'amount_paisa' => 150000,
        'paid_by' => $cashier->id, 'expense_date' => now()->toDateString(), 'method' => 'cash',
    ], $accountant);

    // Expected = 10,000 opening + 6,000 cash + 2,000 advance − 1,500 expense = PKR 16,500
    $summary = app(AccountsService::class)->cashSummary($cashier->id, now()->toDateString());
    expect($summary['expected_paisa'])->toBe(1650000);

    // Income/expense summary for the day (regression: date-cast storage
    // must not drop same-day rows).
    $income = app(AccountsService::class)->incomeExpenseSummary(now()->toDateString());
    expect($income['today_income_paisa'])->toBe(900000)    // 6,000 cash + 1,000 card + 2,000 advance
        ->and($income['today_expenses_paisa'])->toBe(150000)
        ->and($income['today_net_paisa'])->toBe(750000)
        ->and($income['by_method']['cash'])->toBe(800000)
        ->and($income['by_method']['card'])->toBe(100000);

    // Difference without a reason is rejected.
    $this->actingAs($cashier)->post(route('accounts.closing.store'), [
        'closing_date' => now()->toDateString(), 'counted' => 16400,
    ])->assertSessionHasErrors('difference_reason');
    expect(BillingDayClosing::count())->toBe(0);

    $closing = app(AccountsService::class)->closeDay($cashier, now()->toDateString(), 1640000, null, 'PKR 100 short — change given', $cashier);
    expect((int) $closing->difference_paisa)->toBe(-10000)
        ->and(AuditLog::where('action', 'accounts.day_closed')->exists())->toBeTrue();

    // A second closing for the same cashier/day is rejected.
    $this->actingAs($cashier)->post(route('accounts.closing.store'), [
        'closing_date' => now()->toDateString(), 'counted' => 16400, 'difference_reason' => 'again',
    ])->assertSessionHasErrors('closing_date');

    // Backdated cash entries for the closed date are locked: payment, expense, refund.
    $this->actingAs($cashier)->post(route('billing.payments.store', $invoice), [
        'amount' => 100, 'method' => 'cash', 'payment_date' => now()->toDateString(),
    ])->assertSessionHasErrors('payment_date');

    $this->actingAs($accountant)->post(route('accounts.expenses.store'), [
        'category' => 'Office', 'description' => 'Stationery', 'amount' => 500,
        'paid_by' => $cashier->id, 'expense_date' => now()->toDateString(), 'method' => 'cash',
    ])->assertSessionHasErrors('payment_date');

    // The accountant's own cash day locks their cash refunds the same way.
    app(AccountsService::class)->closeDay($accountant, now()->toDateString(), 0, 0, null, $accountant);
    $this->actingAs($accountant)->post(route('billing.refunds.store', $invoice), [
        'amount' => 100, 'method' => 'cash', 'reason' => 'Late refund', 'payment_date' => now()->toDateString(),
    ])->assertSessionHasErrors('payment_date');

    // Non-cash entries are not cash-drawer entries and still work.
    p5aEngine()->recordPayment($invoice, 10000, 'card', $cashier);
    expect($invoice->fresh()->balancePaisa())->toBe(1000000 - 600000 - 100000 - 10000);
});

test('expense receipts are private and only billing.manage can download them', function () {
    Storage::fake('private');
    $accountant = p5aUser('Accountant');
    $cashier = p5aUser('Cashier');

    $this->actingAs($accountant)->post(route('accounts.expenses.store'), [
        'category' => 'Medical Supplies', 'description' => 'Lab reagents', 'amount' => 5800,
        'paid_by' => $accountant->id, 'expense_date' => now()->toDateString(), 'method' => 'bank',
        'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
    ])->assertRedirect();

    $expense = BillingExpense::first();
    expect($expense)->not->toBeNull()
        ->and($expense->receipt_path)->not->toBeNull();
    Storage::disk('private')->assertExists($expense->receipt_path);

    $this->actingAs($accountant)->get(route('accounts.expenses.receipt', $expense))->assertOk();
    $this->actingAs($cashier)->get(route('accounts.expenses.receipt', $expense))->assertForbidden();
});

// ----------------------------------------------------------------------
// Permissions + doctor scoping
// ----------------------------------------------------------------------

test('permissions are backend-enforced: nurse 403, cashier cannot approve/refund/void, doctor sees only own patients', function () {
    $nurse = p5aUser('Nurse');
    $cashier = p5aUser('Cashier');
    $accountant = p5aUser('Accountant');
    $doctorUser = p5aUser('Doctor');
    $patient = p5aPatient();
    $ownDoctor = p5aDoctor('Dr. Own', 3000, $doctorUser->id);
    $otherDoctor = p5aDoctor('Dr. Other', 3000);
    $ownVisit = p5aOpdVisit($patient, $ownDoctor);
    $ownInvoice = p5aEngine()->createInvoice($patient, null, $ownVisit, $cashier);

    $otherPatient = p5aPatient(['full_name' => 'Other Patient', 'phone' => '0321-9999999']);
    $otherVisit = p5aOpdVisit($otherPatient, $otherDoctor);
    $otherInvoice = p5aEngine()->createInvoice($otherPatient, null, $otherVisit, $cashier);

    // Nurse has no billing access at all.
    $this->actingAs($nurse)->get(route('billing.index'))->assertForbidden();
    $this->actingAs($nurse)->get(route('billing.show', $ownInvoice))->assertForbidden();

    // Cashier collects but cannot approve discounts, refund or void.
    $request = BillingDiscountRequest::create([
        'billing_invoice_id' => $ownInvoice->id, 'requested_by' => $cashier->id,
        'requested_percent' => 20, 'requested_paisa' => 60000, 'reason' => 'Welfare', 'status' => 'pending',
    ]);
    $this->actingAs($cashier)->post(route('billing.discount.approve', $request))->assertForbidden();
    $this->actingAs($cashier)->post(route('billing.refunds.store', $ownInvoice), [
        'amount' => 100, 'method' => 'cash', 'reason' => 'x',
    ])->assertForbidden();
    $this->actingAs($cashier)->post(route('billing.void', $ownInvoice), ['void_reason' => 'x'])->assertForbidden();
    $this->actingAs($cashier)->post(route('accounts.expenses.store'), [
        'category' => 'Office', 'description' => 'x', 'amount' => 10,
        'paid_by' => $cashier->id, 'expense_date' => now()->toDateString(), 'method' => 'cash',
    ])->assertForbidden();

    // Accountant can refund and manage, but still cannot approve discounts or void.
    expect($accountant->can('billing.refund'))->toBeTrue()
        ->and($accountant->can('billing.discount_approve'))->toBeFalse()
        ->and($accountant->can('billing.void'))->toBeFalse();

    // Doctor sees own patient's invoice, never another doctor's; cannot collect.
    $this->actingAs($doctorUser)->get(route('billing.show', $ownInvoice))->assertOk();
    $this->actingAs($doctorUser)->get(route('billing.show', $otherInvoice))->assertForbidden();
    $this->actingAs($doctorUser)->post(route('billing.payments.store', $ownInvoice), [
        'amount' => 100, 'method' => 'cash',
    ])->assertForbidden();
    $this->actingAs($doctorUser)->get(route('accounts.index'))->assertForbidden();

    $index = $this->actingAs($doctorUser)->get(route('billing.index'))->assertOk();
    expect($index->viewData('invoices')->pluck('id')->all())->toBe([$ownInvoice->id]);
});

// ----------------------------------------------------------------------
// Discharge, baqaya, dashboard, search
// ----------------------------------------------------------------------

test('discharge with baqaya is allowed and the discharge summary shows the balance due', function () {
    $admin = p5aUser('Hospital Administrator');
    $cashier = p5aUser('Cashier');
    $patient = p5aPatient();
    $doctor = p5aDoctor();
    $admission = p5aAdmission($patient, $doctor);
    $invoice = p5aEngine()->createInvoice($patient, $admission, null, $cashier);
    p5aEngine()->recordPayment($invoice, 100000, 'cash', $cashier);
    expect($invoice->fresh()->balancePaisa())->toBeGreaterThan(0);

    $this->actingAs($admin)->post(route('admissions.discharge', $admission), [
        'outcome' => 'discharged',
        'discharge_summary' => 'Recovered well. Home medicines advised.',
        'discharge_condition' => 'stable',
    ])->assertRedirect(route('admissions.show', $admission));

    expect($admission->fresh()->status)->toBe('discharged');

    $this->actingAs($admin)->get(route('admissions.summary', $admission))
        ->assertOk()
        ->assertSee('Balance Due')
        ->assertSee($invoice->invoice_number);
});

test('baqaya aging buckets and WhatsApp reminder link are correct', function () {
    $cashier = p5aUser('Cashier');
    $patient = p5aPatient(['phone' => '0301-2345678']);
    $doctor = p5aDoctor('Dr. Aging', 5000);
    $visit = p5aOpdVisit($patient, $doctor);
    $invoice = p5aEngine()->createInvoice($patient, null, $visit, $cashier);
    $invoice->forceFill(['invoice_date' => now()->subDays(40)->toDateString()])->save();

    $aging = app(AccountsService::class)->baqayaAging();
    expect($aging['31-60']['count'])->toBe(1)
        ->and($aging['31-60']['amount_paisa'])->toBe(500000)
        ->and($invoice->fresh()->agingBucket())->toBe('31-60')
        ->and($invoice->fresh()->whatsappReminderUrl())->toContain('https://wa.me/923012345678')
        ->and($invoice->fresh()->whatsappReminderUrl())->toContain('INV-000001');

    $this->actingAs($cashier)->get(route('billing.baqaya'))
        ->assertOk()->assertSee('31-60')->assertSee('WhatsApp');
});

test('dashboard KPIs and billing screens reflect collection, baqaya and live search with 5-per-page', function () {
    $cashier = p5aUser('Cashier');
    $doctor = p5aDoctor('Dr. Dash', 4000);

    $invoices = collect();
    for ($i = 1; $i <= 6; $i++) {
        $patient = p5aPatient(['full_name' => 'Dash Patient '.$i, 'phone' => '0301-000000'.$i]);
        $visit = p5aOpdVisit($patient, $doctor);
        $invoices->push(p5aEngine()->createInvoice($patient, null, $visit, $cashier));
    }
    p5aEngine()->recordPayment($invoices->first(), 400000, 'cash', $cashier);

    $kpis = collect(app(\App\Services\DashboardService::class)->kpis())->keyBy('key');
    expect($kpis['revenue_today']['value'])->toBe(4000)
        ->and($kpis['pending_payments']['value'])->toBe(20000)
        ->and($kpis['invoices_today']['value'])->toBe(6);

    $response = $this->actingAs($cashier)->get(route('billing.index'))->assertOk();
    expect($response->viewData('invoices')->count())->toBe(5)
        ->and($response->viewData('invoices')->total())->toBe(6);

    $this->actingAs($cashier)->get(route('billing.index', ['partial' => 1, 'q' => 'Dash Patient 3']))
        ->assertOk()->assertSee('Dash Patient 3')->assertDontSee('Dash Patient 4');

    $this->actingAs($cashier)->get(route('billing.show', $invoices->first()))
        ->assertOk()->assertSee('Balance Due (Baqaya)')->assertSee('RCV-000001');

    $this->actingAs($cashier)->get(route('billing.print', $invoices->first()))
        ->assertOk()->assertSee('INVOICE')->assertSee('INV-000001');
    $this->actingAs($cashier)->get(route('billing.pdf', $invoices->first()))->assertOk();
    $payment = BillingPayment::first();
    $this->actingAs($cashier)->get(route('billing.receipt', $payment))
        ->assertOk()->assertSee('PAYMENT RECEIPT')->assertSee('RCV-000001');
    $this->actingAs($cashier)->get(route('billing.receipt.pdf', $payment))->assertOk();
    $this->actingAs($cashier)->get(route('accounts.index'))->assertOk()->assertSee('Cashier Day Closing');
    $this->actingAs($cashier)->get(route('billing.ledger', $invoices->first()->patient))
        ->assertOk()->assertSee('Baqaya Ledger');
});

test('invoice creation through HTTP collects charges and patient profile shows the Billing tab', function () {
    $cashier = p5aUser('Cashier');
    $patient = p5aPatient();
    $doctor = p5aDoctor('Dr. Http', 2500);
    $visit = p5aOpdVisit($patient, $doctor);
    p5aLabOrder($patient, $doctor, $visit, null, 120000);

    $this->actingAs($cashier)->post(route('billing.store'), [
        'patient_id' => $patient->id, 'opd_visit_id' => $visit->id,
    ])->assertRedirect();

    $invoice = BillingInvoice::first();
    expect($invoice)->not->toBeNull()
        ->and((int) $invoice->total_paisa)->toBe(370000);

    $this->actingAs($cashier)->get(route('patients.show', $patient))
        ->assertOk()->assertSee('Billing')->assertSee('INV-000001');
});

test('migration permission grants: cashier collects, accountant manages/refunds, admin approves/voids', function () {
    $cashier = p5aUser('Cashier');
    $accountant = p5aUser('Accountant');
    $admin = p5aUser('Hospital Administrator');
    $nurse = p5aUser('Nurse');

    expect($cashier->can('billing.collect'))->toBeTrue()
        ->and($cashier->can('billing.discount_approve'))->toBeFalse()
        ->and($cashier->can('billing.void'))->toBeFalse()
        ->and($accountant->can('billing.manage'))->toBeTrue()
        ->and($accountant->can('billing.refund'))->toBeTrue()
        ->and($admin->can('billing.discount_approve'))->toBeTrue()
        ->and($admin->can('billing.void'))->toBeTrue()
        ->and($nurse->can('billing.view'))->toBeFalse();
});
