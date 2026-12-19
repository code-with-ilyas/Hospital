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

        // ---- Phase 4A demo: pharmacy stock + lab orders in every state ----
        if (\Illuminate\Support\Facades\Schema::hasTable('medicines')) {
            $pharmacist = User::where('email', 'pharmacist@hospital.local')->first();
            $labTech = User::where('email', 'laboratory-technician@hospital.local')->first();
            $pathologist = User::where('email', 'pathologist@hospital.local')->first();

            $medicineDefs = [
                // name, generic, form, strength, unit, category, sale Rs, reorder, allergy group
                ['Panadol', 'Paracetamol', 'Tablet', '500mg', 'tablet', 'Analgesic', 15, 100, null],
                ['Amoxil', 'Amoxicillin', 'Capsule', '250mg', 'capsule', 'Antibiotic', 25, 50, 'penicillin'],
                ['Cefspan', 'Cefixime', 'Capsule', '200mg', 'capsule', 'Antibiotic', 92, 50, 'cephalosporin'],
                ['Lantus', 'Insulin Glargine', 'Injection', '100 units/ml', 'vial', 'Antidiabetic', 650, 20, null],
                ['Disprin', 'Aspirin', 'Tablet', '75mg', 'tablet', 'Antiplatelet', 5, 100, 'nsaid'],
                ['Lipiget', 'Atorvastatin', 'Tablet', '20mg', 'tablet', 'Statin', 30, 100, null],
                ['Lopressor', 'Metoprolol', 'Tablet', '50mg', 'tablet', 'Beta Blocker', 20, 100, null],
                ['Rocephin', 'Ceftriaxone', 'Injection', '1g', 'vial', 'Antibiotic', 450, 30, 'cephalosporin'],
                ['ORS', 'Oral Rehydration Salts', 'Sachet', '20.5g', 'sachet', 'Electrolyte', 40, 50, null],
                ['Cough Relief', 'Dextromethorphan', 'Syrup', '120ml', 'bottle', 'Antitussive', 240, 20, null],
            ];
            $medicines = [];
            foreach ($medicineDefs as [$name, $generic, $form, $strength, $unit, $category, $price, $reorder, $group]) {
                $medicines[$generic] = \App\Models\Medicine::firstOrCreate(
                    ['name' => $name, 'generic_name' => $generic],
                    [
                        'form' => $form, 'strength' => $strength, 'unit' => $unit, 'category' => $category,
                        'sale_price_paisa' => $price * 100, 'reorder_level' => $reorder,
                        'allergy_group' => $group, 'is_active' => true,
                    ]
                );
            }

            $batchDefs = [
                // generic, batch, expiry offset days, qty, purchase Rs, supplier
                ['Paracetamol', 'PCM-118', 43, 240, 8, 'ABC Pharma'],
                ['Paracetamol', 'PCM-131', 255, 1000, 8, 'ABC Pharma'],
                ['Amoxicillin', 'AMX-221', -19, 40, 12, 'MediSupply'],
                ['Cefixime', 'CFX-077', 27, 85, 55, 'MediSupply'],
                ['Insulin Glargine', 'INS-042', 193, 12, 480, 'ColdChain Ltd'],
                ['Aspirin', 'ASP-310', 300, 600, 2, 'ABC Pharma'],
                ['Atorvastatin', 'ATV-205', 280, 400, 18, 'ABC Pharma'],
                ['Metoprolol', 'MET-090', 240, 350, 11, 'MediSupply'],
                ['Ceftriaxone', 'CEF-511', 180, 120, 300, 'ColdChain Ltd'],
                ['Oral Rehydration Salts', 'ORS-118', 120, 28, 22, 'ABC Pharma'],
                ['Dextromethorphan', 'CRF-190', 377, 60, 140, 'MediSupply'],
            ];
            foreach ($batchDefs as [$generic, $batchNo, $offset, $qty, $purchase, $supplier]) {
                \App\Models\MedicineBatch::firstOrCreate(
                    ['medicine_id' => $medicines[$generic]->id, 'batch_number' => $batchNo],
                    [
                        'expiry_date' => now()->addDays($offset)->toDateString(),
                        'quantity' => $qty, 'initial_quantity' => $qty,
                        'purchase_price_paisa' => $purchase * 100,
                        'supplier' => $supplier,
                        'received_at' => now()->subDays(20)->toDateString(),
                        'status' => 'active',
                    ]
                );
            }

            // OPD prescription for the penicillin-allergy demo patient:
            // Paracetamol (safe) + Amoxicillin (allergy alert in the queue).
            $allergyPatient = Patient::where('full_name', 'Muhammad Ahmad')->first();
            $demoDoctor = Doctor::orderBy('id')->first();
            if ($allergyPatient && $demoDoctor && ! \App\Models\Prescription::where('patient_id', $allergyPatient->id)->whereHas('items', fn ($q) => $q->where('medicine_name', 'like', '%Amoxicillin%'))->exists()) {
                $visit = \App\Models\OpdVisit::createWithToken([
                    'patient_id' => $allergyPatient->id,
                    'doctor_id' => $demoDoctor->id,
                    'visit_date' => now()->toDateString(),
                    'source' => 'walk_in',
                    'status' => 'completed',
                    'chief_complaint' => 'Fever and throat pain',
                    'diagnosis' => 'Acute pharyngitis',
                    'completed_at' => now()->subMinutes(20),
                ]);
                $rx = \App\Models\Prescription::create([
                    'opd_visit_id' => $visit->id, 'patient_id' => $allergyPatient->id,
                    'doctor_id' => $demoDoctor->id, 'created_by' => $doctorUser2?->id,
                ]);
                $rx->items()->create(['medicine_name' => 'Paracetamol 500mg', 'medicine_id' => $medicines['Paracetamol']->id, 'quantity' => 12, 'dosage' => '1 tablet', 'frequency' => '1+1+1', 'duration_days' => 4, 'instructions' => 'After food', 'sort_order' => 0]);
                $rx->items()->create(['medicine_name' => 'Amoxicillin 250mg', 'medicine_id' => $medicines['Amoxicillin']->id, 'quantity' => 15, 'dosage' => '1 capsule', 'frequency' => '1+1+1', 'duration_days' => 5, 'instructions' => 'Complete the course', 'sort_order' => 1]);
                $visit->ensureBill();
            }

            // One partial dispense so the queue shows a partial state.
            if ($pharmacist && ! \App\Models\Dispensation::exists()) {
                \Illuminate\Support\Facades\Auth::login($pharmacist);
                $item = \App\Models\PrescriptionItem::where('medicine_name', 'like', '%Paracetamol%')
                    ->where('dispense_status', 'pending')->first();
                if ($item) {
                    try {
                        app(\App\Services\PharmacyService::class)->dispense(
                            medicine: $medicines['Paracetamol'],
                            quantity: 6,
                            patient: $item->prescription->patient,
                            prescriptionItem: $item,
                        );
                    } catch (\Throwable) {
                        // Demo seeding must never fail the whole seed run.
                    }
                }
                \Illuminate\Support\Facades\Auth::logout();
            }

            // Lab catalog: CBC, Lipid Profile, LFTs, Blood Sugar (Fasting), CRP.
            $labDefs = [
                ['Complete Blood Count', 'CBC', 'Haematology', 'Blood', 800, 4, [
                    ['Haemoglobin (Hb)', 'g/dL', 12.0, 15.5, 'female', 7.0, 20.0],
                    ['WBC Count', '×10⁹/L', 4.0, 11.0, 'any', 2.0, 30.0],
                    ['Platelets', '×10⁹/L', 150, 400, 'any', 50, 1000],
                    ['ESR', 'mm/hr', 0, 20, 'any', null, null],
                    ['RBC Count', '×10¹²/L', 3.8, 5.2, 'any', null, null],
                ]],
                ['Lipid Profile', 'LIPID', 'Biochemistry', 'Blood', 1800, 6, [
                    ['Total Cholesterol', 'mg/dL', 0, 200, 'any', null, 300],
                    ['Triglycerides', 'mg/dL', 0, 150, 'any', null, 500],
                    ['HDL Cholesterol', 'mg/dL', 40, 60, 'any', null, null],
                    ['LDL Cholesterol', 'mg/dL', 0, 130, 'any', null, null],
                ]],
                ['Liver Function Tests', 'LFT', 'Biochemistry', 'Blood', 1900, 6, [
                    ['ALT (SGPT)', 'U/L', 7, 56, 'any', null, 1000],
                    ['AST (SGOT)', 'U/L', 10, 40, 'any', null, 1000],
                    ['Total Bilirubin', 'mg/dL', 0.1, 1.2, 'any', null, 15],
                ]],
                ['Blood Sugar (Fasting)', 'BSF', 'Biochemistry', 'Blood', 400, 2, [
                    ['Glucose (Fasting)', 'mg/dL', 70, 99, 'any', 40, 400],
                ]],
                ['C-Reactive Protein', 'CRP', 'Serology', 'Blood', 1200, 4, [
                    ['CRP', 'mg/L', 0, 10, 'any', null, 200],
                ]],
            ];
            $labTests = [];
            foreach ($labDefs as [$name, $code, $category, $sample, $price, $turnaround, $params]) {
                $test = \App\Models\LabTest::firstOrCreate(['code' => $code], [
                    'name' => $name, 'category' => $category, 'sample_type' => $sample,
                    'price_paisa' => $price * 100, 'turnaround_hours' => $turnaround, 'is_active' => true,
                ]);
                $labTests[$code] = $test;
                if ($test->parameters()->count() === 0) {
                    foreach ($params as $i => [$pname, $unit, $min, $max, $gender, $critLow, $critHigh]) {
                        $parameter = $test->parameters()->create([
                            'name' => $pname, 'unit' => $unit, 'is_numeric' => true,
                            'critical_low' => $critLow, 'critical_high' => $critHigh, 'sort_order' => $i,
                        ]);
                        $parameter->ranges()->create(['gender' => $gender, 'min_value' => $min, 'max_value' => $max, 'unit' => $unit]);
                        // Haemoglobin also gets the male range (gender-specific flagging demo).
                        if (str_contains($pname, 'Haemoglobin')) {
                            $parameter->ranges()->create(['gender' => 'male', 'min_value' => 13.0, 'max_value' => 17.0, 'unit' => $unit]);
                        }
                    }
                }
            }

            // Lab orders in every workflow state.
            if ($labTech && $pathologist && \App\Models\LabOrder::count() === 0) {
                $labService = app(\App\Services\LabService::class);
                $fatima = Patient::where('full_name', 'Fatima Bibi')->first();
                $ayesha = Patient::where('full_name', 'Ayesha Khan')->first();
                $ali = Patient::where('full_name', 'Ali Hassan')->first();

                // 1) CBC with abnormal results — awaiting Pathologist verification.
                if ($fatima) {
                    \Illuminate\Support\Facades\Auth::login($labTech);
                    $order = $labService->createOrder($fatima, [$labTests['CBC']->id], $demoDoctor, 'ipd', null, $fatima->activeAdmission?->id);
                    $item = $order->items->first();
                    $labService->collectSample($item);
                    $values = [];
                    foreach ($item->test->parameters as $p) {
                        $values[$p->id] = match (true) {
                            str_contains($p->name, 'Haemoglobin') => '9.2',
                            str_contains($p->name, 'WBC') => '14.5',
                            str_contains($p->name, 'Platelets') => '245',
                            str_contains($p->name, 'ESR') => '48',
                            str_contains($p->name, 'RBC') => '4.1',
                            default => '10',
                        };
                    }
                    $labService->enterResults($item, $values);
                    \Illuminate\Support\Facades\Auth::logout();
                }

                // 2) Urgent fasting sugar — sample pending.
                if ($ayesha) {
                    \Illuminate\Support\Facades\Auth::login($labTech);
                    $labService->createOrder($ayesha, [$labTests['BSF']->id], $demoDoctor, 'ipd', null, $ayesha->activeAdmission?->id, 'urgent');
                    \Illuminate\Support\Facades\Auth::logout();
                }

                // 3) Verified LFTs — visible to the doctor.
                if ($allergyPatient) {
                    \Illuminate\Support\Facades\Auth::login($labTech);
                    $order = $labService->createOrder($allergyPatient, [$labTests['LFT']->id], $demoDoctor, 'opd');
                    $item = $order->items->first();
                    $labService->collectSample($item);
                    $values = [];
                    foreach ($item->test->parameters as $p) {
                        $values[$p->id] = match (true) {
                            str_contains($p->name, 'ALT') => '32',
                            str_contains($p->name, 'AST') => '28',
                            str_contains($p->name, 'Bilirubin') => '0.8',
                            default => '10',
                        };
                    }
                    $labService->enterResults($item, $values);
                    \Illuminate\Support\Facades\Auth::login($pathologist);
                    $labService->verify($item->fresh());
                    \Illuminate\Support\Facades\Auth::logout();
                }

                // 4) CRP in processing.
                if ($ali) {
                    \Illuminate\Support\Facades\Auth::login($labTech);
                    $order = $labService->createOrder($ali, [$labTests['CRP']->id], $demoDoctor, 'opd');
                    $item = $order->items->first();
                    $labService->collectSample($item);
                    $labService->startProcessing($item->fresh());
                    \Illuminate\Support\Facades\Auth::logout();
                }
            }
        }

        // ---- Phase 4B demo: radiology studies + OT board in every state ----
        if (\Illuminate\Support\Facades\Schema::hasTable('radiology_studies')) {
            $radTech = User::where('email', 'radiology-technician@hospital.local')->first();
            $radiologist = User::where('email', 'radiologist@hospital.local')->first();
            $receptionist = User::where('email', 'receptionist@hospital.local')->first();
            $otManager = User::where('email', 'operation-theatre-manager@hospital.local')->first();
            $nurse = User::where('email', 'nurse@hospital.local')->first();
            $demoDoctor = Doctor::orderBy('id')->first();
            $surgeon = Doctor::where('name', 'like', '%Usman Tariq%')->first() ?: $demoDoctor;
            $anaesthetist = Doctor::orderByDesc('id')->first();

            $invDefs = [
                // name, code, modality, price Rs, room, minutes, preparation
                ['X-Ray Chest PA', 'XR-CHEST', 'xray', 1500, 'X-Ray 1', 15, 'Remove metal objects and jewellery. No fasting needed.'],
                ['X-Ray Knee AP/Lateral', 'XR-KNEE', 'xray', 1200, 'X-Ray 1', 15, null],
                ['Ultrasound Abdomen', 'US-ABD', 'ultrasound', 2500, 'US-1', 30, 'Come on an empty stomach — 6 hours fasting. Drink 4 glasses of water 1 hour before.'],
                ['Ultrasound Pelvis', 'US-PELVIS', 'ultrasound', 2500, 'US-1', 30, 'Full bladder required — drink water and do not empty the bladder.'],
                ['CT Head Plain', 'CT-HEAD', 'ct', 8000, 'CT Room', 30, 'Remove metal objects. Inform staff about any contrast allergy.'],
                ['CT Abdomen with Contrast', 'CT-ABD', 'ct', 15000, 'CT Room', 45, '6 hours fasting. Recent kidney function report required.'],
                ['MRI Brain', 'MRI-BRAIN', 'mri', 18000, 'MRI Room', 60, 'No metal implants/pacemaker. Remove all metal objects.'],
                ['ECG', 'ECG', 'ecg', 800, 'ECG Room', 10, null],
            ];
            $invs = [];
            foreach ($invDefs as [$name, $code, $modality, $price, $room, $minutes, $prep]) {
                $invs[$code] = \App\Models\RadiologyInvestigation::firstOrCreate(
                    ['code' => $code],
                    ['name' => $name, 'modality' => $modality, 'price_paisa' => $price * 100, 'default_room' => $room, 'duration_minutes' => $minutes, 'preparation_instructions' => $prep, 'is_active' => true]
                );
            }

            $radService = app(\App\Services\RadiologyService::class);
            $allergyPatient = Patient::where('full_name', 'Muhammad Ahmad')->first();
            $ayesha = Patient::where('full_name', 'like', 'Ayesha%')->first();
            $ali = Patient::where('full_name', 'like', 'Ali%')->first();

            if ($radTech && $radiologist && $allergyPatient && $demoDoctor
                && ! \App\Models\RadiologyStudy::where('patient_id', $allergyPatient->id)->exists()) {
                // 1) Verified X-Ray Chest — visible to the doctor (preview Screen 3).
                \Illuminate\Support\Facades\Auth::login($receptionist ?: $radTech);
                $study = $radService->createStudy($allergyPatient, $invs['XR-CHEST'], $demoDoctor, 'opd', null, null, 'routine', 'Persistent cough for 3 weeks — rule out TB');
                $radService->schedule($study, now()->setTime(17, 30), 'X-Ray 1', 15);
                \Illuminate\Support\Facades\Auth::login($radTech);
                $radService->perform($study->fresh());
                // Demo scan image: generated locally, stored privately like a real upload.
                $tmp = tempnam(sys_get_temp_dir(), 'rad').'.png';
                $img = imagecreatetruecolor(480, 360);
                $bg = imagecolorallocate($img, 15, 42, 74);
                imagefill($img, 0, 0, $bg);
                $rib = imagecolorallocate($img, 200, 220, 235);
                for ($i = 0; $i < 6; $i++) {
                    imagearc($img, 240, 120 + $i * 22, 300 - $i * 10, 60, 0, 360, $rib);
                }
                imagestring($img, 5, 150, 320, 'CHEST PA - DEMO', $rib);
                imagepng($img, $tmp);
                imagedestroy($img);
                $radService->uploadImage($study->fresh(), new \Illuminate\Http\UploadedFile($tmp, 'chest-pa-demo.png', 'image/png', null, true));
                \Illuminate\Support\Facades\Auth::login($radiologist);
                $radService->saveReport($study->fresh(),
                    "Both lung fields are clear. No focal consolidation, collapse or pleural effusion. Cardiac silhouette is normal in size. Bony thorax is unremarkable.",
                    'Normal chest radiograph. No radiographic evidence of active pulmonary tuberculosis.');
                $radService->verify($study->fresh());
                \Illuminate\Support\Facades\Auth::logout();

                // 2) Ultrasound scheduled for today (slot visible on the board).
                \Illuminate\Support\Facades\Auth::login($receptionist ?: $radTech);
                $us = $radService->createStudy($allergyPatient, $invs['US-ABD'], $demoDoctor, 'opd', null, null, 'routine', 'Right upper quadrant pain — ? gallstones');
                $radService->schedule($us, now()->addHours(2), 'US-1', 30);
                \Illuminate\Support\Facades\Auth::logout();
            }

            if ($radTech && $radiologist && $ayesha && $demoDoctor
                && ! \App\Models\RadiologyStudy::where('patient_id', $ayesha->id)->exists()) {
                // 3) Urgent CT Head performed — report pending (critical demo).
                \Illuminate\Support\Facades\Auth::login($radTech);
                $ct = $radService->createStudy($ayesha, $invs['CT-HEAD'], $demoDoctor, 'ipd', null, $ayesha->activeAdmission?->id, 'urgent', 'Road traffic accident — head injury, GCS 13');
                $radService->perform($ct);
                \Illuminate\Support\Facades\Auth::login($radiologist);
                $radService->saveReport($ct->fresh(),
                    'Small acute subdural haematoma along the left cerebral convexity, maximum thickness 6 mm. No midline shift. No skull fracture identified.',
                    'Acute left subdural haematoma (6 mm) without midline shift. Urgent neurosurgical review advised.',
                    true, 'Acute subdural haematoma — urgent neurosurgical review');
                \Illuminate\Support\Facades\Auth::logout();
            }

            if ($ali && $demoDoctor && ! \App\Models\RadiologyStudy::where('patient_id', $ali->id)->exists()) {
                // 4) ECG requested — slot pending.
                \Illuminate\Support\Facades\Auth::login($receptionist ?: $radTech);
                $radService->createStudy($ali, $invs['ECG'], $demoDoctor, 'direct', null, null, 'routine', 'Chest discomfort on exertion');
                \Illuminate\Support\Facades\Auth::logout();
            }

            // Theatres + today's OT board (preview Screen 4).
            $ot1 = \App\Models\OperationTheatre::firstOrCreate(['name' => 'OT-1'], ['type' => 'General Surgery', 'status' => 'active']);
            $ot2 = \App\Models\OperationTheatre::firstOrCreate(['name' => 'OT-2'], ['type' => 'Gynae & Ortho', 'status' => 'active']);

            if ($otManager && $surgeon && $allergyPatient && ! \App\Models\Surgery::exists()) {
                $surgeryService = app(\App\Services\SurgeryService::class);
                \Illuminate\Support\Facades\Auth::login($otManager);

                // Completed morning surgery.
                $done = $surgeryService->schedule([
                    'patient_id' => $allergyPatient->id,
                    'admission_id' => $allergyPatient->activeAdmission?->id,
                    'operation_theatre_id' => $ot1->id,
                    'procedure_name' => 'Laparoscopic Cholecystectomy',
                    'surgeon_id' => $surgeon->id,
                    'anaesthetist_id' => $anaesthetist?->id,
                    'scrub_nurse_id' => $nurse?->id,
                    'type' => 'elective',
                    'scheduled_at' => now()->subHours(4),
                    'expected_minutes' => 90,
                ]);
                \Illuminate\Support\Facades\Auth::login($nurse ?: $otManager);
                foreach (array_keys(\App\Models\Surgery::CHECKLIST) as $key) {
                    $surgeryService->tickChecklist($done, $key, true);
                }
                \Illuminate\Support\Facades\Auth::login($surgeon->user ?: $otManager);
                $surgeryService->start($done->fresh());
                $surgeryService->complete($done->fresh(), [
                    'findings' => 'Gallbladder removed laparoscopically. Multiple cholesterol stones. No bile leak.',
                    'complications' => null,
                    'post_op_instructions' => 'NPO 4 hours, then sips. IV fluids, analgesia. Observe drain output. Mobilize in the evening.',
                    'post_op_bed_id' => $allergyPatient->activeAdmission?->bed_id,
                ]);
                // Backdate the actual times so theatre-hours KPIs look real.
                $done->fresh()->update([
                    'started_at' => $done->scheduled_at->copy()->addMinutes(5),
                    'ended_at' => $done->scheduled_at->copy()->addMinutes(85),
                ]);

                // In-progress surgery in OT-1.
                \Illuminate\Support\Facades\Auth::login($otManager);
                $running = $surgeryService->schedule([
                    'patient_id' => ($ayesha ?: $allergyPatient)->id,
                    'admission_id' => $ayesha?->activeAdmission?->id,
                    'operation_theatre_id' => $ot1->id,
                    'procedure_name' => 'Open Appendectomy',
                    'surgeon_id' => $surgeon->id,
                    'anaesthetist_id' => $anaesthetist?->id,
                    'scrub_nurse_id' => $nurse?->id,
                    'type' => 'emergency',
                    'scheduled_at' => now()->subMinutes(20),
                    'expected_minutes' => 60,
                ]);
                \Illuminate\Support\Facades\Auth::login($nurse ?: $otManager);
                foreach (array_keys(\App\Models\Surgery::CHECKLIST) as $key) {
                    $surgeryService->tickChecklist($running, $key, true);
                }
                \Illuminate\Support\Facades\Auth::login($surgeon->user ?: $otManager);
                $surgeryService->start($running->fresh());

                // Upcoming OT-2 surgery with a partially ticked checklist.
                \Illuminate\Support\Facades\Auth::login($otManager);
                $upcoming = $surgeryService->schedule([
                    'patient_id' => ($ali ?: $allergyPatient)->id,
                    'admission_id' => $ali?->activeAdmission?->id,
                    'operation_theatre_id' => $ot2->id,
                    'procedure_name' => 'Inguinal Hernia Repair',
                    'surgeon_id' => $surgeon->id,
                    'anaesthetist_id' => $anaesthetist?->id,
                    'scrub_nurse_id' => $nurse?->id,
                    'type' => 'elective',
                    'scheduled_at' => now()->addMinutes(90),
                    'expected_minutes' => 90,
                ]);
                \Illuminate\Support\Facades\Auth::login($nurse ?: $otManager);
                foreach (['consent_signed', 'fasting_confirmed', 'blood_arranged', 'allergy_checked', 'lab_reports_verified'] as $key) {
                    $surgeryService->tickChecklist($upcoming, $key, true);
                }
                \Illuminate\Support\Facades\Auth::logout();
            }
        }


        // ---- Phase 5A demo: billing + accounts (invoices, baqaya, closing) ----
        if (\Illuminate\Support\Facades\Schema::hasTable('billing_invoices') && ! \App\Models\BillingInvoice::exists()) {
            $cashier = User::where('email', 'cashier@hospital.local')->first();
            $accountant = User::where('email', 'accountant@hospital.local')->first();
            $billing = app(\App\Services\BillingService::class);
            $accounts = app(\App\Services\AccountsService::class);

            foreach ([
                ['ECG', 'ECG', 'Diagnostics', 150000],
                ['Dressing Change', 'DRESSING', 'Procedure', 50000],
                ['Doctor Visit (IPD Round)', 'DOCTOR-VISIT', 'Consultation', 200000],
                ['Laparoscopic Cholecystectomy', null, 'OT', 8500000],
                ['Open Appendectomy', null, 'OT', 4500000],
                ['Private Room Amenities', 'PRIVATE-AMEN', 'Ward', 100000],
            ] as [$name, $code, $category, $price]) {
                \App\Models\BillingService::firstOrCreate(['name' => $name], [
                    'code' => $code, 'category' => $category, 'price_paisa' => $price, 'is_active' => true,
                ]);
            }

            if ($cashier) {
                \Illuminate\Support\Facades\Auth::login($cashier);
                $accounts->setOpeningBalance($cashier, now()->toDateString(), 1000000, $cashier, 'Demo opening float');

                // 1) IPD running invoice with partial payment (preview Screen 1).
                $admission = \App\Models\Admission::active()->with('patient')->first();
                if ($admission) {
                    // Demo lab + pharmacy charges for this admission so the
                    // invoice shows every source badge like the preview.
                    $labTest = \App\Models\LabTest::firstOrCreate(['code' => 'DEMO-CBC-LFT'], [
                        'name' => 'CBC + LFTs', 'code' => 'DEMO-CBC-LFT', 'category' => 'Hematology',
                        'sample_type' => 'Blood', 'price_paisa' => 360000, 'is_active' => true,
                    ]);
                    $labOrder = \App\Models\LabOrder::create([
                        'patient_id' => $admission->patient_id, 'doctor_id' => $admission->doctor_id,
                        'source' => 'ipd', 'admission_id' => $admission->id, 'status' => 'verified',
                        'total_paisa' => 360000,
                    ]);
                    $labOrder->items()->create(['lab_test_id' => $labTest->id, 'status' => 'verified', 'price_paisa' => 360000]);
                    $medicine = \App\Models\Medicine::firstOrCreate(['name' => 'Demo IV Fluids 1L'], [
                        'generic_name' => 'Normal Saline', 'unit' => 'bottle', 'sale_price_paisa' => 214000, 'is_active' => true,
                    ]);
                    $pharmacyBill = \App\Models\PharmacyBill::create([
                        'patient_id' => $admission->patient_id, 'source_type' => 'ipd_order',
                        'total_paisa' => 428000, 'status' => 'unpaid',
                    ]);
                    $pharmacyBill->lines()->create([
                        'medicine_id' => $medicine->id, 'description' => 'Medicines dispensed (FEFO batches)',
                        'quantity' => 2, 'unit_price_paisa' => 214000, 'total_paisa' => 428000,
                    ]);

                    $invoice = $billing->createInvoice($admission->patient, $admission, null, $cashier);
                    // Welfare discount above the cashier limit, Admin-approved.
                    $discountResult = $billing->applyDiscount($invoice, 10, 'Welfare — deserving patient (demo)', $cashier);
                    $adminUser = User::where('email', 'hospital-administrator@hospital.local')->first();
                    if ($adminUser && ($discountResult['request'] ?? null)) {
                        $billing->decideDiscountRequest($discountResult['request'], true, 'Verified (demo)', $adminUser);
                    }
                    if ($invoice->balancePaisa() > 0) {
                        $billing->recordAdvance($admission->patient, $admission, 500000, 'cash', $cashier, null, null, 'Demo advance');
                        $advance = \App\Models\BillingAdvance::where('patient_id', $admission->patient_id)->latest('id')->first();
                        if ($advance) {
                            $billing->applyAdvance($invoice, $advance, min($advance->remainingPaisa(), $invoice->balancePaisa()), $cashier);
                        }
                        if ($invoice->fresh()->balancePaisa() > 0) {
                            $billing->recordPayment($invoice, min(1500000, $invoice->fresh()->balancePaisa()), 'cash', $cashier);
                        }
                    }
                }

                // 2) OPD invoice paid in full.
                $visit = \App\Models\OpdVisit::where('status', 'completed')->with('patient')->first();
                if ($visit) {
                    $opdInvoice = $billing->createInvoice($visit->patient, null, $visit, $cashier);
                    if ($opdInvoice->balancePaisa() > 0) {
                        $billing->recordPayment($opdInvoice, $opdInvoice->balancePaisa(), 'card', $cashier, null, 'DEMO-CARD-1');
                    }
                }

                // 3) Older baqaya invoices for the follow-up list (6 and 12 days).
                $baqayaPatients = Patient::orderBy('id')->skip(3)->take(2)->get();
                foreach ($baqayaPatients as $i => $baqayaPatient) {
                    $old = $billing->createInvoice($baqayaPatient, null, null, $cashier);
                    $billing->addManualCharge($old, $i === 0 ? 'Minor procedure — wound care' : 'Day-care observation', 1, $i === 0 ? 1875000 : 1137000, null, $cashier);
                    $old->forceFill(['invoice_date' => now()->subDays($i === 0 ? 6 : 12)->toDateString()])->save();
                }
                \Illuminate\Support\Facades\Auth::logout();
            }

            if ($accountant && $cashier) {
                foreach ([
                    ['Utilities', 'Generator diesel 40L', 1120000],
                    ['Medical Supplies', 'Lab reagents (CBC kits)', 580000],
                    ['Office', 'Stationery + receipt rolls', 165000],
                ] as [$category, $description, $amount]) {
                    $accounts->recordExpense([
                        'category' => $category, 'description' => $description, 'amount_paisa' => $amount,
                        'paid_by' => $cashier->id, 'expense_date' => now()->toDateString(), 'method' => 'cash',
                    ], $accountant);
                }
            }
        }

        // ---- Phase 5B demo: HR/payroll + general inventory ----
        if (\Illuminate\Support\Facades\Schema::hasTable('hr_employees') && ! \App\Models\HrEmployee::exists()) {
            $hrUser = User::where('email', 'hr-manager@hospital.local')->first();
            $invUser = User::where('email', 'inventory-manager@hospital.local')->first();
            $adminUser = User::where('email', 'hospital-administrator@hospital.local')->first();
            $shift = \App\Models\HrShift::where('name', 'Morning')->first();
            $demoDoctors = Doctor::orderBy('id')->take(2)->get();
            foreach ($demoDoctors as $i => $demoDoctor) {
                $demoDoctor->update(['commission_percent' => $i === 0 ? 20 : 10]);
                \App\Models\HrEmployee::create([
                    'name' => $demoDoctor->name, 'doctor_id' => $demoDoctor->id, 'user_id' => $demoDoctor->user_id,
                    'department_id' => $demoDoctor->department_id, 'designation' => $i === 0 ? 'Consultant' : 'Medical Officer',
                    'joining_date' => now()->subMonths(8)->toDateString(), 'shift_id' => $shift?->id,
                    'basic_salary_paisa' => $i === 0 ? 18000000 : 12000000, 'house_allowance_paisa' => 2000000,
                    'bank_name' => 'Demo Bank', 'bank_account_title' => $demoDoctor->name, 'bank_account_number' => '000111222333',
                    'is_active' => true, 'created_by' => $hrUser?->id,
                ]);
            }
            foreach ([
                ['Nurse Ayesha Raza', 'Staff Nurse', 'Nursing', 6500000],
                ['Ali Hamza', 'Cashier', 'Accounts', 5500000],
                ['Fatima Noor', 'Lab Technician', 'Laboratory', 5800000],
                ['Ward Boy Imran', 'Ward Boy', 'Wards', 4000000],
            ] as [$name, $designation, $dept, $basic]) {
                \App\Models\HrEmployee::create([
                    'name' => $name, 'designation' => $designation, 'department_text' => $dept,
                    'joining_date' => now()->subMonths(5)->toDateString(), 'shift_id' => $shift?->id,
                    'basic_salary_paisa' => $basic, 'medical_allowance_paisa' => 500000,
                    'is_active' => true, 'created_by' => $hrUser?->id,
                ]);
            }
            if ($hrUser) {
                $rows = [];
                foreach (\App\Models\HrEmployee::all() as $emp) {
                    $rows[$emp->id] = ['status' => $emp->name === 'Ward Boy Imran' ? 'absent' : 'present'];
                }
                app(\App\Services\HrService::class)->markAttendance(now()->toDateString(), $rows, $hrUser);
                $nurseEmp = \App\Models\HrEmployee::where('name', 'Nurse Ayesha Raza')->first();
                if ($nurseEmp) {
                    app(\App\Services\HrService::class)->requestLeave($nurseEmp, 'casual', now()->addDays(3)->toDateString(), now()->addDays(4)->toDateString(), 'Family work (demo)', $hrUser);
                }
                app(\App\Services\PayrollService::class)->generate(now()->year, now()->month, $hrUser);
            }
            if ($invUser) {
                $supplier = \App\Models\InvSupplier::create(['name' => 'MedSupply Ltd', 'contact_person' => 'Bilal Ahmed', 'phone' => '0300-1112223', 'is_active' => true]);
                \App\Models\InvSupplier::create(['name' => 'BioTech PK', 'phone' => '0321-4445556', 'is_active' => true]);
                $mainStore = \App\Models\InvStore::where('name', 'Main Store')->first();
                $inventory = app(\App\Services\InventoryService::class);
                $gloves = \App\Models\InvItem::create(['code' => 'SG-M-001', 'name' => 'Surgical Gloves (M)', 'category' => 'Surgical', 'unit' => 'pairs', 'reorder_level' => 200, 'is_active' => true]);
                $cannula = \App\Models\InvItem::create(['code' => 'IV-20G', 'name' => 'IV Cannula 20G', 'category' => 'Surgical', 'unit' => 'pcs', 'reorder_level' => 100, 'is_active' => true]);
                $paper = \App\Models\InvItem::create(['code' => 'ST-A4', 'name' => 'A4 Paper (Ream)', 'category' => 'Stationery', 'unit' => 'ream', 'reorder_level' => 10, 'is_active' => true]);
                if ($mainStore) {
                    $inventory->openingStock($gloves, $mainStore->id, 40, 45000, 'Demo opening count', $invUser);
                    $inventory->openingStock($cannula, $mainStore->id, 320, 12000, 'Demo opening count', $invUser);
                    $inventory->openingStock($paper, $mainStore->id, 48, 95000, 'Demo opening count', $invUser);
                    $po = \App\Models\InvPurchaseOrder::create(['supplier_id' => $supplier->id, 'status' => 'draft', 'order_date' => now()->toDateString(), 'created_by' => $invUser->id]);
                    $po->items()->create(['item_id' => $gloves->id, 'quantity' => 500, 'rate_paisa' => 45000]);
                    $po->recalculateTotal();
                    $inventory->submitPo($po, $invUser);
                    if ($adminUser) {
                        $inventory->approvePo($po->fresh(), $adminUser);
                    }
                }
            }
        }

        // ---- Phase 6A demo: ambulance fleet/trips + insurance claims ----
        if (\Illuminate\Support\Facades\Schema::hasTable('ambulances')) {
            $ambUser = User::where('email', 'ambulance-staff@hospital.local')->first()
                ?? User::where('email', 'hospital-administrator@hospital.local')->first();
            $adminUser6 = User::where('email', 'hospital-administrator@hospital.local')->first() ?? $ambUser;
            $accountant6 = User::where('email', 'accountant@hospital.local')->first() ?? $adminUser6;
            if ($ambUser) {
                $driver1 = \App\Models\HrEmployee::firstOrCreate(['name' => 'Muhammad Aslam'], ['designation' => 'Ambulance Driver', 'department_text' => 'Ambulance', 'joining_date' => now()->subYears(2)->toDateString(), 'basic_salary_paisa' => 6000000, 'is_active' => true]);
                $driver2 = \App\Models\HrEmployee::firstOrCreate(['name' => 'Shahid Mehmood'], ['designation' => 'Ambulance Driver', 'department_text' => 'Ambulance', 'joining_date' => now()->subYears(1)->toDateString(), 'basic_salary_paisa' => 6000000, 'is_active' => true]);
                $paramedic = \App\Models\HrEmployee::firstOrCreate(['name' => 'Hina Tariq'], ['designation' => 'Paramedic', 'department_text' => 'Ambulance', 'joining_date' => now()->subYears(1)->toDateString(), 'basic_salary_paisa' => 7000000, 'is_active' => true]);

                $amb1 = \App\Models\Ambulance::firstOrCreate(['code' => 'AMB-01'], ['plate_number' => 'LHR-1001', 'type' => 'als', 'status' => 'available', 'driver_employee_id' => $driver1->id, 'paramedic_employee_id' => $paramedic->id, 'fuel_notes' => 'Fuel: 3/4 tank', 'oxygen_notes' => 'Oxygen: 2 cylinders full', 'is_active' => true]);
                $amb2 = \App\Models\Ambulance::firstOrCreate(['code' => 'AMB-02'], ['plate_number' => 'LHR-1002', 'type' => 'bls', 'status' => 'available', 'driver_employee_id' => $driver2->id, 'fuel_notes' => 'Fuel: full tank', 'oxygen_notes' => 'Oxygen: 1 cylinder full', 'is_active' => true]);
                $amb3 = \App\Models\Ambulance::firstOrCreate(['code' => 'AMB-03'], ['plate_number' => 'LHR-1003', 'type' => 'transport', 'status' => 'available', 'is_active' => true]);
                $amb4 = \App\Models\Ambulance::firstOrCreate(['code' => 'AMB-04'], ['plate_number' => 'LHR-1004', 'type' => 'neonatal', 'status' => 'available', 'is_active' => true]);

                $ambService = app(\App\Services\AmbulanceService::class);
                $demoPatient6 = Patient::orderBy('id')->first();

                if (! \App\Models\AmbulanceTrip::exists()) {
                    // Completed trip today — charge posts to the patient's bill.
                    $done = $ambService->requestTrip([
                        'patient_id' => $demoPatient6?->id, 'source' => 'direct_call',
                        'caller_name' => 'Family member', 'caller_phone' => '0301-2345678',
                        'pickup_location' => 'Model Town, Block C', 'condition' => 'Chest pain',
                        'call_at' => now()->subHours(3),
                    ], $ambUser);
                    $ambService->dispatch($done, $amb1->id, $driver1->id, $paramedic->id, $ambUser, now()->subHours(3)->addMinutes(3));
                    $ambService->progress($done, 'en_route', $ambUser, now()->subHours(3)->addMinutes(5));
                    $ambService->progress($done, 'picked_up', $ambUser, now()->subHours(3)->addMinutes(16));
                    $ambService->progress($done, 'arrived', $ambUser, now()->subHours(2)->addMinutes(40));
                    $ambService->progress($done, 'completed', $ambUser, now()->subHours(2)->addMinutes(45), 8.5);

                    // Active trip on AMB-02 right now.
                    $active = $ambService->requestTrip([
                        'source' => 'er', 'caller_phone' => '0321-5550199',
                        'pickup_location' => 'Main Boulevard, near Liberty', 'condition' => 'Road accident',
                        'call_at' => now()->subMinutes(18),
                    ], $ambUser);
                    $ambService->dispatch($active, $amb2->id, $driver2->id, null, $ambUser, now()->subMinutes(15));
                    $ambService->progress($active, 'en_route', $ambUser, now()->subMinutes(13));

                    // Waiting request.
                    $ambService->requestTrip([
                        'source' => 'ipd', 'caller_name' => 'Ward Nurse', 'caller_phone' => '042-35770000',
                        'pickup_location' => 'Ward 3, Bed 12', 'destination' => 'City Scan Centre',
                        'condition' => 'CT scan transfer', 'call_at' => now()->subMinutes(6),
                    ], $ambUser);

                    $ambService->startMaintenance($amb4, [
                        'description' => 'Incubator battery replacement',
                        'from_date' => now()->subDay()->toDateString(),
                        'expected_back_date' => now()->addDays(2)->toDateString(),
                        'cost_paisa' => 1800000,
                    ], $ambUser);

                    \App\Models\AmbulanceFuelLog::create(['ambulance_id' => $amb1->id, 'fuel_date' => now()->toDateString(), 'litres' => 32.5, 'cost_paisa' => 910000, 'odometer_km' => 48210, 'created_by' => $ambUser->id]);
                    \App\Models\AmbulanceFuelLog::create(['ambulance_id' => $amb2->id, 'fuel_date' => now()->subDay()->toDateString(), 'litres' => 28, 'cost_paisa' => 784000, 'odometer_km' => 31940, 'created_by' => $ambUser->id]);
                }

                // Insurance: companies, policies, claims in every state.
                if ($adminUser6 && $demoPatient6 && ! \App\Models\InsuranceCompany::exists()) {
                    $stateLife = \App\Models\InsuranceCompany::create(['name' => 'State Life', 'contact_person' => 'Claims Desk', 'phone' => '0800-12345', 'is_active' => true]);
                    $efu = \App\Models\InsuranceCompany::create(['name' => 'EFU Health', 'contact_person' => 'Panel Team', 'phone' => '111-338-111', 'is_active' => true]);
                    \App\Models\InsuranceCompany::create(['name' => 'Sehat Sahulat', 'phone' => '0800-09009', 'is_active' => true]);

                    $policy = \App\Models\PatientPolicy::create([
                        'patient_id' => $demoPatient6->id, 'insurance_company_id' => $stateLife->id,
                        'policy_number' => 'POL-884120', 'coverage_percent' => 90,
                        'start_date' => now()->subMonths(6)->toDateString(), 'expiry_date' => now()->addMonths(6)->toDateString(),
                        'status' => 'active', 'created_by' => $adminUser6->id,
                    ]);
                    $secondPatient = Patient::orderBy('id')->skip(1)->first() ?? $demoPatient6;
                    \App\Models\PatientPolicy::create([
                        'patient_id' => $secondPatient->id, 'insurance_company_id' => $efu->id,
                        'policy_number' => 'EFU-221045', 'coverage_limit_paisa' => 30000000,
                        'start_date' => now()->subMonths(11)->toDateString(), 'expiry_date' => now()->addDays(12)->toDateString(),
                        'status' => 'active', 'created_by' => $adminUser6->id,
                    ]);

                    $billing6 = app(\App\Services\BillingService::class);
                    $insurance6 = app(\App\Services\InsuranceService::class);

                    // Claim 1: approved, company payment still due.
                    $invoice1 = $billing6->createInvoice($demoPatient6, null, null, $adminUser6);
                    if ($invoice1->isEditable()) {
                        $billing6->addManualCharge($invoice1, 'Emergency treatment package (demo)', 1, 2700000, null, $adminUser6);
                        $invoice1->refresh();
                    }
                    $claimed1 = $policy->eligiblePaisa((int) $invoice1->total_paisa);
                    $claim1 = $insurance6->createClaim($invoice1, $policy, $claimed1, $accountant6 ?? $adminUser6);
                    $insurance6->submit($claim1, $accountant6 ?? $adminUser6);
                    $insurance6->approve($claim1, max(1, $claimed1 - 500000), $adminUser6);

                    // Claim 2: submitted, awaiting the company.
                    $invoice2 = $billing6->createInvoice($secondPatient, null, null, $adminUser6);
                    if ((int) $invoice2->total_paisa <= 0) {
                        $billing6->addManualCharge($invoice2, 'Ward stay + medicines (demo)', 1, 1850000, null, $adminUser6);
                        $invoice2->refresh();
                    }
                    $policy2 = \App\Models\PatientPolicy::where('patient_id', $secondPatient->id)->first();
                    if ($policy2 && (int) $invoice2->total_paisa > 0) {
                        $claim2 = $insurance6->createClaim($invoice2, $policy2, (int) $invoice2->total_paisa, $accountant6 ?? $adminUser6);
                        $insurance6->submit($claim2, $accountant6 ?? $adminUser6);
                    }
                }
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

        // Phase 6B demo: portal-ready patients + honest sample messages.
        // Demo portal login: first demo patient (Muhammad Ahmad, MR-000001,
        // phone 0301-2345678) — request the OTP, then read the code from
        // Notification Center (visible in local/testing only).
        if (\Illuminate\Support\Facades\Schema::hasTable('notification_messages')) {
            $notify6b = app(\App\Services\NotificationService::class);
            $portalPatient = Patient::orderBy('id')->first();
            $secondPatient6b = Patient::orderBy('id')->skip(1)->first();

            if ($portalPatient) {
                \App\Models\NotificationPreference::forPatient($portalPatient);
                $notify6b->queueToPatient($portalPatient, 'appointment_reminder', [
                    'date' => now()->addDay()->format('d-m-Y'),
                    'time' => '10:30 AM',
                    'doctor' => 'Dr. Ahmed Raza',
                ], 'demo:appt_reminder:'.$portalPatient->id, null, ['whatsapp', 'in_app']);
                $notify6b->queueToPatient($portalPatient, 'lab_report_ready', [
                    'test' => 'CBC',
                ], 'demo:lab_ready:'.$portalPatient->id, null, ['whatsapp', 'in_app']);
            }

            if ($secondPatient6b) {
                // SMS with no gateway configured => honestly Skipped in the log.
                $notify6b->queueToPatient($secondPatient6b, 'bill_due', [
                    'amount' => 'PKR 5,000',
                    'invoice' => 'INV-DEMO',
                ], 'demo:bill_due:'.$secondPatient6b->id, null, ['sms', 'in_app']);
            }
        }
    }
}
