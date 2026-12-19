<?php

use App\Models\Doctor;
use App\Models\DoctorAttendance;
use App\Models\DoctorLeave;
use App\Models\DoctorSchedule;
use App\Models\Patient;
use App\Models\User;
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

function p2aUser(string $role, array $attrs = []): User
{
    $user = User::create([
        'name' => $role.' User',
        'email' => strtolower(str_replace(' ', '.', $role)).'.p2a@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
        ...$attrs,
    ]);
    $user->assignRole($role);

    return $user;
}

function p2aPatient(array $attrs = []): Patient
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

test('MR numbers are auto-generated, sequential and unique', function () {
    $a = p2aPatient(['full_name' => 'First']);
    $b = p2aPatient(['full_name' => 'Second']);
    $c = p2aPatient(['full_name' => 'Third']);

    expect($a->mr_number)->toBe('MR-000001')
        ->and($b->mr_number)->toBe('MR-000002')
        ->and($c->mr_number)->toBe('MR-000003');

    // Soft-deleted numbers are never reused.
    $b->delete();
    $d = p2aPatient(['full_name' => 'Fourth']);
    expect($d->mr_number)->toBe('MR-000004');
});

test('patient age is computed from date of birth', function () {
    $patient = p2aPatient(['date_of_birth' => now()->subYears(30)->toDateString()]);

    expect($patient->age)->toBe(30)->and($patient->age_label)->toBe('30 years');
});

test('duplicate CNIC is rejected and CNIC format is validated', function () {
    $receptionist = p2aUser('Receptionist');
    p2aPatient(['cnic' => '35202-1234567-1']);

    $this->actingAs($receptionist)->post('/patients', [
        'full_name' => 'Duplicate CNIC', 'gender' => 'female', 'phone' => '0321-0000000',
        'cnic' => '35202-1234567-1',
    ])->assertSessionHasErrors('cnic');

    $this->actingAs($receptionist)->post('/patients', [
        'full_name' => 'Bad CNIC', 'gender' => 'female', 'phone' => '0321-0000000',
        'cnic' => '12345',
    ])->assertSessionHasErrors('cnic');

    expect(Patient::count())->toBe(1);
});

test('live search finds patients by MR, phone and CNIC', function () {
    $receptionist = p2aUser('Receptionist');
    $patient = p2aPatient(['full_name' => 'Searchable Person', 'phone' => '0333-7654321', 'cnic' => '35202-9999999-9']);

    foreach (['MR-000001', '7654321', '9999999', 'Searchable'] as $term) {
        $response = $this->actingAs($receptionist)->getJson('/patients/search?q='.urlencode($term))->assertOk();
        expect(collect($response->json('results'))->pluck('mr_number'))->toContain($patient->mr_number);
    }

    $this->actingAs($receptionist)->get('/patients?search=7654321')->assertOk()->assertSee('Searchable Person');
});

test('registration card PDF generates with PDF content type', function () {
    $receptionist = p2aUser('Receptionist');
    $patient = p2aPatient();

    $response = $this->actingAs($receptionist)->get("/patients/{$patient->id}/card/pdf");
    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');

    $this->actingAs($receptionist)->get("/patients/{$patient->id}/card")
        ->assertOk()->assertSee($patient->mr_number)->assertSee('Patient Registration Card');
});

test('patient documents are private: authorized download works, guest and unauthorized roles are blocked', function () {
    Storage::fake('private');
    $receptionist = p2aUser('Receptionist');
    $patient = p2aPatient();

    $this->actingAs($receptionist)->post("/patients/{$patient->id}/documents", [
        'title' => 'CNIC Copy',
        'file' => UploadedFile::fake()->create('cnic.pdf', 120, 'application/pdf'),
    ])->assertRedirect()->assertSessionHas('success');

    $document = $patient->documents()->first();
    expect($document)->not->toBeNull();
    Storage::disk('private')->assertExists($document->file_path);
    // Never stored on the public disk / public URL space.
    expect($document->file_path)->not->toStartWith('public');

    $url = "/patients/{$patient->id}/documents/{$document->id}/download";

    // Authorized role (patients.view) can download.
    $this->actingAs($receptionist)->get($url)->assertOk();

    // Guest is redirected to login.
    auth()->logout();
    $this->get($url)->assertRedirect(route('login'));

    // Role without patients.view (HR Manager) is forbidden.
    $hr = p2aUser('HR Manager');
    $this->actingAs($hr)->get($url)->assertForbidden();
});

