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
