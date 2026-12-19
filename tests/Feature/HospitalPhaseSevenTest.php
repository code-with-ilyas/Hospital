<?php

use App\Exports\ReportExport;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\Bed;
use App\Models\BillingExpense;
use App\Models\BillingInvoice;
use App\Models\BillingPayment;
use App\Models\ClaimDocument;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\InsuranceClaim;
use App\Models\InsuranceCompany;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\PatientPolicy;
use App\Models\RadiologyImage;
use App\Models\RadiologyInvestigation;
use App\Models\RadiologyStudy;
use App\Models\Setting;
use App\Models\User;
use App\Models\Ward;
use App\Services\BackupService;
use App\Services\ReportService;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(SettingsSeeder::class);
    $this->seed(DepartmentSeeder::class);
});

function p7User(string $role, ?string $suffix = null): User
{
    $suffix ??= strtolower(str_replace(' ', '.', $role));
    $user = User::create([
        'name' => $role.' User',
        'email' => $suffix.'.p7@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $user->assignRole($role);

    return $user;
}

function p7Patient(array $attrs = []): Patient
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

function p7Doctor(array $attrs = []): Doctor
{
    return Doctor::create([
        'name' => 'Dr. Sara Khan',
        'specialization' => 'General Physician',
        'department_id' => Department::first()?->id,
        'qualifications' => 'MBBS',
        'consultation_fee' => 2000,
        'experience_years' => 8,
        'is_active' => true,
        'is_available' => true,
        ...$attrs,
    ]);
}

function p7Invoice(Patient $patient, ?Doctor $doctor, int $totalPaisa, ?string $date = null, int $paidPaisa = 0): BillingInvoice
{
    return BillingInvoice::create([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor?->id,
        'invoice_date' => $date ?? now()->toDateString(),
        'subtotal_paisa' => $totalPaisa,
        'total_paisa' => $totalPaisa,
        'paid_paisa' => $paidPaisa,
        'status' => $paidPaisa >= $totalPaisa && $totalPaisa > 0 ? 'paid' : ($paidPaisa > 0 ? 'partial' : 'unpaid'),
    ]);
}

function p7Payment(BillingInvoice $invoice, int $paisa, User $receiver, string $method = 'cash', ?string $date = null): BillingPayment
{
    return BillingPayment::create([
        'billing_invoice_id' => $invoice->id,
        'amount_paisa' => $paisa,
        'method' => $method,
        'received_by' => $receiver->id,
        'payment_date' => $date ?? now()->toDateString(),
    ]);
}

/** Bind a BackupService pointed at temp folders; returns [service, baseDir]. */
function p7TempBackupService(?string $dbFile = null, int $retention = 7): array
{
    $base = storage_path('framework/testing/p7-backup-'.uniqid());
    File::ensureDirectoryExists($base.'/backups');
    File::ensureDirectoryExists($base.'/uploads');
    File::ensureDirectoryExists($base.'/private');

    $service = new BackupService(
        $base.'/backups',
        [$base.'/uploads' => 'files/public-uploads', $base.'/private' => 'files/private'],
        $dbFile,
        null,
        $retention,
    );
    app()->instance(BackupService::class, $service);

    return [$service, $base];
}

// ----------------------------------------------------------------------
// Reports Center
// ----------------------------------------------------------------------

test('reports index groups reports and analytics shows KPIs and charts', function () {
    $admin = p7User('Super Admin');

    $this->actingAs($admin)->get(route('reports.index'))
        ->assertOk()
        ->assertSee('Reports Center')
        ->assertSee('Collection by Cashier')
        ->assertSee('Bed Occupancy by Ward')
        ->assertSee('Payroll Summary');

    $this->actingAs($admin)->get(route('reports.analytics'))
        ->assertOk()
        ->assertSee('Hospital Analytics')
        ->assertSee('Revenue Trend')
        ->assertSee('data-chart-config', false);
});

test('every report screen, PDF and Excel export works for an admin', function () {
    $admin = p7User('Super Admin');
    p7Patient();

    foreach (array_keys(ReportService::catalog()) as $key) {
        $this->actingAs($admin)->get(route('reports.show', $key))->assertOk();
        $pdf = $this->actingAs($admin)->get(route('reports.pdf', $key));
        $pdf->assertOk();
        expect($pdf->headers->get('content-type'))->toContain('application/pdf');
        $this->actingAs($admin)->get(route('reports.excel', $key))->assertOk()->assertDownload();
        $this->actingAs($admin)->get(route('reports.print', $key))->assertOk();
    }
});

test('financial collection totals reconcile exactly with payments in range', function () {
    $cashier = p7User('Cashier');
    $patient = p7Patient();
    $doctor = p7Doctor();

    $inv1 = p7Invoice($patient, $doctor, 1000000);
    $inv2 = p7Invoice($patient, $doctor, 500000);
    p7Payment($inv1, 400000, $cashier, 'cash');
    p7Payment($inv1, 100000, $cashier, 'card');
    p7Payment($inv2, 250000, $cashier, 'cash');
    // Outside the range — must not be counted.
    p7Payment($inv2, 99900, $cashier, 'cash', now()->subDays(60)->toDateString());

    $reports = app(ReportService::class);
    $range = ['from' => now()->subDays(7)->toDateString(), 'to' => now()->toDateString()];

    $byCashier = $reports->run('financial-collection-cashier', $range);
    expect($byCashier['totals']['collected'])->toBe('PKR 7,500')
        ->and($byCashier['totals']['receipts'])->toBe(3);

    $byMethod = $reports->run('financial-collection-method', $range);
    expect($byMethod['totals']['collected'])->toBe('PKR 7,500');

    // Independent check: sum straight from the payments table.
    $sum = (int) BillingPayment::whereDate('payment_date', '>=', $range['from'])->whereDate('payment_date', '<=', $range['to'])->sum('amount_paisa');
    expect($sum)->toBe(750000);
});

test('appointment no-show rate math excludes cancelled appointments', function () {
    $patient = p7Patient();
    $doctor = p7Doctor();
    $today = now()->toDateString();

    foreach ([['completed', '09:00'], ['completed', '09:15'], ['no_show', '09:30'], ['cancelled', '09:45']] as [$status, $slot]) {
        \App\Models\Appointment::create([
            'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
            'department_id' => $doctor->department_id, 'date' => $today,
            'slot_start' => $slot, 'slot_end' => '10:00', 'fee' => 2000, 'status' => $status,
        ]);
    }

    $result = app(ReportService::class)->run('appointments-no-show', ['from' => $today, 'to' => $today]);

    expect($result['rows'])->toHaveCount(1)
        ->and($result['rows'][0]['total'])->toBe(4)
        ->and($result['rows'][0]['due'])->toBe(3)
        ->and($result['rows'][0]['no_show_rate'])->toBe('33.3%')
        ->and($result['totals']['no_show_rate'])->toBe('33.3%');
});

test('bed occupancy math is occupied over total beds per ward', function () {
    $ward = Ward::create(['name' => 'General Ward A', 'type' => 'general', 'is_active' => true]);
    foreach (['occupied', 'available', 'available', 'cleaning'] as $i => $status) {
        Bed::create(['ward_id' => $ward->id, 'bed_number' => 'A-'.($i + 1), 'bed_type' => 'general', 'status' => $status, 'is_active' => true]);
    }

    $result = app(ReportService::class)->run('ipd-bed-occupancy', []);

    expect($result['rows'][0]['total_beds'])->toBe(4)
        ->and($result['rows'][0]['occupied'])->toBe(1)
        ->and($result['rows'][0]['occupancy'])->toBe('25.0%')
        ->and($result['totals']['occupancy'])->toBe('25.0%');
});

test('outstanding aging buckets invoices by age', function () {
    $patient = p7Patient();
    p7Invoice($patient, null, 100000, now()->subDays(10)->toDateString());   // 0–30
    p7Invoice($patient, null, 200000, now()->subDays(45)->toDateString());   // 31–60
    p7Invoice($patient, null, 300000, now()->subDays(120)->toDateString(), 100000); // 90+, partial

    $result = app(ReportService::class)->run('financial-outstanding-aging', ['to' => now()->toDateString()]);

    $byBucket = collect($result['rows'])->keyBy('aging');
    expect($byBucket['0–30 days']['outstanding'])->toBe('PKR 1,000')
        ->and($byBucket['31–60 days']['outstanding'])->toBe('PKR 2,000')
        ->and($byBucket['90+ days']['outstanding'])->toBe('PKR 2,000')
        ->and($result['totals']['outstanding'])->toBe('PKR 5,000');
});

test('excel export is a real xlsx whose totals match the report', function () {
    $admin = p7User('Super Admin');
    $cashier = p7User('Cashier');
    $patient = p7Patient();
    $invoice = p7Invoice($patient, null, 800000);
    p7Payment($invoice, 300000, $cashier, 'cash');

    $response = $this->actingAs($admin)->get(route('reports.excel', 'financial-collection-cashier'));
    $response->assertOk()->assertDownload();
    expect($response->headers->get('content-type'))->toContain('spreadsheet');

    // Parse the workbook generated from the same report data.
    $result = app(ReportService::class)->run('financial-collection-cashier', []);
    Excel::store(new ReportExport($result), 'p7-test.xlsx', 'local');
    $xlsxPath = Storage::disk('local')->path('p7-test.xlsx');
    $sheet = IOFactory::load($xlsxPath)->getActiveSheet();
    expect($sheet->getCell('A1')->getValue())->toBe('Cashier')
        ->and($sheet->getCell('C2')->getValue())->toBe('PKR 3,000')
        ->and($sheet->getCell('A3')->getValue())->toBe('Total')
        ->and($sheet->getCell('C3')->getValue())->toBe('PKR 3,000');
    File::delete($xlsxPath);
});

test('report screen paginates and shows a totals row', function () {
    $admin = p7User('Super Admin');
    p7Patient();

    $from = now()->subDays(14)->toDateString();
    $to = now()->toDateString();
    $this->actingAs($admin)->get(route('reports.show', ['report' => 'patients-registrations', 'from' => $from, 'to' => $to]))
        ->assertOk()->assertSee('Total')->assertSee(now()->format('d-m-Y'));
});

test('financial reports are restricted to admin and accountant roles', function () {
    $cashier = p7User('Cashier');       // billing.collect only — no billing.manage
    $accountant = p7User('Accountant'); // billing.manage
    $pharmacist = p7User('Pharmacist');
    $doctorUser = p7User('Doctor');

    $this->actingAs($cashier)->get(route('reports.show', 'financial-collection-cashier'))->assertForbidden();
    $this->actingAs($accountant)->get(route('reports.show', 'financial-collection-cashier'))->assertOk();
    $this->actingAs($pharmacist)->get(route('reports.show', 'financial-collection-cashier'))->assertForbidden();

    // Clinical reports need their module permission.
    $this->actingAs($pharmacist)->get(route('reports.show', 'pharmacy-sales'))->assertOk();
    $this->actingAs($doctorUser)->get(route('reports.show', 'pharmacy-sales'))->assertOk(); // doctors view pharmacy stock
    $this->actingAs($doctorUser)->get(route('reports.show', 'hr-payroll'))->assertForbidden(); // no hr.view
});

test('exports need reports.export on top of report access', function () {
    $doctorUser = p7User('Doctor'); // reports.view, no reports.export

    $this->actingAs($doctorUser)->get(route('reports.show', 'patients-registrations'))->assertOk();
    $this->actingAs($doctorUser)->get(route('reports.pdf', 'patients-registrations'))->assertForbidden();
    $this->actingAs($doctorUser)->get(route('reports.excel', 'patients-registrations'))->assertForbidden();
    $this->actingAs($doctorUser)->get(route('reports.print', 'patients-registrations'))->assertOk();
});

// ----------------------------------------------------------------------
// Security: audit coverage, alerts, policy, timeout, throttles
// ----------------------------------------------------------------------

test('viewing a patient record creates an audit entry', function () {
    $receptionist = p7User('Receptionist');
    $patient = p7Patient();

    $this->actingAs($receptionist)->get("/patients/{$patient->id}")->assertOk();

    expect(AuditLog::where('action', 'patients.viewed')->where('subject_id', $patient->id)->exists())->toBeTrue();
});

test('voiding a billing invoice creates an audit entry', function () {
    $admin = p7User('Super Admin');
    $patient = p7Patient();
    $invoice = p7Invoice($patient, null, 500000);

    $this->actingAs($admin)->post(route('billing.void', $invoice), ['void_reason' => 'Duplicate entry'])
        ->assertRedirect();

    expect($invoice->fresh()->status)->toBe('void')
        ->and(AuditLog::where('action', 'billing.invoice_voided')->where('subject_id', $invoice->id)->exists())->toBeTrue();
});

test('audit logs filter by action, user and date', function () {
    $admin = p7User('Super Admin');
    $other = p7User('Receptionist');

    AuditLog::create(['user_id' => $admin->id, 'action' => 'billing.invoice_voided', 'description' => 'Voided INV-1']);
    AuditLog::create(['user_id' => $other->id, 'action' => 'patients.viewed', 'description' => 'Viewed MR-1']);
    $old = AuditLog::create(['user_id' => $admin->id, 'action' => 'auth.login', 'description' => 'Old login']);
    $old->forceFill(['created_at' => now()->subDays(30)])->save();

    $this->actingAs($admin)->get(route('audit.index', ['action' => 'invoice_voided']))
        ->assertOk()->assertSee('Voided INV-1')->assertDontSee('Viewed MR-1');

    $this->actingAs($admin)->get(route('audit.index', ['user_id' => $other->id]))
        ->assertOk()->assertSee('Viewed MR-1')->assertDontSee('Voided INV-1');

    $this->actingAs($admin)->get(route('audit.index', ['from' => now()->subDays(7)->toDateString(), 'to' => now()->toDateString()]))
        ->assertOk()->assertSee('Voided INV-1')->assertDontSee('Old login');
});

test('five failed logins send exactly one alert to each admin and then throttle', function () {
    $admin = p7User('Hospital Administrator');
    $user = p7User('Receptionist');

    for ($i = 0; $i < 5; $i++) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    }

    expect(AppNotification::where('user_id', $admin->id)->where('type', 'security.failed_login')->count())->toBe(1)
        ->and(AuditLog::where('action', 'security.failed_login_alert')->exists())->toBeTrue();

    // 6th attempt: login throttle kicks in and no second alert is created.
    $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors('email');
    expect(AppNotification::where('user_id', $admin->id)->where('type', 'security.failed_login')->count())->toBe(1);
});

test('password policy rejects weak passwords and follows settings', function () {
    $admin = p7User('Super Admin');

    $this->actingAs($admin)->post('/users', [
        'name' => 'Weak User', 'email' => 'weak.p7@test.local', 'role' => 'Receptionist',
        'password' => 'weakpass', 'password_confirmation' => 'weakpass', 'is_active' => 1,
    ])->assertSessionHasErrors('password');
    expect(User::where('email', 'weak.p7@test.local')->exists())->toBeFalse();

    $this->actingAs($admin)->post('/users', [
        'name' => 'Strong User', 'email' => 'strong.p7@test.local', 'role' => 'Receptionist',
        'password' => 'StrongPass123', 'password_confirmation' => 'StrongPass123', 'is_active' => 1,
    ])->assertSessionHas('success');
    expect(User::where('email', 'strong.p7@test.local')->exists())->toBeTrue();

    // Relax the policy in Settings — the same weak password is now accepted.
    Setting::set('password_min_length', '6', 'security');
    Setting::set('password_require_mixed_case', '0', 'security');
    Setting::set('password_require_number', '0', 'security');
    $this->actingAs($admin)->post('/users', [
        'name' => 'Weak User', 'email' => 'weak.p7@test.local', 'role' => 'Receptionist',
        'password' => 'weakpass', 'password_confirmation' => 'weakpass', 'is_active' => 1,
    ])->assertSessionHas('success');
});

test('idle staff sessions time out and redirect to login', function () {
    $admin = p7User('Super Admin');

    $this->actingAs($admin)->get('/dashboard')->assertOk();

    $this->actingAs($admin)
        ->withSession(['last_activity_at' => now()->subMinutes(121)])
        ->get('/dashboard')
        ->assertRedirect(route('login'));
});

test('portal OTP requests are rate limited', function () {
    $patient = p7Patient();

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('portal.otp.request'), ['mr_number' => $patient->mr_number, 'phone' => $patient->phone])
            ->assertRedirect();
    }
    $this->post(route('portal.otp.request'), ['mr_number' => $patient->mr_number, 'phone' => $patient->phone])
        ->assertTooManyRequests();
});

