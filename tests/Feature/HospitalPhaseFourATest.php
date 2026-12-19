<?php

use App\Models\Admission;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Bed;
use App\Models\Department;
use App\Models\Dispensation;
use App\Models\Doctor;
use App\Models\DoctorOrder;
use App\Models\LabOrder;
use App\Models\LabOrderItem;
use App\Models\LabResult;
use App\Models\LabTest;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\OpdVisit;
use App\Models\Patient;
use App\Models\PharmacyBill;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\User;
use App\Models\Ward;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(SettingsSeeder::class);
    $this->seed(DepartmentSeeder::class);
});

function p4aUser(string $role, ?string $suffix = null): User
{
    $suffix ??= strtolower(str_replace(' ', '.', $role));
    $user = User::create([
        'name' => $role.' User',
        'email' => $suffix.'.p4a@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $user->assignRole($role);

    return $user;
}

function p4aPatient(array $attrs = []): Patient
{
    return Patient::create([
        'full_name' => 'Test Patient',
        'gender' => 'female',
        'date_of_birth' => '1995-03-10',
        'blood_group' => 'B+',
        'phone' => '0301-1234567',
        ...$attrs,
    ]);
}

function p4aDoctor(string $name = 'Dr. Test', ?int $userId = null): Doctor
{
    return Doctor::create([
        'name' => $name,
        'specialization' => 'General Physician',
        'department_id' => Department::first()?->id,
        'qualifications' => 'MBBS',
        'consultation_fee' => 2000,
        'experience_years' => 5,
        'is_active' => true,
        'is_available' => true,
        'user_id' => $userId,
    ]);
}

function p4aMedicine(array $attrs = []): Medicine
{
    return Medicine::create([
        'name' => 'Panadol',
        'generic_name' => 'Paracetamol',
        'form' => 'Tablet',
        'strength' => '500mg',
        'unit' => 'tablet',
        'category' => 'Analgesic',
        'sale_price_paisa' => 1500,
        'reorder_level' => 10,
        'is_active' => true,
        ...$attrs,
    ]);
}

function p4aBatch(Medicine $medicine, array $attrs = []): MedicineBatch
{
    return MedicineBatch::create([
        'medicine_id' => $medicine->id,
        'batch_number' => 'B-'.fake()->unique()->numerify('###'),
        'expiry_date' => now()->addMonths(6)->toDateString(),
        'quantity' => 100,
        'initial_quantity' => 100,
        'purchase_price_paisa' => 800,
        'supplier' => 'Test Supplier',
        'received_at' => now()->toDateString(),
        'status' => 'active',
        ...$attrs,
    ]);
}

function p4aPrescriptionItem(Patient $patient, Doctor $doctor, array $attrs = []): PrescriptionItem
{
    $visit = OpdVisit::createWithToken([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'visit_date' => now()->toDateString(),
        'source' => 'walk_in',
        'status' => 'completed',
    ]);
    $rx = Prescription::create([
        'opd_visit_id' => $visit->id,
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
    ]);

    return $rx->items()->create([
        'medicine_name' => 'Paracetamol 500mg',
        'dosage' => '1 tablet',
        'frequency' => '1+1+1',
        'duration_days' => 4,
        'quantity' => 12,
        ...$attrs,
    ]);
}

function p4aAdmission(Patient $patient, Doctor $doctor): Admission
{
    $ward = Ward::create(['name' => 'Medical Ward A', 'type' => 'general', 'floor' => '1st Floor', 'daily_charge' => 3500, 'is_active' => true]);
    $bed = Bed::create(['ward_id' => $ward->id, 'bed_number' => '01', 'bed_type' => 'general', 'status' => 'available', 'is_active' => true]);

    return app(\App\Services\AdmissionService::class)->admit([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'department_id' => $doctor->department_id,
        'bed_id' => $bed->id,
        'admitted_at' => now(),
        'admission_type' => 'elective',
        'source' => 'direct',
        'diagnosis' => 'Test diagnosis',
        'status' => 'admitted',
    ]);
}

function p4aCbc(): LabTest
{
    if ($existing = LabTest::where('code', 'CBC')->first()) {
        return $existing->load('parameters.ranges');
    }

    $test = LabTest::create([
        'name' => 'Complete Blood Count', 'code' => 'CBC', 'category' => 'Haematology',
        'sample_type' => 'Blood', 'price_paisa' => 80000, 'turnaround_hours' => 4, 'is_active' => true,
    ]);
    $hb = $test->parameters()->create(['name' => 'Haemoglobin (Hb)', 'unit' => 'g/dL', 'is_numeric' => true, 'critical_low' => 7.0, 'critical_high' => 20.0, 'sort_order' => 0]);
    $hb->ranges()->create(['gender' => 'female', 'min_value' => 12.0, 'max_value' => 15.5, 'unit' => 'g/dL']);
    $hb->ranges()->create(['gender' => 'male', 'min_value' => 13.0, 'max_value' => 17.0, 'unit' => 'g/dL']);
    $wbc = $test->parameters()->create(['name' => 'WBC Count', 'unit' => '×10⁹/L', 'is_numeric' => true, 'critical_low' => 2.0, 'critical_high' => 30.0, 'sort_order' => 1]);
    $wbc->ranges()->create(['gender' => 'any', 'min_value' => 4.0, 'max_value' => 11.0, 'unit' => '×10⁹/L']);
    $plt = $test->parameters()->create(['name' => 'Platelets', 'unit' => '×10⁹/L', 'is_numeric' => true, 'sort_order' => 2]);
    $plt->ranges()->create(['gender' => 'any', 'min_value' => 150, 'max_value' => 400, 'unit' => '×10⁹/L']);

    return $test->fresh('parameters.ranges');
}

function p4aLabOrderWithResults(Patient $patient, Doctor $doctor, User $tech, array $valuesByName = ['Haemoglobin (Hb)' => '9.2', 'WBC Count' => '14.5', 'Platelets' => '245']): LabOrderItem
{
    $test = p4aCbc();
    $order = app(\App\Services\LabService::class)->createOrder($patient, [$test->id], $doctor, 'direct');
    $item = $order->items->first();

    test()->actingAs($tech)->post("/lab/orders/{$order->id}/items/{$item->id}/collect")->assertRedirect();

    $values = [];
    foreach ($test->parameters as $p) {
        $values[$p->id] = $valuesByName[$p->name] ?? '10';
    }
    test()->actingAs($tech)->post("/lab/orders/{$order->id}/items/{$item->id}/results", ['results' => $values])->assertRedirect();

    return $item->fresh(['order', 'results', 'test']);
}

// ---------------- Pharmacy ----------------

test('expired batch can never be dispensed — pharmacist or admin', function () {
    $pharmacist = p4aUser('Pharmacist');
    $admin = p4aUser('Super Admin');
    $patient = p4aPatient();
    $doctor = p4aDoctor();
    $medicine = p4aMedicine();
    $expired = p4aBatch($medicine, ['batch_number' => 'AMX-221', 'expiry_date' => now()->subDay()->toDateString(), 'quantity' => 40]);
    $item = p4aPrescriptionItem($patient, $doctor, ['medicine_id' => $medicine->id]);

    // FEFO path: only expired stock exists.
    $this->actingAs($pharmacist)->post("/pharmacy/dispense/rx/{$item->id}", [
        'medicine_id' => $medicine->id, 'quantity' => 5,
    ])->assertSessionHasErrors('quantity');

    // Explicit expired batch selection.
    $this->actingAs($pharmacist)->post("/pharmacy/dispense/rx/{$item->id}", [
        'medicine_id' => $medicine->id, 'quantity' => 5, 'batch_id' => $expired->id,
    ])->assertSessionHasErrors('batch_id');

    // Even the Super Admin is blocked.
    $this->actingAs($admin)->post("/pharmacy/dispense/rx/{$item->id}", [
        'medicine_id' => $medicine->id, 'quantity' => 5, 'batch_id' => $expired->id,
    ])->assertSessionHasErrors('batch_id');

    expect($expired->fresh()->quantity)->toBe(40)
        ->and(Dispensation::count())->toBe(0)
        ->and($item->fresh()->dispensed_quantity)->toBe(0);

    // The stock screen shows the red BLOCKED badge.
    $this->actingAs($pharmacist)->get('/pharmacy/stock')->assertOk()->assertSee('BLOCKED — Cannot Dispense');
});

test('FEFO dispenses the earliest-expiry batch first, then the next', function () {
    $pharmacist = p4aUser('Pharmacist');
    $patient = p4aPatient();
    $doctor = p4aDoctor();
    $medicine = p4aMedicine();
    $later = p4aBatch($medicine, ['batch_number' => 'PCM-131', 'expiry_date' => now()->addMonths(8)->toDateString(), 'quantity' => 100]);
    $earlier = p4aBatch($medicine, ['batch_number' => 'PCM-118', 'expiry_date' => now()->addMonths(2)->toDateString(), 'quantity' => 10]);
    $item = p4aPrescriptionItem($patient, $doctor, ['medicine_id' => $medicine->id, 'quantity' => 25]);

    $this->actingAs($pharmacist)->post("/pharmacy/dispense/rx/{$item->id}", [
        'medicine_id' => $medicine->id, 'quantity' => 25,
    ])->assertRedirect()->assertSessionHas('success');

    expect($earlier->fresh()->quantity)->toBe(0)
        ->and($later->fresh()->quantity)->toBe(85)
        ->and(Dispensation::count())->toBe(2)
        ->and(Dispensation::orderBy('id')->pluck('medicine_batch_id')->all())->toBe([$earlier->id, $later->id]);

    $bill = PharmacyBill::first();
    expect($bill->total_paisa)->toBe(25 * 1500)
        ->and($bill->lines()->count())->toBe(2)
        ->and(AuditLog::where('action', 'pharmacy.dispensed')->exists())->toBeTrue();
});

test('stock never goes negative when dispensing more than available', function () {
    $pharmacist = p4aUser('Pharmacist');
    $patient = p4aPatient();
    $doctor = p4aDoctor();
    $medicine = p4aMedicine();
    $batch = p4aBatch($medicine, ['quantity' => 10]);
    $item = p4aPrescriptionItem($patient, $doctor, ['medicine_id' => $medicine->id, 'quantity' => 30]);

    $this->actingAs($pharmacist)->post("/pharmacy/dispense/rx/{$item->id}", [
        'medicine_id' => $medicine->id, 'quantity' => 11,
    ])->assertSessionHasErrors('quantity');
    expect($batch->fresh()->quantity)->toBe(10);

    $this->actingAs($pharmacist)->post("/pharmacy/dispense/rx/{$item->id}", [
        'medicine_id' => $medicine->id, 'quantity' => 10,
    ])->assertRedirect();
    expect($batch->fresh()->quantity)->toBe(0);

    // One more must fail cleanly — never negative.
    $this->actingAs($pharmacist)->post("/pharmacy/dispense/rx/{$item->id}", [
        'medicine_id' => $medicine->id, 'quantity' => 1,
    ])->assertSessionHasErrors('quantity');
    expect($batch->fresh()->quantity)->toBe(0);
});

test('partial dispense tracks pending quantity until fully dispensed', function () {
    $pharmacist = p4aUser('Pharmacist');
    $patient = p4aPatient();
    $doctor = p4aDoctor();
    $medicine = p4aMedicine();
    p4aBatch($medicine, ['quantity' => 100]);
    $item = p4aPrescriptionItem($patient, $doctor, ['medicine_id' => $medicine->id, 'quantity' => 12]);

    $this->actingAs($pharmacist)->post("/pharmacy/dispense/rx/{$item->id}", [
        'medicine_id' => $medicine->id, 'quantity' => 5,
    ])->assertRedirect();

    $fresh = $item->fresh();
    expect($fresh->dispense_status)->toBe('partial')
        ->and($fresh->dispensed_quantity)->toBe(5)
        ->and($fresh->pendingQuantity())->toBe(7);

    // Still in the queue with the pending quantity.
    $this->actingAs($pharmacist)->get('/pharmacy')->assertOk()->assertSee('Partial: 5 of 12 dispensed');

    $this->actingAs($pharmacist)->post("/pharmacy/dispense/rx/{$item->id}", [
        'medicine_id' => $medicine->id, 'quantity' => 7,
    ])->assertRedirect();

    expect($item->fresh()->dispense_status)->toBe('dispensed')
        ->and($item->fresh()->pendingQuantity())->toBe(0);

    // Fully dispensed items leave the queue and refuse further dispensing.
    $this->actingAs($pharmacist)->get("/pharmacy/dispense/rx/{$item->id}")->assertStatus(422);
});

test('allergy warning shows on the dispense screen and blocks without an override reason', function () {
    $pharmacist = p4aUser('Pharmacist');
    $patient = p4aPatient(['full_name' => 'Ahmed Raza', 'allergies' => 'Penicillin']);
    $doctor = p4aDoctor();
    $amoxicillin = p4aMedicine(['name' => 'Amoxil', 'generic_name' => 'Amoxicillin', 'form' => 'Capsule', 'unit' => 'capsule', 'allergy_group' => 'penicillin']);
    p4aBatch($amoxicillin, ['quantity' => 100]);
    $paracetamol = p4aMedicine();
    p4aBatch($paracetamol, ['quantity' => 100]);
    $item = p4aPrescriptionItem($patient, $doctor, ['medicine_name' => 'Amoxicillin 250mg', 'medicine_id' => $amoxicillin->id, 'quantity' => 15]);

    // Warning banner present in the dispense flow.
    $this->actingAs($pharmacist)->get("/pharmacy/dispense/rx/{$item->id}")
        ->assertOk()->assertSee('ALLERGY ALERT')->assertSee('Penicillin');

    // Blocked without a reason.
    $this->actingAs($pharmacist)->post("/pharmacy/dispense/rx/{$item->id}", [
        'medicine_id' => $amoxicillin->id, 'quantity' => 15,
    ])->assertSessionHasErrors('allergy_override_reason');
    expect(Dispensation::count())->toBe(0);

    // With a confirmed reason it dispenses and is audit-logged.
    $this->actingAs($pharmacist)->post("/pharmacy/dispense/rx/{$item->id}", [
        'medicine_id' => $amoxicillin->id, 'quantity' => 15,
        'allergy_override_reason' => 'Confirmed with Dr. Test on phone',
    ])->assertRedirect()->assertSessionHas('success');

    $dispensation = Dispensation::first();
    expect($dispensation->allergy_warning)->toBeTrue()
        ->and($dispensation->allergy_override_reason)->toContain('Confirmed with Dr. Test')
        ->and(AuditLog::where('action', 'pharmacy.allergy_override')->exists())->toBeTrue();

    // A non-allergy medicine for the same patient needs no override.
    $safeItem = p4aPrescriptionItem($patient, $doctor, ['medicine_id' => $paracetamol->id, 'quantity' => 12]);
    $this->actingAs($pharmacist)->post("/pharmacy/dispense/rx/{$safeItem->id}", [
        'medicine_id' => $paracetamol->id, 'quantity' => 12,
    ])->assertRedirect()->assertSessionHas('success');
});

test('IPD doctor order dispenses to the ward and tracks on the order', function () {
    $pharmacist = p4aUser('Pharmacist');
    $patient = p4aPatient();
    $doctor = p4aDoctor();
    $admission = p4aAdmission($patient, $doctor);
    $medicine = p4aMedicine();
    p4aBatch($medicine, ['quantity' => 100]);

    $order = DoctorOrder::create([
        'admission_id' => $admission->id, 'doctor_id' => $doctor->id,
        'medicine' => 'Paracetamol', 'medicine_id' => $medicine->id,
        'dose' => '500mg, 1 tab', 'frequency' => 'three_times', 'status' => 'active',
    ]);
    $order->generateDoses();
    expect($order->prescribedQuantity())->toBe(9); // 3 doses × 3 days

    // The IPD order appears in the pharmacy queue.
    $this->actingAs($pharmacist)->get('/pharmacy?tab=ipd')->assertOk()->assertSee($patient->full_name)->assertSee('IPD');

    $this->actingAs($pharmacist)->post("/pharmacy/dispense/order/{$order->id}", [
        'medicine_id' => $medicine->id, 'quantity' => 9,
    ])->assertRedirect()->assertSessionHas('success');

    expect($order->fresh()->dispense_status)->toBe('dispensed')
        ->and(PharmacyBill::first()->source_type)->toBe('ipd_order')
        ->and($admission->administrations()->count())->toBe(9);
});

test('walk-in counter sale works without a patient and with a linked patient', function () {
    $pharmacist = p4aUser('Pharmacist');
    $medicine = p4aMedicine();
    p4aBatch($medicine, ['quantity' => 50]);

    $this->actingAs($pharmacist)->post('/pharmacy/walk-in', [
        'medicine_id' => $medicine->id, 'quantity' => 4, 'walk_in_name' => 'Counter Customer',
    ])->assertRedirect()->assertSessionHas('success');

    $bill = PharmacyBill::first();
    expect($bill->source_type)->toBe('walk_in')
        ->and($bill->patient_id)->toBeNull()
        ->and($bill->total_paisa)->toBe(4 * 1500);

    $patient = p4aPatient();
    $this->actingAs($pharmacist)->post('/pharmacy/walk-in', [
        'medicine_id' => $medicine->id, 'quantity' => 2, 'patient_id' => $patient->id,
    ])->assertRedirect();

    expect($patient->dispensations()->count())->toBe(1);

    // The label print view renders.
    $this->actingAs($pharmacist)->get("/pharmacy/bills/{$bill->id}/label")->assertOk()->assertSee('Medicine Label')->assertSee($bill->bill_number);
});

test('stock adjustments need a reason, never go negative, and destroy closes expired batches', function () {
    $pharmacist = p4aUser('Pharmacist');
    $medicine = p4aMedicine();
    $batch = p4aBatch($medicine, ['quantity' => 20]);

    $this->actingAs($pharmacist)->post("/pharmacy/stock/{$batch->id}/adjust", [
        'type' => 'damage', 'quantity' => 5, 'reason' => 'Water damage in store',
    ])->assertRedirect()->assertSessionHas('success');
    expect($batch->fresh()->quantity)->toBe(15)
        ->and(AuditLog::where('action', 'pharmacy.stock_adjusted')->exists())->toBeTrue();

    $this->actingAs($pharmacist)->post("/pharmacy/stock/{$batch->id}/adjust", [
        'type' => 'decrease', 'quantity' => 99, 'reason' => 'Too much',
    ])->assertSessionHasErrors('quantity');
    expect($batch->fresh()->quantity)->toBe(15);

    $expired = p4aBatch($medicine, ['batch_number' => 'EXP-1', 'expiry_date' => now()->subDays(3)->toDateString(), 'quantity' => 30]);
    $this->actingAs($pharmacist)->post("/pharmacy/stock/{$expired->id}/adjust", [
        'type' => 'destroy', 'reason' => 'Expired — destroyed per policy',
    ])->assertRedirect();

    expect($expired->fresh()->status)->toBe('destroyed')
        ->and($expired->fresh()->quantity)->toBe(0);
});

test('low-stock and expiring-soon alerts show on the pharmacy dashboard', function () {
    $pharmacist = p4aUser('Pharmacist');
    $medicine = p4aMedicine(['reorder_level' => 50]);
    p4aBatch($medicine, ['batch_number' => 'LOW-1', 'quantity' => 12, 'expiry_date' => now()->addDays(10)->toDateString()]);

    $this->actingAs($pharmacist)->get('/pharmacy')->assertOk()
        ->assertSee('Low Stock Alerts')
        ->assertSee('12 tablets — reorder')
        ->assertSee('Expiry '.now()->addDays(10)->format('d-m-Y'));
});

test('pharmacy permissions: receptionist locked out, doctor views stock but cannot dispense', function () {
    $receptionist = p4aUser('Receptionist');
    $doctorUser = p4aUser('Doctor');
    $patient = p4aPatient();
    $doctor = p4aDoctor('Dr. Test', $doctorUser->id);
    $medicine = p4aMedicine();
    p4aBatch($medicine);
    $item = p4aPrescriptionItem($patient, $doctor, ['medicine_id' => $medicine->id]);

    $this->actingAs($receptionist)->get('/pharmacy')->assertForbidden();
    $this->actingAs($receptionist)->post("/pharmacy/dispense/rx/{$item->id}", [
        'medicine_id' => $medicine->id, 'quantity' => 1,
    ])->assertForbidden();

    $this->actingAs($doctorUser)->get('/pharmacy')->assertOk();
    $this->actingAs($doctorUser)->get('/pharmacy/stock')->assertOk();
    $this->actingAs($doctorUser)->get("/pharmacy/dispense/rx/{$item->id}")->assertForbidden();
    $this->actingAs($doctorUser)->post("/pharmacy/dispense/rx/{$item->id}", [
        'medicine_id' => $medicine->id, 'quantity' => 1,
    ])->assertForbidden();
});

test('medicine catalog CRUD stores money as paisa and live search works', function () {
    $pharmacist = p4aUser('Pharmacist');

    $this->actingAs($pharmacist)->post('/pharmacy/medicines', [
        'name' => 'Brufen', 'generic_name' => 'Ibuprofen', 'form' => 'Tablet', 'strength' => '400mg',
        'unit' => 'tablet', 'category' => 'NSAID', 'sale_price' => 15.50, 'reorder_level' => 20,
        'allergy_group' => 'nsaid', 'is_active' => 1,
    ])->assertRedirect()->assertSessionHas('success');

    $medicine = Medicine::where('name', 'Brufen')->first();
    expect($medicine->sale_price_paisa)->toBe(1550)
        ->and($medicine->salePriceLabel())->toBe('Rs 15.50');

    $this->actingAs($pharmacist)->get('/pharmacy/medicines?partial=1&q=ibuprofen')->assertOk()->assertSee('Brufen');
    $this->actingAs($pharmacist)->get('/pharmacy/medicines?partial=1&q=zzz')->assertOk()->assertSee('No medicines yet');
});

test('OPD consultation prescription links to the catalog and joins the pharmacy queue', function () {
    $doctorUser = p4aUser('Doctor');
    $doctor = p4aDoctor('Dr. Test', $doctorUser->id);
    $patient = p4aPatient();
    $medicine = p4aMedicine();
    p4aBatch($medicine, ['quantity' => 100]);

    $visit = OpdVisit::createWithToken([
        'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
        'visit_date' => now()->toDateString(), 'source' => 'walk_in', 'status' => 'in_consultation',
    ]);

    $this->actingAs($doctorUser)->post("/opd/{$visit->id}/consultation", [
        'diagnosis' => 'Fever',
        'medicines' => [['medicine_name' => 'Paracetamol 500mg', 'dosage' => '1 tablet', 'frequency' => '1+0+1', 'duration_days' => 5, 'instructions' => 'After food']],
    ])->assertRedirect();

    $item = PrescriptionItem::first();
    expect($item->medicine_id)->toBe($medicine->id)
        ->and($item->prescribedQuantity())->toBe(10); // (1+0+1) × 5 days

    $pharmacist = p4aUser('Pharmacist');
    $this->actingAs($pharmacist)->get('/pharmacy')->assertOk()->assertSee($patient->full_name)->assertSee('Paracetamol 500mg');
});

// ---------------- Laboratory ----------------

test('lab order flows: order, sample collection with label, processing', function () {
    $tech = p4aUser('Laboratory Technician');
    $patient = p4aPatient();
    $doctor = p4aDoctor();
    $test = p4aCbc();

    $this->actingAs($tech)->post('/lab/orders', [
        'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'test_ids' => [$test->id], 'priority' => 'urgent',
    ])->assertRedirect()->assertSessionHas('success');

    $order = LabOrder::first();
    $item = $order->items->first();
    expect($order->order_number)->toBe('LAB-000001')
        ->and($order->total_paisa)->toBe(80000)
        ->and($item->status)->toBe('ordered')
        ->and($item->price_paisa)->toBe(80000);

    $this->actingAs($tech)->post("/lab/orders/{$order->id}/items/{$item->id}/collect")->assertRedirect();

    $item->refresh();
    expect($item->status)->toBe('sample_collected')
        ->and($item->sample_id)->toStartWith('LAB-000001-')
        ->and($item->sample_collected_by)->toBe($tech->id)
        ->and(AuditLog::where('action', 'lab.sample_collected')->exists())->toBeTrue();

    $this->actingAs($tech)->get("/lab/items/{$item->id}/label")->assertOk()->assertSee($item->sample_id)->assertSee('Sample Label');

    $this->actingAs($tech)->post("/lab/orders/{$order->id}/items/{$item->id}/process")->assertRedirect();
    expect($item->fresh()->status)->toBe('processing')
        ->and($order->fresh()->status)->toBe('processing');
});

test('result entry auto-flags abnormal values against gender reference ranges', function () {
    $tech = p4aUser('Laboratory Technician');
    $patient = p4aPatient(['gender' => 'female']);
    $doctor = p4aDoctor();

    $item = p4aLabOrderWithResults($patient, $doctor, $tech);

    $results = LabResult::where('lab_order_item_id', $item->id)->get()->keyBy('parameter_name');
    expect($results['Haemoglobin (Hb)']->flag)->toBe('low')
        ->and($results['WBC Count']->flag)->toBe('high')
        ->and($results['Platelets']->flag)->toBe('normal')
        ->and($item->status)->toBe('result_entered');

    // Gender matters: Hb 12.5 is normal for a female, low for a male.
    $male = p4aPatient(['full_name' => 'Male Patient', 'gender' => 'male', 'phone' => '0302-9998888']);
    $maleItem = p4aLabOrderWithResults($male, $doctor, $tech, ['Haemoglobin (Hb)' => '12.5', 'WBC Count' => '6.0', 'Platelets' => '250']);
    $maleHb = LabResult::where('lab_order_item_id', $maleItem->id)->where('parameter_name', 'Haemoglobin (Hb)')->first();
    expect($maleHb->flag)->toBe('low')
        ->and((float) $maleHb->reference_min)->toBe(13.0);
});

test('critical values flag and notify the ordering doctor', function () {
    $tech = p4aUser('Laboratory Technician');
    $doctorUser = p4aUser('Doctor');
    $doctor = p4aDoctor('Dr. Test', $doctorUser->id);
    $patient = p4aPatient();

    $item = p4aLabOrderWithResults($patient, $doctor, $tech, ['Haemoglobin (Hb)' => '6.5', 'WBC Count' => '6.0', 'Platelets' => '250']);

    $hb = LabResult::where('lab_order_item_id', $item->id)->where('parameter_name', 'Haemoglobin (Hb)')->first();
    expect($hb->flag)->toBe('critical_low')
        ->and($hb->is_critical)->toBeTrue()
        ->and($item->fresh()->has_critical)->toBeTrue()
        ->and(AppNotification::where('user_id', $doctorUser->id)->where('title', 'like', '%CRITICAL%')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'lab.critical_value')->exists())->toBeTrue();
});

test('unverified results are invisible to the doctor and on the patient record; verified ones appear', function () {
    $tech = p4aUser('Laboratory Technician');
    $pathologist = p4aUser('Pathologist');
    $doctorUser = p4aUser('Doctor');
    $doctor = p4aDoctor('Dr. Test', $doctorUser->id);
    $patient = p4aPatient();

    $item = p4aLabOrderWithResults($patient, $doctor, $tech);
    $order = $item->order;

    // Doctor view: no result values anywhere before verification.
    $this->actingAs($doctorUser)->get("/lab/orders/{$order->id}")
        ->assertOk()->assertSee('Report pending verification')->assertDontSee('9.2')->assertDontSee('14.5');
    $this->actingAs($doctorUser)->get("/lab/orders/{$order->id}/report")->assertForbidden();
    $this->actingAs($doctorUser)->get('/lab')->assertOk()->assertDontSee($order->order_number);
    $this->actingAs($doctorUser)->get("/patients/{$patient->id}")->assertOk()->assertDontSee('9.2');

    // Lab staff can see the entered results.
    $this->actingAs($tech)->get("/lab/orders/{$order->id}")->assertOk()->assertSee('9.2');

    // Pathologist verifies — now the doctor sees everything.
    $this->actingAs($pathologist)->post("/lab/orders/{$order->id}/items/{$item->id}/verify")->assertRedirect()->assertSessionHas('success');

    $this->actingAs($doctorUser)->get("/lab/orders/{$order->id}")->assertOk()->assertSee('9.2')->assertSee('LOW');
    $this->actingAs($doctorUser)->get("/lab/orders/{$order->id}/report")->assertOk()->assertSee('9.2')->assertSee('Pathologist');
    $this->actingAs($doctorUser)->get("/patients/{$patient->id}")->assertOk()->assertSee('Complete Blood Count');
    expect(AppNotification::where('user_id', $doctorUser->id)->where('title', 'like', '%verified%')->exists())->toBeTrue();
});

test('only the Pathologist can verify — technician and pharmacist get 403', function () {
    $tech = p4aUser('Laboratory Technician');
    $pharmacist = p4aUser('Pharmacist');
    $pathologist = p4aUser('Pathologist');
    $patient = p4aPatient();
    $doctor = p4aDoctor();

    $item = p4aLabOrderWithResults($patient, $doctor, $tech);
    $order = $item->order;

    $this->actingAs($tech)->post("/lab/orders/{$order->id}/items/{$item->id}/verify")->assertForbidden();
    $this->actingAs($pharmacist)->post("/lab/orders/{$order->id}/items/{$item->id}/verify")->assertForbidden();
    expect($item->fresh()->status)->toBe('result_entered');

    $this->actingAs($pathologist)->post("/lab/orders/{$order->id}/items/{$item->id}/verify")->assertRedirect();
    expect($item->fresh()->status)->toBe('verified')
        ->and($item->fresh()->verified_by)->toBe($pathologist->id);

    // Verified results are locked against edits.
    $paramId = $item->test->parameters->first()->id;
    $this->actingAs($tech)->post("/lab/orders/{$order->id}/items/{$item->id}/results", [
        'results' => [$paramId => '99'],
    ])->assertStatus(422);
});

test('pathologist can send results back; technician re-enters and verification succeeds', function () {
    $tech = p4aUser('Laboratory Technician');
    $pathologist = p4aUser('Pathologist');
    $patient = p4aPatient();
    $doctor = p4aDoctor();

    $item = p4aLabOrderWithResults($patient, $doctor, $tech);
    $order = $item->order;

    $this->actingAs($pathologist)->post("/lab/orders/{$order->id}/items/{$item->id}/send-back", [
        'reason' => 'Hb looks like a transcription error — please recheck',
    ])->assertRedirect();

    expect($item->fresh()->status)->toBe('sent_back')
        ->and($item->fresh()->sent_back_reason)->toContain('transcription error');

    $values = [];
    foreach ($item->test->parameters as $p) {
        $values[$p->id] = $p->name === 'Haemoglobin (Hb)' ? '11.8' : '10';
    }
    $this->actingAs($tech)->post("/lab/orders/{$order->id}/items/{$item->id}/results", ['results' => $values])->assertRedirect();
    expect($item->fresh()->status)->toBe('result_entered');

    $this->actingAs($pathologist)->post("/lab/orders/{$order->id}/items/{$item->id}/verify")->assertRedirect();
    expect($item->fresh()->status)->toBe('verified');
});

test('verified report PDF generates with hospital branding', function () {
    $tech = p4aUser('Laboratory Technician');
    $pathologist = p4aUser('Pathologist');
    $patient = p4aPatient();
    $doctor = p4aDoctor();

    $item = p4aLabOrderWithResults($patient, $doctor, $tech);
    $this->actingAs($pathologist)->post("/lab/orders/{$item->order->id}/items/{$item->id}/verify")->assertRedirect();

    $response = $this->actingAs($pathologist)->get("/lab/orders/{$item->order->id}/report/pdf");
    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect(str_starts_with($response->getContent(), '%PDF'))->toBeTrue();
});

test('OPD lab request matching the catalog becomes a lab order automatically', function () {
    $doctorUser = p4aUser('Doctor');
    $doctor = p4aDoctor('Dr. Test', $doctorUser->id);
    $patient = p4aPatient();
    p4aCbc();

    $visit = OpdVisit::createWithToken([
        'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
        'visit_date' => now()->toDateString(), 'source' => 'walk_in', 'status' => 'in_consultation',
    ]);

    $this->actingAs($doctorUser)->post("/opd/{$visit->id}/consultation", [
        'diagnosis' => 'Anaemia workup',
        'requests' => [
            ['type' => 'lab', 'test_name' => 'Complete Blood Count', 'notes' => 'Urgent'],
            ['type' => 'lab', 'test_name' => 'Some Unlisted Test', 'notes' => ''],
        ],
    ])->assertRedirect();

    $order = LabOrder::first();
    expect($order)->not->toBeNull()
        ->and($order->source)->toBe('opd')
        ->and($order->opd_visit_id)->toBe($visit->id);

    $matched = \App\Models\OpdRequest::where('test_name', 'Complete Blood Count')->first();
    $unmatched = \App\Models\OpdRequest::where('test_name', 'Some Unlisted Test')->first();
    expect($matched->lab_order_id)->toBe($order->id)
        ->and($unmatched->lab_order_id)->toBeNull();

    // The lab converts the unmatched request manually.
    $tech = p4aUser('Laboratory Technician');
    $this->actingAs($tech)->post("/lab/requests/{$unmatched->id}/convert", [
        'lab_test_id' => $order->items->first()->lab_test_id,
    ])->assertRedirect();
    expect($unmatched->fresh()->lab_order_id)->not->toBeNull();
});

test('IPD lab order appears on the admission and verified results show there', function () {
    $doctorUser = p4aUser('Doctor');
    $doctor = p4aDoctor('Dr. Test', $doctorUser->id);
    $patient = p4aPatient();
    $admission = p4aAdmission($patient, $doctor);
    $test = p4aCbc();
    $tech = p4aUser('Laboratory Technician');
    $pathologist = p4aUser('Pathologist');

    $this->actingAs($doctorUser)->post('/lab/orders', [
        'patient_id' => $patient->id, 'admission_id' => $admission->id,
        'doctor_id' => $doctor->id, 'test_ids' => [$test->id],
    ])->assertRedirect();

    $order = LabOrder::first();
    expect($order->source)->toBe('ipd')->and($order->admission_id)->toBe($admission->id);

    $this->actingAs($doctorUser)->get("/admissions/{$admission->id}")->assertOk()->assertSee($order->order_number)->assertDontSee('9.2');

    $item = $order->items->first();
    $this->actingAs($tech)->post("/lab/orders/{$order->id}/items/{$item->id}/collect")->assertRedirect();
    $values = [];
    foreach ($test->parameters as $p) {
        $values[$p->id] = $p->name === 'Haemoglobin (Hb)' ? '9.2' : '10';
    }
    $this->actingAs($tech)->post("/lab/orders/{$order->id}/items/{$item->id}/results", ['results' => $values])->assertRedirect();
    $this->actingAs($pathologist)->post("/lab/orders/{$order->id}/items/{$item->id}/verify")->assertRedirect();

    $this->actingAs($doctorUser)->get("/admissions/{$admission->id}")->assertOk()->assertSee('9.2')->assertSee('Laboratory');
});

test('lab test catalog CRUD with parameters and reference ranges', function () {
    $pathologist = p4aUser('Pathologist');

    $this->actingAs($pathologist)->post('/lab/tests', [
        'name' => 'Liver Function Tests', 'code' => 'lft', 'category' => 'Biochemistry',
        'sample_type' => 'Blood', 'price' => 1900, 'turnaround_hours' => 6, 'is_active' => 1,
        'parameters' => [
            ['name' => 'ALT (SGPT)', 'unit' => 'U/L', 'min_value' => 7, 'max_value' => 56, 'gender' => 'any', 'critical_high' => 1000],
        ],
    ])->assertRedirect()->assertSessionHas('success');

    $test = LabTest::where('code', 'LFT')->first();
    expect($test->price_paisa)->toBe(190000)
        ->and($test->parameters()->count())->toBe(1);

    $parameter = $test->parameters->first();
    $this->actingAs($pathologist)->post("/lab/tests/{$test->id}/parameters/{$parameter->id}/ranges", [
        'gender' => 'female', 'age_from' => 0, 'age_to' => 12, 'min_value' => 5, 'max_value' => 40,
    ])->assertRedirect()->assertSessionHas('success');

    expect($parameter->ranges()->count())->toBe(2);
});

test('role matrix: Pathologist verifies, technician cannot, sidebar links appear', function () {
    $pathologistRole = \Spatie\Permission\Models\Role::findByName('Pathologist');
    $techRole = \Spatie\Permission\Models\Role::findByName('Laboratory Technician');
    $pharmacistRole = \Spatie\Permission\Models\Role::findByName('Pharmacist');
    $doctorRole = \Spatie\Permission\Models\Role::findByName('Doctor');

    expect($pathologistRole->hasPermissionTo('lab.verify'))->toBeTrue()
        ->and($techRole->hasPermissionTo('lab.verify'))->toBeFalse()
        ->and($techRole->hasPermissionTo('lab.collect'))->toBeTrue()
        ->and($techRole->hasPermissionTo('lab.results'))->toBeTrue()
        ->and($pharmacistRole->hasPermissionTo('pharmacy.dispense'))->toBeTrue()
        ->and($doctorRole->hasPermissionTo('pharmacy.view'))->toBeTrue()
        ->and($doctorRole->hasPermissionTo('pharmacy.dispense'))->toBeFalse();

    $pharmacist = p4aUser('Pharmacist');
    $this->actingAs($pharmacist)->get('/dashboard')->assertOk()->assertSee('Pharmacy');

    $tech = p4aUser('Laboratory Technician');
    $this->actingAs($tech)->get('/dashboard')->assertOk()->assertSee('Laboratory');

    $receptionist = p4aUser('Receptionist');
    $this->actingAs($receptionist)->get('/lab')->assertForbidden();
});

test('end-to-end: OPD prescription dispensed and lab report verified on the patient record', function () {
    $doctorUser = p4aUser('Doctor');
    $doctor = p4aDoctor('Dr. Test', $doctorUser->id);
    $pharmacist = p4aUser('Pharmacist');
    $tech = p4aUser('Laboratory Technician');
    $pathologist = p4aUser('Pathologist');
    $patient = p4aPatient(['full_name' => 'E2E Patient']);
    $medicine = p4aMedicine();
    p4aBatch($medicine, ['quantity' => 100]);
    p4aCbc();

    $visit = OpdVisit::createWithToken([
        'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
        'visit_date' => now()->toDateString(), 'source' => 'walk_in', 'status' => 'in_consultation',
    ]);

    $this->actingAs($doctorUser)->post("/opd/{$visit->id}/consultation", [
        'diagnosis' => 'Fever with anaemia',
        'medicines' => [['medicine_name' => 'Paracetamol 500mg', 'dosage' => '1 tablet', 'frequency' => '1+1+1', 'duration_days' => 4]],
        'requests' => [['type' => 'lab', 'test_name' => 'Complete Blood Count']],
    ])->assertRedirect();

    // Pharmacy dispenses the full prescription.
    $item = PrescriptionItem::first();
    $this->actingAs($pharmacist)->post("/pharmacy/dispense/rx/{$item->id}", [
        'medicine_id' => $medicine->id, 'quantity' => 12,
    ])->assertRedirect();
    expect($item->fresh()->dispense_status)->toBe('dispensed');

    // Lab runs the CBC to a verified report.
    $order = LabOrder::first();
    $labItem = $order->items->first();
    $this->actingAs($tech)->post("/lab/orders/{$order->id}/items/{$labItem->id}/collect")->assertRedirect();
    $values = [];
    foreach ($labItem->test->parameters as $p) {
        $values[$p->id] = $p->name === 'Haemoglobin (Hb)' ? '10.4' : '10';
    }
    $this->actingAs($tech)->post("/lab/orders/{$order->id}/items/{$labItem->id}/results", ['results' => $values])->assertRedirect();
    $this->actingAs($pathologist)->post("/lab/orders/{$order->id}/items/{$labItem->id}/verify")->assertRedirect();

    // The patient record shows both the dispensing and the verified report.
    $this->actingAs($doctorUser)->get("/patients/{$patient->id}")
        ->assertOk()->assertSee('Complete Blood Count')->assertSee('10.4')->assertSee('Paracetamol');
});
