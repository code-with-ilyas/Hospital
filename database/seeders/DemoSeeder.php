<?php

namespace Database\Seeders;

use App\Models\AppNotification;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\DoctorAttendance;
use App\Models\DoctorLeave;
use App\Models\DoctorSchedule;
use App\Models\Patient;
use App\Models\User;
use App\Support\AccessControl;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Demo data for local/testing ONLY. Runs when SEED_DEMO_USERS=true and the
 * app is not in production. Never seed demo users on a live hospital system.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production') || ! filter_var(env('SEED_DEMO_USERS', false), FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $password = Hash::make('password');

        foreach (AccessControl::roles() as $role) {
            if ($role === 'Super Admin') {
                continue;
            }
            $slug = Str::slug($role);
            $user = User::updateOrCreate(
                ['email' => "{$slug}@hospital.local"],
                ['name' => $role.' (Demo)', 'password' => $password, 'is_active' => true, 'email_verified_at' => now()]
            );
            $user->syncRoles([$role]);
        }

        $departments = Department::pluck('id', 'slug');
        $doctors = [
            ['Dr. Ahmed Raza', 'Consultant Cardiologist', 'cardiology', 'MBBS, FCPS (Cardiology)', 3000, 14, true],
            ['Dr. Fatima Khan', 'Consultant Gynecologist', 'gynecology', 'MBBS, FCPS (Gynecology)', 2500, 11, true],
            ['Dr. Usman Tariq', 'Orthopedic Surgeon', 'orthopedics', 'MBBS, MS (Orthopedics)', 2800, 12, true],
            ['Dr. Ayesha Malik', 'Pediatrician', 'pediatrics', 'MBBS, FCPS (Pediatrics)', 2000, 9, true],
            ['Dr. Bilal Hussain', 'General Physician', 'general-medicine', 'MBBS, FCPS (Medicine)', 1800, 10, true],
            ['Dr. Hira Shahid', 'Dermatologist', 'dermatology', 'MBBS, FCPS (Dermatology)', 2200, 8, true],
        ];

        foreach ($doctors as [$name, $spec, $dept, $qual, $fee, $exp, $featured]) {
            Doctor::updateOrCreate(
                ['name' => $name],
                [
                    'specialization' => $spec,
                    'department_id' => $departments[$dept] ?? null,
                    'qualifications' => $qual,
                    'consultation_fee' => $fee,
                    'experience_years' => $exp,
                    'bio' => "{$name} is a senior specialist providing evidence-based, patient-centred care.",
                    'is_featured' => $featured,
                    'is_available' => true,
                    'is_active' => true,
                ]
            );
        }

        // Link the demo Doctor user to the first doctor profile (My Schedule demo).
        $doctorUser = User::where('email', 'doctor@hospital.local')->first();
        $firstDoctor = Doctor::orderBy('id')->first();
        if ($doctorUser && $firstDoctor && ! $firstDoctor->user_id) {
            $firstDoctor->update(['user_id' => $doctorUser->id]);
        }

        // Weekly schedules (Mon–Sat mornings, some evenings) for demo doctors.
        foreach (Doctor::all() as $index => $doctor) {
            foreach ([1, 2, 3, 4, 5, 6] as $day) {
                DoctorSchedule::firstOrCreate(
                    ['doctor_id' => $doctor->id, 'day_of_week' => $day, 'start_time' => '09:00'],
                    ['end_time' => '13:00', 'slot_duration_minutes' => 15, 'is_active' => true]
                );
            }
            if ($index % 2 === 0) {
                DoctorSchedule::firstOrCreate(
                    ['doctor_id' => $doctor->id, 'day_of_week' => 1, 'start_time' => '17:00'],
                    ['end_time' => '20:00', 'slot_duration_minutes' => 20, 'is_active' => true]
                );
            }
        }

        // One approved leave (next week) + today's attendance.
        $admin = User::role('Hospital Administrator')->first() ?? User::role('Super Admin')->first();
        if ($firstDoctor) {
            DoctorLeave::firstOrCreate(
                ['doctor_id' => $firstDoctor->id, 'from_date' => now()->addDays(7)->toDateString()],
                [
                    'to_date' => now()->addDays(9)->toDateString(),
                    'reason' => 'Annual leave (demo)',
                    'status' => 'approved',
                    'approved_by' => $admin?->id,
                ]
            );
        }
        foreach (Doctor::all() as $doctor) {
            DoctorAttendance::updateOrCreate(
                ['doctor_id' => $doctor->id, 'date' => now()->toDateString()],
                ['status' => 'present', 'check_in' => '08:55', 'check_out' => null]
            );
        }

        // Sample patients (Pakistani names, formatted CNICs) — initials avatars, no photos.
        $patients = [
            ['Muhammad Ahmad', 'male', '1990-05-14', 'B+', '0301-2345678', '35202-1234567-1', 'Penicillin', 'Diabetes Type 2'],
            ['Fatima Bibi', 'female', '1985-09-02', 'O+', '0321-9876543', '35202-2345678-2', null, 'Hypertension'],
            ['Ali Hassan', 'male', '2001-01-25', 'A+', '0333-4567890', '35201-3456789-3', 'Dust', null],
            ['Ayesha Khan', 'female', '1998-11-30', 'AB+', '0345-1122334', '35202-4567890-4', null, 'Asthma'],
            ['Usman Ghani', 'male', '1978-03-17', 'O-', '0300-7654321', '35202-5678901-5', 'Sulfa drugs', 'Hypertension, Diabetes'],
            ['Maryam Nawaz', 'female', '2015-06-08', 'B-', '0322-3344556', '35202-6789012-6', null, null],
            ['Bilal Ahmed', 'male', '1993-12-01', 'A-', '0312-6677889', '35201-7890123-7', 'Peanuts', null],
            ['Hira Shahid', 'female', '1996-04-19', 'O+', '0334-9900112', '35202-8901234-8', null, 'Migraine'],
            ['Shahid Mehmood', 'male', '1969-08-23', 'B+', '0302-2233445', '35202-9012345-9', null, 'Heart disease'],
            ['Zainab Tariq', 'female', '2005-02-11', 'AB-', '0323-5566778', '35202-0123456-0', 'Latex', null],
            ['Hamza Sheikh', 'male', '1988-07-07', 'A+', '0341-8899001', '35201-1122334-1', null, 'Hepatitis B (treated)'],
            ['Noor Fatima', 'female', '2020-10-15', 'O+', '0305-4455667', '35202-2233445-2', null, null],
        ];
        foreach ($patients as $i => [$name, $gender, $dob, $blood, $phone, $cnic, $allergies, $diseases]) {
            Patient::firstOrCreate(
                ['cnic' => $cnic],
                [
                    'full_name' => $name,
                    'gender' => $gender,
                    'date_of_birth' => $dob,
                    'blood_group' => $blood,
                    'phone' => $phone,
                    'email' => Str::slug($name, '.').'@example.com',
                    'address' => 'House '.(10 + $i).', Street '.(1 + $i).', Lahore, Pakistan',
                    'emergency_contact_name' => 'Family Member',
                    'emergency_contact_phone' => '0300-00000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                    'emergency_contact_relation' => 'Father',
                    'allergies' => $allergies,
                    'existing_diseases' => $diseases,
                    'status' => 'active',
                ]
            );
            // Spread registrations over the last ~3 weeks for the trend chart.
            $patient = Patient::where('cnic', $cnic)->first();
            if ($patient) {
                $patient->forceFill(['created_at' => now()->subDays($i * 2)])->saveQuietly();
            }
        }

        // ---- Phase 2B demo: today's appointments + OPD queue ----
        if (\Illuminate\Support\Facades\Schema::hasTable('appointments')) {
            $today = now()->toDateString();
            $todayDow = now()->dayOfWeek;

            // Make sure demo doctors have a clinic today (even on Sunday).
            foreach (Doctor::all() as $doctor) {
                DoctorSchedule::firstOrCreate(
                    ['doctor_id' => $doctor->id, 'day_of_week' => $todayDow, 'start_time' => '09:00'],
                    ['end_time' => '13:00', 'slot_duration_minutes' => 15, 'is_active' => true]
                );
            }

            $demoDoctors = Doctor::orderBy('id')->take(3)->get();
            $demoPatients = Patient::orderBy('id')->get();
            $reception = User::where('email', 'receptionist@hospital.local')->first();
            $doctorUser2 = User::where('email', 'doctor@hospital.local')->first();

            $book = function (Doctor $doctor, Patient $patient, string $start, string $status = 'scheduled', ?string $type = 'consultation') use ($today, $reception) {
                $end = \Illuminate\Support\Carbon::parse($start)->addMinutes(15)->format('H:i');
                return \App\Models\Appointment::firstOrCreate(
                    ['doctor_id' => $doctor->id, 'date' => $today, 'slot_start' => $start, 'patient_id' => $patient->id],
                    [
                        'department_id' => $doctor->department_id,
                        'slot_end' => $end,
                        'type' => $type,
                        'fee' => $doctor->consultation_fee,
                        'status' => $status,
                        'notes' => 'Demo booking (Phase 2B)',
                        'created_by' => $reception?->id,
                    ]
                );
            };

            if ($demoDoctors->count() >= 2 && $demoPatients->count() >= 6) {
                $d1 = $demoDoctors[0]; // Dr. Ahmed Raza (Cardiology) — linked doctor user
                $d2 = $demoDoctors[1];

                // Doctor 1: one completed (prescription + paid bill), one in
                // consultation, one waiting, plus two upcoming.
                $completedAppt = $book($d1, $demoPatients[0], '09:00', 'completed');
                $inConsultAppt = $book($d1, $demoPatients[1], '09:15', 'checked_in');
                $waitingAppt = $book($d1, $demoPatients[2], '09:30', 'checked_in');
                $book($d1, $demoPatients[3], '09:45', 'confirmed');
                $book($d1, $demoPatients[4], '10:00', 'scheduled', 'follow_up');

                $makeVisit = function (\App\Models\Appointment $appt, string $status) {
                    $visit = \App\Models\OpdVisit::firstOrCreate(
                        ['appointment_id' => $appt->id],
                        [
                            'patient_id' => $appt->patient_id,
                            'doctor_id' => $appt->doctor_id,
                            'visit_date' => $appt->date->toDateString(),
                            'token_number' => 0, // replaced below on create
                            'token' => 'TMP',
                            'source' => 'appointment',
                            'status' => $status,
                            'checked_in_at' => now()->subMinutes(30),
                        ]
                    );
                    if ($visit->token === 'TMP') {
                        $next = (int) \App\Models\OpdVisit::where('doctor_id', $appt->doctor_id)
                            ->whereDate('visit_date', $appt->date->toDateString())->max('token_number') + 1;
                        $prefix = $appt->doctor->department ? strtoupper(mb_substr($appt->doctor->department->name, 0, 1)) : 'O';
                        $visit->update(['token_number' => $next, 'token' => $prefix.'-'.str_pad((string) $next, 2, '0', STR_PAD_LEFT)]);
                    }
                    return $visit;
                };

                $completedVisit = $makeVisit($completedAppt, 'completed');
                $completedVisit->update([
                    'started_at' => now()->subMinutes(25),
                    'completed_at' => now()->subMinutes(10),
                    'chief_complaint' => 'Chest discomfort on exertion',
                    'symptoms' => 'Mild chest tightness while climbing stairs, no radiation.',
                    'bp_systolic' => 130, 'bp_diastolic' => 85, 'temperature' => 98.4,
                    'pulse' => 78, 'weight' => 72.5, 'height' => 170, 'spo2' => 98, 'respiratory_rate' => 16,
                    'diagnosis' => 'Stable angina — for further cardiac workup',
                    'clinical_notes' => 'Advised low-salt diet, daily walk 30 minutes. ECG and lipid profile requested.',
                    'follow_up_date' => now()->addDays(14)->toDateString(),
                ]);
                if (! $completedVisit->prescription()->exists()) {
                    $rx = \App\Models\Prescription::create([
                        'opd_visit_id' => $completedVisit->id,
                        'patient_id' => $completedVisit->patient_id,
                        'doctor_id' => $completedVisit->doctor_id,
                        'created_by' => $doctorUser2?->id,
                    ]);
                    foreach ([
                        ['Aspirin 75mg', '1 tablet', '1+0+0', 30, 'After breakfast'],
                        ['Atorvastatin 20mg', '1 tablet', '0+0+1', 30, 'At bedtime'],
                        ['Metoprolol 50mg', '1 tablet', '1+0+1', 30, 'After food'],
                    ] as $i => [$med, $dose, $freq, $days, $inst]) {
                        $rx->items()->create(['medicine_name' => $med, 'dosage' => $dose, 'frequency' => $freq, 'duration_days' => $days, 'instructions' => $inst, 'sort_order' => $i]);
                    }
                    $completedVisit->requests()->create(['type' => 'lab', 'test_name' => 'Lipid Profile', 'status' => 'pending', 'created_by' => $doctorUser2?->id]);
                    $completedVisit->requests()->create(['type' => 'radiology', 'test_name' => 'ECG', 'status' => 'pending', 'created_by' => $doctorUser2?->id]);
                }
                $bill = $completedVisit->ensureBill();
                if ($bill->status !== 'paid') {
                    $bill->update(['paid' => $bill->total, 'status' => 'paid', 'payment_method' => 'cash', 'paid_at' => now()->subMinutes(8), 'collected_by' => $reception?->id]);
                }

                $inConsultVisit = $makeVisit($inConsultAppt, 'in_consultation');
                $inConsultVisit->update([
                    'started_at' => now()->subMinutes(5),
                    'chief_complaint' => 'High blood pressure follow-up',
                    'bp_systolic' => 150, 'bp_diastolic' => 95, 'pulse' => 82, 'temperature' => 98.2,
                    'weight' => 68.0, 'height' => 162, 'spo2' => 97, 'respiratory_rate' => 17,
                ]);

                $waitingVisit = $makeVisit($waitingAppt, 'waiting');
                $waitingVisit->update(['chief_complaint' => 'Palpitations since morning']);

                // Doctor 2: two upcoming + one cancelled (frees the slot).
                $book($d2, $demoPatients[5], '09:00', 'confirmed');
                $cancelled = $book($d2, $demoPatients[0], '09:15', 'scheduled');
                if ($cancelled->status === 'scheduled') {
                    $cancelled->update(['status' => 'cancelled', 'cancelled_reason' => 'Patient requested another day (demo)']);
                }

                // Waiting-list entry for the freed doctor-2 slot.
                \App\Models\AppointmentWaitlist::firstOrCreate(
                    ['patient_id' => $demoPatients[1]->id, 'doctor_id' => $d2->id, 'preferred_date' => $today],
                    ['department_id' => $d2->department_id, 'preferred_slot_start' => '09:15', 'note' => 'Waiting for a morning slot (demo)', 'status' => 'waiting', 'created_by' => $reception?->id]
                );
            }
        }

        // ---- Phase 3A demo: wards, beds + sample IPD admissions ----
        if (\Illuminate\Support\Facades\Schema::hasTable('wards')) {
            $wardDefs = [
                ['Medical Ward A', 'general', '1st Floor', 3500, 12],
                ['Surgical Ward B', 'general', '2nd Floor', 4000, 10],
                ['ICU', 'icu', 'Ground Floor', 12000, 6],
                ['Paeds Ward', 'paeds', '1st Floor', 3000, 8],
                ['Private Rooms', 'private', '3rd Floor', 8000, 6],
            ];
            $wards = [];
            foreach ($wardDefs as [$name, $type, $floor, $charge, $bedCount]) {
                $ward = \App\Models\Ward::firstOrCreate(['name' => $name], [
                    'type' => $type, 'floor' => $floor, 'daily_charge' => $charge, 'is_active' => true,
                    'description' => "Demo ward — {$name}",
                ]);
                $wards[$name] = $ward;
                for ($i = 1; $i <= $bedCount; $i++) {
                    \App\Models\Bed::firstOrCreate(
                        ['ward_id' => $ward->id, 'bed_number' => str_pad((string) $i, 2, '0', STR_PAD_LEFT)],
                        ['bed_type' => $type === 'icu' ? 'icu' : ($type === 'private' ? 'private' : 'general'), 'status' => 'available', 'is_active' => true]
                    );
                }
            }

            $demoPatients = Patient::orderBy('id')->get();
            $demoDoctors = Doctor::orderBy('id')->get();
            $reception = User::where('email', 'receptionist@hospital.local')->first();
            $service = app(\App\Services\AdmissionService::class);

            $admitDemo = function (int $patientIdx, int $doctorIdx, string $wardName, string $bedNo, int $daysAgo, string $status, string $diagnosis, string $source = 'direct') use ($demoPatients, $demoDoctors, $wards, $reception, $service) {
                $patient = $demoPatients[$patientIdx] ?? null;
                $doctor = $demoDoctors[$doctorIdx % max(1, $demoDoctors->count())] ?? null;
                $bed = \App\Models\Bed::where('ward_id', $wards[$wardName]->id)->where('bed_number', $bedNo)->first();
                if (! $patient || ! $doctor || ! $bed) {
                    return null;
                }
                $existing = \App\Models\Admission::where('patient_id', $patient->id)->latest('id')->first();
                if ($existing) {
                    return $existing;
                }
                if ($bed->status !== 'available') {
                    return null;
                }
                $admission = $service->admit([
                    'patient_id' => $patient->id,
                    'doctor_id' => $doctor->id,
                    'department_id' => $doctor->department_id,
                    'bed_id' => $bed->id,
                    'admitted_at' => now()->subDays($daysAgo)->setTime(10, 30),
                    'admission_type' => $source === 'emergency' ? 'emergency' : 'elective',
                    'source' => $source,
                    'diagnosis' => $diagnosis,
                    'reason' => $diagnosis,
                    'attendant_name' => 'Family Member',
                    'attendant_phone' => '0300-1112233',
                    'attendant_relation' => 'Brother',
                    'expected_discharge_at' => now()->addDays(2)->toDateString(),
                    'deposit_amount' => 20000,
                    'deposit_method' => 'cash',
                    'status' => $status,
                ]);
                $admission->forceFill(['created_by' => $reception?->id])->saveQuietly();

                return $admission;
            };

            $admitDemo(0, 0, 'Medical Ward A', '12', 2, 'admitted', 'Pneumonia', 'emergency');
            $admitDemo(1, 0, 'Medical Ward A', '03', 3, 'under_observation', 'Diabetes — sugar control');
            $admitDemo(2, 2, 'Surgical Ward B', '07', 1, 'admitted', 'Post-appendectomy care', 'opd');
            $admitDemo(3, 1, 'ICU', '02', 0, 'under_treatment', 'Severe asthma attack', 'emergency');
            $admitDemo(5, 3, 'Paeds Ward', '05', 4, 'discharge_planned', 'Dengue — recovering');
            $admitDemo(4, 4, 'Medical Ward A', '08', 6, 'admitted', 'Hypertension — observation');
            $admitDemo(6, 2, 'Surgical Ward B', '04', 2, 'under_observation', 'Fracture — post-op review');
            $admitDemo(8, 0, 'Private Rooms', '01', 5, 'admitted', 'Cardiac monitoring');

            // One transfer (history demo) + one discharge today (bed → Cleaning demo).
            $transferDemo = \App\Models\Admission::active()->whereHas('patient', fn ($q) => $q->where('full_name', 'Muhammad Ahmad'))->first();
            if ($transferDemo && $transferDemo->bedTransfers()->count() === 1) {
                $target = \App\Models\Bed::where('ward_id', $wards['Medical Ward A']->id)->where('bed_number', '09')->first();
                if ($target && $target->status === 'available') {
                    $service->transfer($transferDemo, $target->id, 'Moved nearer to nursing station (demo)');
                }
            }
            $dischargeDemo = $admitDemo(9, 4, 'Medical Ward A', '06', 3, 'admitted', 'Fever — recovered');
            if ($dischargeDemo && $dischargeDemo->isActive()) {
                $service->discharge($dischargeDemo, [
                    'outcome' => 'discharged',
                    'discharge_summary' => 'Treated for fever, now afebrile for 24 hours. Advised rest, fluids and paracetamol as needed. Return if fever recurs.',
                    'discharge_condition' => 'stable',
                    'follow_up_date' => now()->addDays(7)->toDateString(),
                    'discharged_at' => now()->setTime(11, 20),
                ]);
            }
        }

        // ---- Phase 3B demo: emergency queue + nursing care on demo admissions ----
        if (\Illuminate\Support\Facades\Schema::hasTable('emergency_visits')) {
            $nurse = User::where('email', 'nurse@hospital.local')->first()
                ?? User::role('Nurse')->first()
                ?? $reception ?? null;
            $erDoctor = Doctor::orderBy('id')->first();

            $erDemo = function (string $name, string $phone, string $triage, string $complaint, string $mode, int $minsAgo, ?int $age, ?string $gender, array $vitals = [], string $status = 'waiting') use ($erDoctor, $reception) {
                $patient = Patient::findByPhone($phone) ?? Patient::create([
                    'full_name' => $name, 'phone' => $phone, 'gender' => $gender ?? 'male',
                    'date_of_birth' => $age ? now()->subYears($age)->toDateString() : null, 'status' => 'active',
                ]);
                $existing = \App\Models\EmergencyVisit::where('patient_id', $patient->id)->whereDate('arrived_at', now()->toDateString())->first();
                if ($existing) {
                    return $existing;
                }
                $visit = \App\Models\EmergencyVisit::create([
                    'patient_id' => $patient->id,
                    'arrived_at' => now()->subMinutes($minsAgo),
                    'arrival_mode' => $mode,
                    'chief_complaint' => $complaint,
                    'triage_level' => $triage,
                    'status' => $status,
                    'er_doctor_id' => $erDoctor?->id,
                    'age_approx' => $age,
                    'created_by' => $reception?->id,
                    ...$vitals,
                ]);
                \App\Models\EmergencyNote::create([
                    'emergency_visit_id' => $visit->id, 'note_type' => 'triage',
                    'note' => 'Triaged as '.$visit->triageLabel().'. Complaint: '.$complaint,
                    'recorded_by' => $reception?->id, 'recorded_at' => $visit->arrived_at,
                ]);
                if ($status === 'in_treatment') {
                    \App\Models\EmergencyNote::create([
                        'emergency_visit_id' => $visit->id, 'note_type' => 'treatment',
                        'note' => 'IV line placed, monitoring started. Doctor reviewing reports.',
                        'recorded_by' => $reception?->id, 'recorded_at' => now()->subMinutes(max(1, $minsAgo - 5)),
                    ]);
                }

                return $visit;
            };

            $erDemo('Bilal Hussain', '0321-5550101', 'critical', 'Chest pain radiating to left arm, sweating', 'ambulance', 12, 52, 'male',
                ['bp_systolic' => 150, 'bp_diastolic' => 95, 'temperature_f' => 98.4, 'pulse' => 112, 'spo2' => 93, 'respiratory_rate' => 22], 'in_treatment');
            $erDemo('Ayesha Tariq', '0333-5550102', 'urgent', 'High fever 103°F with vomiting since morning', 'walk_in', 28, 24, 'female',
                ['bp_systolic' => 105, 'bp_diastolic' => 70, 'temperature_f' => 103.1, 'pulse' => 108, 'spo2' => 97, 'respiratory_rate' => 20]);
            $erDemo('Usman Ghani', '0345-5550103', 'stable', 'Minor cut on hand, bleeding stopped', 'walk_in', 45, 31, 'male',
                ['bp_systolic' => 118, 'bp_diastolic' => 76, 'temperature_f' => 98.2, 'pulse' => 78, 'spo2' => 99, 'respiratory_rate' => 15]);
            $erDemo('Fatima Noor', '0301-5550104', 'urgent', 'Road traffic accident — leg pain, possible fracture', 'ambulance', 8, 19, 'female',
                ['bp_systolic' => 100, 'bp_diastolic' => 65, 'temperature_f' => 98.0, 'pulse' => 104, 'spo2' => 96, 'respiratory_rate' => 19]);

            // One unknown patient awaiting identification.
            if (! Patient::where('is_unknown', true)->exists()) {
                $unknownPatient = Patient::create([
                    'full_name' => Patient::nextUnknownName(), 'phone' => 'Not available',
                    'gender' => 'other', 'is_unknown' => true, 'status' => 'active',
                ]);
                $unknownVisit = \App\Models\EmergencyVisit::create([
                    'patient_id' => $unknownPatient->id, 'arrived_at' => now()->subMinutes(20),
                    'arrival_mode' => 'police', 'chief_complaint' => 'Found unconscious near bus stop — identity unknown',
                    'triage_level' => 'critical', 'status' => 'in_treatment',
                    'er_doctor_id' => $erDoctor?->id, 'age_approx' => 40,
                    'bp_systolic' => 95, 'bp_diastolic' => 60, 'pulse' => 118, 'spo2' => 91, 'respiratory_rate' => 24,
                    'created_by' => $reception?->id,
                ]);
                \App\Models\EmergencyNote::create([
                    'emergency_visit_id' => $unknownVisit->id, 'note_type' => 'triage',
                    'note' => 'Triaged as Critical. Airway cleared, oxygen started. Police informed for identification.',
                    'recorded_by' => $reception?->id, 'recorded_at' => $unknownVisit->arrived_at,
                ]);
            }

            // Nursing care on the demo admissions: vitals trend, notes, orders + MAR, IO, rounds.
            $demoAdmissions = \App\Models\Admission::active()->with(['patient', 'doctor'])->orderBy('admitted_at')->get();
            foreach ($demoAdmissions as $idx => $adm) {
                if ($adm->vitals()->exists()) {
                    continue;
                }
                $base = $adm->admitted_at->copy()->addHours(2);
                $series = [
                    [138, 88, 101.2, 104, 94, 22, 3],
                    [132, 84, 100.6, 98, 95, 20, 3],
                    [126, 82, 100.1, 92, 96, 19, 2],
                    [122, 80, 99.4, 88, 97, 18, 2],
                    [120, 78, 98.9, 84, 98, 17, 1],
                    [118, 76, 98.4, 80, 98, 16, 1],
                ];
                foreach ($series as $i => [$sys, $dia, $temp, $pulse, $spo2, $rr, $pain]) {
                    $at = $base->copy()->addHours($i * 5);
                    if ($at->gt(now()->subMinutes(20))) {
                        $at = now()->subMinutes(20 + ($idx * 7) + $i);
                    }
                    \App\Models\NursingVital::create([
                        'admission_id' => $adm->id, 'recorded_by' => $nurse?->id, 'recorded_at' => $at,
                        'bp_systolic' => $sys, 'bp_diastolic' => $dia, 'temperature_f' => $temp,
                        'pulse' => $pulse, 'spo2' => $spo2, 'respiratory_rate' => $rr,
                        'weight_kg' => 68.5, 'pain_score' => $pain,
                        'blood_sugar' => $i % 2 === 0 ? 142 : null,
                    ]);
                }
                // Leave the last demo admission with stale vitals so the overdue badge shows.
                if ($idx === $demoAdmissions->count() - 1) {
                    $adm->vitals()->update(['recorded_at' => now()->subHours(7)]);
                }

                \App\Models\NursingNote::create([
                    'admission_id' => $adm->id, 'recorded_by' => $nurse?->id, 'shift' => 'morning',
                    'recorded_at' => now()->subHours(5),
                    'note' => 'Patient comfortable. IV fluids running, dressing clean and dry. Encouraged oral fluids and deep breathing.',
                ]);
                \App\Models\NursingNote::create([
                    'admission_id' => $adm->id, 'recorded_by' => $nurse?->id, 'shift' => 'evening',
                    'recorded_at' => now()->subHours(1),
                    'note' => 'Temperature settling. Family updated about progress. Will re-check vitals before night shift handover.',
                ]);

                $order = \App\Models\DoctorOrder::create([
                    'admission_id' => $adm->id, 'doctor_id' => $adm->doctor_id, 'ordered_by' => $nurse?->id,
                    'medicine' => 'Paracetamol', 'dose' => '500mg, 1 tab', 'frequency' => 'three_times',
                    'instructions' => 'After food, for fever/pain', 'start_at' => now()->subHours(9), 'status' => 'active',
                ]);
                $order->generateDoses();
                $order2 = \App\Models\DoctorOrder::create([
                    'admission_id' => $adm->id, 'doctor_id' => $adm->doctor_id, 'ordered_by' => $nurse?->id,
                    'medicine' => 'Ceftriaxone', 'dose' => '1g IV', 'frequency' => 'twice_daily',
                    'instructions' => 'Slow IV, watch for allergy', 'start_at' => now()->subHours(9), 'status' => 'active',
                ]);
                $order2->generateDoses();

                $given = $adm->administrations()->where('status', 'scheduled')->orderBy('scheduled_at')->take(2)->get();
                foreach ($given as $dose) {
                    $dose->update(['status' => 'given', 'given_at' => $dose->scheduled_at->copy()->addMinutes(10), 'administered_by' => $nurse?->id]);
                }
                $missed = $adm->administrations()->where('status', 'scheduled')->orderBy('scheduled_at')->first();
                if ($missed) {
                    $missed->update(['status' => 'missed', 'administered_by' => $nurse?->id, 'notes' => 'Patient was asleep / nil-by-mouth at dose time']);
                }

                \App\Models\IntakeOutputRecord::create(['admission_id' => $adm->id, 'recorded_by' => $nurse?->id, 'recorded_at' => now()->subHours(4), 'type' => 'intake', 'item' => 'IV fluids (Normal Saline)', 'volume_ml' => 500]);
                \App\Models\IntakeOutputRecord::create(['admission_id' => $adm->id, 'recorded_by' => $nurse?->id, 'recorded_at' => now()->subHours(3), 'type' => 'intake', 'item' => 'Oral fluids', 'volume_ml' => 250]);
                \App\Models\IntakeOutputRecord::create(['admission_id' => $adm->id, 'recorded_by' => $nurse?->id, 'recorded_at' => now()->subHours(2), 'type' => 'output', 'item' => 'Urine', 'volume_ml' => 400]);

                \App\Models\ProgressNote::create([
                    'admission_id' => $adm->id, 'doctor_id' => $adm->doctor_id, 'recorded_by' => $nurse?->id,
                    'recorded_at' => now()->subHours(4),
                    'note' => 'Seen on morning round. Breathing improved, fever trending down. Continue current antibiotics, repeat CBC tomorrow. Mobilise with assistance.',
                ]);

                \App\Models\ShiftHandover::create([
                    'admission_id' => $adm->id, 'ward_id' => $adm->ward_id, 'recorded_by' => $nurse?->id,
                    'shift' => 'evening', 'recorded_at' => now()->subMinutes(40),
                    'note' => 'Night shift: re-check temperature around 2 AM, IV finishes ~4 AM. Call duty doctor if SpO2 drops below 94%.',
                ]);
            }
        }

        $notifications = [
            ['info', 'Welcome to the Hospital Management System', 'Phase 1 foundation is live: roles, settings, home page, login and dashboard.'],
            ['warning', 'Low stock alert (demo)', 'Paracetamol 500mg stock is below the minimum level. Pharmacy module arrives in Phase 4.'],
            ['success', 'System backup completed (demo)', 'Nightly backup finished successfully.'],
        ];
        foreach ($notifications as [$type, $title, $message]) {
            AppNotification::firstOrCreate(['title' => $title], ['type' => $type, 'message' => $message]);
        }
    }
}
