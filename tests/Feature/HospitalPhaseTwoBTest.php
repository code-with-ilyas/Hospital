<?php

use App\Models\Appointment;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\DoctorLeave;
use App\Models\DoctorSchedule;
use App\Models\OpdVisit;
use App\Models\Patient;
use App\Models\User;
use App\Services\SlotService;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(SettingsSeeder::class);
    $this->seed(DepartmentSeeder::class);
});

function p2bUser(string $role, ?string $emailSuffix = null): User
{
    $emailSuffix ??= strtolower(str_replace(' ', '.', $role));
    $user = User::create([
        'name' => $role.' User',
        'email' => $emailSuffix.'.p2b@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $user->assignRole($role);

    return $user;
}

function p2bPatient(array $attrs = []): Patient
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

/** Doctor with a 09:00–11:00 schedule (15-min slots) on the given date's weekday. */
function p2bDoctor(string $name = 'Dr. Test', ?string $forDate = null, ?int $userId = null): Doctor
{
    $dept = Department::first();
    $doctor = Doctor::create([
        'name' => $name,
        'specialization' => 'General Physician',
        'department_id' => $dept?->id,
        'qualifications' => 'MBBS',
        'consultation_fee' => 2000,
        'experience_years' => 5,
        'is_active' => true,
        'is_available' => true,
        'user_id' => $userId,
    ]);

    $date = Carbon::parse($forDate ?? now()->addDay()->toDateString());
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

function p2bBook(User $as, Patient $patient, Doctor $doctor, string $date, string $slot = '09:00')
{
    return test()->actingAs($as)->post('/appointments', [
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'date' => $date,
        'slot_start' => $slot,
        'type' => 'consultation',
    ]);
}

test('double-booking is blocked at the database level and cancel frees the slot', function () {
    $receptionist = p2bUser('Receptionist');
    $date = now()->addDay()->toDateString();
    $doctor = p2bDoctor('Dr. Slot', $date);
    $p1 = p2bPatient(['full_name' => 'First Patient']);
    $p2 = p2bPatient(['full_name' => 'Second Patient', 'phone' => '0302-2222222']);

    p2bBook($receptionist, $p1, $doctor, $date)->assertRedirect();
    expect(Appointment::count())->toBe(1);

    // Same slot again via UI → friendly validation error, no second booking.
    p2bBook($receptionist, $p2, $doctor, $date)->assertSessionHasErrors('slot_start');
    expect(Appointment::count())->toBe(1);

    // Raw DB insert with the same active key → unique constraint violation.
    $first = Appointment::first();
    expect(fn () => Appointment::create([
        'patient_id' => $p2->id, 'doctor_id' => $doctor->id, 'department_id' => $doctor->department_id,
        'date' => $date, 'slot_start' => '09:00', 'slot_end' => '09:15', 'fee' => 2000, 'status' => 'scheduled',
    ]))->toThrow(QueryException::class);

    // Cancel frees the slot; rebooking succeeds.
    $this->actingAs($receptionist)->post("/appointments/{$first->id}/cancel", ['cancelled_reason' => 'Patient busy'])
        ->assertRedirect()->assertSessionHas('success');
    expect($first->fresh()->active_slot_key)->toBeNull();

    p2bBook($receptionist, $p2, $doctor, $date)->assertRedirect();
    expect(Appointment::active()->count())->toBe(1)
        ->and(Appointment::active()->first()->patient_id)->toBe($p2->id);
});

test('slots exclude approved leave days and booked slots', function () {
    $date = now()->addDay()->toDateString();
    $doctor = p2bDoctor('Dr. Leave', $date);
    $slots = app(SlotService::class);

    expect($slots->slotsFor($doctor, $date))->toHaveCount(8); // 09:00–11:00 @15min

    DoctorLeave::create([
        'doctor_id' => $doctor->id, 'from_date' => $date, 'to_date' => $date,
        'reason' => 'Conference', 'status' => 'approved',
    ]);
    expect($slots->slotsFor($doctor, $date))->toBeEmpty();

    DoctorLeave::where('doctor_id', $doctor->id)->delete();
    $patient = p2bPatient();
    Appointment::create([
        'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'department_id' => $doctor->department_id,
        'date' => $date, 'slot_start' => '09:00', 'slot_end' => '09:15', 'fee' => 2000, 'status' => 'scheduled',
    ]);

    $after = collect($slots->slotsFor($doctor, $date));
    expect($after->firstWhere('start', '09:00')['available'])->toBeFalse()
        ->and($after->firstWhere('start', '09:15')['available'])->toBeTrue();
});

test('check-in creates an OPD visit with a token and token sequences are per doctor per day', function () {
    $receptionist = p2bUser('Receptionist');
    $today = now()->toDateString();
    $d1 = p2bDoctor('Dr. One', $today);
    $d2 = p2bDoctor('Dr. Two', $today);
    $p1 = p2bPatient(['full_name' => 'Patient One']);
    $p2 = p2bPatient(['full_name' => 'Patient Two', 'phone' => '0303-3333333']);
    $p3 = p2bPatient(['full_name' => 'Patient Three', 'phone' => '0304-4444444']);

    $a1 = Appointment::create(['patient_id' => $p1->id, 'doctor_id' => $d1->id, 'department_id' => $d1->department_id, 'date' => $today, 'slot_start' => '09:00', 'slot_end' => '09:15', 'fee' => 2000, 'status' => 'confirmed']);
    $a2 = Appointment::create(['patient_id' => $p2->id, 'doctor_id' => $d1->id, 'department_id' => $d1->department_id, 'date' => $today, 'slot_start' => '09:15', 'slot_end' => '09:30', 'fee' => 2000, 'status' => 'confirmed']);
    $a3 = Appointment::create(['patient_id' => $p3->id, 'doctor_id' => $d2->id, 'department_id' => $d2->department_id, 'date' => $today, 'slot_start' => '09:00', 'slot_end' => '09:15', 'fee' => 2000, 'status' => 'confirmed']);

    $this->actingAs($receptionist)->post("/appointments/{$a1->id}/check-in")->assertRedirect();
    $this->actingAs($receptionist)->post("/appointments/{$a2->id}/check-in")->assertRedirect();
    $this->actingAs($receptionist)->post("/appointments/{$a3->id}/check-in")->assertRedirect();

    expect($a1->fresh()->status)->toBe('checked_in');

    $v1 = OpdVisit::where('appointment_id', $a1->id)->first();
    $v2 = OpdVisit::where('appointment_id', $a2->id)->first();
    $v3 = OpdVisit::where('appointment_id', $a3->id)->first();

    expect($v1->token_number)->toBe(1)->and($v1->status)->toBe('waiting')
        ->and($v2->token_number)->toBe(2)
        ->and($v3->token_number)->toBe(1); // independent sequence for doctor 2
});

test('queue transitions: call in, complete creates the OPD bill', function () {
    $doctorUser = p2bUser('Doctor');
    $today = now()->toDateString();
    $doctor = p2bDoctor('Dr. Queue', $today, $doctorUser->id);
    $patient = p2bPatient();

    $visit = OpdVisit::createWithToken([
        'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
        'visit_date' => $today, 'source' => 'walk_in',
    ]);
    expect($visit->status)->toBe('waiting');

    $this->actingAs($doctorUser)->post("/opd/{$visit->id}/call-next")
        ->assertRedirect(route('opd.consultation', $visit));
    expect($visit->fresh()->status)->toBe('in_consultation')
        ->and($visit->fresh()->started_at)->not->toBeNull();

    $this->actingAs($doctorUser)->post("/opd/{$visit->id}/complete")->assertRedirect();
    $visit->refresh();
    expect($visit->status)->toBe('completed')
        ->and($visit->completed_at)->not->toBeNull()
        ->and($visit->bill)->not->toBeNull()
        ->and((float) $visit->bill->total)->toBe(2000.0)
        ->and($visit->bill->status)->toBe('unpaid');
});

test('a doctor cannot open another doctor consultation (403)', function () {
    $ownerUser = p2bUser('Doctor', 'doctor.owner');
    $otherUser = p2bUser('Doctor', 'doctor.other');
    $today = now()->toDateString();
    $owner = p2bDoctor('Dr. Owner', $today, $ownerUser->id);
    $other = p2bDoctor('Dr. Other', $today, $otherUser->id);
    $patient = p2bPatient();

    $visit = OpdVisit::createWithToken(['patient_id' => $patient->id, 'doctor_id' => $owner->id, 'visit_date' => $today, 'source' => 'walk_in']);

    $this->actingAs($otherUser)->get("/opd/{$visit->id}/consultation")->assertForbidden();
    $this->actingAs($otherUser)->post("/opd/{$visit->id}/consultation", ['diagnosis' => 'Hacked'])->assertForbidden();
    $this->actingAs($ownerUser)->get("/opd/{$visit->id}/consultation")->assertOk();
});

test('prescription saves with items and the PDF returns 200', function () {
    $doctorUser = p2bUser('Doctor');
    $today = now()->toDateString();
    $doctor = p2bDoctor('Dr. Rx', $today, $doctorUser->id);
    $patient = p2bPatient(['allergies' => 'Penicillin']);

    $visit = OpdVisit::createWithToken(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'visit_date' => $today, 'source' => 'walk_in']);

    $this->actingAs($doctorUser)->post("/opd/{$visit->id}/consultation", [
        'symptoms' => 'Fever and sore throat',
        'diagnosis' => 'Acute tonsillitis',
        'medicines' => [
            ['medicine_name' => 'Paracetamol 500mg', 'dosage' => '1 tablet', 'frequency' => '1+1+1', 'duration_days' => 5, 'instructions' => 'After food'],
            ['medicine_name' => 'Cetirizine 10mg', 'dosage' => '1 tablet', 'frequency' => '0+0+1', 'duration_days' => 5, 'instructions' => 'At bedtime'],
            ['medicine_name' => '', 'dosage' => '', 'frequency' => '', 'duration_days' => '', 'instructions' => ''],
        ],
        'requests' => [['type' => 'lab', 'test_name' => 'CBC', 'notes' => 'Urgent']],
    ])->assertRedirect()->assertSessionHas('success');

    $visit->refresh();
    expect($visit->diagnosis)->toBe('Acute tonsillitis')
        ->and($visit->prescription)->not->toBeNull()
        ->and($visit->prescription->items)->toHaveCount(2)
        ->and($visit->requests)->toHaveCount(1)
        ->and($visit->requests->first()->status)->toBe('pending');

    $this->actingAs($doctorUser)->get("/opd/{$visit->id}/prescription")
        ->assertOk()->assertSee('Paracetamol 500mg')->assertSee('Penicillin');

    $response = $this->actingAs($doctorUser)->get("/opd/{$visit->id}/prescription/pdf");
    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
});

test('follow-up date creates a follow-up appointment in a free slot', function () {
    $doctorUser = p2bUser('Doctor');
    $today = now()->toDateString();
    $doctor = p2bDoctor('Dr. Follow', $today, $doctorUser->id);
    // Schedule the follow-up weekday too.
    $followDate = now()->addDays(7);
    DoctorSchedule::firstOrCreate(
        ['doctor_id' => $doctor->id, 'day_of_week' => $followDate->dayOfWeek, 'start_time' => '09:00'],
        ['end_time' => '11:00', 'slot_duration_minutes' => 15, 'is_active' => true]
    );
    $patient = p2bPatient();
    $visit = OpdVisit::createWithToken(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'visit_date' => $today, 'source' => 'walk_in']);

    $this->actingAs($doctorUser)->post("/opd/{$visit->id}/consultation", [
        'diagnosis' => 'Improving',
        'follow_up_date' => $followDate->toDateString(),
    ])->assertRedirect();

    $followUp = Appointment::where('patient_id', $patient->id)->where('type', 'follow_up')->first();
    expect($followUp)->not->toBeNull()
        ->and($followUp->date->toDateString())->toBe($followDate->toDateString())
        ->and($followUp->status)->toBe('scheduled');
});

test('OPD payment updates bill status partial then paid', function () {
    $cashier = p2bUser('Cashier');
    $today = now()->toDateString();
    $doctor = p2bDoctor('Dr. Bill', $today);
    $patient = p2bPatient();
    $visit = OpdVisit::createWithToken(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'visit_date' => $today, 'source' => 'walk_in']);
    $visit->update(['status' => 'completed', 'completed_at' => now()]);
    $bill = $visit->ensureBill();

    $this->actingAs($cashier)->post("/opd/{$visit->id}/payment", ['amount' => 500, 'payment_method' => 'cash'])
        ->assertRedirect()->assertSessionHas('success');
    expect($bill->fresh()->status)->toBe('partial')->and($bill->fresh()->balance())->toBe(1500.0);

    $this->actingAs($cashier)->post("/opd/{$visit->id}/payment", ['amount' => 1500, 'payment_method' => 'card'])
        ->assertRedirect();
    expect($bill->fresh()->status)->toBe('paid')->and($bill->fresh()->balance())->toBe(0.0);

    $this->actingAs($cashier)->get("/opd/{$visit->id}/receipt")->assertOk()->assertSee('PAID IN FULL');
});