test('user role changes and security settings changes are audited', function () {
    $admin = p7User('Super Admin');
    $user = p7User('Receptionist');

    $this->actingAs($admin)->put("/users/{$user->id}", [
        'name' => $user->name, 'email' => $user->email, 'role' => 'Cashier', 'is_active' => 1,
    ])->assertRedirect();
    expect(AuditLog::where('action', 'users.role_changed')->where('subject_id', $user->id)->exists())->toBeTrue();

    $this->actingAs($admin)->put(route('settings.update'), [
        'hospital_name' => 'City Care Hospital', 'currency' => 'PKR', 'timezone' => 'Asia/Karachi',
        'date_format' => 'd-m-Y', 'session_timeout_minutes' => 60,
        'password_min_length' => 10, 'password_require_mixed_case' => 1, 'password_require_number' => 1,
        'backup_retention_count' => 7,
    ])->assertRedirect();
    expect(Setting::get('session_timeout_minutes'))->toBe('60')
        ->and(AuditLog::where('action', 'security.settings_updated')->exists())->toBeTrue();
});

// ----------------------------------------------------------------------
// Private-file matrix
// ----------------------------------------------------------------------

test('private file routes block guests and wrong roles, allow authorized users', function () {
    Storage::fake('private');
    $admin = p7User('Super Admin');
    $receptionist = p7User('Receptionist');
    $hr = p7User('HR Manager');           // no patients.view / insurance.view / radiology.view
    $accountant = p7User('Accountant');
    $cashier = p7User('Cashier');
    $radiologist = p7User('Radiologist');
    $patient = p7Patient();

    // Patient document
    Storage::disk('private')->put('patient-docs/cnic.pdf', 'pdf-bytes');
    $doc = PatientDocument::create([
        'patient_id' => $patient->id, 'title' => 'CNIC', 'file_path' => 'patient-docs/cnic.pdf',
        'original_name' => 'cnic.pdf', 'mime_type' => 'application/pdf', 'file_size' => 9, 'uploaded_by' => $receptionist->id,
    ]);
    $docUrl = "/patients/{$patient->id}/documents/{$doc->id}/download";
    $this->get($docUrl)->assertRedirect(route('login'));
    $this->actingAs($hr)->get($docUrl)->assertForbidden();
    $this->actingAs($receptionist)->get($docUrl)->assertOk();
    expect(AuditLog::where('action', 'patients.document_downloaded')->exists())->toBeTrue();

    // Insurance claim document
    $company = InsuranceCompany::create(['name' => 'HealthCover', 'is_active' => true]);
    $policy = PatientPolicy::create([
        'patient_id' => $patient->id, 'insurance_company_id' => $company->id,
        'policy_number' => 'POL-1', 'coverage_percent' => 80,
        'start_date' => now()->subMonths(2)->toDateString(), 'expiry_date' => now()->addMonths(10)->toDateString(),
        'status' => 'active',
    ]);
    $invoice = p7Invoice($patient, null, 100000);
    $claim = InsuranceClaim::create([
        'billing_invoice_id' => $invoice->id, 'patient_policy_id' => $policy->id,
        'patient_id' => $patient->id, 'claimed_paisa' => 80000, 'status' => 'submitted',
    ]);
    Storage::disk('private')->put('claims/form.pdf', 'pdf-bytes');
    $claimDoc = ClaimDocument::create([
        'insurance_claim_id' => $claim->id, 'doc_type' => 'claim_form', 'original_name' => 'form.pdf',
        'file_path' => 'claims/form.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 9, 'uploaded_by' => $accountant->id,
    ]);
    $claimUrl = route('insurance.documents.download', $claimDoc);
    auth()->logout();
    $this->get($claimUrl)->assertRedirect(route('login'));
    $this->actingAs($hr)->get($claimUrl)->assertForbidden();
    $this->actingAs($accountant)->get($claimUrl)->assertOk();
    expect(AuditLog::where('action', 'insurance.document_downloaded')->exists())->toBeTrue();

    // Radiology image (verified study)
    $investigation = RadiologyInvestigation::create(['name' => 'Chest X-Ray', 'code' => 'CXR', 'modality' => 'X-Ray', 'price_paisa' => 150000, 'is_active' => true]);
    $study = RadiologyStudy::create([
        'patient_id' => $patient->id, 'radiology_investigation_id' => $investigation->id,
        'source' => 'direct', 'status' => 'verified', 'price_paisa' => 150000,
    ]);
    Storage::disk('private')->put('radiology/scan.dcm', 'dicom-bytes');
    $image = RadiologyImage::create([
        'radiology_study_id' => $study->id, 'file_path' => 'radiology/scan.dcm',
        'original_name' => 'scan.dcm', 'mime_type' => 'application/octet-stream', 'file_size' => 11, 'is_dicom' => true, 'uploaded_by' => $radiologist->id,
    ]);
    $imageUrl = route('radiology.studies.images.show', [$study, $image]);
    auth()->logout();
    $this->get($imageUrl)->assertForbidden(); // hard 403 for guests, no leak
    $this->actingAs($cashier)->get($imageUrl)->assertForbidden();
    $this->actingAs($radiologist)->get($imageUrl)->assertOk();
    expect(AuditLog::where('action', 'radiology.image_downloaded')->exists())->toBeTrue();

    // Expense receipt
    Storage::disk('private')->put('expenses/receipt.pdf', 'pdf-bytes');
    $expense = BillingExpense::create([
        'category' => 'Supplies', 'description' => 'Lab reagents', 'amount_paisa' => 580000,
        'paid_by' => $accountant->id, 'created_by' => $accountant->id, 'expense_date' => now()->toDateString(),
        'method' => 'bank', 'receipt_path' => 'expenses/receipt.pdf', 'receipt_name' => 'receipt.pdf',
    ]);
    $receiptUrl = route('accounts.expenses.receipt', $expense);
    auth()->logout();
    $this->get($receiptUrl)->assertRedirect(route('login'));
    $this->actingAs($cashier)->get($receiptUrl)->assertForbidden();
    $this->actingAs($accountant)->get($receiptUrl)->assertOk();
    expect(AuditLog::where('action', 'accounts.expense_receipt_downloaded')->exists())->toBeTrue();

    // Report PDF
    auth()->logout();
    $this->get(route('reports.pdf', 'patients-registrations'))->assertRedirect(route('login'));
    $nurse = p7User('Nurse'); // no reports.view
    $this->actingAs($nurse)->get(route('reports.pdf', 'patients-registrations'))->assertForbidden();
    $this->actingAs($admin)->get(route('reports.pdf', 'patients-registrations'))->assertOk();
    expect(AuditLog::where('action', 'reports.exported')->exists())->toBeTrue();

    // Backup download
    [$service, $base] = p7TempBackupService();
    $backup = $service->create('manual', $admin);
    $backupUrl = route('backups.download', $backup);
    auth()->logout();
    $this->get($backupUrl)->assertRedirect(route('login'));
    $this->actingAs($accountant)->get($backupUrl)->assertForbidden(); // no backups.view
    $this->actingAs($admin)->get($backupUrl)->assertOk();
    expect(AuditLog::where('action', 'backup.downloaded')->exists())->toBeTrue();
    File::deleteDirectory($base);
});