test('document upload rejects disallowed file types', function () {
    Storage::fake('private');
    $receptionist = p2aUser('Receptionist');
    $patient = p2aPatient();

    $this->actingAs($receptionist)->post("/patients/{$patient->id}/documents", [
        'title' => 'Bad file',
        'file' => UploadedFile::fake()->create('evil.exe', 10, 'application/octet-stream'),
    ])->assertSessionHasErrors('file');

    expect($patient->documents()->count())->toBe(0);
});

test('receptionist can register patients, pharmacist cannot', function () {
    $receptionist = p2aUser('Receptionist');
    $pharmacist = p2aUser('Pharmacist');

    $this->actingAs($receptionist)->post('/patients', [
        'full_name' => 'Reception Patient', 'gender' => 'female', 'phone' => '0345-1112223',
    ])->assertRedirect()->assertSessionHas('success');

    expect(Patient::where('full_name', 'Reception Patient')->exists())->toBeTrue()
        ->and(\App\Models\AuditLog::where('action', 'patients.created')->exists())->toBeTrue();

    $this->actingAs($pharmacist)->post('/patients', [
        'full_name' => 'Pharmacy Patient', 'gender' => 'male', 'phone' => '0345-1112224',
    ])->assertForbidden();

    expect(Patient::where('full_name', 'Pharmacy Patient')->exists())->toBeFalse();
});

test('patient profile view is audit logged and delete is leadership only', function () {
    $receptionist = p2aUser('Receptionist');
    $admin = p2aUser('Hospital Administrator');
    $patient = p2aPatient();

    $this->actingAs($receptionist)->get("/patients/{$patient->id}")->assertOk();
    expect(\App\Models\AuditLog::where('action', 'patients.viewed')->where('subject_id', $patient->id)->exists())->toBeTrue();

    // Receptionist has no patients.delete.
    $this->actingAs($receptionist)->delete("/patients/{$patient->id}")->assertForbidden();
    expect(Patient::find($patient->id))->not->toBeNull();

    // Hospital Administrator can soft-delete.
    $this->actingAs($admin)->delete("/patients/{$patient->id}")->assertRedirect();
    expect(Patient::find($patient->id))->toBeNull()
        ->and(Patient::withTrashed()->find($patient->id))->not->toBeNull();
});

test('doctor schedule overlap on the same day is rejected', function () {
    $admin = p2aUser('Hospital Administrator');
    $doctor = Doctor::create(['name' => 'Dr. Schedule', 'specialization' => 'Cardiologist', 'is_active' => true]);

    $this->actingAs($admin)->post("/doctors/{$doctor->id}/schedule", [
        'day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '13:00', 'slot_duration_minutes' => 15,
    ])->assertRedirect()->assertSessionHas('success');

    // Overlapping window (12:00–14:00) on Monday must be refused.
    $this->actingAs($admin)->post("/doctors/{$doctor->id}/schedule", [
        'day_of_week' => 1, 'start_time' => '12:00', 'end_time' => '14:00', 'slot_duration_minutes' => 15,
    ])->assertSessionHasErrors('start_time');

    // A non-overlapping evening window is fine.
    $this->actingAs($admin)->post("/doctors/{$doctor->id}/schedule", [
        'day_of_week' => 1, 'start_time' => '17:00', 'end_time' => '20:00', 'slot_duration_minutes' => 20,
    ])->assertRedirect()->assertSessionHas('success');

    expect(DoctorSchedule::where('doctor_id', $doctor->id)->count())->toBe(2);
});

test('leave request and approval flow works, medical director can approve', function () {
    $admin = p2aUser('Hospital Administrator');
    $director = p2aUser('Medical Director');
    $doctor = Doctor::create(['name' => 'Dr. Leave', 'specialization' => 'Surgeon', 'is_active' => true]);

    $this->actingAs($admin)->post("/doctors/{$doctor->id}/leaves", [
        'from_date' => now()->addDays(3)->toDateString(),
        'to_date' => now()->addDays(5)->toDateString(),
        'reason' => 'Conference',
    ])->assertRedirect()->assertSessionHas('success');

    $leave = DoctorLeave::where('doctor_id', $doctor->id)->first();
    expect($leave->status)->toBe('pending');

    $this->actingAs($director)->post("/doctors/{$doctor->id}/leaves/{$leave->id}/approve")
        ->assertRedirect()->assertSessionHas('success');

    expect($leave->fresh()->status)->toBe('approved')
        ->and($leave->fresh()->approved_by)->toBe($director->id);
});

