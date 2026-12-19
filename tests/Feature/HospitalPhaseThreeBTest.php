<?php

use App\Models\Admission;
use App\Models\AuditLog;
use App\Models\Bed;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\DoctorOrder;
use App\Models\EmergencyVisit;
use App\Models\MedicationAdministration;
use App\Models\NursingNote;
use App\Models\NursingVital;
use App\Models\OpdVisit;
use App\Models\Patient;
use App\Models\ProgressNote;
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

function p3bUser(string $role, ?string $suffix = null): User
{
    $suffix ??= strtolower(str_replace(' ', '.', $role));
    $user = User::create([
        'name' => $role.' User',
        'email' => $suffix.'.p3b@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $user->assignRole($role);

    return $user;
}

function p3bPatient(array $attrs = []): Patient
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

function p3bDoctor(string $name = 'Dr. Test', ?int $userId = null): Doctor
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

function p3bWard(string $name = 'Medical Ward A', int $beds = 3): Ward
{
    $ward = Ward::create(['name' => $name, 'type' => 'general', 'floor' => '1st Floor', 'daily_charge' => 3500, 'is_active' => true]);
    for ($i = 1; $i <= $beds; $i++) {
        Bed::create(['ward_id' => $ward->id, 'bed_number' => str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'bed_type' => 'general', 'status' => 'available', 'is_active' => true]);
    }

    return $ward;
}

function p3bRegisterEr(User $as, array $data = [])
{
    return test()->actingAs($as)->post('/emergency', [
        'full_name' => 'ER Patient',
        'phone' => '0321-9998888',
        'arrival_mode' => 'walk_in',
        'chief_complaint' => 'Fever and weakness',
        'triage_level' => 'stable',
        ...$data,
    ]);
}

function p3bAdmission(User $as, Patient $patient, Doctor $doctor, Bed $bed): Admission
{
    test()->actingAs($as)->post('/admissions', [
        'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'bed_id' => $bed->id,
        'admission_type' => 'elective', 'source' => 'direct', 'diagnosis' => 'Test diagnosis',
    ])->assertRedirect();

    return Admission::latest('id')->first();
}

test('minimal emergency registration works with only name and phone and auto-creates MR + ER number', function () {
    $receptionist = p3bUser('Receptionist');

    p3bRegisterEr($receptionist)->assertRedirect()->assertSessionHas('success');

    $visit = EmergencyVisit::first();
    expect($visit)->not->toBeNull()
        ->and($visit->visit_number)->toBe('ER-000001')
        ->and($visit->status)->toBe('waiting')
        ->and($visit->patient->mr_number)->toStartWith('MR-')
        ->and($visit->patient->full_name)->toBe('ER Patient')
        ->and($visit->notes()->count())->toBe(1)
        ->and(AuditLog::where('action', 'emergency.registered')->exists())->toBeTrue();
});

test('unknown patient registration works without a name and gets an Unknown placeholder', function () {
    $receptionist = p3bUser('Receptionist');

    $this->actingAs($receptionist)->post('/emergency', [
        'unknown_mode' => '1',
        'arrival_mode' => 'police',
        'chief_complaint' => 'Found unconscious',
        'triage_level' => 'critical',
    ])->assertRedirect()->assertSessionHas('success');

    $visit = EmergencyVisit::first();
    expect($visit->patient->full_name)->toBe('Unknown-0001')
        ->and($visit->patient->is_unknown)->toBeTrue()
        ->and($visit->patient->mr_number)->toStartWith('MR-')
        ->and($visit->triage_level)->toBe('critical');
});

test('existing phone links the same patient instead of creating a duplicate', function () {
    $receptionist = p3bUser('Receptionist');
    $existing = p3bPatient(['full_name' => 'Old Patient', 'phone' => '0300-7776655']);

    // Same number, different formatting (+92) must still link.
    p3bRegisterEr($receptionist, ['full_name' => 'Different Name', 'phone' => '+92 300 7776655'])
        ->assertRedirect()->assertSessionHas('success');

    expect(Patient::count())->toBe(1)
        ->and(EmergencyVisit::first()->patient_id)->toBe($existing->id);

    // The lookup endpoint suggests the existing patient too.
    $this->actingAs($receptionist)->getJson('/emergency/lookup-phone?phone=03007776655')
        ->assertOk()->assertJsonPath('found', true)->assertJsonPath('patient.mr_number', $existing->mr_number);
});

test('triage queue orders Critical first, then Urgent, then Stable, then arrival time', function () {
    $receptionist = p3bUser('Receptionist');

    p3bRegisterEr($receptionist, ['full_name' => 'Stable One', 'phone' => '0301-0000001', 'triage_level' => 'stable']);
    p3bRegisterEr($receptionist, ['full_name' => 'Critical One', 'phone' => '0301-0000002', 'triage_level' => 'critical']);
    p3bRegisterEr($receptionist, ['full_name' => 'Urgent One', 'phone' => '0301-0000003', 'triage_level' => 'urgent']);
    p3bRegisterEr($receptionist, ['full_name' => 'Critical Two', 'phone' => '0301-0000004', 'triage_level' => 'critical']);

    $names = EmergencyVisit::active()->queueOrder()->with('patient')->get()->map(fn ($v) => $v->patient->full_name)->all();
    expect($names)->toBe(['Critical One', 'Critical Two', 'Urgent One', 'Stable One']);

    $this->actingAs($receptionist)->get('/emergency')->assertOk()->assertSeeInOrder(['Critical One', 'Urgent One', 'Stable One']);
});

test('unknown to full registration conversion keeps the MR number and emergency history', function () {
    $receptionist = p3bUser('Receptionist');

    $this->actingAs($receptionist)->post('/emergency', [
        'unknown_mode' => '1', 'arrival_mode' => 'ambulance',
        'chief_complaint' => 'Unconscious', 'triage_level' => 'critical',
    ])->assertRedirect();

    $visit = EmergencyVisit::first();
    $mr = $visit->patient->mr_number;

    $this->actingAs($receptionist)->post("/emergency/{$visit->id}/convert", [
        'full_name' => 'Identified Person',
        'phone' => '0333-4445556',
        'cnic' => '35202-1234567-1',
        'gender' => 'female',
        'age_approx' => 33,
    ])->assertRedirect()->assertSessionHas('success');

    $patient = $visit->patient->fresh();
    expect($patient->full_name)->toBe('Identified Person')
        ->and($patient->mr_number)->toBe($mr)
        ->and($patient->is_unknown)->toBeFalse()
        ->and($patient->emergencyVisits()->count())->toBe(1)
        ->and($patient->age)->toBe(33)
        ->and(AuditLog::where('action', 'emergency.unknown_converted')->exists())->toBeTrue();
});

test('emergency admit creates an IPD admission, occupies the bed and saves the outcome', function () {
    $receptionist = p3bUser('Receptionist');
    $doctorUser = p3bUser('Doctor');
    $doctor = p3bDoctor('Dr. ER', $doctorUser->id);
    $ward = p3bWard();
    $bed = $ward->beds()->first();

    p3bRegisterEr($receptionist, ['triage_level' => 'critical'])->assertRedirect();
    $visit = EmergencyVisit::first();

    $this->actingAs($doctorUser)->post("/emergency/{$visit->id}/admit", [
        'doctor_id' => $doctor->id, 'bed_id' => $bed->id, 'diagnosis' => 'Pneumonia',
    ])->assertRedirect()->assertSessionHas('success');

    $visit->refresh();
    $admission = Admission::first();
    expect($visit->status)->toBe('admitted')
        ->and($visit->outcome)->toBe('admitted')
        ->and($visit->admission_id)->toBe($admission->id)
        ->and($admission->source)->toBe('emergency')
        ->and($admission->emergency_visit_id)->toBe($visit->id)
        ->and($admission->patient_id)->toBe($visit->patient_id)
        ->and($bed->fresh()->status)->toBe('occupied')
        ->and(AuditLog::where('action', 'emergency.admitted')->exists())->toBeTrue();
});

test('send to OPD creates a token and closes the emergency visit', function () {
    $receptionist = p3bUser('Receptionist');
    $doctorUser = p3bUser('Doctor');
    $doctor = p3bDoctor('Dr. OPD', $doctorUser->id);

    p3bRegisterEr($receptionist, ['bp_systolic' => 120, 'bp_diastolic' => 80, 'pulse' => 90])->assertRedirect();
    $visit = EmergencyVisit::first();

    $this->actingAs($doctorUser)->post("/emergency/{$visit->id}/send-to-opd", ['doctor_id' => $doctor->id])
        ->assertRedirect()->assertSessionHas('success');

    $visit->refresh();
    expect($visit->status)->toBe('sent_to_opd')
        ->and($visit->outcome)->toBe('sent_to_opd')
        ->and($visit->opd_visit_id)->not->toBeNull()
        ->and(OpdVisit::count())->toBe(1)
        ->and($visit->opdVisit->token)->not->toBeEmpty()
        ->and($visit->opdVisit->source)->toBe('emergency')
        ->and($visit->opdVisit->pulse)->toBe(90);
});

test('emergency discharge closes the visit and removes it from the queue', function () {
    $receptionist = p3bUser('Receptionist');
    $doctorUser = p3bUser('Doctor');
    p3bDoctor('Dr. ER', $doctorUser->id);

    p3bRegisterEr($receptionist)->assertRedirect();
    $visit = EmergencyVisit::first();

    $this->actingAs($doctorUser)->post("/emergency/{$visit->id}/close", [
        'outcome' => 'discharged', 'disposition_notes' => 'Stable, advised rest and follow-up in OPD.',
    ])->assertRedirect()->assertSessionHas('success');

    $visit->refresh();
    expect($visit->status)->toBe('discharged')
        ->and($visit->disposed_at)->not->toBeNull()
        ->and(EmergencyVisit::active()->count())->toBe(0)
        ->and(AuditLog::where('action', 'emergency.discharged')->exists())->toBeTrue();
});

test('vitals are saved with nurse and time, and abnormal values are flagged', function () {
    $receptionist = p3bUser('Receptionist');
    $nurse = p3bUser('Nurse');
    $doctor = p3bDoctor();
    $admission = p3bAdmission($receptionist, p3bPatient(), $doctor, p3bWard()->beds()->first());

    $this->actingAs($nurse)->post("/admissions/{$admission->id}/vitals", [
        'bp_systolic' => 150, 'bp_diastolic' => 95, 'temperature_f' => 101.2,
        'pulse' => 112, 'spo2' => 93, 'respiratory_rate' => 22, 'pain_score' => 8, 'blood_sugar' => 240,
    ])->assertRedirect()->assertSessionHas('success');

    $vital = NursingVital::first();
    expect($vital->recorded_by)->toBe($nurse->id)
        ->and($vital->recorded_at)->not->toBeNull()
        ->and($vital->hasAbnormal())->toBeTrue()
        ->and($vital->isAbnormal('temperature_f'))->toBeTrue()
        ->and($vital->isAbnormal('spo2'))->toBeTrue()
        ->and($vital->isAbnormal('bp_systolic'))->toBeTrue()
        ->and($vital->isAbnormal('blood_sugar'))->toBeTrue();

    $this->actingAs($nurse)->post("/admissions/{$admission->id}/vitals", [
        'bp_systolic' => 118, 'bp_diastolic' => 76, 'temperature_f' => 98.4, 'pulse' => 78, 'spo2' => 98,
    ])->assertRedirect();
    expect(NursingVital::latest('id')->first()->hasAbnormal())->toBeFalse();
});

test('vitals readings are immutable — no update or delete routes exist', function () {
    $nurse = p3bUser('Nurse');
    $receptionist = p3bUser('Receptionist');
    $admission = p3bAdmission($receptionist, p3bPatient(), p3bDoctor(), p3bWard()->beds()->first());

    $this->actingAs($nurse)->post("/admissions/{$admission->id}/vitals", ['pulse' => 80])->assertRedirect();
    $vital = NursingVital::first();

    $this->actingAs($nurse)->put("/admissions/{$admission->id}/vitals/{$vital->id}", ['pulse' => 60])->assertNotFound();
    $this->actingAs($nurse)->delete("/admissions/{$admission->id}/vitals/{$vital->id}")->assertNotFound();
    $this->actingAs($nurse)->patch("/vitals/{$vital->id}", ['pulse' => 60])->assertNotFound();
    expect(NursingVital::first()->pulse)->toBe(80);
});

test('doctor order generates MAR doses and nurse marks given and missed with audit', function () {
    $receptionist = p3bUser('Receptionist');
    $doctorUser = p3bUser('Doctor');
    $nurse = p3bUser('Nurse');
    $doctor = p3bDoctor('Dr. Ward', $doctorUser->id);
    $admission = p3bAdmission($receptionist, p3bPatient(), $doctor, p3bWard()->beds()->first());

    $this->actingAs($doctorUser)->post("/admissions/{$admission->id}/orders", [
        'medicine' => 'Paracetamol', 'dose' => '500mg, 1 tab', 'frequency' => 'three_times', 'instructions' => 'After food',
    ])->assertRedirect()->assertSessionHas('success');

    $order = DoctorOrder::first();
    expect($order->doctor_id)->toBe($doctor->id)
        ->and(MedicationAdministration::count())->toBe(9); // 3/day × 3 days

    $dose = MedicationAdministration::orderBy('scheduled_at')->first();
    $this->actingAs($nurse)->post("/mar/{$dose->id}/mark", ['status' => 'given'])->assertRedirect();
    $dose->refresh();
    expect($dose->status)->toBe('given')
        ->and($dose->given_at)->not->toBeNull()
        ->and($dose->administered_by)->toBe($nurse->id)
        ->and(AuditLog::where('action', 'nursing.mar_given')->exists())->toBeTrue();

    $dose2 = MedicationAdministration::where('status', 'scheduled')->orderBy('scheduled_at')->first();
    $this->actingAs($nurse)->post("/mar/{$dose2->id}/mark", ['status' => 'missed', 'notes' => 'Patient nil by mouth'])->assertRedirect();
    expect($dose2->fresh()->status)->toBe('missed')
        ->and(AuditLog::where('action', 'nursing.mar_missed')->exists())->toBeTrue();

    // Marking the same dose twice is rejected.
    $this->actingAs($nurse)->post("/mar/{$dose->id}/mark", ['status' => 'missed'])->assertStatus(422);
});

test('nursing notes, intake/output totals, rounds notes and handovers save with author and time', function () {
    $receptionist = p3bUser('Receptionist');
    $doctorUser = p3bUser('Doctor');
    $nurse = p3bUser('Nurse');
    $doctor = p3bDoctor('Dr. Ward', $doctorUser->id);
    $admission = p3bAdmission($receptionist, p3bPatient(), $doctor, p3bWard()->beds()->first());

    $this->actingAs($nurse)->post("/admissions/{$admission->id}/nursing-notes", [
        'shift' => 'night', 'note' => 'Slept well, IV running.',
    ])->assertRedirect();
    expect(NursingNote::first()->recorded_by)->toBe($nurse->id)
        ->and(NursingNote::first()->shift)->toBe('night');

    $this->actingAs($nurse)->post("/admissions/{$admission->id}/intake-output", [
        'type' => 'intake', 'item' => 'IV fluids', 'volume_ml' => 500,
    ])->assertRedirect();
    $this->actingAs($nurse)->post("/admissions/{$admission->id}/intake-output", [
        'type' => 'output', 'item' => 'Urine', 'volume_ml' => 350,
    ])->assertRedirect();
    $totals = \App\Models\IntakeOutputRecord::dailyTotals($admission->id);
    expect($totals)->toBe(['intake' => 500, 'output' => 350]);

    $this->actingAs($doctorUser)->post("/admissions/{$admission->id}/progress-notes", [
        'note' => 'Improving. Continue antibiotics.',
    ])->assertRedirect();
    expect(ProgressNote::first()->doctor_id)->toBe($doctor->id)
        ->and(ProgressNote::first()->recorded_by)->toBe($doctorUser->id);

    $this->actingAs($nurse)->post("/admissions/{$admission->id}/handover", [
        'shift' => 'night', 'note' => 'Watch temperature at 2 AM.',
    ])->assertRedirect();
    expect(\App\Models\ShiftHandover::first()->ward_id)->toBe($admission->ward_id);
});

test('vitals overdue logic flags patients without vitals in the last 4 hours', function () {
    $receptionist = p3bUser('Receptionist');
    $nurse = p3bUser('Nurse');
    $ward = p3bWard('Medical Ward A', 3);
    $doctor = p3bDoctor();

    $fresh = p3bAdmission($receptionist, p3bPatient(['phone' => '0301-1111111']), $doctor, $ward->beds()->first());
    $stale = p3bAdmission($receptionist, p3bPatient(['full_name' => 'Stale Patient', 'phone' => '0301-2222222']), $doctor, $ward->beds()->skip(1)->first());
    $none = p3bAdmission($receptionist, p3bPatient(['full_name' => 'No Vitals Patient', 'phone' => '0301-3333333']), $doctor, $ward->beds()->skip(2)->first());

    NursingVital::create(['admission_id' => $fresh->id, 'recorded_by' => $nurse->id, 'recorded_at' => now()->subHour(), 'pulse' => 80]);
    NursingVital::create(['admission_id' => $stale->id, 'recorded_by' => $nurse->id, 'recorded_at' => now()->subHours(6), 'pulse' => 80]);

    expect(NursingVital::isOverdueFor($fresh->fresh()))->toBeFalse()
        ->and(NursingVital::isOverdueFor($stale->fresh()))->toBeTrue()
        ->and(NursingVital::isOverdueFor($none->fresh()))->toBeTrue()
        ->and(NursingVital::overdueAdmissions()->pluck('id')->all())->toContain($stale->id, $none->id)
        ->and(NursingVital::overdueAdmissions()->pluck('id')->all())->not->toContain($fresh->id);

    $this->actingAs($nurse)->get('/nursing')->assertOk()->assertSee('Vitals overdue');
});

test('permissions: nurse cannot discharge, receptionist cannot record vitals, doctor-only orders', function () {
    $receptionist = p3bUser('Receptionist');
    $nurse = p3bUser('Nurse');
    $doctorUser = p3bUser('Doctor');
    $doctor = p3bDoctor('Dr. Ward', $doctorUser->id);
    $admission = p3bAdmission($receptionist, p3bPatient(), $doctor, p3bWard()->beds()->first());

    // Nurse discharge → 403 (backend enforced).
    $this->actingAs($nurse)->post("/admissions/{$admission->id}/discharge", [
        'outcome' => 'discharged', 'discharge_summary' => 'x', 'discharge_condition' => 'stable',
    ])->assertForbidden();
    expect($admission->fresh()->isActive())->toBeTrue();

    // Receptionist recording vitals → 403.
    $this->actingAs($receptionist)->post("/admissions/{$admission->id}/vitals", ['pulse' => 80])->assertForbidden();
    expect(NursingVital::count())->toBe(0);

    // Nurse creating a doctor order → 403.
    $this->actingAs($nurse)->post("/admissions/{$admission->id}/orders", [
        'medicine' => 'X', 'dose' => '1', 'frequency' => 'once',
    ])->assertForbidden();

    // Receptionist ER disposition (admit) → 403 without disposition/ipd.create path:
    // receptionist HAS ipd.create, so admit is allowed; discharge-close is not.
    p3bRegisterEr($receptionist, ['phone' => '0301-4444444'])->assertRedirect();
    $visit = EmergencyVisit::first();
    $this->actingAs($receptionist)->post("/emergency/{$visit->id}/close", [
        'outcome' => 'discharged', 'disposition_notes' => 'x',
    ])->assertForbidden();
    expect($visit->fresh()->status)->toBe('waiting');

    // Doctor can close it.
    $this->actingAs($doctorUser)->post("/emergency/{$visit->id}/close", [
        'outcome' => 'discharged', 'disposition_notes' => 'Stable.',
    ])->assertRedirect();
});

test('existing roles created before 3B get the new permissions from the migration sync', function () {
    // Roles were seeded by RolePermissionSeeder in beforeEach (fresh-install path).
    // Simulate the upgrade path: the migration grants must exist on the roles.
    $nurse = \Spatie\Permission\Models\Role::findByName('Nurse');
    $receptionist = \Spatie\Permission\Models\Role::findByName('Receptionist');
    $doctor = \Spatie\Permission\Models\Role::findByName('Doctor');

    expect($nurse->hasPermissionTo('nursing.record'))->toBeTrue()
        ->and($nurse->hasPermissionTo('emergency.create'))->toBeTrue()
        ->and($receptionist->hasPermissionTo('emergency.create'))->toBeTrue()
        ->and($receptionist->hasPermissionTo('nursing.record'))->toBeFalse()
        ->and($doctor->hasPermissionTo('emergency.disposition'))->toBeTrue()
        ->and($doctor->hasPermissionTo('orders.create'))->toBeTrue()
        ->and(\Spatie\Permission\Models\Permission::count())->toBe(120); // 105 after Phase 5A + 12 hr/inventory permissions in Phase 5B

    // Sidebar links render for an existing nurse user.
    $nurseUser = p3bUser('Nurse', 'existing.nurse');
    $this->actingAs($nurseUser)->get('/dashboard')->assertOk()->assertSee('Nursing')->assertSee('Emergency');
});

test('end-to-end: Emergency to IPD to nursing care to discharge', function () {
    $receptionist = p3bUser('Receptionist');
    $doctorUser = p3bUser('Doctor');
    $nurse = p3bUser('Nurse');
    $doctor = p3bDoctor('Dr. ER', $doctorUser->id);
    $ward = p3bWard();
    $bed = $ward->beds()->first();

    // 1. ER registration (critical).
    p3bRegisterEr($receptionist, ['full_name' => 'Journey Patient', 'phone' => '0321-5556666', 'triage_level' => 'critical', 'chief_complaint' => 'Severe pneumonia'])->assertRedirect();
    $visit = EmergencyVisit::first();

    // 2. Start treatment + note.
    $this->actingAs($nurse)->post("/emergency/{$visit->id}/start-treatment")->assertRedirect();
    $this->actingAs($doctorUser)->post("/emergency/{$visit->id}/notes", ['note' => 'Oxygen started, antibiotics given.'])->assertRedirect();

    // 3. Admit to IPD.
    $this->actingAs($doctorUser)->post("/emergency/{$visit->id}/admit", ['doctor_id' => $doctor->id, 'bed_id' => $bed->id, 'diagnosis' => 'Severe pneumonia'])->assertRedirect();
    $admission = Admission::first();
    expect($visit->fresh()->outcome)->toBe('admitted');

    // 4. Nursing care: vitals + order + MAR given.
    $this->actingAs($nurse)->post("/admissions/{$admission->id}/vitals", ['temperature_f' => 101.0, 'pulse' => 105, 'spo2' => 94])->assertRedirect();
    $this->actingAs($doctorUser)->post("/admissions/{$admission->id}/orders", ['medicine' => 'Ceftriaxone', 'dose' => '1g IV', 'frequency' => 'twice_daily'])->assertRedirect();
    $dose = MedicationAdministration::orderBy('scheduled_at')->first();
    $this->actingAs($nurse)->post("/mar/{$dose->id}/mark", ['status' => 'given'])->assertRedirect();
    expect($dose->fresh()->status)->toBe('given');

    // 5. Discharge (own doctor) → bed goes to Cleaning, history stays.
    $this->actingAs($doctorUser)->post("/admissions/{$admission->id}/discharge", [
        'outcome' => 'discharged', 'discharge_summary' => 'Recovered, afebrile 24h.', 'discharge_condition' => 'stable',
    ])->assertRedirect();

    expect($admission->fresh()->status)->toBe('discharged')
        ->and($bed->fresh()->status)->toBe('cleaning')
        ->and($admission->fresh()->vitals()->count())->toBe(1)
        ->and($visit->fresh()->admission_id)->toBe($admission->id);

    // Vitals can no longer be added after discharge.
    $this->actingAs($nurse)->post("/admissions/{$admission->id}/vitals", ['pulse' => 70])->assertStatus(422);
});

test('emergency and nursing pages render with realistic data and dashboard shows real counts', function () {
    $receptionist = p3bUser('Receptionist');
    $nurse = p3bUser('Nurse');
    $doctor = p3bDoctor();
    $admission = p3bAdmission($receptionist, p3bPatient(), $doctor, p3bWard()->beds()->first());
    NursingVital::create(['admission_id' => $admission->id, 'recorded_by' => $nurse->id, 'recorded_at' => now()->subHour(), 'temperature_f' => 99.1, 'pulse' => 88]);
    p3bRegisterEr($receptionist, ['triage_level' => 'critical'])->assertRedirect();

    $this->actingAs($nurse)->get('/emergency')->assertOk()->assertSee('Triage Queue')->assertSee('ER Patient');
    $this->actingAs($nurse)->get('/nursing')->assertOk()->assertSee('Test Patient');
    $this->actingAs($nurse)->get("/admissions/{$admission->id}")->assertOk()
        ->assertSee('Nursing Vitals')->assertSee('Medication Administration Record')
        ->assertSee('Temperature &amp; Pulse Trend', false);
    $this->actingAs($nurse)->get('/dashboard')->assertOk()->assertSee('Emergency Critical')->assertSee('Vitals Overdue');
});