test('reschedule frees the old slot and links the new booking', function () {
    $receptionist = p2bUser('Receptionist');
    $date = now()->addDay()->toDateString();
    $doctor = p2bDoctor('Dr. Move', $date);
    $patient = p2bPatient();

    p2bBook($receptionist, $patient, $doctor, $date, '09:00')->assertRedirect();
    $original = Appointment::first();

    $this->actingAs($receptionist)->post("/appointments/{$original->id}/reschedule", [
        'date' => $date, 'slot_start' => '10:00',
    ])->assertRedirect()->assertSessionHas('success');

    $original->refresh();
    $new = Appointment::where('rescheduled_from_id', $original->id)->first();
    expect($original->status)->toBe('cancelled')->and($original->active_slot_key)->toBeNull()
        ->and($new)->not->toBeNull()
        ->and(\Illuminate\Support\Carbon::parse($new->slot_start)->format('H:i'))->toBe('10:00');

    // Old slot is bookable again.
    $other = p2bPatient(['full_name' => 'Other Patient', 'phone' => '0305-5555555']);
    p2bBook($receptionist, $other, $doctor, $date, '09:00')->assertRedirect();
    expect(Appointment::active()->count())->toBe(2);
});

test('walk-in registration issues a token and quick-register creates the patient', function () {
    $receptionist = p2bUser('Receptionist');
    $today = now()->toDateString();
    $doctor = p2bDoctor('Dr. Walk', $today);

    $this->actingAs($receptionist)->post('/opd/walk-in', [
        'doctor_id' => $doctor->id,
        'quick_name' => 'Walk In Person',
        'quick_phone' => '0321-9999999',
        'quick_gender' => 'female',
        'chief_complaint' => 'Headache',
    ])->assertRedirect()->assertSessionHas('success');

    $patient = Patient::where('full_name', 'Walk In Person')->first();
    expect($patient)->not->toBeNull()->and($patient->mr_number)->toStartWith('MR-');
    $visit = OpdVisit::where('patient_id', $patient->id)->first();
    expect($visit->source)->toBe('walk_in')->and($visit->token_number)->toBe(1);
});

