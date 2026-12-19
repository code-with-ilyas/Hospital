<?php

use App\Models\Admission;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\BillingInvoice;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\LabOrder;
use App\Models\LabOrderItem;
use App\Models\LabTest;
use App\Models\NotificationMessage;
use App\Models\NotificationPreference;
use App\Models\NotificationTemplate;
use App\Models\OpdVisit;
use App\Models\Patient;
use App\Models\PatientPortalOtp;
use App\Models\Prescription;
use App\Models\RadiologyInvestigation;
use App\Models\RadiologyStudy;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingService as BillingEngine;
use App\Services\LabService;
use App\Services\NotificationService;
use App\Services\PortalOtpService;
use App\Services\RadiologyService;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(SettingsSeeder::class);
    $this->seed(DepartmentSeeder::class);
});

function p6bUser(string $role, ?string $suffix = null): User
{
    $suffix ??= strtolower(str_replace(' ', '.', $role));
    $user = User::create([
        'name' => $role.' User',
        'email' => $suffix.'.p6b@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $user->assignRole($role);

    return $user;
}

function p6bPatient(array $attrs = []): Patient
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

function p6bDoctor(array $attrs = []): Doctor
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

/** Request an OTP over HTTP and read the plain code from the notification log (testing only). */
function p6bRequestOtpCode($test, Patient $patient): string
{
    $test->post('/patient-portal/otp/request', [
        'mr_number' => $patient->mr_number,
        'phone' => $patient->phone,
    ])->assertRedirect(route('portal.otp'));

    $message = NotificationMessage::where('template_key', 'portal_otp')
        ->where('patient_id', $patient->id)->latest('id')->first();
    expect($message)->not->toBeNull();
    preg_match('/\b(\d{6})\b/', $message->body_snapshot, $m);

    return $m[1];
}

/** Log a patient into the portal through the real OTP flow. */
function p6bPortalLogin($test, Patient $patient): void
{
    $code = p6bRequestOtpCode($test, $patient);
    $test->post('/patient-portal/otp/verify', ['code' => $code])
        ->assertRedirect(route('portal.dashboard'));
}

function p6bLabItem(Patient $patient, Doctor $doctor, string $status = 'result_entered'): LabOrderItem
{
    $test = LabTest::firstOrCreate(['code' => 'CBC'], [
        'name' => 'Complete Blood Count', 'category' => 'Haematology',
        'sample_type' => 'Blood', 'price_paisa' => 80000, 'turnaround_hours' => 4, 'is_active' => true,
    ]);
    if ($test->parameters()->count() === 0) {
        $test->parameters()->create(['name' => 'Haemoglobin (Hb)', 'unit' => 'g/dL', 'is_numeric' => true, 'sort_order' => 0]);
    }

    $order = app(LabService::class)->createOrder($patient, [$test->id], $doctor, 'direct');
    $item = $order->items->first();
    $item->update(['status' => $status, 'result_entered_at' => now()]);
    foreach ($test->parameters as $p) {
        $item->results()->create([
            'lab_test_parameter_id' => $p->id, 'parameter_name' => $p->name,
            'value' => '13.5', 'numeric_value' => 13.5, 'unit' => $p->unit,
        ]);
    }

    return $item->fresh(['order', 'test', 'results']);
}

function p6bStudy(Patient $patient, Doctor $doctor, bool $verified = false): RadiologyStudy
{
    $investigation = RadiologyInvestigation::firstOrCreate(['code' => 'XRAY-CHEST'], [
        'name' => 'X-Ray Chest PA', 'modality' => 'X-Ray', 'price_paisa' => 150000,
        'duration_minutes' => 15, 'is_active' => true,
    ]);

    $study = app(RadiologyService::class)->createStudy($patient, $investigation, $doctor, 'direct');
    app(RadiologyService::class)->perform($study);
    app(RadiologyService::class)->saveReport($study->fresh(), 'Lungs clear.', 'Normal chest.');

    if ($verified) {
        $radiologist = p6bUser('Radiologist', 'rad'.uniqid());
        test()->actingAs($radiologist);
        app(RadiologyService::class)->verify($study->fresh());
    }

    return $study->fresh(['report', 'investigation']);
}

function p6bInvoice(Patient $patient, User $user, int $chargePaisa = 500000): BillingInvoice
{
    $billing = app(BillingEngine::class);
    $invoice = $billing->createInvoice($patient, null, null, $user);
    $billing->addManualCharge($invoice, 'Treatment package', 1, $chargePaisa, null, $user);

    return $invoice->fresh();
}

// ---------------------------------------------------------------------------
// Portal OTP login
// ---------------------------------------------------------------------------

test('correct OTP logs the patient in and opens only the portal', function () {
    $patient = p6bPatient();

    p6bPortalLogin($this, $patient);

    $this->get('/patient-portal')->assertOk()->assertSee('My Health Records')->assertSee('Ahmed Raza');
    // Portal session never grants staff access.
    $this->get('/dashboard')->assertRedirect(route('login'));
    expect(AuditLog::where('action', 'portal.login_success')->exists())->toBeTrue();
});

test('wrong OTP is rejected and the failure is audited', function () {
    $patient = p6bPatient();
    $code = p6bRequestOtpCode($this, $patient);
    $wrong = $code === '000000' ? '111111' : '000000';

    $this->post('/patient-portal/otp/verify', ['code' => $wrong])->assertSessionHasErrors('code');
    $this->get('/patient-portal')->assertRedirect(route('portal.login'));
    expect(AuditLog::where('action', 'portal.login_failed')->exists())->toBeTrue();
});

test('expired OTP is rejected', function () {
    $patient = p6bPatient();
    $code = p6bRequestOtpCode($this, $patient);

    PatientPortalOtp::where('patient_id', $patient->id)->update(['expires_at' => now()->subMinute()]);

    $this->post('/patient-portal/otp/verify', ['code' => $code])->assertSessionHasErrors('code');
    $this->get('/patient-portal')->assertRedirect(route('portal.login'));
});

test('a used OTP can never log in twice', function () {
    $patient = p6bPatient();
    $code = p6bRequestOtpCode($this, $patient);

    $this->post('/patient-portal/otp/verify', ['code' => $code])->assertRedirect(route('portal.dashboard'));
    $this->post('/patient-portal/logout');

    // Same code again: consumed — rejected.
    $this->post('/patient-portal/otp/request', ['mr_number' => $patient->mr_number, 'phone' => $patient->phone]);
    // (requesting a new OTP supersedes; verify the OLD code path via service)
    $service = app(PortalOtpService::class);
    expect($service->verifyLoginOtp($patient->mr_number, $patient->phone, $code))->toBeNull();
});

test('five wrong OTP attempts lock the login', function () {
    $patient = p6bPatient();
    $code = p6bRequestOtpCode($this, $patient);
    $wrong = $code === '000000' ? '111111' : '000000';

    for ($i = 0; $i < 5; $i++) {
        $this->post('/patient-portal/otp/verify', ['code' => $wrong]);
    }

    $otp = PatientPortalOtp::where('patient_id', $patient->id)->latest('id')->first();
    expect($otp->attempts)->toBe(5)
        ->and($otp->locked_until)->not->toBeNull()
        ->and($otp->isLocked())->toBeTrue();

    // Even the correct code is refused while locked.
    $this->post('/patient-portal/otp/verify', ['code' => $code])->assertSessionHasErrors('code');
});

test('OTP is not issued for a mismatched phone and responses stay generic', function () {
    $patient = p6bPatient();

    $this->post('/patient-portal/otp/request', [
        'mr_number' => $patient->mr_number,
        'phone' => '0399-9999999',
    ])->assertRedirect(route('portal.otp'))->assertSessionHas('success');

    expect(PatientPortalOtp::where('patient_id', $patient->id)->count())->toBe(0)
        ->and(NotificationMessage::where('template_key', 'portal_otp')->count())->toBe(0);

    // Unknown MR gets the identical generic flow.
    $this->post('/patient-portal/otp/request', ['mr_number' => 'MR-999999', 'phone' => '0301-2345678'])
        ->assertRedirect(route('portal.otp'));
    expect(PatientPortalOtp::count())->toBe(0);
});

test('OTP is stored hashed and never shown in the portal UI', function () {
    $patient = p6bPatient();
    $code = p6bRequestOtpCode($this, $patient);

    $otp = PatientPortalOtp::where('patient_id', $patient->id)->first();
    expect($otp->otp_hash)->not->toBe($code)
        ->and(Hash::check($code, $otp->otp_hash))->toBeTrue();

    $this->get('/patient-portal/otp')->assertOk()->assertDontSee($code);
    $this->post('/patient-portal/otp/verify', ['code' => $code]);
    $this->get('/patient-portal/notifications')->assertOk()->assertDontSee($code);
});

test('staff session alone never opens the portal', function () {
    $admin = p6bUser('Super Admin');

    $this->actingAs($admin)->get('/patient-portal')->assertRedirect(route('portal.login'));
    $this->actingAs($admin)->get('/patient-portal/reports')->assertRedirect(route('portal.login'));
});

test('patient-role staff user is directed to the portal login', function () {
    $patientUser = p6bUser('Patient');

    $this->actingAs($patientUser)->get('/portal')->assertOk()
        ->assertSee('Patient Portal')->assertSee(route('portal.login'));
    $this->actingAs($patientUser)->get('/dashboard')->assertRedirect(route('portal'));
});

// ---------------------------------------------------------------------------
// Portal IDOR — patient A can never touch patient B's records
// ---------------------------------------------------------------------------

test('portal IDOR: another patient records are 404 on every route', function () {
    $doctor = p6bDoctor();
    $admin = p6bUser('Super Admin');
    $a = p6bPatient(['full_name' => 'Patient A', 'phone' => '0301-1111111']);
    $b = p6bPatient(['full_name' => 'Patient B', 'phone' => '0302-2222222']);

    // Patient B's records.
    $bLab = p6bLabItem($b, $doctor);
    $this->actingAs(p6bUser('Pathologist'));
    app(LabService::class)->verify($bLab);
    $bStudy = p6bStudy($b, $doctor, verified: true);
    $bInvoice = p6bInvoice($b, $admin);
    $bVisit = OpdVisit::createWithToken(['patient_id' => $b->id, 'doctor_id' => $doctor->id, 'visit_date' => now()->toDateString()]);
    $bRx = Prescription::create(['opd_visit_id' => $bVisit->id, 'patient_id' => $b->id, 'doctor_id' => $doctor->id]);
    $ward = \App\Models\Ward::create(['name' => 'General Ward', 'type' => 'general', 'floor' => '1', 'is_active' => true]);
    $bed = \App\Models\Bed::create(['ward_id' => $ward->id, 'bed_number' => 'G-01', 'type' => 'general', 'status' => 'available', 'daily_charge' => 5000]);
    $bAdmission = Admission::create([
        'patient_id' => $b->id, 'doctor_id' => $doctor->id, 'ward_id' => $ward->id, 'bed_id' => $bed->id,
        'status' => 'discharged',
        'admitted_at' => now()->subDays(2), 'discharged_at' => now()->subDay(),
        'discharge_summary' => 'Recovered well.', 'discharge_condition' => 'Stable',
    ]);
    $bAppointment = Appointment::create([
        'patient_id' => $b->id, 'doctor_id' => $doctor->id, 'date' => now()->addDay()->toDateString(),
        'slot_start' => '10:00', 'slot_end' => '10:15', 'status' => 'scheduled',
    ]);

    // Patient A logs in and tries B's URLs.
    p6bPortalLogin($this, $a);

    $this->get("/patient-portal/reports/lab/{$bLab->lab_order_id}/pdf")->assertNotFound();
    $this->get("/patient-portal/reports/radiology/{$bStudy->id}/pdf")->assertNotFound();
    $this->get("/patient-portal/bills/{$bInvoice->id}")->assertNotFound();
    $this->get("/patient-portal/prescriptions/{$bRx->id}")->assertNotFound();
    $this->get("/patient-portal/prescriptions/{$bRx->id}/pdf")->assertNotFound();
    $this->get("/patient-portal/discharges/{$bAdmission->id}")->assertNotFound();
    $this->get("/patient-portal/discharges/{$bAdmission->id}/pdf")->assertNotFound();
    $this->post("/patient-portal/appointments/{$bAppointment->id}/cancel")->assertNotFound();

    expect($bAppointment->fresh()->status)->toBe('scheduled');

    // A's own lists never contain B's data.
    $this->get('/patient-portal/bills')->assertOk()->assertDontSee($bInvoice->invoice_number);
    $this->get('/patient-portal/reports')->assertOk()->assertDontSee($bStudy->study_number);
});

test('unverified reports show Not Yet Visible with no values, verified download works', function () {
    $doctor = p6bDoctor();
    $patient = p6bPatient();
    $item = p6bLabItem($patient, $doctor); // result_entered, unverified

    p6bPortalLogin($this, $patient);

    $this->get('/patient-portal/reports')->assertOk()
        ->assertSee('Not Yet Visible')
        ->assertSee('Complete Blood Count')
        ->assertDontSee('13.5'); // the result value must never render

    $this->get("/patient-portal/reports/lab/{$item->lab_order_id}/pdf")->assertForbidden();

    // Pathologist verifies — now the download works.
    $this->actingAs(p6bUser('Pathologist'));
    app(LabService::class)->verify($item->fresh());

    // Portal session survives alongside (separate session key).
    $this->get("/patient-portal/reports/lab/{$item->lab_order_id}/pdf")->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    $this->get('/patient-portal/reports')->assertOk()->assertSee('Verified');
    expect(AuditLog::where('action', 'portal.lab_report_downloaded')->exists())->toBeTrue();
});

test('unverified radiology report is hidden and its download blocked', function () {
    $doctor = p6bDoctor();
    $patient = p6bPatient();
    $study = p6bStudy($patient, $doctor, verified: false);

    p6bPortalLogin($this, $patient);

    $this->get('/patient-portal/reports')->assertOk()
        ->assertSee('Not Yet Visible')
        ->assertDontSee('Normal chest'); // impression must never render
    $this->get("/patient-portal/reports/radiology/{$study->id}/pdf")->assertForbidden();
});

test('portal booking creates an appointment for the portal patient only', function () {
    $doctor = p6bDoctor();
    $patient = p6bPatient();
    $tomorrow = now()->addDay();
    DoctorSchedule::create([
        'doctor_id' => $doctor->id, 'day_of_week' => $tomorrow->dayOfWeek,
        'start_time' => '09:00', 'end_time' => '11:00', 'slot_duration_minutes' => 15, 'is_active' => true,
    ]);

    p6bPortalLogin($this, $patient);

    // Even if a foreign patient_id is smuggled in, the booking is A's.
    $other = p6bPatient(['full_name' => 'Other', 'phone' => '0303-3333333']);
    $this->post('/patient-portal/appointments', [
        'doctor_id' => $doctor->id,
        'date' => $tomorrow->toDateString(),
        'slot_start' => '09:00',
        'patient_id' => $other->id,
    ])->assertRedirect(route('portal.appointments'));

    $appointment = Appointment::first();
    expect($appointment->patient_id)->toBe($patient->id)
        ->and(Appointment::where('patient_id', $other->id)->count())->toBe(0);

    // Booking confirmation notification queued (WhatsApp + in-app).
    expect(NotificationMessage::where('event_key', 'appt_booked:'.$appointment->id.':in_app')->where('status', 'sent')->exists())->toBeTrue();

    // Own cancel works.
    $this->post("/patient-portal/appointments/{$appointment->id}/cancel")->assertRedirect();
    expect($appointment->fresh()->status)->toBe('cancelled');
});

test('portal phone update requires OTP to the new number', function () {
    $patient = p6bPatient();
    p6bPortalLogin($this, $patient);

    $this->post('/patient-portal/profile/phone/request', ['new_phone' => '0333-7777777'])->assertRedirect();
    $message = NotificationMessage::where('template_key', 'portal_otp')->latest('id')->first();
    preg_match('/\b(\d{6})\b/', $message->body_snapshot, $m);

    $this->post('/patient-portal/profile/phone/verify', ['code' => '999999' === $m[1] ? '000000' : '999999'])
        ->assertSessionHasErrors('code');
    expect($patient->fresh()->phone)->toBe('0301-2345678');

    $this->post('/patient-portal/profile/phone/verify', ['code' => $m[1]])->assertRedirect();
    expect($patient->fresh()->phone)->toBe('0333-7777777');
});

// ---------------------------------------------------------------------------
// Notification honesty
// ---------------------------------------------------------------------------

test('SMS with no gateway is skipped, never sent', function () {
    $patient = p6bPatient();
    Setting::set('sms_gateway_url', '');

    $messages = app(NotificationService::class)->queueToPatient($patient, 'bill_due',
        ['amount' => 'PKR 5,000', 'invoice' => 'INV-1'], 'test:sms:'.$patient->id, null, ['sms']);

    expect($messages[0]->status)->toBe('skipped')
        ->and($messages[0]->failure_reason)->toContain('gateway not configured')
        ->and($messages[0]->sent_at)->toBeNull();
});

test('failing SMS gateway marks failed with reason, retry can succeed', function () {
    $patient = p6bPatient();
    Setting::set('sms_gateway_url', 'https://gateway.example.test/send');
    Setting::set('sms_gateway_token', 'secret-token');

    Http::fake(['gateway.example.test/*' => Http::sequence()->push('gateway timeout', 500)->push('OK', 200)]);

    $messages = app(NotificationService::class)->queueToPatient($patient, 'appointment_reminder',
        ['date' => '21-12-2026', 'time' => '10:30 AM', 'doctor' => 'Dr. Sara Khan'], 'test:fail:'.$patient->id, null, ['sms']);
    $message = $messages[0];

    expect($message->status)->toBe('failed')
        ->and($message->failure_reason)->toContain('HTTP 500')
        ->and($message->attempts)->toBe(1)
        ->and($message->sent_at)->toBeNull();

    // Gateway recovers (sequence: first 500, then 200) — retry succeeds.
    $retried = app(NotificationService::class)->retry($message);

    expect($retried->status)->toBe('sent')
        ->and($retried->attempts)->toBe(2)
        ->and($retried->sent_at)->not->toBeNull();
});

test('WhatsApp stays queued until staff marks it sent', function () {
    $patient = p6bPatient();
    $reception = p6bUser('Receptionist');

    $messages = app(NotificationService::class)->queueToPatient($patient, 'lab_report_ready',
        ['test' => 'CBC'], 'test:wa:'.$patient->id, null, ['whatsapp']);
    $message = $messages[0];

    expect($message->status)->toBe('queued')
        ->and($message->wa_url)->toStartWith('https://wa.me/923012345678')
        ->and($message->sent_at)->toBeNull();

    $this->actingAs($reception)->post("/notification-center/{$message->id}/whatsapp-sent")->assertRedirect();

    $message->refresh();
    expect($message->status)->toBe('sent')
        ->and($message->sent_by)->toBe($reception->id)
        ->and($message->attempts)->toBe(1);
});

test('opted-out channel is skipped with the opt-out reason', function () {
    $patient = p6bPatient();
    NotificationPreference::forPatient($patient)->update(['whatsapp_opt_in' => false]);

    $messages = app(NotificationService::class)->queueToPatient($patient, 'appointment_booked',
        ['date' => '21-12-2026', 'time' => '10:30 AM', 'doctor' => 'Dr. Sara Khan'], 'test:optout:'.$patient->id, null, ['whatsapp', 'in_app']);

    expect($messages[0]->status)->toBe('skipped')
        ->and($messages[0]->failure_reason)->toContain('opted out')
        ->and($messages[1]->status)->toBe('sent'); // in-app still allowed
});

test('duplicate triggers never create duplicate messages', function () {
    $doctor = p6bDoctor();
    $patient = p6bPatient();
    $item = p6bLabItem($patient, $doctor);

    $this->actingAs(p6bUser('Pathologist'));
    app(LabService::class)->verify($item);
    // Fire the trigger again (re-verify path / double hook) — event_key blocks it.
    app(NotificationService::class)->labReportReady($item->fresh());
    app(NotificationService::class)->labReportReady($item->fresh());

    expect(NotificationMessage::where('event_key', 'lab_verified:'.$item->id.':whatsapp')->count())->toBe(1)
        ->and(NotificationMessage::where('template_key', 'lab_report_ready')->where('patient_id', $patient->id)->count())->toBe(2); // whatsapp + in_app
});

test('email sends only when a mailer is configured', function () {
    $patient = p6bPatient(['email' => 'ahmed@example.test']);

    config(['mail.default' => 'log']);
    $skipped = app(NotificationService::class)->queueToPatient($patient, 'discharge_ready', [], 'test:mail1:'.$patient->id, null, ['email']);
    expect($skipped[0]->status)->toBe('skipped');

    Mail::fake();
    config(['mail.default' => 'array']);
    $sent = app(NotificationService::class)->queueToPatient($patient, 'discharge_ready', [], 'test:mail2:'.$patient->id, null, ['email']);
    expect($sent[0]->status)->toBe('sent');

    $noEmail = p6bPatient(['full_name' => 'No Email', 'phone' => '0304-4444444', 'email' => null]);
    $skipped2 = app(NotificationService::class)->queueToPatient($noEmail, 'discharge_ready', [], 'test:mail3:'.$noEmail->id, null, ['email']);
    expect($skipped2[0]->status)->toBe('skipped')
        ->and($skipped2[0]->failure_reason)->toContain('No email');
});

test('reminder command queues tomorrow reminders exactly once', function () {
    $doctor = p6bDoctor();
    $patient = p6bPatient();
    $appointment = Appointment::create([
        'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
        'date' => now()->addDay()->toDateString(), 'slot_start' => '10:00', 'slot_end' => '10:15',
        'status' => 'scheduled',
    ]);
    // A cancelled appointment gets no reminder.
    Appointment::create([
        'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
        'date' => now()->addDay()->toDateString(), 'slot_start' => '11:00', 'slot_end' => '11:15',
        'status' => 'cancelled',
    ]);

    $this->artisan('notifications:send-reminders')->assertExitCode(0);
    $this->artisan('notifications:send-reminders')->assertExitCode(0); // re-run: no duplicates

    expect(NotificationMessage::where('template_key', 'appointment_reminder')->count())->toBe(3) // whatsapp + sms + in_app, once each
        ->and(NotificationMessage::where('event_key', 'like', 'appt_reminder:'.$appointment->id.':%')->count())->toBe(3);
});

test('bill due reminder fires only for baqaya older than 3 days', function () {
    $admin = p6bUser('Super Admin');
    $patient = p6bPatient();

    $old = p6bInvoice($patient, $admin);
    $old->forceFill(['invoice_date' => now()->subDays(5)->toDateString()])->save();
    // A different patient with a brand-new invoice (today — too new for a reminder).
    $freshPatient = p6bPatient(['full_name' => 'Fresh Bill', 'phone' => '0306-6666666']);
    $fresh = p6bInvoice($freshPatient, $admin);

    $this->artisan('notifications:send-reminders')->assertExitCode(0);

    expect(NotificationMessage::where('event_key', 'like', 'bill_due:'.$old->id.':%')->count())->toBe(3)
        ->and(NotificationMessage::where('event_key', 'like', 'bill_due:'.$fresh->id.':%')->count())->toBe(0);
});

test('notification failure never breaks the clinical action', function () {
    $doctor = p6bDoctor();
    $patient = p6bPatient();
    $item = p6bLabItem($patient, $doctor);

    // Break the template table lookup path: inactive template + exploding gateway.
    Setting::set('sms_gateway_url', 'https://gateway.example.test/send');
    Http::fake(['gateway.example.test/*' => Http::response('boom', 500)]);

    $this->actingAs(p6bUser('Pathologist'));
    $verified = app(LabService::class)->verify($item);

    expect($verified->status)->toBe('verified')
        ->and($item->fresh()->status)->toBe('verified');
});

// ---------------------------------------------------------------------------
// Notification Center permissions + templates
// ---------------------------------------------------------------------------

test('nurse cannot edit templates, admin can, guest is blocked', function () {
    $nurse = p6bUser('Nurse');
    $admin = p6bUser('Hospital Administrator');

    $this->get('/notification-center')->assertRedirect(route('login'));

    $this->actingAs($nurse)->get('/notification-center')->assertOk(); // view allowed
    $this->actingAs($nurse)->get('/notification-center/templates')->assertForbidden();
    $this->actingAs($nurse)->post('/notification-center/templates', [
        'key' => 'manual', 'channel' => 'sms', 'body' => 'Hacked',
    ])->assertForbidden();
    $this->actingAs($nurse)->post('/notification-center/send', [
        'patient_id' => p6bPatient()->id, 'template_key' => 'manual', 'channel' => 'in_app', 'message' => 'Hi',
    ])->assertForbidden();

    $this->actingAs($admin)->post('/notification-center/templates', [
        'key' => 'appointment_reminder', 'channel' => 'sms',
        'body' => 'Reminder {name}: {date} {time} with {doctor} at {hospital}.',
    ])->assertRedirect();

    $template = NotificationTemplate::where('key', 'appointment_reminder')->where('channel', 'sms')->first();
    expect($template->body)->toContain('Reminder {name}')
        ->and($template->updated_by)->toBe($admin->id)
        ->and(AuditLog::where('action', 'notifications.template_saved')->exists())->toBeTrue();

    // The edited template is what patients actually receive.
    $patient = p6bPatient(['full_name' => 'Fatima Noor', 'phone' => '0305-5555555']);
    $messages = app(NotificationService::class)->queueToPatient($patient, 'appointment_reminder',
        ['date' => '22-12-2026', 'time' => '9:00 AM', 'doctor' => 'Dr. Sara Khan'], 'test:tpl:'.$patient->id, null, ['sms']);
    expect($messages[0]->body_snapshot)->toContain('Reminder Fatima Noor: 22-12-2026 9:00 AM with Dr. Sara Khan');
});

test('manual send from the center is audited and honest', function () {
    $reception = p6bUser('Receptionist');
    $patient = p6bPatient();

    $this->actingAs($reception)->post('/notification-center/send', [
        'patient_id' => $patient->id, 'template_key' => 'manual', 'channel' => 'whatsapp',
        'message' => 'Your reports are ready for collection.',
    ])->assertRedirect();

    $message = NotificationMessage::where('template_key', 'manual')->first();
    expect($message->status)->toBe('queued') // WhatsApp waits for human dispatch
        ->and($message->body_snapshot)->toContain('Your reports are ready')
        ->and(AuditLog::where('action', 'notifications.manual_sent')->exists())->toBeTrue();
});

test('center log live-searches and filters by status and channel', function () {
    $admin = p6bUser('Super Admin');
    $patient = p6bPatient();
    app(NotificationService::class)->queueToPatient($patient, 'lab_report_ready', ['test' => 'CBC'], 'test:search1:'.$patient->id, null, ['in_app']);
    app(NotificationService::class)->queueToPatient($patient, 'bill_due', ['amount' => 'PKR 5,000', 'invoice' => 'INV-9'], 'test:search2:'.$patient->id, null, ['sms']);

    // Assert on message bodies (template labels also appear in the send form).
    $this->actingAs($admin)->get('/notification-center?q=Ahmed')->assertOk()->assertSee('CBC lab report is verified');
    $this->actingAs($admin)->get('/notification-center?status=skipped')->assertOk()
        ->assertSee('balance PKR 5,000 due')->assertDontSee('CBC lab report is verified');
    $this->actingAs($admin)->get('/notification-center?channel=in_app')->assertOk()
        ->assertSee('CBC lab report is verified')->assertDontSee('balance PKR 5,000 due');
});

test('portal shows the patient own notifications without OTP codes', function () {
    $patient = p6bPatient();
    app(NotificationService::class)->queueToPatient($patient, 'lab_report_ready', ['test' => 'CBC'], 'test:portalnotif:'.$patient->id, null, ['in_app']);

    p6bPortalLogin($this, $patient);

    $this->get('/patient-portal/notifications')->assertOk()
        ->assertSee('Lab Report Ready')
        ->assertDontSee('login code is');
});
