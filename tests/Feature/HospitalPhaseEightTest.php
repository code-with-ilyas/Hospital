<?php

use App\Models\Appointment;
use App\Models\BillingInvoice;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\HrEmployee;
use App\Models\OpdVisit;
use App\Models\Patient;
use App\Models\User;
use App\Services\BillingService;
use App\Support\Menu;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(SettingsSeeder::class);
    $this->seed(DepartmentSeeder::class);
});

function p8User(string $role, ?string $suffix = null): User
{
    $suffix ??= strtolower(str_replace(' ', '.', $role));
    $user = User::create([
        'name' => $role.' User',
        'email' => $suffix.'.p8@test.local',
        'password' => \Illuminate\Support\Facades\Hash::make('password'),
        'is_active' => true,
    ]);
    $user->assignRole($role);

    return $user;
}

function p8Patient(array $attrs = []): Patient
{
    static $n = 0;
    $n++;

    return Patient::create([
        'full_name' => 'Phase Eight Patient '.$n,
        'gender' => 'male',
        'date_of_birth' => '1992-03-10',
        'blood_group' => 'O+',
        'phone' => '0302-10000'.str_pad((string) $n, 2, '0', STR_PAD_LEFT),
        ...$attrs,
    ]);
}

function p8Doctor(?int $userId = null, ?string $forDate = null): Doctor
{
    $doctor = Doctor::create([
        'name' => 'Dr. Phase Eight',
        'specialization' => 'General Physician',
        'department_id' => Department::first()?->id,
        'qualifications' => 'MBBS',
        'consultation_fee' => 2000,
        'experience_years' => 6,
        'is_active' => true,
        'is_available' => true,
        'user_id' => $userId,
    ]);

    $date = \Illuminate\Support\Carbon::parse($forDate ?? now()->toDateString());
    DoctorSchedule::create([
        'doctor_id' => $doctor->id,
        'day_of_week' => $date->dayOfWeek,
        'start_time' => '09:00',
        'end_time' => '11:00',
        'slot_duration_minutes' => 15,
        'is_active' => true,
    ]);

    return $doctor;
}

// ---------------------------------------------------------------------------
// Placeholder sweep: Phase 8 ships the final module set — no "Coming in
// Phase X" pages may remain anywhere.
// ---------------------------------------------------------------------------

test('no placeholder module pages remain and every module has a real page', function () {
    expect(Menu::modules())->toBe([]);

    $admin = p8User('Super Admin');

    foreach (['emergency', 'pharmacy', 'lab', 'radiology', 'billing', 'reports', 'unknown'] as $module) {
        $this->actingAs($admin)->get("/modules/{$module}")->assertNotFound();
    }

    // The modules that once had placeholders now answer with real pages.
    $this->actingAs($admin)->get('/emergency')->assertOk();
    $this->actingAs($admin)->get('/pharmacy')->assertOk();
    $this->actingAs($admin)->get('/reports')->assertOk();

    expect(Route::has('module.emergency'))->toBeFalse()
        ->and(file_exists(resource_path('views/module/placeholder.blade.php')))->toBeFalse()
        ->and(file_exists(app_path('Http/Controllers/PlaceholderController.php')))->toBeFalse();
});

test('every sidebar menu route name exists', function () {
    $missing = [];

    foreach (Menu::groups() as $items) {
        foreach ($items as $item) {
            if (! Route::has($item['route'])) {
                $missing[] = $item['route'];
            }
        }
    }

    expect($missing)->toBe([]);
});

// ---------------------------------------------------------------------------
// Link sweep: every parameterless GET page must answer 200/302 for the
// Super Admin — never a 404 or a 500.
// ---------------------------------------------------------------------------

test('link sweep: all parameterless GET pages load for Super Admin', function () {
    $admin = p8User('Super Admin');
    $doctor = p8Doctor($admin->id);
    HrEmployee::create([
        'employee_number' => 'EMP-000001',
        'user_id' => $admin->id,
        'doctor_id' => $doctor->id,
        'name' => 'Super Admin',
        'designation' => 'Administrator',
        'joining_date' => now()->toDateString(),
    ]);

    $failures = [];
    $checked = 0;

    foreach (Route::getRoutes() as $route) {
        if (! in_array('GET', $route->methods(), true)) {
            continue;
        }
        $uri = $route->uri();
        if (str_contains($uri, '{')) {
            continue; // parameterized pages are swept separately below
        }
        $action = $route->getActionName();
        if (! str_starts_with($action, 'App\\Http\\Controllers\\') && $action !== 'Closure') {
            continue;
        }
        if (str_starts_with($uri, '_')) {
            continue;
        }

        $checked++;
        $status = $this->actingAs($admin)->get('/'.ltrim($uri, '/'))->getStatusCode();
        if (! in_array($status, [200, 302], true)) {
            $failures[] = ($route->getName() ?? $uri)." ({$uri}) => {$status}";
        }
    }

    expect($checked)->toBeGreaterThan(40)
        ->and($failures)->toBe([]);
});