test('nurse can save vitals but cannot save a consultation', function () {
    $nurse = p2bUser('Nurse');
    $today = now()->toDateString();
    $doctor = p2bDoctor('Dr. Vitals', $today);
    $patient = p2bPatient();
    $visit = OpdVisit::createWithToken(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'visit_date' => $today, 'source' => 'walk_in']);

    $this->actingAs($nurse)->post("/opd/{$visit->id}/vitals", ['bp_systolic' => 120, 'bp_diastolic' => 80, 'pulse' => 72])
        ->assertRedirect()->assertSessionHas('success');
    expect($visit->fresh()->bpLabel())->toBe('120/80');

    $this->actingAs($nurse)->post("/opd/{$visit->id}/consultation", ['diagnosis' => 'Nurse diagnosis'])
        ->assertForbidden();
    expect($visit->fresh()->diagnosis)->toBeNull();
});

test('cancelling notifies the waiting list and the freed slot can be booked from it', function () {
    $receptionist = p2bUser('Receptionist');
    $date = now()->addDay()->toDateString();
    $doctor = p2bDoctor('Dr. Wait', $date);
    $booked = p2bPatient(['full_name' => 'Booked Patient']);
    $waiting = p2bPatient(['full_name' => 'Waiting Patient', 'phone' => '0306-6666666']);

    p2bBook($receptionist, $booked, $doctor, $date, '09:00')->assertRedirect();
    $appointment = Appointment::first();

    $this->actingAs($receptionist)->post('/appointments/waitlist', [
        'patient_id' => $waiting->id, 'doctor_id' => $doctor->id,
        'preferred_date' => $date, 'preferred_slot_start' => '09:00',
    ])->assertRedirect();

    $this->actingAs($receptionist)->post("/appointments/{$appointment->id}/cancel", ['cancelled_reason' => 'Cancelled by patient'])
        ->assertRedirect();

    $entry = \App\Models\AppointmentWaitlist::first();
    expect($entry->status)->toBe('notified')
        ->and(\App\Models\AppNotification::where('title', 'Waiting list: slot freed')->exists())->toBeTrue();

    $this->actingAs($receptionist)->post("/appointments/waitlist/{$entry->id}/book")->assertRedirect();
    expect($entry->fresh()->status)->toBe('booked')
        ->and(Appointment::active()->where('patient_id', $waiting->id)->exists())->toBeTrue();
});