test('available doctors KPI counts scheduled doctors minus leave and absence', function () {
    $today = now()->dayOfWeek;
    $mkDoctor = function (string $name, bool $scheduled = true) use ($today) {
        $doctor = Doctor::create(['name' => $name, 'specialization' => 'GP', 'is_active' => true, 'is_available' => true]);
        if ($scheduled) {
            DoctorSchedule::create(['doctor_id' => $doctor->id, 'day_of_week' => $today, 'start_time' => '09:00', 'end_time' => '13:00', 'is_active' => true]);
        }

        return $doctor;
    };

    $available = $mkDoctor('Dr. Available');
    $onLeave = $mkDoctor('Dr. OnLeave');
    $absent = $mkDoctor('Dr. Absent');
    $mkDoctor('Dr. Unscheduled', scheduled: false);

    DoctorLeave::create([
        'doctor_id' => $onLeave->id,
        'from_date' => now()->subDay()->toDateString(),
        'to_date' => now()->addDay()->toDateString(),
        'status' => 'approved',
    ]);
    DoctorAttendance::create(['doctor_id' => $absent->id, 'date' => now()->toDateString(), 'status' => 'absent']);

    expect(Doctor::availableTodayCount())->toBe(1)
        ->and($available->isAvailableOn())->toBeTrue()
        ->and($onLeave->isAvailableOn())->toBeFalse()
        ->and($absent->isAvailableOn())->toBeFalse();
});

test('doctor attendance can be marked for a day', function () {
    $admin = p2aUser('Hospital Administrator');
    $doctor = Doctor::create(['name' => 'Dr. Attendance', 'specialization' => 'GP', 'is_active' => true]);

    $this->actingAs($admin)->post('/doctors/attendance', [
        'date' => now()->toDateString(),
        'attendance' => [$doctor->id => ['status' => 'late', 'check_in' => '09:20']],
    ])->assertRedirect()->assertSessionHas('success');

    $attendance = DoctorAttendance::where('doctor_id', $doctor->id)->first();
    expect($attendance->status)->toBe('late');
});

test('linked doctor sees only their own schedule page', function () {
    $doctorUser = p2aUser('Doctor');
    $doctor = Doctor::create(['name' => 'Dr. Linked', 'specialization' => 'GP', 'is_active' => true, 'user_id' => $doctorUser->id]);
    DoctorSchedule::create(['doctor_id' => $doctor->id, 'day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '13:00', 'is_active' => true]);

    $this->actingAs($doctorUser)->get('/my-schedule')->assertOk()->assertSee('My Schedule')->assertSee('Dr. Linked');

    // The doctor can request their own leave.
    $this->actingAs($doctorUser)->post('/my-leaves', [
        'from_date' => now()->addDays(2)->toDateString(),
        'to_date' => now()->addDays(2)->toDateString(),
        'reason' => 'Personal',
    ])->assertRedirect()->assertSessionHas('success');
    expect(DoctorLeave::where('doctor_id', $doctor->id)->exists())->toBeTrue();

    // A user without a linked doctor profile is blocked.
    $nurse = p2aUser('Nurse');
    $this->actingAs($nurse)->get('/my-schedule')->assertForbidden();
});

test('dashboard KPIs show real patient and doctor counts', function () {
    $admin = p2aUser('Super Admin');
    p2aPatient(['full_name' => 'KPI One']);
    p2aPatient(['full_name' => 'KPI Two']);
    Doctor::create(['name' => 'Dr. KPI', 'specialization' => 'GP', 'is_active' => true]);

    $service = app(\App\Services\DashboardService::class);
    $kpis = collect($service->kpis())->keyBy('key');

    expect($kpis['patients_total']['value'])->toBe(2)
        ->and($kpis['doctors_total']['value'])->toBe(1);

    $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Total Patients');
});

test('patients list and profile render in Design C', function () {
    $receptionist = p2aUser('Receptionist');
    $patient = p2aPatient(['full_name' => 'Design Patient']);

    $this->actingAs($receptionist)->get('/patients')->assertOk()
        ->assertSee('data-design="white-premium-navy"', false)
        ->assertSee('Design Patient')
        ->assertSee($patient->mr_number);

    $this->actingAs($receptionist)->get("/patients/{$patient->id}")->assertOk()
        ->assertSee('Visit History')
        ->assertSee('No visits yet')
        ->assertSee('Print Card');
});