test('link sweep: seeded parameterized pages load for Super Admin', function () {
    $admin = p8User('Super Admin');
    $patient = p8Patient();
    $doctor = p8Doctor();
    $today = now()->toDateString();

    $appointment = Appointment::create([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'department_id' => $doctor->department_id,
        'date' => $today,
        'slot_start' => $today.' 09:00:00',
        'slot_end' => $today.' 09:15:00',
        'type' => 'consultation',
        'status' => 'scheduled',
        'fee' => 2000,
        'created_by' => $admin->id,
    ]);
    $visit = OpdVisit::createWithToken([
        'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
        'visit_date' => $today, 'source' => 'walk_in',
    ]);
    $invoice = app(BillingService::class)->createInvoice($patient, null, $visit, $admin);

    $pages = [
        route('patients.show', $patient),
        route('patients.edit', $patient),
        route('doctors.show', $doctor),
        route('billing.show', $invoice),
        route('opd.consultation', $visit),
        route('opd.receipt', $visit),
        '/appointments/'.$appointment->id.'/reschedule',
        '/departments', // departments edit inline on the index (no separate edit page)
        '/wards',
        '/reports/opd-doctor-load',
    ];

    foreach ($pages as $url) {
        $status = $this->actingAs($admin)->get($url)->getStatusCode();
        expect($status)->toBeIn([200, 302], "{$url} returned {$status}");
    }
});

test('role sweeps: key roles load their own menu pages and are blocked elsewhere', function () {
    $menuRoutes = collect(Menu::groups())->flatten(1);

    foreach (['Receptionist', 'Doctor', 'Nurse', 'Pharmacist', 'Accountant'] as $role) {
        $user = p8User($role);
        if ($role === 'Doctor') {
            $doctor = p8Doctor($user->id);
            HrEmployee::create([
                'employee_number' => 'EMP-000002',
                'user_id' => $user->id,
                'doctor_id' => $doctor->id,
                'name' => 'Doctor User',
                'designation' => 'Doctor',
                'joining_date' => now()->toDateString(),
            ]);
        }

        $visible = $menuRoutes->filter(function ($item) use ($user) {
            if (! empty($item['doctor_only'])) {
                return $user->hasAnyRole(['Doctor', 'Consultant']);
            }
            if (! empty($item['permission_any'])) {
                return $user->canAny($item['permission_any']);
            }
            if (! empty($item['permission'])) {
                return $user->can($item['permission']);
            }

            return true;
        });

        expect($visible->count())->toBeGreaterThan(2, "{$role} should see menu pages");

        foreach ($visible as $item) {
            $status = $this->actingAs($user)->get(route($item['route']))->getStatusCode();
            expect($status)->toBeIn([200, 302], "{$role} -> {$item['route']} returned {$status}");
        }
    }

    // Permission filtering is real, not cosmetic: a Receptionist cannot
    // open admin-only pages even by typing the URL.
    $receptionist = p8User('Receptionist', 'recep2');
    $this->actingAs($receptionist)->get('/settings')->assertForbidden();
    $this->actingAs($receptionist)->get('/users')->assertForbidden();
    $this->actingAs($receptionist)->get('/backups')->assertForbidden();
});

// ---------------------------------------------------------------------------
// Smoke flow: register -> appointment -> OPD -> invoice -> payment.
// ---------------------------------------------------------------------------