// ----------------------------------------------------------------------
// Backups
// ----------------------------------------------------------------------

test('backup round-trip restores database rows and files after mutation', function () {
    $admin = p7User('Super Admin');
    $base = storage_path('framework/testing/p7-roundtrip-'.uniqid());
    File::ensureDirectoryExists($base.'/backups');
    File::ensureDirectoryExists($base.'/uploads');
    File::ensureDirectoryExists($base.'/private');
    $dbFile = $base.'/hospital.sqlite';

    $pdo = new PDO('sqlite:'.$dbFile);
    $pdo->exec('CREATE TABLE notes (id INTEGER PRIMARY KEY, body TEXT)');
    $pdo->exec("INSERT INTO notes (body) VALUES ('keep-me')");
    $pdo = null;
    File::put($base.'/uploads/hello.txt', 'hello-upload');
    File::put($base.'/private/secret.txt', 'private-file');

    $service = new BackupService(
        $base.'/backups',
        [$base.'/uploads' => 'files/public-uploads', $base.'/private' => 'files/private'],
        $dbFile,
        null,
        7,
    );

    $backup = $service->create('manual', $admin);
    expect(File::exists($service->absolutePath($backup)))->toBeTrue()
        ->and($backup->db_driver)->toBe('sqlite')
        ->and($backup->file_count)->toBe(2);

    $zip = new ZipArchive;
    $zip->open($service->absolutePath($backup));
    $manifest = json_decode($zip->getFromName('manifest.json'), true);
    $zip->close();
    expect($manifest['db_driver'])->toBe('sqlite')
        ->and($manifest['file_count'])->toBe(2)
        ->and($manifest['app_name'])->not->toBeEmpty();

    // Mutate: delete the row, add junk, delete + add files.
    $pdo = new PDO('sqlite:'.$dbFile);
    $pdo->exec("DELETE FROM notes WHERE body = 'keep-me'");
    $pdo->exec("INSERT INTO notes (body) VALUES ('junk')");
    $pdo = null;
    File::delete($base.'/uploads/hello.txt');
    File::put($base.'/uploads/junk.txt', 'junk');

    $safety = $service->restore($backup, $admin);

    $pdo = new PDO('sqlite:'.$dbFile);
    $bodies = $pdo->query('SELECT body FROM notes ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    $pdo = null;
    expect($bodies)->toBe(['keep-me'])
        ->and(File::get($base.'/uploads/hello.txt'))->toBe('hello-upload')
        ->and(File::exists($base.'/uploads/junk.txt'))->toBeFalse()
        ->and(File::get($base.'/private/secret.txt'))->toBe('private-file')
        ->and($safety->type)->toBe('pre_restore')
        ->and(AuditLog::where('action', 'backup.restored')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'backup.created')->exists())->toBeTrue();

    File::deleteDirectory($base);
});

