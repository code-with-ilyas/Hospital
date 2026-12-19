<?php

use App\Models\Ambulance;
use App\Models\AmbulanceTrip;
use App\Models\AuditLog;
use App\Models\BillingCharge;
use App\Models\BillingInvoice;
use App\Models\BillingPayment;
use App\Models\ClaimDocument;
use App\Models\ClaimPayment;
use App\Models\HrEmployee;
use App\Models\InsuranceClaim;
use App\Models\InsuranceCompany;
use App\Models\Patient;
use App\Models\PatientPolicy;
use App\Models\Setting;
use App\Models\User;
use App\Services\AmbulanceService;
use App\Services\BillingService as BillingEngine;
use App\Services\InsuranceService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(SettingsSeeder::class);
});

function p6aUser(string $role, ?string $suffix = null): User
{
    $suffix ??= strtolower(str_replace(' ', '.', $role));
    $user = User::create([
        'name' => $role.' User',
        'email' => $suffix.'.p6a@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $user->assignRole($role);

    return $user;
}

function p6aPatient(array $attrs = []): Patient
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

function p6aEmployee(string $name, string $designation = 'Ambulance Driver'): HrEmployee
{
    return HrEmployee::create([
        'name' => $name,
        'designation' => $designation,
        'department_text' => 'Ambulance',
        'joining_date' => '2024-01-01',
        'is_active' => true,
    ]);
}

function p6aAmbulance(string $code = 'AMB-01', array $attrs = []): Ambulance
{
    return Ambulance::create([
        'code' => $code,
        'plate_number' => 'LHR-'.$code,
        'type' => 'als',
        'status' => 'available',
        'is_active' => true,
        ...$attrs,
    ]);
}

function p6aTrip(User $user, array $attrs = []): AmbulanceTrip
{
    return app(AmbulanceService::class)->requestTrip([
        'source' => 'direct_call',
        'caller_phone' => '0300-1234567',
        'pickup_location' => 'Model Town, Block C',
        'condition' => 'Chest pain',
        ...$attrs,
    ], $user);
}

/** Drive a trip to completion with sane chronological times. */
function p6aCompleteTrip(AmbulanceTrip $trip, Ambulance $ambulance, ?HrEmployee $driver, User $user, float $distanceKm = 10): AmbulanceTrip
{
    $service = app(AmbulanceService::class);
    $service->dispatch($trip, $ambulance->id, $driver?->id, null, $user, $trip->call_at->copy()->addMinutes(3));
    $service->progress($trip, 'en_route', $user, $trip->call_at->copy()->addMinutes(5));
    $service->progress($trip, 'picked_up', $user, $trip->call_at->copy()->addMinutes(15));
    $service->progress($trip, 'arrived', $user, $trip->call_at->copy()->addMinutes(35));

    return $service->progress($trip, 'completed', $user, $trip->call_at->copy()->addMinutes(40), $distanceKm);
}

/** A finalized Phase 5 invoice with one manual charge (PKR 27,000 default). */
function p6aInvoice(Patient $patient, User $user, int $chargePaisa = 2700000): BillingInvoice
{
    $billing = app(BillingEngine::class);
    $invoice = $billing->createInvoice($patient, null, null, $user);
    $billing->addManualCharge($invoice, 'Treatment package', 1, $chargePaisa, null, $user);

    return $invoice->fresh();
}

function p6aPolicy(Patient $patient, array $attrs = []): PatientPolicy
{
    $company = InsuranceCompany::firstOrCreate(['name' => 'State Life'], ['is_active' => true]);

    return PatientPolicy::create([
        'patient_id' => $patient->id,
        'insurance_company_id' => $company->id,
        'policy_number' => 'POL-884120',
        'start_date' => now()->subMonths(6)->toDateString(),
        'expiry_date' => now()->addMonths(6)->toDateString(),
        'status' => 'active',
        ...$attrs,
    ]);
}

// ---------------------------------------------------------------------
// Ambulance safety rules
// ---------------------------------------------------------------------

test('an ambulance cannot be dispatched on two active trips', function () {
    $staff = p6aUser('Ambulance Staff');
    $ambulance = p6aAmbulance();
    $driver = p6aEmployee('Driver One');
    $driver2 = p6aEmployee('Driver Two');

    $first = p6aTrip($staff);
    app(AmbulanceService::class)->dispatch($first, $ambulance->id, $driver->id, null, $staff);

    $second = p6aTrip($staff, ['pickup_location' => 'Johar Town']);
    $this->actingAs($staff)->post(route('ambulance.trips.dispatch', $second), [
        'ambulance_id' => $ambulance->id,
        'driver_employee_id' => $driver2->id,
    ])->assertSessionHasErrors('ambulance_id');

    expect($second->fresh()->status)->toBe('requested')
        ->and(AmbulanceTrip::where('active_ambulance_key', 'amb:'.$ambulance->id)->count())->toBe(1);
});

test('a driver cannot be assigned to two active trips', function () {
    $staff = p6aUser('Ambulance Staff');
    $driver = p6aEmployee('Shared Driver');
    $amb1 = p6aAmbulance('AMB-01');
    $amb2 = p6aAmbulance('AMB-02');

    app(AmbulanceService::class)->dispatch(p6aTrip($staff), $amb1->id, $driver->id, null, $staff);

    $second = p6aTrip($staff, ['pickup_location' => 'DHA Phase 5']);
    $this->actingAs($staff)->post(route('ambulance.trips.dispatch', $second), [
        'ambulance_id' => $amb2->id,
        'driver_employee_id' => $driver->id,
    ])->assertSessionHasErrors('driver_employee_id');

    expect($second->fresh()->status)->toBe('requested');
});

test('a maintenance ambulance cannot be dispatched until marked fit', function () {
    $admin = p6aUser('Hospital Administrator');
    $staff = p6aUser('Ambulance Staff');
    $ambulance = p6aAmbulance();

    $record = app(AmbulanceService::class)->startMaintenance($ambulance, [
        'description' => 'Brake service',
        'from_date' => now()->toDateString(),
        'expected_back_date' => now()->addDays(2)->toDateString(),
    ], $admin);

    $trip = p6aTrip($staff);
    $this->actingAs($staff)->post(route('ambulance.trips.dispatch', $trip), [
        'ambulance_id' => $ambulance->id,
    ])->assertSessionHasErrors('ambulance_id');

    $this->actingAs($admin)->post(route('ambulance.maintenance.fit', $record))->assertSessionHas('success');

    $this->actingAs($staff)->post(route('ambulance.trips.dispatch', $trip), [
        'ambulance_id' => $ambulance->id,
    ])->assertSessionHas('success');

    expect($trip->fresh()->status)->toBe('dispatched')
        ->and($ambulance->fresh()->status)->toBe('on_trip')
        ->and(AuditLog::where('action', 'ambulance.maintenance_fit')->exists())->toBeTrue();
});

test('a trip cannot complete without arrival and arrival cannot precede pickup', function () {
    $staff = p6aUser('Ambulance Staff');
    $ambulance = p6aAmbulance();
    $trip = p6aTrip($staff);
    $service = app(AmbulanceService::class);
    $service->dispatch($trip, $ambulance->id, null, null, $staff, $trip->call_at->copy()->addMinutes(3));
    $service->progress($trip, 'en_route', $staff, $trip->call_at->copy()->addMinutes(5));
    $service->progress($trip, 'picked_up', $staff, $trip->call_at->copy()->addMinutes(15));

    // Arrival before pickup is rejected.
    $this->actingAs($staff)->post(route('ambulance.trips.progress', $trip), [
        'to' => 'arrived',
        'at' => $trip->call_at->copy()->addMinutes(10)->format('Y-m-d H:i:s'),
    ])->assertSessionHasErrors('at');

    // Skipping straight to completed (no arrival) is rejected.
    $this->actingAs($staff)->post(route('ambulance.trips.progress', $trip), [
        'to' => 'completed',
    ])->assertSessionHasErrors('status');

    expect($trip->fresh()->status)->toBe('picked_up')
        ->and($trip->fresh()->arrival_at)->toBeNull();
});

test('cancelling a trip requires a reason and frees the ambulance', function () {
    $staff = p6aUser('Ambulance Staff');
    $ambulance = p6aAmbulance();
    $trip = p6aTrip($staff);
    app(AmbulanceService::class)->dispatch($trip, $ambulance->id, null, null, $staff);

    $this->actingAs($staff)->post(route('ambulance.trips.cancel', $trip), [])
        ->assertSessionHasErrors('cancel_reason');

    $this->actingAs($staff)->post(route('ambulance.trips.cancel', $trip), [
        'cancel_reason' => 'Caller cancelled — patient taken by family',
    ])->assertSessionHas('success');

    expect($trip->fresh()->status)->toBe('cancelled')
        ->and($trip->fresh()->active_ambulance_key)->toBeNull()
        ->and($ambulance->fresh()->status)->toBe('available');
});

test('a completed trip posts its charge to the phase 5 bill exactly once', function () {
    Setting::set('ambulance_base_charge_paisa', 250000, 'ambulance');
    Setting::set('ambulance_per_km_paisa', 15000, 'ambulance');

    $staff = p6aUser('Ambulance Staff');
    $patient = p6aPatient();
    $ambulance = p6aAmbulance();
    $trip = p6aTrip($staff, ['patient_id' => $patient->id]);

    $completed = p6aCompleteTrip($trip, $ambulance, null, $staff, 10);

    // Base 250,000 + 10 km × 15,000 = 400,000 paisa (PKR 4,000).
    expect($completed->charge_paisa)->toBe(400000)
        ->and($completed->charge_status)->toBe('posted')
        ->and($completed->billing_invoice_id)->not->toBeNull();

    $invoice = BillingInvoice::find($completed->billing_invoice_id);
    expect($invoice->total_paisa)->toBe(400000)
        ->and($invoice->balancePaisa())->toBe(400000);

    // Posting again is a no-op — one charge, ever.
    app(AmbulanceService::class)->postCharge($completed, $staff);
    expect(BillingCharge::where('source_key', 'ambulance_trip:'.$trip->id)->count())->toBe(1)
        ->and($invoice->fresh()->total_paisa)->toBe(400000)
        ->and(AuditLog::where('action', 'ambulance.charge_posted')->exists())->toBeTrue();
});

test('a trip without a patient keeps its charge pending until the patient is linked', function () {
    $staff = p6aUser('Ambulance Staff');
    $ambulance = p6aAmbulance();
    $trip = p6aTrip($staff);

    $completed = p6aCompleteTrip($trip, $ambulance, null, $staff, 5);
    expect($completed->charge_status)->toBe('pending')
        ->and(BillingCharge::where('source', 'ambulance')->count())->toBe(0);

    $patient = p6aPatient();
    $this->actingAs($staff)->post(route('ambulance.trips.attachPatient', $trip), [
        'patient_id' => $patient->id,
    ])->assertSessionHas('success');

    expect($trip->fresh()->charge_status)->toBe('posted')
        ->and(BillingCharge::where('source_key', 'ambulance_trip:'.$trip->id)->count())->toBe(1);
});

test('a cashier can waive a posted ambulance charge with a reason', function () {
    $staff = p6aUser('Ambulance Staff');
    $cashier = p6aUser('Cashier');
    $patient = p6aPatient();
    $trip = p6aCompleteTrip(p6aTrip($staff, ['patient_id' => $patient->id]), p6aAmbulance(), null, $staff, 4);
    $invoice = BillingInvoice::find($trip->billing_invoice_id);
    expect($invoice->total_paisa)->toBeGreaterThan(0);

    $this->actingAs($cashier)->post(route('ambulance.trips.waiveCharge', $trip), [
        'waive_reason' => 'Welfare case approved by admin',
    ])->assertSessionHas('success');

    expect($trip->fresh()->charge_status)->toBe('waived')
        ->and($invoice->fresh()->total_paisa)->toBe(0)
        ->and(AuditLog::where('action', 'ambulance.charge_waived')->exists())->toBeTrue();
});

test('a zero ambulance rate completes free with no billing charge', function () {
    Setting::set('ambulance_base_charge_paisa', 0, 'ambulance');
    Setting::set('ambulance_per_km_paisa', 0, 'ambulance');

    $staff = p6aUser('Ambulance Staff');
    $patient = p6aPatient();
    $trip = p6aCompleteTrip(p6aTrip($staff, ['patient_id' => $patient->id]), p6aAmbulance(), null, $staff, 12);

    expect($trip->charge_paisa)->toBe(0)
        ->and($trip->charge_status)->toBe('none')
        ->and(BillingCharge::where('source', 'ambulance')->count())->toBe(0);
});

// ---------------------------------------------------------------------
// Insurance safety rules
// ---------------------------------------------------------------------

test('a second active claim on the same invoice is blocked', function () {
    $accountant = p6aUser('Accountant');
    $patient = p6aPatient();
    $policy = p6aPolicy($patient);
    $invoice = p6aInvoice($patient, $accountant);

    $this->actingAs($accountant)->post(route('insurance.claims.store'), [
        'billing_invoice_id' => $invoice->id,
        'patient_policy_id' => $policy->id,
        'claimed' => 27000,
    ])->assertSessionHas('success');

    $this->actingAs($accountant)->post(route('insurance.claims.store'), [
        'billing_invoice_id' => $invoice->id,
        'patient_policy_id' => $policy->id,
        'claimed' => 27000,
    ])->assertSessionHasErrors('billing_invoice_id');

    expect(InsuranceClaim::where('billing_invoice_id', $invoice->id)->count())->toBe(1);
});

test('a claim cannot open on a void or unfinalized invoice', function () {
    $admin = p6aUser('Hospital Administrator');
    $accountant = p6aUser('Accountant');
    $patient = p6aPatient();
    $policy = p6aPolicy($patient);

    // Empty shell invoice (no charges, zero total) is not finalized.
    $shell = BillingInvoice::create(['patient_id' => $patient->id, 'invoice_date' => now()->toDateString(), 'status' => 'unpaid']);
    $this->actingAs($accountant)->post(route('insurance.claims.store'), [
        'billing_invoice_id' => $shell->id,
        'patient_policy_id' => $policy->id,
        'claimed' => 1000,
    ])->assertSessionHasErrors('billing_invoice_id');

    // Void invoice is blocked too.
    $invoice = p6aInvoice($patient, $accountant);
    app(BillingEngine::class)->voidInvoice($invoice, 'Duplicate bill', $admin);
    $this->actingAs($accountant)->post(route('insurance.claims.store'), [
        'billing_invoice_id' => $invoice->id,
        'patient_policy_id' => $policy->id,
        'claimed' => 27000,
    ])->assertSessionHasErrors('billing_invoice_id');

    expect(InsuranceClaim::count())->toBe(0);
});

test('approved cannot exceed claimed and rejection requires a reason', function () {
    $admin = p6aUser('Hospital Administrator');
    $accountant = p6aUser('Accountant');
    $patient = p6aPatient();
    $policy = p6aPolicy($patient);
    $invoice = p6aInvoice($patient, $accountant);

    $claim = app(InsuranceService::class)->createClaim($invoice, $policy, 2700000, $accountant);
    app(InsuranceService::class)->submit($claim, $accountant);

    $this->actingAs($admin)->post(route('insurance.claims.approve', $claim), ['approved' => 28000])
        ->assertSessionHasErrors('approved');

    $this->actingAs($admin)->post(route('insurance.claims.reject', $claim), [])
        ->assertSessionHasErrors('rejection_reason');

    expect($claim->fresh()->status)->toBe('submitted');
});

test('patient payable math is exact and a rejected claim frees the invoice for a linked new claim', function () {
    $admin = p6aUser('Hospital Administrator');
    $accountant = p6aUser('Accountant');
    $patient = p6aPatient();
    $policy = p6aPolicy($patient);
    $invoice = p6aInvoice($patient, $accountant); // PKR 27,000
    $service = app(InsuranceService::class);

    $first = $service->createClaim($invoice, $policy, 2700000, $accountant);
    $service->submit($first, $accountant);
    $service->reject($first, 'Discharge summary missing', $admin);

    expect($first->fresh()->active_invoice_key)->toBeNull();

    $second = $service->createClaim($invoice, $policy, 2700000, $accountant);
    expect($second->previous_claim_id)->toBe($first->id);

    $service->submit($second, $accountant);
    $service->approve($second, 2200000, $admin); // PKR 22,000 approved

    // Patient payable = 2,700,000 − 2,200,000 = 500,000 paisa (PKR 5,000).
    expect($second->fresh()->patientPayablePaisa())->toBe(500000)
        ->and($second->fresh()->notCoveredPaisa())->toBe(500000)
        ->and($second->fresh()->companyOutstandingPaisa())->toBe(2200000);
});

test('a company payment reduces the invoice baqaya and cannot be recorded twice', function () {
    $admin = p6aUser('Hospital Administrator');
    $accountant = p6aUser('Accountant');
    $patient = p6aPatient();
    $policy = p6aPolicy($patient);
    $invoice = p6aInvoice($patient, $accountant);
    $service = app(InsuranceService::class);

    $claim = $service->createClaim($invoice, $policy, 2700000, $accountant);
    $service->submit($claim, $accountant);
    $service->approve($claim, 2200000, $admin);

    $key = 'claimpay:test-once';
    $first = $service->recordPayment($claim, 1200000, $accountant, null, 'CHQ-100', $key);
    $second = $service->recordPayment($claim, 1200000, $accountant, null, 'CHQ-100', $key);

    expect($second->id)->toBe($first->id)
        ->and(ClaimPayment::count())->toBe(1)
        ->and(BillingPayment::where('method', 'insurance')->count())->toBe(1)
        ->and($invoice->fresh()->balancePaisa())->toBe(2700000 - 1200000)
        ->and($claim->fresh()->status)->toBe('approved')
        ->and($claim->fresh()->companyOutstandingPaisa())->toBe(1000000);

    // Final instalment settles the claim.
    $service->recordPayment($claim, 1000000, $accountant, null, 'CHQ-101', 'claimpay:test-final');

    expect($claim->fresh()->status)->toBe('paid')
        ->and($claim->fresh()->paid_paisa)->toBe(2200000)
        ->and($invoice->fresh()->balancePaisa())->toBe(500000); // patient's PKR 5,000 remains
});

test('an expired policy blocks claim submission with a clear message', function () {
    $accountant = p6aUser('Accountant');
    $patient = p6aPatient();
    $policy = p6aPolicy($patient, [
        'start_date' => now()->subYear()->toDateString(),
        'expiry_date' => now()->subDay()->toDateString(),
    ]);
    $invoice = p6aInvoice($patient, $accountant);

    $claim = app(InsuranceService::class)->createClaim($invoice, $policy, 2700000, $accountant);

    $this->actingAs($accountant)->post(route('insurance.claims.submit', $claim))
        ->assertSessionHasErrors('policy');

    expect($claim->fresh()->status)->toBe('draft')
        ->and($claim->fresh()->submitted_at)->toBeNull();
});

test('claimed amount cannot exceed the policy cover ceiling', function () {
    $accountant = p6aUser('Accountant');
    $patient = p6aPatient();
    $policy = p6aPolicy($patient, ['coverage_percent' => 80]); // 80% of 27,000 = 21,600
    $invoice = p6aInvoice($patient, $accountant);

    $this->actingAs($accountant)->post(route('insurance.claims.store'), [
        'billing_invoice_id' => $invoice->id,
        'patient_policy_id' => $policy->id,
        'claimed' => 27000,
    ])->assertSessionHasErrors('claimed');

    $this->actingAs($accountant)->post(route('insurance.claims.store'), [
        'billing_invoice_id' => $invoice->id,
        'patient_policy_id' => $policy->id,
        'claimed' => 21600,
    ])->assertSessionHas('success');
});

// ---------------------------------------------------------------------
// Permissions + private documents
// ---------------------------------------------------------------------

test('permissions are enforced on the backend', function () {
    $nurse = p6aUser('Nurse');
    $receptionist = p6aUser('Receptionist');
    $accountant = p6aUser('Accountant');
    $staff = p6aUser('Ambulance Staff');

    // Nurse has no ambulance/insurance access at all.
    $this->actingAs($nurse)->get(route('ambulance.index'))->assertForbidden();
    $this->actingAs($nurse)->get(route('insurance.index'))->assertForbidden();

    // Receptionist can dispatch but cannot move trip times (no trip.update).
    $trip = p6aTrip($receptionist);
    $ambulance = p6aAmbulance();
    $this->actingAs($receptionist)->post(route('ambulance.trips.dispatch', $trip), [
        'ambulance_id' => $ambulance->id,
    ])->assertSessionHas('success');
    $this->actingAs($receptionist)->post(route('ambulance.trips.progress', $trip), ['to' => 'en_route'])
        ->assertForbidden();
    $this->actingAs($staff)->post(route('ambulance.trips.progress', $trip), ['to' => 'en_route'])
        ->assertSessionHas('success');

    // Accountant runs claims but cannot approve them (Admin-only decide).
    $patient = p6aPatient();
    $policy = p6aPolicy($patient);
    $invoice = p6aInvoice($patient, $accountant);
    $claim = app(InsuranceService::class)->createClaim($invoice, $policy, 2700000, $accountant);
    app(InsuranceService::class)->submit($claim, $accountant);
    $this->actingAs($accountant)->post(route('insurance.claims.approve', $claim), ['approved' => 20000])
        ->assertForbidden();
    $this->actingAs($accountant)->post(route('insurance.claims.reject', $claim), ['rejection_reason' => 'x'])
        ->assertForbidden();
});

test('claim documents stay private — guests and other roles are blocked', function () {
    Storage::fake('private');

    $accountant = p6aUser('Accountant');
    $nurse = p6aUser('Nurse');
    $patient = p6aPatient();
    $policy = p6aPolicy($patient);
    $invoice = p6aInvoice($patient, $accountant);
    $claim = app(InsuranceService::class)->createClaim($invoice, $policy, 2700000, $accountant);

    $this->actingAs($accountant)->post(route('insurance.claims.documents.store', $claim), [
        'doc_type' => 'form',
        'document' => UploadedFile::fake()->create('claim-form.pdf', 120, 'application/pdf'),
    ])->assertSessionHas('success');

    $document = ClaimDocument::firstOrFail();
    Storage::disk('private')->assertExists($document->file_path);
    expect($document->file_path)->not->toContain('public');

    // Guest: bounced to login, never the file.
    auth()->logout();
    $this->get(route('insurance.documents.download', $document))->assertRedirect(route('login'));

    // Nurse (no insurance.view): hard 403.
    $this->actingAs($nurse)->get(route('insurance.documents.download', $document))->assertForbidden();

    // Authorized staff: file streams and the download is audited.
    $this->actingAs($accountant)->get(route('insurance.documents.download', $document))->assertOk();
    expect(AuditLog::where('action', 'insurance.document_downloaded')->exists())->toBeTrue();

    // Wrong file type is refused.
    $this->actingAs($accountant)->post(route('insurance.claims.documents.store', $claim), [
        'doc_type' => 'other',
        'document' => UploadedFile::fake()->create('evil.exe', 10, 'application/octet-stream'),
    ])->assertSessionHasErrors('document');
});

test('ambulance and insurance screens render with live search and 5-per-page lists', function () {
    $admin = p6aUser('Hospital Administrator');
    $staff = p6aUser('Ambulance Staff');
    p6aAmbulance();
    foreach (range(1, 7) as $i) {
        p6aTrip($staff, ['pickup_location' => 'Area '.$i]);
    }

    $this->actingAs($admin)->get(route('ambulance.index'))
        ->assertOk()->assertSee('Fleet Board')->assertSee('AMB-01');

    $partial = $this->actingAs($admin)->get(route('ambulance.index', ['partial' => 1, 'q' => 'Area 3']));
    $partial->assertOk()->assertSee('Area 3')->assertDontSee('Area 5');

    $this->actingAs($admin)->get(route('insurance.index'))
        ->assertOk()->assertSee('Insurance Claims');

    $trip = AmbulanceTrip::first();
    $this->actingAs($admin)->get(route('ambulance.trips.show', $trip))->assertOk()->assertSee($trip->trip_number);
});
