<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Idempotent Super Admin from .env (SUPER_ADMIN_NAME / EMAIL / PASSWORD).
 * Matches by email: re-seeding with changed env values updates the account,
 * never crashes and never creates duplicates.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('SUPER_ADMIN_EMAIL', 'superadmin@hospital.local');
        $password = env('SUPER_ADMIN_PASSWORD');

        if (! $password) {
            $this->command?->warn('SUPER_ADMIN_PASSWORD is not set in .env — Super Admin was not seeded. Set it and re-run: php artisan db:seed --class=SuperAdminSeeder');

            return;
        }

        $user = User::where('email', $email)->first();
        if (! $user) {
            $user = User::whereHas('roles', fn ($q) => $q->where('name', 'Super Admin'))->first() ?? new User;
        }

        $user->fill([
            'name' => env('SUPER_ADMIN_NAME', 'Super Admin'),
            'email' => $email,
            'password' => Hash::make($password),
            'is_active' => true,
        ]);
        $user->email_verified_at ??= now();
        $user->save();

        $user->syncRoles(['Super Admin']);
    }
}