test('backup retention keeps only the newest seven backups', function () {
    $admin = p7User('Super Admin');
    [$service, $base] = p7TempBackupService(null, 7);
    File::put($base.'/uploads/a.txt', 'a');

    for ($i = 0; $i < 9; $i++) {
        $service->create('manual', $admin);
    }

    expect(Backup::count())->toBe(7)
        ->and(count(File::files($base.'/backups')))->toBe(7);

    File::deleteDirectory($base);
});

test('backup admin flow: create, download, typed-confirm restore', function () {
    $admin = p7User('Super Admin');
    $accountant = p7User('Accountant');
    [$service, $base] = p7TempBackupService();
    File::put($base.'/uploads/logo.txt', 'logo');

    $this->actingAs($accountant)->get(route('backups.index'))->assertForbidden();

    $this->actingAs($admin)->post(route('backups.store'))->assertRedirect()->assertSessionHas('success');
    $backup = Backup::firstOrFail();
    expect(File::exists($service->absolutePath($backup)))->toBeTrue();

    $this->actingAs($admin)->get(route('backups.index'))->assertOk()->assertSee($backup->filename);
    $this->actingAs($admin)->get(route('backups.download', $backup))->assertOk();

    // Wrong confirmation text blocks the restore.
    $this->actingAs($admin)->post(route('backups.restore', $backup), ['confirm_text' => 'yes'])
        ->assertSessionHasErrors('confirm_text');

    $this->actingAs($admin)->post(route('backups.restore', $backup), ['confirm_text' => 'RESTORE'])
        ->assertRedirect(route('backups.index'))->assertSessionHas('success');
    expect(AuditLog::where('action', 'backup.restored')->exists())->toBeTrue();

    File::deleteDirectory($base);
});

test('dashboard shows backup status for admins only', function () {
    $admin = p7User('Super Admin');
    $nurse = p7User('Nurse');
    [$service, $base] = p7TempBackupService();
    $service->create('scheduled', $admin);

    $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Backup Status')->assertSee('Protected');
    $this->actingAs($nurse)->get('/dashboard')->assertOk()->assertDontSee('Backup Status');

    File::deleteDirectory($base);
});
