<?php

use App\Models\Admission;
use App\Models\Bed;
use App\Models\BedTransfer;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\OpdVisit;
use App\Models\Patient;
use App\Models\User;
use App\Models\Ward;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(SettingsSeeder::class);
    $this->seed(DepartmentSeeder::class);
});

function p3aUser(string $role, ?string $suffix = null): User
{
    $suffix ??= strtolower(str_replace(' ', '.', $role));
    $user = User::create([
        'name' => $role.' User',
        'email' => $suffix.'.p3a@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $user->assignRole($role);

    return $user;
}

function p3aPatient(array $attrs = []): Patient
{
    return Patient::create([
        'full_name' => 'Test Patient',
        'gender' => 'male',
        'date_of_birth' => '1990-01-15',
        'blood_group' => 'B+',
        'phone' => '0301-1234567',
        ...$attrs,
    ]);
}

function p3aDoctor(string $name = 'Dr. Test', ?int $userId = null): Doctor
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

function p3aWard(string $name = 'Medical Ward A', int $beds = 3): Ward
{
    $ward = Ward::create(['name' => $name, 'type' => 'general', 'floor' => '1st Floor', 'daily_charge' => 3500, 'is_active' => true]);
    for ($i = 1; $i <= $beds; $i++) {
        Bed::create(['ward_id' => $ward->id, 'bed_number' => str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'bed_type' => 'general', 'status' => 'available', 'is_active' => true]);
    }

    return $ward;
}

function p3aAdmit(User $as, Patient $patient, Doctor $doctor, Bed $bed, array $extra = [])
{
    return test()->actingAs($as)->post('/admissions', [
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'bed_id' => $bed->id,
        'admission_type' => 'elective',
        'source' => 'direct',
        'diagnosis' => 'Test diagnosis',
        ...$extra,
    ]);
}

test('admission allocates the bed, records initial transfer history and auto-numbers ADM', function () {
    $receptionist = p3aUser('Receptionist');
    $ward = p3aWard();
    $doctor = p3aDoctor();
    $patient = p3aPatient();
    $bed = $ward->beds()->first();

    p3aAdmit($receptionist, $patient, $doctor, $bed)->assertRedirect()->assertSessionHas('success');

    $admission = Admission::first();
    expect($admission->admission_number)->toBe('ADM-000001')
        ->and($admission->status)->toBe('admitted')
        ->and($admission->active_bed_key)->toBe('bed:'.$bed->id)
        ->and($admission->active_patient_key)->toBe('patient:'.$patient->id)
        ->and($bed->fresh()->status)->toBe('occupied')
        ->and(BedTransfer::count())->toBe(1)
        ->and(BedTransfer::first()->from_bed_id)->toBeNull()
        ->and(BedTransfer::first()->to_bed_id)->toBe($bed->id);

    // Second admission gets the next number.
    $p2 = p3aPatient(['full_name' => 'Second Patient', 'phone' => '0302-2222222']);
    p3aAdmit($receptionist, $p2, $doctor, $ward->beds()->skip(1)->first())->assertRedirect();
    expect(Admission::latest('id')->first()->admission_number)->toBe('ADM-000002');
});

test('bed double-allocation is blocked in the UI and at the database level', function () {
    $receptionist = p3aUser('Receptionist');
    $ward = p3aWard();
    $doctor = p3aDoctor();
    $p1 = p3aPatient(['full_name' => 'First Patient']);
    $p2 = p3aPatient(['full_name' => 'Second Patient', 'phone' => '0302-2222222']);
    $bed = $ward->beds()->first();

    p3aAdmit($receptionist, $p1, $doctor, $bed)->assertRedirect();
    expect(Admission::count())->toBe(1);

    // Same bed again via UI → friendly validation error naming the occupant.
    p3aAdmit($receptionist, $p2, $doctor, $bed)
        ->assertSessionHasErrors('bed_id');
    expect(Admission::count())->toBe(1);

    // Raw model insert holding the same bed → unique active_bed_key violation.
    expect(fn () => Admission::create([
        'patient_id' => $p2->id, 'doctor_id' => $doctor->id, 'ward_id' => $ward->id,
        'bed_id' => $bed->id, 'admitted_at' => now(), 'status' => 'admitted',
    ]))->toThrow(QueryException::class);
    expect(Admission::count())->toBe(1);
});

test('one active admission per patient, with a clear already-admitted error', function () {
    $receptionist = p3aUser('Receptionist');
    $ward = p3aWard('Medical Ward A', 3);
    $doctor = p3aDoctor();
    $patient = p3aPatient();

    p3aAdmit($receptionist, $patient, $doctor, $ward->beds()->first())->assertRedirect();

    $response = p3aAdmit($receptionist, $patient, $doctor, $ward->beds()->skip(1)->first());
    $response->assertSessionHasErrors('patient_id');
    expect(session('errors')->first('patient_id'))->toContain('already admitted at Medical Ward A Bed 01');
    expect(Admission::count())->toBe(1);

    // Raw insert for the same patient on another bed → unique active_patient_key.
    expect(fn () => Admission::create([
        'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'ward_id' => $ward->id,
        'bed_id' => $ward->beds()->skip(2)->first()->id, 'admitted_at' => now(), 'status' => 'admitted',
    ]))->toThrow(QueryException::class);
});

test('transfer frees the old bed to cleaning, occupies the new bed and writes history', function () {
    $receptionist = p3aUser('Receptionist');
    $wardA = p3aWard('Medical Ward A', 2);
    $wardB = p3aWard('Surgical Ward B', 2);
    $doctor = p3aDoctor();
    $patient = p3aPatient();
    $bed1 = $wardA->beds()->first();
    $bed2 = $wardB->beds()->first();

    p3aAdmit($receptionist, $patient, $doctor, $bed1)->assertRedirect();
    $admission = Admission::first();

    $this->actingAs($receptionist)->post("/admissions/{$admission->id}/transfer", [
        'bed_id' => $bed2->id, 'reason' => 'Needs surgical review',
    ])->assertRedirect()->assertSessionHas('success');

    $admission->refresh();
    expect($admission->bed_id)->toBe($bed2->id)
        ->and($admission->ward_id)->toBe($wardB->id)
        ->and($admission->active_bed_key)->toBe('bed:'.$bed2->id)
        ->and($bed1->fresh()->status)->toBe('cleaning')
        ->and($bed2->fresh()->status)->toBe('occupied')
        ->and(BedTransfer::count())->toBe(2);

    $transfer = BedTransfer::latest('id')->first();
    expect($transfer->from_bed_id)->toBe($bed1->id)
        ->and($transfer->to_bed_id)->toBe($bed2->id)
        ->and($transfer->reason)->toBe('Needs surgical review')
        ->and($transfer->transferred_by)->toBe($receptionist->id);

    // Transferring onto an occupied bed is refused.
    $p2 = p3aPatient(['full_name' => 'Other Patient', 'phone' => '0303-3333333']);
    p3aAdmit($receptionist, $p2, $doctor, $wardA->beds()->skip(1)->first())->assertRedirect();
    $this->actingAs($receptionist)->post("/admissions/{$admission->id}/transfer", [
        'bed_id' => $wardA->beds()->skip(1)->first()->id,
    ])->assertSessionHasErrors('bed_id');
});

test('discharge frees the bed to cleaning, then one click marks it available and readmission works', function () {
    $doctorUser = p3aUser('Doctor');
    $doctor = p3aDoctor('Dr. Owner', $doctorUser->id);
    $ward = p3aWard();
    $patient = p3aPatient();
    $bed = $ward->beds()->first();

    p3aAdmit($doctorUser, $patient, $doctor, $bed)->assertRedirect();
    $admission = Admission::first();

    $this->actingAs($doctorUser)->post("/admissions/{$admission->id}/discharge", [
        'outcome' => 'discharged',
        'discharge_summary' => 'Recovered well. Rest at home.',
        'discharge_condition' => 'stable',
        'follow_up_date' => now()->addDays(7)->toDateString(),
    ])->assertRedirect()->assertSessionHas('success');

    $admission->refresh();
    expect($admission->status)->toBe('discharged')
        ->and($admission->active_bed_key)->toBeNull()
        ->and($admission->active_patient_key)->toBeNull()
        ->and($admission->discharged_at)->not->toBeNull()
        ->and($bed->fresh()->status)->toBe('cleaning');

    // Cleaning bed cannot be allocated yet.
    $p2 = p3aPatient(['full_name' => 'Next Patient', 'phone' => '0304-4444444']);
    p3aAdmit($doctorUser, $p2, $doctor, $bed)->assertSessionHasErrors('bed_id');

    // Nurse marks it available with one click.
    $nurse = p3aUser('Nurse');
    $this->actingAs($nurse)->post("/beds/{$bed->id}/mark-available")->assertRedirect()->assertSessionHas('success');
    expect($bed->fresh()->status)->toBe('available');

    // The discharged patient can be admitted again.
    p3aAdmit($doctorUser, $patient, $doctor, $bed)->assertRedirect()->assertSessionHas('success');
    expect(Admission::active()->count())->toBe(1)
        ->and(Admission::count())->toBe(2);
});

test('nurse cannot discharge and receptionist cannot delete a ward', function () {
    $ward = p3aWard();
    $doctor = p3aDoctor();
    $patient = p3aPatient();
    $receptionist = p3aUser('Receptionist');

    p3aAdmit($receptionist, $patient, $doctor, $ward->beds()->first())->assertRedirect();
    $admission = Admission::first();

    $nurse = p3aUser('Nurse');
    $this->actingAs($nurse)->get("/admissions/{$admission->id}")->assertOk(); // nurse can view
    $this->actingAs($nurse)->post("/admissions/{$admission->id}/discharge", [
        'outcome' => 'discharged', 'discharge_summary' => 'x',
    ])->assertForbidden();
    expect($admission->fresh()->status)->toBe('admitted');

    // Ward delete is admin-only.
    $this->actingAs($receptionist)->delete("/wards/{$ward->id}")->assertForbidden();
    $wardManager = p3aUser('Ward Manager');
    $this->actingAs($wardManager)->delete("/wards/{$ward->id}")->assertForbidden();

    $admin = p3aUser('Hospital Administrator');
    $emptyWard = Ward::create(['name' => 'Empty Ward', 'type' => 'general', 'is_active' => true]);
    $this->actingAs($admin)->delete("/wards/{$emptyWard->id}")->assertRedirect()->assertSessionHas('success');
    expect(Ward::find($emptyWard->id))->toBeNull();

    // A ward with beds is protected even for admins.
    $this->actingAs($admin)->delete("/wards/{$ward->id}")->assertRedirect()->assertSessionHas('error');
    expect(Ward::find($ward->id))->not->toBeNull();
});

test('a doctor can discharge only their own patients', function () {
    $ownerUser = p3aUser('Doctor', 'owner.doctor');
    $owner = p3aDoctor('Dr. Owner', $ownerUser->id);
    $otherUser = p3aUser('Doctor', 'other.doctor');
    $other = p3aDoctor('Dr. Other', $otherUser->id);
    $ward = p3aWard();
    $patient = p3aPatient();

    p3aAdmit($ownerUser, $patient, $owner, $ward->beds()->first())->assertRedirect();
    $admission = Admission::first();

    $this->actingAs($otherUser)->post("/admissions/{$admission->id}/discharge", [
        'outcome' => 'discharged', 'discharge_summary' => 'Not my patient',
    ])->assertForbidden();

    $this->actingAs($ownerUser)->post("/admissions/{$admission->id}/discharge", [
        'outcome' => 'discharged', 'discharge_summary' => 'My patient, recovered',
    ])->assertRedirect()->assertSessionHas('success');
});

test('admit from an OPD visit prefills and links the admission', function () {
    $receptionist = p3aUser('Receptionist');
    $ward = p3aWard();
    $doctor = p3aDoctor();
    $patient = p3aPatient();

    $visit = OpdVisit::createWithToken([
        'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
        'visit_date' => now()->toDateString(), 'source' => 'walk_in',
        'chief_complaint' => 'High fever',
    ]);
    $visit->update(['diagnosis' => 'Dengue suspected', 'status' => 'in_consultation']);

    $this->actingAs($receptionist)->get("/admissions/create?opd_visit_id={$visit->id}")
        ->assertOk()->assertSee('Admitting from OPD')->assertSee('Dengue suspected');

    p3aAdmit($receptionist, $patient, $doctor, $ward->beds()->first(), [
        'opd_visit_id' => $visit->id, 'source' => 'opd', 'diagnosis' => 'Dengue suspected',
    ])->assertRedirect();

    $admission = Admission::first();
    expect($admission->opd_visit_id)->toBe($visit->id)
        ->and($admission->source)->toBe('opd')
        ->and($visit->fresh()->admission->id)->toBe($admission->id);
});

test('admissions list live-searches by name, MR, phone and bed, with 5-per-page pagination', function () {
    $receptionist = p3aUser('Receptionist');
    $ward = p3aWard('Medical Ward A', 8);
    $doctor = p3aDoctor();

    for ($i = 1; $i <= 7; $i++) {
        $p = p3aPatient(['full_name' => "Patient Number {$i}", 'phone' => "0301-000000{$i}"]);
        p3aAdmit($receptionist, $p, $doctor, $ward->beds()->skip($i - 1)->first())->assertRedirect();
    }

    // Page 1 shows exactly 5, page 2 shows the rest.
    $this->actingAs($receptionist)->get('/admissions')->assertOk()
        ->assertSee('Patient Number 7')->assertDontSee('Patient Number 1');
    $this->actingAs($receptionist)->get('/admissions?page=2')->assertOk()
        ->assertSee('Patient Number 1');

    // Search by name / MR / phone / bed number.
    $this->actingAs($receptionist)->get('/admissions?q=Number 3')->assertOk()
        ->assertSee('Patient Number 3')->assertDontSee('Patient Number 4');
    $mr = Patient::where('full_name', 'Patient Number 4')->value('mr_number');
    $this->actingAs($receptionist)->get('/admissions?q='.$mr)->assertOk()->assertSee('Patient Number 4');
    $this->actingAs($receptionist)->get('/admissions?q=0301-0000005')->assertOk()->assertSee('Patient Number 5');
    $this->actingAs($receptionist)->get('/admissions?q=07')->assertOk()->assertSee('Patient Number 7');

    // KPI cards are real.
    $this->actingAs($receptionist)->get('/admissions')->assertSee('Currently Admitted')->assertSee('Beds Available');
});

test('existing users see the new sidebar links and can open the screens', function () {
    // Users/roles as they existed before Phase 3A: role rows already synced
    // from the old matrix. Re-running the seeder (what an existing install
    // gets via the migration's permission sync) must light the links up.
    $nurse = p3aUser('Nurse');
    $receptionist = p3aUser('Receptionist');
    $wardManager = p3aUser('Ward Manager');

    $this->actingAs($nurse)->get('/dashboard')->assertOk()
        ->assertSee('Admissions (IPD)')->assertSee('Wards & Beds');
    $this->actingAs($nurse)->get('/wards')->assertOk();
    $this->actingAs($nurse)->get('/admissions')->assertOk();

    $this->actingAs($receptionist)->get('/dashboard')->assertOk()
        ->assertSee('Admissions (IPD)')->assertSee('Wards & Beds');
    $this->actingAs($wardManager)->get('/dashboard')->assertOk()
        ->assertSee('Admissions (IPD)')->assertSee('Wards & Beds');

    // A role without ipd/wards permission sees neither link.
    $cashier = p3aUser('Cashier');
    $this->actingAs($cashier)->get('/dashboard')->assertOk()
        ->assertDontSee('Admissions (IPD)');
    $this->actingAs($cashier)->get('/admissions')->assertForbidden();
});

test('migration permission sync grants discharge and transfer to pre-existing roles', function () {
    // Simulate an install whose roles were synced before ipd.transfer /
    // ipd.discharge existed: strip them, then re-run the migration logic.
    $doctorRole = \Spatie\Permission\Models\Role::findByName('Doctor');
    $doctorRole->revokePermissionTo(['ipd.transfer', 'ipd.discharge']);
    $receptionRole = \Spatie\Permission\Models\Role::findByName('Receptionist');
    $receptionRole->revokePermissionTo(['ipd.transfer']);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    $doctorUser = p3aUser('Doctor');
    expect($doctorUser->fresh()->can('ipd.discharge'))->toBeFalse();

    $migration = require database_path('migrations/2026_12_22_100000_create_ipd_wards_tables.php');
    $method = new ReflectionMethod($migration, 'syncIpdPermissions');
    $method->setAccessible(true);
    $method->invoke($migration);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    expect($doctorUser->fresh()->can('ipd.discharge'))->toBeTrue()
        ->and($doctorUser->fresh()->can('ipd.transfer'))->toBeTrue()
        ->and(p3aUser('Receptionist', 'rec2')->can('ipd.transfer'))->toBeTrue()
        ->and(p3aUser('Ward Manager', 'wm2')->can('wards.delete'))->toBeFalse();
});

test('ward and bed CRUD with unique bed number per ward and capacity from beds', function () {
    $wardManager = p3aUser('Ward Manager');

    $this->actingAs($wardManager)->post('/wards', [
        'name' => 'ICU', 'type' => 'icu', 'floor' => 'Ground Floor', 'daily_charge' => 12000, 'is_active' => 1,
    ])->assertRedirect()->assertSessionHas('success');
    $ward = Ward::where('name', 'ICU')->first();

    $this->actingAs($wardManager)->post("/wards/{$ward->id}/beds", ['bed_number' => '01', 'bed_type' => 'ventilator'])
        ->assertRedirect()->assertSessionHas('success');
    // Duplicate bed number in the same ward is refused.
    $this->actingAs($wardManager)->post("/wards/{$ward->id}/beds", ['bed_number' => '01', 'bed_type' => 'icu'])
        ->assertSessionHasErrors('bed_number');

    $ward->refresh();
    expect($ward->capacity())->toBe(1)
        ->and($ward->beds()->first()->effectiveDailyCharge())->toBe(12000.0);

    // Bed board shows the ward tab with counts and the bed.
    $this->actingAs($wardManager)->get('/wards')->assertOk()
        ->assertSee('Ward &amp; Bed Board', false)->assertSee('ICU')->assertSee('Bed 01');
});

test('quick-register admission creates the patient with an auto MR number', function () {
    $receptionist = p3aUser('Receptionist');
    $ward = p3aWard();
    $doctor = p3aDoctor();

    $this->actingAs($receptionist)->post('/admissions', [
        'quick_name' => 'Brand New Patient', 'quick_phone' => '0321-5556677', 'quick_gender' => 'female',
        'doctor_id' => $doctor->id, 'bed_id' => $ward->beds()->first()->id,
        'admission_type' => 'emergency', 'source' => 'emergency', 'diagnosis' => 'Acute pain',
    ])->assertRedirect()->assertSessionHas('success');

    $patient = Patient::where('full_name', 'Brand New Patient')->first();
    expect($patient)->not->toBeNull()
        ->and($patient->mr_number)->toStartWith('MR-')
        ->and(Admission::first()->patient_id)->toBe($patient->id);
});

test('discharge summary print and PDF work, and audit logs record the journey', function () {
    $doctorUser = p3aUser('Doctor');
    $doctor = p3aDoctor('Dr. Audit', $doctorUser->id);
    $ward = p3aWard();
    $patient = p3aPatient(['allergies' => 'Penicillin']);

    p3aAdmit($doctorUser, $patient, $doctor, $ward->beds()->first())->assertRedirect();
    $admission = Admission::first();

    $this->actingAs($doctorUser)->post("/admissions/{$admission->id}/transfer", [
        'bed_id' => $ward->beds()->skip(1)->first()->id, 'reason' => 'Quieter bed',
    ])->assertRedirect();

    $this->actingAs($doctorUser)->post("/admissions/{$admission->id}/discharge", [
        'outcome' => 'discharged', 'discharge_summary' => 'All good. Home rest.',
        'discharge_condition' => 'improved', 'follow_up_date' => now()->addDays(10)->toDateString(),
    ])->assertRedirect();

    $this->actingAs($doctorUser)->get("/admissions/{$admission->id}")->assertOk()
        ->assertSee('ALLERGY ALERT')->assertSee('Bed History')->assertSee('All good. Home rest.');
    $this->actingAs($doctorUser)->get("/admissions/{$admission->id}/summary")->assertOk()
        ->assertSee('Discharge Summary')->assertSee('Penicillin');
    $this->actingAs($doctorUser)->get("/admissions/{$admission->id}/summary/pdf")->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    foreach (['admissions.created', 'admissions.transferred', 'admissions.discharged'] as $action) {
        expect(\App\Models\AuditLog::where('action', $action)->exists())->toBeTrue("missing audit {$action}");
    }

    // Patient profile admissions tab shows the real record.
    $this->actingAs($doctorUser)->get("/patients/{$patient->id}")->assertOk()
        ->assertSee('Admissions (IPD)')->assertSee($admission->admission_number);
});

test('dashboard IPD and bed KPIs reflect real data', function () {
    $receptionist = p3aUser('Receptionist');
    $ward = p3aWard('Medical Ward A', 4);
    $doctor = p3aDoctor();
    p3aAdmit($receptionist, p3aPatient(), $doctor, $ward->beds()->first())->assertRedirect();

    $kpis = collect(app(\App\Services\DashboardService::class)->kpis())->keyBy('key');
    expect($kpis['admitted']['value'])->toBe(1)
        ->and($kpis['admissions_today']['value'])->toBe(1)
        ->and($kpis['beds_available']['value'])->toBe(3)
        ->and($kpis['beds_occupied']['value'])->toBe(1)
        ->and($kpis['discharged']['value'])->toBe(0);
});

test('cancel frees the bed and status flow updates within active statuses', function () {
    $receptionist = p3aUser('Receptionist');
    $ward = p3aWard();
    $doctor = p3aDoctor();
    $bed = $ward->beds()->first();

    p3aAdmit($receptionist, p3aPatient(), $doctor, $bed)->assertRedirect();
    $admission = Admission::first();

    $this->actingAs($receptionist)->post("/admissions/{$admission->id}/status", ['status' => 'under_observation'])
        ->assertRedirect()->assertSessionHas('success');
    expect($admission->fresh()->status)->toBe('under_observation')
        ->and($admission->fresh()->active_bed_key)->toBe('bed:'.$bed->id);

    $this->actingAs($receptionist)->post("/admissions/{$admission->id}/cancel")
        ->assertRedirect()->assertSessionHas('success');
    expect($admission->fresh()->status)->toBe('cancelled')
        ->and($admission->fresh()->active_bed_key)->toBeNull()
        ->and($bed->fresh()->status)->toBe('cleaning');
});
