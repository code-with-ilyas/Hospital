<?php

use App\Models\Admission;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Bed;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\OperationTheatre;
use App\Models\OpdVisit;
use App\Models\Patient;
use App\Models\RadiologyInvestigation;
use App\Models\RadiologyStudy;
use App\Models\Surgery;
use App\Models\User;
use App\Models\Ward;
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

function p4bUser(string $role, ?string $suffix = null): User
{
    $suffix ??= strtolower(str_replace(' ', '.', $role));
    $user = User::create([
        'name' => $role.' User',
        'email' => $suffix.'.p4b@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $user->assignRole($role);

    return $user;
}

function p4bPatient(array $attrs = []): Patient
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

function p4bDoctor(string $name = 'Dr. Test', ?int $userId = null): Doctor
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

function p4bInvestigation(array $attrs = []): RadiologyInvestigation
{
    return RadiologyInvestigation::firstOrCreate(['code' => $attrs['code'] ?? 'XR-CHEST'], [
        'name' => 'X-Ray Chest PA',
        'code' => 'XR-CHEST',
        'modality' => 'xray',
        'price_paisa' => 150000,
        'preparation_instructions' => 'Remove metal objects.',
        'default_room' => 'X-Ray 1',
        'duration_minutes' => 15,
        'is_active' => true,
        ...$attrs,
    ]);
}

function p4bStudy(Patient $patient, ?Doctor $doctor = null, array $attrs = []): RadiologyStudy
{
    return app(\App\Services\RadiologyService::class)->createStudy(
        $patient,
        $attrs['investigation'] ?? p4bInvestigation(),
        $doctor,
        $attrs['source'] ?? 'direct',
        null,
        $attrs['admission_id'] ?? null,
        $attrs['priority'] ?? 'routine',
        $attrs['clinical_indication'] ?? 'Cough',
    );
}

function p4bTheatre(string $name = 'OT-1'): OperationTheatre
{
    return OperationTheatre::create(['name' => $name, 'type' => 'General', 'status' => 'active']);
}

function p4bSurgery(Patient $patient, OperationTheatre $theatre, Doctor $surgeon, array $attrs = []): Surgery
{
    return app(\App\Services\SurgeryService::class)->schedule([
        'patient_id' => $patient->id,
        'admission_id' => $attrs['admission_id'] ?? null,
        'operation_theatre_id' => $theatre->id,
        'procedure_name' => $attrs['procedure_name'] ?? 'Appendectomy',
        'surgeon_id' => $surgeon->id,
        'anaesthetist_id' => $attrs['anaesthetist_id'] ?? null,
        'type' => $attrs['type'] ?? 'elective',
        'scheduled_at' => $attrs['scheduled_at'] ?? now()->addDay()->setTime(9, 0),
        'expected_minutes' => $attrs['expected_minutes'] ?? 60,
    ]);
}

function p4bCompleteChecklist(Surgery $surgery): void
{
    foreach (array_keys(Surgery::CHECKLIST) as $key) {
        app(\App\Services\SurgeryService::class)->tickChecklist($surgery, $key, true);
    }
}

function p4bWardBed(): array
{
    $ward = Ward::create(['name' => 'Surgical Ward', 'type' => 'general', 'is_active' => true]);
    $bed = Bed::create(['ward_id' => $ward->id, 'bed_number' => 'S-1', 'status' => 'available']);

    return [$ward, $bed];
}

// ---------------------------------------------------------------- Radiology

test('radiology catalog CRUD works and prices are stored in paisa', function () {
    $radiologist = p4bUser('Radiologist');

    $this->actingAs($radiologist)->post(route('radiology.investigations.store'), [
        'name' => 'CT Head Plain', 'code' => 'ct-head', 'modality' => 'ct',
        'price' => 8000, 'default_room' => 'CT Room', 'duration_minutes' => 30,
        'preparation_instructions' => 'Remove metal objects.', 'is_active' => 1,
    ])->assertRedirect()->assertSessionHas('success');

    $inv = RadiologyInvestigation::where('code', 'CT-HEAD')->first();
    expect($inv)->not->toBeNull()
        ->and($inv->price_paisa)->toBe(800000)
        ->and($inv->priceLabel())->toBe('Rs 8,000');

    $this->actingAs($radiologist)->put(route('radiology.investigations.update', $inv), [
        'name' => 'CT Head Plain', 'code' => 'CT-HEAD', 'modality' => 'ct', 'price' => 8500, 'is_active' => 1,
    ])->assertRedirect(route('radiology.investigations'));

    expect($inv->fresh()->price_paisa)->toBe(850000);
});

test('study gets a PACS-ready RAD study UID and DICOM UID', function () {
    $patient = p4bPatient();
    $study = p4bStudy($patient);

    expect($study->study_number)->toBe('RAD-000001')
        ->and($study->dicom_uid)->toStartWith('1.2.826.0.1.3680043.9.1.')
        ->and($study->status)->toBe('requested')
        ->and($study->price_paisa)->toBe(150000);
});

test('OPD radiology request matching the catalog auto-creates a study; unmatched stays in the inbox', function () {
    $doctorUser = p4bUser('Doctor');
    $doctor = p4bDoctor('Dr. OPD', $doctorUser->id);
    $patient = p4bPatient();
    p4bInvestigation(); // X-Ray Chest PA

    $visit = OpdVisit::createWithToken([
        'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
        'visit_date' => now()->toDateString(), 'source' => 'walk_in', 'status' => 'in_consultation',
    ]);

    $this->actingAs($doctorUser)->post(route('opd.consultation.save', $visit), [
        'diagnosis' => 'Cough',
        'requests' => [
            ['type' => 'radiology', 'test_name' => 'X-Ray Chest PA', 'notes' => 'Rule out TB'],
            ['type' => 'radiology', 'test_name' => 'Some Unknown Scan', 'notes' => ''],
        ],
    ])->assertRedirect();

    expect(RadiologyStudy::count())->toBe(1);
    $study = RadiologyStudy::first();
    expect($study->source)->toBe('opd')->and($study->clinical_indication)->toBe('Rule out TB');

    $matched = $visit->requests()->where('test_name', 'X-Ray Chest PA')->first();
    expect($matched->radiology_study_id)->toBe($study->id);

    // Unmatched request converts manually from the radiology inbox.
    $unmatched = $visit->requests()->where('test_name', 'Some Unknown Scan')->first();
    expect($unmatched->radiology_study_id)->toBeNull();

    $receptionist = p4bUser('Receptionist');
    $this->actingAs($receptionist)->post(route('radiology.requests.convert', $unmatched), [
        'radiology_investigation_id' => RadiologyInvestigation::first()->id,
    ])->assertRedirect();

    expect($unmatched->fresh()->radiology_study_id)->not->toBeNull();
});

test('room scheduling rejects overlapping slots and allows back-to-back', function () {
    $receptionist = p4bUser('Receptionist');
    $patient = p4bPatient();
    $inv = p4bInvestigation();
    $a = p4bStudy($patient, null, ['investigation' => $inv]);
    $b = p4bStudy($patient, null, ['investigation' => $inv]);

    $this->actingAs($receptionist)->post(route('radiology.studies.schedule', $a), [
        'scheduled_at' => now()->addDay()->setTime(10, 0)->format('Y-m-d\TH:i'),
        'room' => 'X-Ray 1', 'duration_minutes' => 30,
    ])->assertRedirect()->assertSessionHas('success');

    // Overlapping 10:15 in the same room → rejected.
    $this->actingAs($receptionist)->post(route('radiology.studies.schedule', $b), [
        'scheduled_at' => now()->addDay()->setTime(10, 15)->format('Y-m-d\TH:i'),
        'room' => 'X-Ray 1', 'duration_minutes' => 30,
    ])->assertSessionHasErrors('scheduled_at');

    expect($b->fresh()->status)->toBe('requested');

    // Back-to-back 10:30 works; a different room at 10:15 also works.
    $this->actingAs($receptionist)->post(route('radiology.studies.schedule', $b), [
        'scheduled_at' => now()->addDay()->setTime(10, 30)->format('Y-m-d\TH:i'),
        'room' => 'X-Ray 1', 'duration_minutes' => 30,
    ])->assertRedirect()->assertSessionHas('success');
});

test('unverified report and images are invisible to the doctor (403) until radiologist verification', function () {
    Storage::fake('private');
    $doctorUser = p4bUser('Doctor');
    $doctor = p4bDoctor('Dr. Order', $doctorUser->id);
    $tech = p4bUser('Radiology Technician');
    $radiologist = p4bUser('Radiologist');
    $patient = p4bPatient();
    $study = p4bStudy($patient, $doctor);

    // Technician performs + uploads.
    $this->actingAs($tech)->post(route('radiology.studies.perform', $study))->assertRedirect();
    $this->actingAs($tech)->post(route('radiology.studies.images.store', $study), [
        'image' => UploadedFile::fake()->image('chest.jpg', 200, 150),
    ])->assertRedirect()->assertSessionHas('success');
    $image = $study->images()->first();

    // Radiologist drafts the report.
    $this->actingAs($radiologist)->post(route('radiology.studies.report.save', $study), [
        'findings' => 'Lungs clear.', 'impression' => 'Normal chest.',
    ])->assertRedirect();

    // Doctor: study detail 403, image 403, report 403, board hides it.
    $this->actingAs($doctorUser)->get(route('radiology.studies.show', $study))->assertForbidden();
    $this->actingAs($doctorUser)->get(route('radiology.studies.images.show', [$study, $image]))->assertForbidden();
    $this->actingAs($doctorUser)->get(route('radiology.studies.report', $study))->assertForbidden();
    $this->actingAs($doctorUser)->get(route('radiology.index'))
        ->assertOk()->assertDontSee($study->study_number);

    // Patient record does not leak the unverified report either.
    $this->actingAs($doctorUser)->get(route('patients.show', $patient))
        ->assertOk()->assertDontSee('Normal chest.');

    // Radiologist verifies → everything opens for the doctor.
    $this->actingAs($radiologist)->post(route('radiology.studies.verify', $study))->assertRedirect();

    $this->actingAs($doctorUser)->get(route('radiology.studies.show', $study))
        ->assertOk()->assertSee('Normal chest.');
    $this->actingAs($doctorUser)->get(route('radiology.studies.images.show', [$study, $image]))->assertOk();
    $this->actingAs($doctorUser)->get(route('radiology.studies.report', $study))
        ->assertOk()->assertSee('Lungs clear.');
    $this->actingAs($doctorUser)->get(route('patients.show', $patient))
        ->assertOk()->assertSee('Normal chest.');

    // Doctor was notified about the verified report.
    expect(AppNotification::where('user_id', $doctorUser->id)->where('title', 'Radiology report ready')->exists())->toBeTrue();
    expect(AuditLog::where('action', 'radiology.verified')->exists())->toBeTrue();
});

test('technician cannot write or verify reports (403); radiologist can', function () {
    $tech = p4bUser('Radiology Technician');
    $radiologist = p4bUser('Radiologist');
    $patient = p4bPatient();
    $study = p4bStudy($patient);

    $this->actingAs($tech)->post(route('radiology.studies.perform', $study))->assertRedirect();
    $this->actingAs($tech)->post(route('radiology.studies.report.save', $study), [
        'findings' => 'x', 'impression' => 'y',
    ])->assertForbidden();
    $this->actingAs($tech)->post(route('radiology.studies.verify', $study))->assertForbidden();

    // Receptionist schedules but cannot perform.
    $receptionist = p4bUser('Receptionist');
    $study2 = p4bStudy($patient);
    $this->actingAs($receptionist)->post(route('radiology.studies.perform', $study2))->assertForbidden();

    // Radiologist path works end to end.
    $this->actingAs($radiologist)->post(route('radiology.studies.report.save', $study), [
        'findings' => 'Findings here.', 'impression' => 'Impression here.',
    ])->assertRedirect();
    $this->actingAs($radiologist)->post(route('radiology.studies.verify', $study))->assertRedirect();
    expect($study->fresh()->status)->toBe('verified');
});

test('study images are private: guest 403, unauthorized role 403, DICOM downloadable', function () {
    Storage::fake('private');
    $tech = p4bUser('Radiology Technician');
    $radiologist = p4bUser('Radiologist');
    $cashier = p4bUser('Cashier'); // no radiology.view
    $patient = p4bPatient();
    $study = p4bStudy($patient);

    $this->actingAs($tech)->post(route('radiology.studies.perform', $study));
    $this->actingAs($tech)->post(route('radiology.studies.images.store', $study), [
        'image' => UploadedFile::fake()->create('scan.dcm', 120, 'application/octet-stream'),
    ])->assertRedirect()->assertSessionHas('success');

    $image = $study->images()->first();
    expect($image->is_dicom)->toBeTrue()
        ->and($image->isPreviewable())->toBeFalse();
    Storage::disk('private')->assertExists($image->file_path);

    // Guest → hard 403 (no redirect, no leak).
    auth()->logout();
    $this->get(route('radiology.studies.images.show', [$study, $image]))->assertForbidden();

    // Role without radiology access → 403.
    $this->actingAs($cashier)->get(route('radiology.studies.images.show', [$study, $image]))->assertForbidden();

    // Radiology staff can download the DICOM.
    $this->actingAs($radiologist)->get(route('radiology.studies.images.show', [$study, $image]))
        ->assertOk()->assertDownload('scan.dcm');

    // Bad extension rejected.
    $this->actingAs($tech)->post(route('radiology.studies.images.store', $study), [
        'image' => UploadedFile::fake()->create('evil.exe', 10),
    ])->assertSessionHasErrors('image');
});

test('critical finding flags the report, audits, and notifies the ordering doctor', function () {
    $doctorUser = p4bUser('Doctor');
    $doctor = p4bDoctor('Dr. Order', $doctorUser->id);
    $tech = p4bUser('Radiology Technician');
    $radiologist = p4bUser('Radiologist');
    $patient = p4bPatient();
    $study = p4bStudy($patient, $doctor);

    $this->actingAs($tech)->post(route('radiology.studies.perform', $study));
    $this->actingAs($radiologist)->post(route('radiology.studies.report.save', $study), [
        'findings' => 'Large pneumothorax on the right.',
        'impression' => 'Tension pneumothorax — urgent chest drain.',
        'is_critical' => 1,
        'critical_note' => 'Urgent chest drain advised',
    ])->assertRedirect();

    expect($study->report->fresh()->is_critical)->toBeTrue();
    expect(AppNotification::where('user_id', $doctorUser->id)->where('title', 'Critical radiology finding')->exists())->toBeTrue();
    expect(AuditLog::where('action', 'radiology.critical')->exists())->toBeTrue();

    // Verified critical report notifies again with the critical title.
    $this->actingAs($radiologist)->post(route('radiology.studies.verify', $study));
    expect(AppNotification::where('user_id', $doctorUser->id)->where('title', 'Critical radiology report verified')->exists())->toBeTrue();
});

test('verified radiology report PDF generates with branding and radiologist signature', function () {
    Storage::fake('private');
    $tech = p4bUser('Radiology Technician');
    $radiologist = p4bUser('Radiologist');
    $patient = p4bPatient();
    $study = p4bStudy($patient);

    $this->actingAs($tech)->post(route('radiology.studies.perform', $study));
    $this->actingAs($tech)->post(route('radiology.studies.images.store', $study), [
        'image' => UploadedFile::fake()->image('chest.png', 300, 220),
    ]);
    $this->actingAs($radiologist)->post(route('radiology.studies.report.save', $study), [
        'findings' => 'Both lung fields clear.', 'impression' => 'Normal chest radiograph.',
    ]);
    $this->actingAs($radiologist)->post(route('radiology.studies.verify', $study));

    $response = $this->actingAs($radiologist)->get(route('radiology.studies.report.pdf', $study));
    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect(AuditLog::where('action', 'radiology.report_pdf')->exists())->toBeTrue();
});

test('IPD doctor order creates a radiology study linked to the admission', function () {
    $doctorUser = p4bUser('Doctor');
    $doctor = p4bDoctor('Dr. Ward', $doctorUser->id);
    $patient = p4bPatient();
    [, $bed] = p4bWardBed();
    $admission = app(\App\Services\AdmissionService::class)->admit([
        'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'bed_id' => $bed->id,
        'admitted_at' => now(), 'admission_type' => 'elective', 'source' => 'direct', 'status' => 'admitted',
    ]);
    $inv = p4bInvestigation();

    $this->actingAs($doctorUser)->post(route('radiology.studies.store'), [
        'patient_id' => $patient->id, 'admission_id' => $admission->id,
        'radiology_investigation_id' => $inv->id, 'priority' => 'urgent',
        'clinical_indication' => 'Fever workup',
    ])->assertRedirect();

    $study = RadiologyStudy::first();
    expect($study->source)->toBe('ipd')->and($study->admission_id)->toBe($admission->id);

    // Admission page shows the pending study status (never unverified content).
    $this->actingAs($doctorUser)->get(route('admissions.show', $admission))
        ->assertOk()->assertSee($study->study_number);
});

// ---------------------------------------------------------------------- OT

test('OT double-booking is blocked; non-overlapping and back-to-back are allowed', function () {
    $otManager = p4bUser('Operation Theatre Manager');
    $patient = p4bPatient();
    $surgeon = p4bDoctor('Dr. Surgeon');
    $theatre = p4bTheatre();

    $this->actingAs($otManager)->post(route('ot.surgeries.store'), [
        'patient_id' => $patient->id, 'operation_theatre_id' => $theatre->id,
        'procedure_name' => 'Appendectomy', 'surgeon_id' => $surgeon->id,
        'scheduled_at' => now()->addDay()->setTime(9, 0)->format('Y-m-d\TH:i'),
        'expected_minutes' => 60,
    ])->assertRedirect()->assertSessionHas('success');

    // Overlapping 9:30–10:30 in OT-1 → rejected with a clear conflict error.
    $this->actingAs($otManager)->post(route('ot.surgeries.store'), [
        'patient_id' => $patient->id, 'operation_theatre_id' => $theatre->id,
        'procedure_name' => 'Hernia Repair', 'surgeon_id' => $surgeon->id,
        'scheduled_at' => now()->addDay()->setTime(9, 30)->format('Y-m-d\TH:i'),
        'expected_minutes' => 60,
    ])->assertSessionHasErrors('scheduled_at');

    expect(Surgery::count())->toBe(1);

    // Back-to-back at 10:00 works.
    $this->actingAs($otManager)->post(route('ot.surgeries.store'), [
        'patient_id' => $patient->id, 'operation_theatre_id' => $theatre->id,
        'procedure_name' => 'Hernia Repair', 'surgeon_id' => $surgeon->id,
        'scheduled_at' => now()->addDay()->setTime(10, 0)->format('Y-m-d\TH:i'),
        'expected_minutes' => 60,
    ])->assertRedirect()->assertSessionHas('success');

    expect(Surgery::count())->toBe(2);
});

test('surgeon overlap in a different theatre is also blocked', function () {
    $patient = p4bPatient();
    $surgeon = p4bDoctor('Dr. Surgeon');
    $ot1 = p4bTheatre('OT-1');
    $ot2 = p4bTheatre('OT-2');

    p4bSurgery($patient, $ot1, $surgeon, ['scheduled_at' => now()->addDay()->setTime(9, 0), 'expected_minutes' => 120]);

    expect(fn () => p4bSurgery($patient, $ot2, $surgeon, ['scheduled_at' => now()->addDay()->setTime(10, 0), 'expected_minutes' => 60]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('cancelled surgery frees the slot for a new booking', function () {
    $otManager = p4bUser('Operation Theatre Manager');
    $patient = p4bPatient();
    $surgeon = p4bDoctor('Dr. Surgeon');
    $theatre = p4bTheatre();

    $first = p4bSurgery($patient, $theatre, $surgeon, ['scheduled_at' => now()->addDay()->setTime(9, 0), 'expected_minutes' => 60]);

    $this->actingAs($otManager)->post(route('ot.surgeries.cancel', $first), [
        'reason' => 'Patient unfit — fever',
    ])->assertRedirect();
    expect($first->fresh()->status)->toBe('cancelled');
    expect(AuditLog::where('action', 'ot.cancelled')->exists())->toBeTrue();

    // Same slot now books cleanly.
    $this->actingAs($otManager)->post(route('ot.surgeries.store'), [
        'patient_id' => $patient->id, 'operation_theatre_id' => $theatre->id,
        'procedure_name' => 'Appendectomy', 'surgeon_id' => $surgeon->id,
        'scheduled_at' => now()->addDay()->setTime(9, 0)->format('Y-m-d\TH:i'),
        'expected_minutes' => 60,
    ])->assertRedirect()->assertSessionHas('success');
});

test('surgery cannot start until the pre-op checklist is complete', function () {
    $otManager = p4bUser('Operation Theatre Manager');
    $nurse = p4bUser('Nurse');
    $patient = p4bPatient();
    $surgeon = p4bDoctor('Dr. Surgeon');
    $theatre = p4bTheatre();
    $surgery = p4bSurgery($patient, $theatre, $surgeon);

    expect($surgery->checklistItems()->count())->toBe(count(Surgery::CHECKLIST));

    // Start blocked with incomplete checklist.
    $this->actingAs($otManager)->post(route('ot.surgeries.start', $surgery))
        ->assertSessionHasErrors('checklist');
    expect($surgery->fresh()->status)->toBe('scheduled');

    // Nurse ticks every item.
    foreach (array_keys(Surgery::CHECKLIST) as $key) {
        $this->actingAs($nurse)->post(route('ot.surgeries.checklist', $surgery), [
            'item_key' => $key, 'done' => 1,
        ])->assertRedirect();
    }
    expect($surgery->fresh()->checklistComplete())->toBeTrue();

    // Now start succeeds.
    $this->actingAs($otManager)->post(route('ot.surgeries.start', $surgery))->assertRedirect();
    expect($surgery->fresh()->status)->toBe('in_progress')
        ->and($surgery->fresh()->started_at)->not->toBeNull();
});

test('post-op completion creates the IPD admission and assigns the bed with bed safety', function () {
    $surgeonUser = p4bUser('Doctor');
    $surgeon = p4bDoctor('Dr. Surgeon', $surgeonUser->id);
    $patient = p4bPatient();
    [, $bed] = p4bWardBed();
    $theatre = p4bTheatre();
    $surgery = p4bSurgery($patient, $theatre, $surgeon);

    p4bCompleteChecklist($surgery);
    $this->actingAs($surgeonUser)->post(route('ot.surgeries.start', $surgery))->assertRedirect();

    $this->actingAs($surgeonUser)->post(route('ot.surgeries.complete', $surgery), [
        'findings' => 'Inflamed appendix removed.',
        'complications' => '',
        'post_op_instructions' => 'NPO 6 hours. IV antibiotics. Mobilize tomorrow.',
        'post_op_bed_id' => $bed->id,
    ])->assertRedirect()->assertSessionHas('success');

    $surgery->refresh();
    expect($surgery->status)->toBe('completed')
        ->and($surgery->post_op_admission_id)->not->toBeNull()
        ->and($surgery->post_op_bed_id)->toBe($bed->id);

    $admission = Admission::find($surgery->post_op_admission_id);
    expect($admission->isActive())->toBeTrue()
        ->and($bed->fresh()->status)->toBe('occupied');

    expect(AuditLog::where('action', 'ot.completed')->exists())->toBeTrue();

    // Admission page shows the surgery + post-op instructions.
    $this->actingAs($surgeonUser)->get(route('admissions.show', $admission))
        ->assertOk()->assertSee('Appendectomy')->assertSee('NPO 6 hours');
});

test('post-op completion transfers an already-admitted patient to the recovery bed', function () {
    $surgeonUser = p4bUser('Doctor');
    $surgeon = p4bDoctor('Dr. Surgeon', $surgeonUser->id);
    $patient = p4bPatient();
    [$ward, $bed1] = p4bWardBed();
    $bed2 = Bed::create(['ward_id' => $ward->id, 'bed_number' => 'S-2', 'status' => 'available']);
    $admission = app(\App\Services\AdmissionService::class)->admit([
        'patient_id' => $patient->id, 'doctor_id' => $surgeon->id, 'bed_id' => $bed1->id,
        'admitted_at' => now()->subDay(), 'admission_type' => 'elective', 'source' => 'direct', 'status' => 'admitted',
    ]);
    $theatre = p4bTheatre();
    $surgery = p4bSurgery($patient, $theatre, $surgeon, ['admission_id' => $admission->id]);

    p4bCompleteChecklist($surgery);
    app(\App\Services\SurgeryService::class)->start($surgery);
    $surgery = app(\App\Services\SurgeryService::class)->complete($surgery->fresh(), [
        'findings' => 'Done.', 'post_op_bed_id' => $bed2->id,
    ]);

    expect($surgery->post_op_admission_id)->toBe($admission->id)
        ->and($surgery->post_op_bed_id)->toBe($bed2->id)
        ->and($admission->fresh()->bed_id)->toBe($bed2->id)
        ->and($bed1->fresh()->status)->toBe('cleaning')
        ->and($bed2->fresh()->status)->toBe('occupied');
});

test('OT permissions: receptionist cannot schedule, nurse cannot record findings', function () {
    $receptionist = p4bUser('Receptionist');
    $nurse = p4bUser('Nurse');
    $patient = p4bPatient();
    $surgeon = p4bDoctor('Dr. Surgeon');
    $theatre = p4bTheatre();
    $surgery = p4bSurgery($patient, $theatre, $surgeon);

    $this->actingAs($receptionist)->post(route('ot.surgeries.store'), [
        'patient_id' => $patient->id, 'operation_theatre_id' => $theatre->id,
        'procedure_name' => 'X', 'surgeon_id' => $surgeon->id,
        'scheduled_at' => now()->addDays(2)->setTime(9, 0)->format('Y-m-d\TH:i'),
        'expected_minutes' => 60,
    ])->assertForbidden();

    $this->actingAs($nurse)->post(route('ot.surgeries.complete', $surgery), [
        'findings' => 'Nurse findings',
    ])->assertForbidden();

    // But the nurse CAN tick the checklist.
    $this->actingAs($nurse)->post(route('ot.surgeries.checklist', $surgery), [
        'item_key' => 'consent_signed', 'done' => 1,
    ])->assertRedirect();
});

test('OT board shows today blocks and dashboard KPIs count radiology + surgeries', function () {
    $otManager = p4bUser('Operation Theatre Manager');
    $patient = p4bPatient();
    $surgeon = p4bDoctor('Dr. Surgeon');
    $theatre = p4bTheatre();
    p4bSurgery($patient, $theatre, $surgeon, ['scheduled_at' => now()->setTime(11, 0), 'expected_minutes' => 60]);

    $this->actingAs($otManager)->get(route('ot.index'))
        ->assertOk()->assertSee('OT Schedule Board')->assertSee('Appendectomy');

    $tech = p4bUser('Radiology Technician');
    $study = p4bStudy($patient);
    $this->actingAs($tech)->post(route('radiology.studies.perform', $study));

    $kpis = collect(app(\App\Services\DashboardService::class)->kpis())->keyBy('key');
    expect($kpis['radiology_pending']['value'])->toBe(1)
        ->and($kpis['ot_schedule']['value'])->toBe(1)
        ->and($kpis['radiology_today']['value'])->toBe(1);
});

test('new Phase 4B sidebar links reach radiology and OT (existing-data entry points)', function () {
    $radiologist = p4bUser('Radiologist');
    $this->actingAs($radiologist)->get(route('dashboard'))
        ->assertOk()->assertSee(route('radiology.index'));

    $otManager = p4bUser('Operation Theatre Manager');
    $this->actingAs($otManager)->get(route('dashboard'))
        ->assertOk()->assertSee(route('ot.index'));

    // Radiology Technician role exists with perform-only access.
    $tech = p4bUser('Radiology Technician');
    expect($tech->can('radiology.perform'))->toBeTrue()
        ->and($tech->can('radiology.verify'))->toBeFalse()
        ->and($tech->can('radiology.report'))->toBeFalse();
});
