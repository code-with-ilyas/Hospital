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
