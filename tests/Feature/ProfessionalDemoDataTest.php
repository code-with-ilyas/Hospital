<?php

use App\Models\Admission;
use App\Models\Appointment;
use App\Models\BillingInvoice;
use App\Models\Doctor;
use App\Models\HrEmployee;
use App\Models\InsuranceClaim;
use App\Models\LabOrder;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ProfessionalDemoSeeder;

function enableDemoFlag(): void
{
    putenv('SEED_DEMO_USERS=true');
    $_ENV['SEED_DEMO_USERS'] = 'true';
    $_SERVER['SEED_DEMO_USERS'] = 'true';
}

function disableDemoFlag(): void
{
    putenv('SEED_DEMO_USERS=false');
    $_ENV['SEED_DEMO_USERS'] = 'false';
    $_SERVER['SEED_DEMO_USERS'] = 'false';
}

test('professional demo data fills every module with realistic volume', function () {
    enableDemoFlag();
    $this->seed(DatabaseSeeder::class);

    expect(Doctor::count())->toBeGreaterThanOrEqual(14)
        ->and(Patient::count())->toBeGreaterThanOrEqual(55)
        ->and(Appointment::count())->toBeGreaterThanOrEqual(60)
        ->and(Admission::active()->count())->toBeGreaterThanOrEqual(8)
        ->and(Medicine::count())->toBeGreaterThanOrEqual(30)
        ->and(LabOrder::count())->toBeGreaterThanOrEqual(12)
        ->and(BillingInvoice::count())->toBeGreaterThanOrEqual(15)
        ->and(HrEmployee::count())->toBeGreaterThanOrEqual(24)
        ->and(InsuranceClaim::count())->toBeGreaterThanOrEqual(4)
        ->and(\App\Models\AmbulanceTrip::count())->toBeGreaterThanOrEqual(6)
        ->and(\App\Models\Surgery::count())->toBeGreaterThanOrEqual(6)
        ->and(\App\Models\RadiologyStudy::count())->toBeGreaterThanOrEqual(8);

    // Today's OPD queue is alive.
    expect(\App\Models\OpdVisit::whereDate('visit_date', now()->toDateString())->count())->toBeGreaterThanOrEqual(4);

    // Baqaya aging buckets are populated.
    $aging = app(\App\Services\AccountsService::class)->baqayaAging();
    expect(array_sum(array_column($aging, 'amount_paisa')))->toBeGreaterThan(0);

    // Last month payroll is finalized with payslips.
    $lastMonth = now()->subMonthNoOverflow();
    $payroll = \App\Models\HrPayroll::where('year', $lastMonth->year)->where('month', $lastMonth->month)->first();
    expect($payroll)->not->toBeNull()
        ->and($payroll->isFinalized())->toBeTrue()
        ->and($payroll->payslips()->count())->toBeGreaterThanOrEqual(20);
});

test('demo billing reconciles: totals, payments and balances agree', function () {
    enableDemoFlag();
    $this->seed(DatabaseSeeder::class);

    foreach (BillingInvoice::with(['charges', 'payments', 'refunds', 'advanceApplications'])->get() as $invoice) {
        // Total = charges − discount + tax (service-recalculated fields).
        $expectedTotal = (int) $invoice->subtotal_paisa - (int) $invoice->discount_paisa + (int) $invoice->tax_paisa;
        expect((int) $invoice->total_paisa)->toBe($expectedTotal, "Invoice {$invoice->invoice_number} total mismatch");

        // Balance never negative and never above the total.
        expect($invoice->balancePaisa())->toBeGreaterThanOrEqual(0)
            ->and($invoice->balancePaisa())->toBeLessThanOrEqual((int) $invoice->total_paisa);

        // Net collected matches payments + applied advances − refunds.
        $net = (int) $invoice->payments->sum('amount_paisa')
            + (int) $invoice->advanceApplications->sum('amount_paisa')
            - (int) $invoice->refunds->sum('amount_paisa');
        expect($invoice->netCollectedPaisa())->toBe($net, "Invoice {$invoice->invoice_number} collected mismatch");
    }
});

test('portal patients see only their own verified records', function () {
    enableDemoFlag();
    $this->seed(DatabaseSeeder::class);

    $portalPatient = Patient::where('mr_number', 'MR-000001')->first();
    $secondPatient = Patient::where('mr_number', 'MR-000002')->first();
    expect($portalPatient)->not->toBeNull()->and($secondPatient)->not->toBeNull();

    $lab = app(\App\Services\LabService::class);
    $portalVerified = $lab->verifiedItemsForPatient($portalPatient);
    expect($portalVerified->count())->toBeGreaterThanOrEqual(1)
        ->and($portalVerified->every(fn ($item) => $item->order->patient_id === $portalPatient->id))->toBeTrue();

    // Second patient's CBC is result-entered but unverified → invisible.
    $secondVerified = $lab->verifiedItemsForPatient($secondPatient);
    $unverifiedExists = \App\Models\LabOrderItem::whereHas('order', fn ($q) => $q->where('patient_id', $secondPatient->id))
        ->where('status', 'result_entered')->exists();
    expect($unverifiedExists)->toBeTrue()
        ->and($secondVerified->contains(fn ($item) => $item->status !== 'verified'))->toBeFalse();

    // Portal patient has a discharge summary + upcoming appointment + bill.
    expect(Admission::where('patient_id', $portalPatient->id)->where('status', 'discharged')
        ->whereNotNull('discharge_summary')->exists())->toBeTrue()
        ->and(Appointment::where('patient_id', $portalPatient->id)
            ->whereDate('date', '>', now()->toDateString())->exists())->toBeTrue()
        ->and(BillingInvoice::where('patient_id', $portalPatient->id)->exists())->toBeTrue();
});

test('professional demo seeder is idempotent on a second run', function () {
    enableDemoFlag();
    $this->seed(DatabaseSeeder::class);

    $counts = fn () => [
        'patients' => Patient::count(),
        'doctors' => Doctor::count(),
        'appointments' => Appointment::count(),
        'admissions' => Admission::count(),
        'invoices' => BillingInvoice::count(),
        'employees' => HrEmployee::count(),
        'lab_orders' => LabOrder::count(),
        'claims' => InsuranceClaim::count(),
        'trips' => \App\Models\AmbulanceTrip::count(),
        'surgeries' => \App\Models\Surgery::count(),
        'users' => User::count(),
    ];
    $before = $counts();

    $this->seed(ProfessionalDemoSeeder::class);

    expect($counts())->toBe($before);
});

test('professional demo seeder does not run without the demo flag', function () {
    disableDemoFlag();
    $this->seed(ProfessionalDemoSeeder::class);

    expect(Patient::count())->toBe(0)
        ->and(Doctor::count())->toBe(0)
        ->and(User::count())->toBe(0);
});

test('production seed still creates exactly one super admin user', function () {
    disableDemoFlag();
    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(1)
        ->and(User::role('Super Admin')->count())->toBe(1)
        ->and(Patient::count())->toBe(0);
});
