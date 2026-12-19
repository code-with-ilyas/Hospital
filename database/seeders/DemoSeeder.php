<?php

namespace Database\Seeders;

use App\Models\AppNotification;
use App\Models\Department;
use App\Models\Doctor;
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