test('appointments and OPD pages load for reception and dashboard KPIs are real', function () {
    $receptionist = p2bUser('Receptionist');
    $today = now()->toDateString();
    $doctor = p2bDoctor('Dr. Dash', $today);
    $patient = p2bPatient();
    Appointment::create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'department_id' => $doctor->department_id, 'date' => $today, 'slot_start' => '09:00', 'slot_end' => '09:15', 'fee' => 2000, 'status' => 'confirmed']);
    OpdVisit::createWithToken(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'visit_date' => $today, 'source' => 'walk_in']);

    $this->actingAs($receptionist)->get('/appointments')->assertOk()->assertSee('Book Appointment');
    $this->actingAs($receptionist)->get('/appointments/create')->assertOk()->assertSee('Available Slots');
    $this->actingAs($receptionist)->get('/appointments/calendar?view=month')->assertOk()->assertSee('Appointment Calendar');
    $this->actingAs($receptionist)->get('/opd')->assertOk()->assertSee('OPD Queue')->assertSee('Walk-in Registration');
    $this->actingAs($receptionist)->get('/dashboard')->assertOk()->assertSee("Today's Appointments");

    $kpis = collect(app(\App\Services\DashboardService::class)->kpis())->keyBy('key');
    expect($kpis['appointments_today']['value'])->toBe(1)
        ->and($kpis['opd_waiting']['value'])->toBe(1);
});
