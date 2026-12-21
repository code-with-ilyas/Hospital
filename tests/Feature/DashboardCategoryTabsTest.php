<?php

use App\Models\Admission;
use App\Models\Bed;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use App\Models\Ward;
use App\Services\DashboardService;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(SettingsSeeder::class);
    $this->seed(DepartmentSeeder::class);
});

function dtUser(string $role): User
{
    $user = User::create([
        'name' => $role.' User',
        'email' => strtolower(str_replace(' ', '.', $role)).'.dt@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $user->assignRole($role);

    return $user;
}

function dtAdmission(string $patientName = 'Dashboard Patient'): Admission
{
    $patient = Patient::create([
        'full_name' => $patientName,
        'gender' => 'female',
        'date_of_birth' => '1992-03-10',
        'blood_group' => 'O+',
        'phone' => '0301-7654321',
    ]);
    $doctor = Doctor::create([
        'name' => 'Dr. Dashboard',
        'specialization' => 'General Physician',
        'department_id' => Department::first()?->id,
        'qualifications' => 'MBBS',
        'consultation_fee' => 2000,
        'experience_years' => 5,
        'is_active' => true,
        'is_available' => true,
    ]);
    $ward = Ward::create(['name' => 'Dashboard Ward', 'type' => 'general', 'floor' => '1st Floor', 'daily_charge' => 3500, 'is_active' => true]);
    $bed = Bed::create(['ward_id' => $ward->id, 'bed_number' => '07', 'bed_type' => 'general', 'status' => 'occupied', 'is_active' => true]);

    return Admission::create([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'ward_id' => $ward->id,
        'bed_id' => $bed->id,
        'admitted_at' => now(),
        'status' => 'admitted',
    ]);
}

test('dashboard kpis carry categories and summary flags', function () {
    $kpis = collect(app(DashboardService::class)->kpis());

    expect($kpis)->toHaveCount(41)
        ->and($kpis->where('summary', true)->count())->toBe(12)
        ->and($kpis->countBy('category')->all())->toMatchArray([
            'clinical' => 14,
            'billing' => 4,
            'pharmacy_lab_ot' => 10,
            'hr_inventory' => 7,
            'ambulance_insurance' => 6,
        ]);

    $summaryKeys = $kpis->where('summary', true)->pluck('key')->sort()->values()->all();
    expect($summaryKeys)->toBe(collect([
        'active_trips', 'admitted', 'appointments_today', 'beds_available',
        'doctors_available', 'emergency_critical', 'lab_pending', 'opd_waiting',
        'pending_payments', 'pharmacy_waiting', 'revenue_today', 'vitals_overdue',
    ])->sort()->values()->all());
});

test('dashboard page shows category tabs and card category markers', function () {
    $admin = dtUser('Super Admin');

    $this->actingAs($admin)->get('/dashboard')
        ->assertOk()
        ->assertSee("Today's Summary")
        ->assertSee('Clinical')
        ->assertSee('Pharmacy · Lab · OT')
        ->assertSee('Ambulance · Insurance')
        ->assertSee('All Cards')
        ->assertSee('data-kpi-category="clinical"', false)
        ->assertSee('data-kpi-category="billing"', false)
        ->assertSee('data-kpi-category="pharmacy_lab_ot"', false)
        ->assertSee('data-kpi-category="hr_inventory"', false)
        ->assertSee('data-kpi-category="ambulance_insurance"', false)
        ->assertDontSee('Admissions and discharges will appear here.');
});

test('recent admissions card shows real admissions to ipd.view users', function () {
    $admission = dtAdmission('Recent Admission Patient');
    $nurse = dtUser('Nurse');

    $this->actingAs($nurse)->get('/dashboard')
        ->assertOk()
        ->assertSee('Recent Admission Patient')
        ->assertSee($admission->admission_number)
        ->assertSee('Dashboard Ward')
        ->assertSee('Admitted');
});

test('recent admissions card hides patient data without ipd.view', function () {
    dtAdmission('Hidden Admission Patient');
    $cashier = dtUser('Cashier');

    expect($cashier->can('ipd.view'))->toBeFalse();

    $this->actingAs($cashier)->get('/dashboard')
        ->assertOk()
        ->assertDontSee('Hidden Admission Patient')
        ->assertSee('Admission details are available to clinical staff.');
});

test('alert strip appears for a critical emergency and is absent when clear', function () {
    $admin = dtUser('Super Admin');

    $this->actingAs($admin)->get('/dashboard')
        ->assertOk()
        ->assertDontSee('Needs attention');

    $receptionist = dtUser('Receptionist');
    $this->actingAs($receptionist)->post('/emergency', [
        'unknown_mode' => '1',
        'arrival_mode' => 'ambulance',
        'chief_complaint' => 'Unconscious',
        'triage_level' => 'critical',
    ])->assertRedirect();

    $this->actingAs($admin)->get('/dashboard')
        ->assertOk()
        ->assertSee('Needs attention')
        ->assertSee('Emergency Critical');
});