test('smoke flow: patient to appointment to OPD to invoice to payment', function () {
    // Freeze to 08:00 so the 09:00 slot is always in the future (time-of-day proof).
    $this->travelTo(now()->startOfDay()->addHours(8));

    $receptionist = p8User('Receptionist');
    $doctorUser = p8User('Doctor');
    $cashier = p8User('Cashier');
    $today = now()->toDateString();
    $doctor = p8Doctor($doctorUser->id, $today);

    // 1. Register the patient.
    $this->actingAs($receptionist)->post('/patients', [
        'full_name' => 'Smoke Flow Patient',
        'gender' => 'female',
        'phone' => '0333-5550001',
        'date_of_birth' => '1995-06-15',
        'blood_group' => 'A+',
    ])->assertRedirect();
    $patient = Patient::where('full_name', 'Smoke Flow Patient')->firstOrFail();
    expect($patient->mr_number)->not->toBeEmpty();

    // 2. Book today's appointment.
    $this->actingAs($receptionist)->post('/appointments', [
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'date' => $today,
        'slot_start' => '09:00',
        'type' => 'consultation',
    ])->assertRedirect();
    $appointment = Appointment::where('patient_id', $patient->id)->firstOrFail();

    // 3. Check in -> OPD visit with a token.
    $this->actingAs($receptionist)->post("/appointments/{$appointment->id}/check-in")->assertRedirect();
    $visit = OpdVisit::where('appointment_id', $appointment->id)->firstOrFail();
    expect($visit->token_number)->toBeGreaterThan(0);

    // 4. Doctor consultation.
    $this->actingAs($doctorUser)->post("/opd/{$visit->id}/consultation", [
        'symptoms' => 'Fever',
        'diagnosis' => 'Viral fever',
        'medicines' => [
            ['medicine_name' => 'Paracetamol 500mg', 'dosage' => '1 tablet', 'frequency' => '1+1+1', 'duration_days' => 3, 'instructions' => 'After food'],
        ],
    ])->assertRedirect()->assertSessionHas('success');
    $this->actingAs($doctorUser)->post("/opd/{$visit->id}/complete")->assertRedirect();

    // 5. Invoice generated from the visit (consultation fee PKR 2,000).
    $invoice = app(BillingService::class)->createInvoice($patient, null, $visit->fresh(), $cashier);
    expect((int) $invoice->total_paisa)->toBe(200000)
        ->and($invoice->balancePaisa())->toBe(200000)
        ->and($invoice->status)->toBe('unpaid');

    // 6. Partial payment -> correct remaining balance (baqaya).
    $this->actingAs($cashier)->post(route('billing.payments.store', $invoice), [
        'amount' => 1200, 'method' => 'cash',
    ])->assertRedirect();
    expect($invoice->fresh()->balancePaisa())->toBe(80000)
        ->and($invoice->fresh()->status)->toBe('partial');

    // 7. Final payment settles the bill.
    $this->actingAs($cashier)->post(route('billing.payments.store', $invoice), [
        'amount' => 800, 'method' => 'cash',
    ])->assertRedirect();
    expect($invoice->fresh()->balancePaisa())->toBe(0)
        ->and($invoice->fresh()->status)->toBe('paid');

    // The settled invoice page renders for the cashier.
    $this->actingAs($cashier)->get(route('billing.show', $invoice))->assertOk();
});

// ---------------------------------------------------------------------------
// Pagination (5/page) + live search spot checks.
// ---------------------------------------------------------------------------

test('lists paginate five per page and live search filters', function () {
    $admin = p8User('Super Admin');
    for ($i = 1; $i <= 7; $i++) {
        p8Patient(['full_name' => 'Paged Patient '.$i]);
    }
    p8Patient(['full_name' => 'Zebra Unique Name']);

    $response = $this->actingAs($admin)->get('/patients')->assertOk();
    $paginator = $response->viewData('patients');
    expect($paginator->perPage())->toBe(5)
        ->and($paginator->count())->toBe(5)
        ->and($paginator->total())->toBe(8);

    // Live search narrows the list.
    $this->actingAs($admin)->get('/patients?search=Zebra')
        ->assertOk()->assertSee('Zebra Unique Name')->assertDontSee('Paged Patient 1');

    // AJAX live-search endpoint answers JSON.
    $this->actingAs($admin)->getJson('/patients/search?q=Zebra')
        ->assertOk()->assertJsonPath('results.0.full_name', 'Zebra Unique Name');

    // Appointments list is also 5/page.
    $doctor = p8Doctor();
    $today = now()->toDateString();
    foreach (range(1, 6) as $i) {
        Appointment::create([
            'patient_id' => p8Patient()->id,
            'doctor_id' => $doctor->id,
            'department_id' => $doctor->department_id,
            'date' => $today,
            'slot_start' => $today.' '.sprintf('%02d:00:00', 8 + $i),
            'slot_end' => $today.' '.sprintf('%02d:15:00', 8 + $i),
            'type' => 'consultation',
            'status' => 'scheduled',
            'fee' => 2000,
            'created_by' => $admin->id,
        ]);
    }
    $appts = $this->actingAs($admin)->get('/appointments?date='.$today)->assertOk()->viewData('appointments');
    expect($appts->perPage())->toBe(5)->and($appts->count())->toBe(5);
});

test('phase 8 performance indexes exist after migrate', function () {
    foreach ([
        ['patients', 'patients_cnic_idx'],
        ['appointments', 'appt_date_doctor_status_idx'],
        ['opd_visits', 'opd_date_doctor_status_idx'],
        ['admissions', 'adm_status_admitted_idx'],
        ['billing_invoices', 'inv_status_date_idx'],
        ['lab_orders', 'lab_status_ordered_idx'],
        ['medicine_batches', 'batch_med_expiry_idx'],
        ['insurance_claims', 'claim_status_created_idx'],
        ['ambulance_trips', 'trip_patient_call_idx'],
        ['notification_messages', 'notif_status_channel_idx'],
        ['audit_logs', 'audit_user_created_idx'],
    ] as [$table, $index]) {
        expect(Schema::hasIndex($table, $index))->toBeTrue("{$table}.{$index} missing");
        expect(strlen($index))->toBeLessThanOrEqual(64);
    }
});
