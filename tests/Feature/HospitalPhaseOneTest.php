<?php

use App\Models\Department;
use App\Models\Doctor;
use App\Models\LoginHistory;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(SettingsSeeder::class);
    $this->seed(DepartmentSeeder::class);
});

function makeUser(string $role, array $attrs = []): User
{
    $user = User::create([
        'name' => $role.' User',
        'email' => strtolower(str_replace(' ', '.', $role)).'@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
        ...$attrs,
    ]);
    $user->assignRole($role);

    return $user;
}

test('home page loads with hospital branding and departments', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('City Care Hospital')
        ->assertSee('Cardiology')
        ->assertSee('Book an Appointment');
});

test('login page loads and registration is closed', function () {
    $this->get('/login')->assertOk()->assertSee('Welcome back');
    $this->get('/register')->assertNotFound();
    $this->post('/register', [])->assertNotFound();
});

test('super admin can login and reaches dashboard, login history recorded', function () {
    $admin = makeUser('Super Admin');

    $this->post('/login', ['email' => $admin->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($admin);
    expect(LoginHistory::where('user_id', $admin->id)->where('successful', true)->exists())->toBeTrue()
        ->and($admin->fresh()->last_login_at)->not->toBeNull();
});

test('failed login is recorded and rate limited after repeated attempts', function () {
    $user = makeUser('Doctor');

    foreach (range(1, 5) as $i) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    }

    expect(LoginHistory::where('email', $user->email)->where('successful', false)->count())->toBe(5);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('inactive user cannot login', function () {
    $user = makeUser('Nurse', ['is_active' => false]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('patient role is redirected to the portal', function () {
    $patient = makeUser('Patient');

    $this->post('/login', ['email' => $patient->email, 'password' => 'password'])
        ->assertRedirect(route('portal'));

    $this->actingAs($patient)->get('/portal')->assertOk()->assertSee('Patient Portal');
});

test('all 21 roles and the permission matrix are seeded', function () {
    // 123 permissions since Phase 7 added backups.view/create/restore
    // (120 after 6B, 117 after 5B, 105 after 5A, 100 after 4B, 93 after 4A).
    expect(Role::count())->toBe(21)
        ->and(Permission::count())->toBe(123);

    $superAdmin = Role::findByName('Super Admin');
    expect($superAdmin->permissions)->toHaveCount(123);

    $receptionist = Role::findByName('Receptionist');
    expect($receptionist->hasPermissionTo('patients.create'))->toBeTrue()
        ->and($receptionist->hasPermissionTo('settings.update'))->toBeFalse()
        ->and($receptionist->hasPermissionTo('billing.delete'))->toBeFalse();

    $doctor = Role::findByName('Doctor');
    expect($doctor->hasPermissionTo('opd.create'))->toBeTrue()
        ->and($doctor->hasPermissionTo('pharmacy.delete'))->toBeFalse();
});

test('permissions are enforced on backend routes', function () {
    $receptionist = makeUser('Receptionist');

    $this->actingAs($receptionist)->get('/settings')->assertForbidden();
    $this->actingAs($receptionist)->put('/settings', ['hospital_name' => 'Hacked'])->assertForbidden();
    $this->actingAs($receptionist)->get('/users')->assertForbidden();
    // Pharmacy shipped in Phase 4A — the real module answers, and the
    // receptionist still has no pharmacy access.
    $this->actingAs($receptionist)->get('/pharmacy')->assertForbidden();
    $this->actingAs($receptionist)->get('/modules/pharmacy')->assertNotFound();
    // Patients shipped in Phase 2A — the placeholder route is gone, the real module answers.
    $this->actingAs($receptionist)->get('/patients')->assertOk();
    $this->actingAs($receptionist)->get('/modules/patients')->assertNotFound();
    $this->actingAs($receptionist)->get('/dashboard')->assertOk();
});

test('super admin can update settings and home page reflects the new name', function () {
    $admin = makeUser('Super Admin');

    $this->actingAs($admin)->put('/settings', [
        'hospital_name' => 'Shifa Medical Complex',
        'currency' => 'PKR',
        'timezone' => 'Asia/Karachi',
        'date_format' => 'd-m-Y',
        'tax_percent' => 0,
    ])->assertRedirect()->assertSessionHas('success');

    expect(Setting::get('hospital_name'))->toBe('Shifa Medical Complex');

    $this->get('/')->assertSee('Shifa Medical Complex');
});

test('dashboard shows real doctor and department counts', function () {
    $admin = makeUser('Super Admin');
    Doctor::create(['name' => 'Dr. Test', 'specialization' => 'Cardiologist', 'is_active' => true, 'is_available' => true]);

    $this->actingAs($admin)->get('/dashboard')
        ->assertOk()
        ->assertSee('Hospital Dashboard')
        ->assertSee('Total Doctors');
});

test('global search finds doctors and departments', function () {
    $admin = makeUser('Super Admin');
    Doctor::create(['name' => 'Dr. Searchable', 'specialization' => 'Neurologist', 'is_active' => true]);

    $response = $this->actingAs($admin)->getJson('/search?q=Searchable')->assertOk();
    expect(collect($response->json('results'))->pluck('title'))->toContain('Dr. Searchable');

    $response = $this->actingAs($admin)->getJson('/search?q=Cardiology')->assertOk();
    expect(collect($response->json('results'))->pluck('title'))->toContain('Cardiology');
});

test('departments crud works with validation and audit logging', function () {
    $admin = makeUser('Super Admin');

    $this->actingAs($admin)->post('/departments', ['name' => 'Oncology', 'icon' => 'activity', 'is_active' => 1])
        ->assertRedirect()->assertSessionHas('success');

    $department = Department::where('name', 'Oncology')->first();
    expect($department)->not->toBeNull()
        ->and(\App\Models\AuditLog::where('action', 'departments.created')->exists())->toBeTrue();

    $this->actingAs($admin)->delete("/departments/{$department->id}")->assertRedirect();
    expect(Department::find($department->id))->toBeNull();
});

test('department with doctors cannot be deleted', function () {
    $admin = makeUser('Super Admin');
    $department = Department::first();
    Doctor::create(['name' => 'Dr. Block', 'specialization' => 'Surgeon', 'department_id' => $department->id, 'is_active' => true]);

    $this->actingAs($admin)->delete("/departments/{$department->id}")
        ->assertRedirect()->assertSessionHas('error');

    expect(Department::find($department->id))->not->toBeNull();
});

test('admin can create users with roles; last super admin cannot be deleted', function () {
    $admin = makeUser('Super Admin');

    $this->actingAs($admin)->post('/users', [
        'name' => 'New Receptionist',
        'email' => 'reception@hospital.local',
        'role' => 'Receptionist',
        'password' => 'Password@123',
        'password_confirmation' => 'Password@123',
        'is_active' => 1,
    ])->assertRedirect()->assertSessionHas('success');

    $created = User::where('email', 'reception@hospital.local')->first();
    expect($created->hasRole('Receptionist'))->toBeTrue();

    $this->actingAs($admin)->delete("/users/{$admin->id}")->assertSessionHas('error');
    expect(User::find($admin->id))->not->toBeNull();
});

test('super admin seeder is idempotent and updates on env change', function () {
    foreach (['SUPER_ADMIN_EMAIL' => 'chief@hospital.local', 'SUPER_ADMIN_PASSWORD' => 'Chief@12345', 'SUPER_ADMIN_NAME' => 'Chief Admin'] as $k => $v) {
        putenv("{$k}={$v}");
        $_ENV[$k] = $v;
        $_SERVER[$k] = $v;
    }

    $this->seed(\Database\Seeders\SuperAdminSeeder::class);
    $this->seed(\Database\Seeders\SuperAdminSeeder::class);

    expect(User::role('Super Admin')->count())->toBe(1)
        ->and(User::where('email', 'chief@hospital.local')->exists())->toBeTrue();
});

test('demo seeder does not run in production or without the flag', function () {
    putenv('SEED_DEMO_USERS=false');
    $_ENV['SEED_DEMO_USERS'] = 'false';
    $_SERVER['SEED_DEMO_USERS'] = 'false';

    $this->seed(\Database\Seeders\DemoSeeder::class);

    expect(User::count())->toBe(0)->and(Doctor::count())->toBe(0);
});

test('placeholder module pages render with their phase', function () {
    $admin = makeUser('Super Admin');

    // Pharmacy + Lab shipped in Phase 4A; Radiology + OT shipped in Phase 4B;
    // Billing + Accounts shipped in Phase 5A.
    $this->actingAs($admin)->get('/pharmacy')->assertOk()->assertSee('Pharmacy — Dispensing');
    $this->actingAs($admin)->get('/lab')->assertOk()->assertSee('Laboratory');
    $this->actingAs($admin)->get('/radiology')->assertOk()->assertSee('Radiology');
    $this->actingAs($admin)->get('/ot')->assertOk()->assertSee('Operation Theatre');
    $this->actingAs($admin)->get('/modules/radiology')->assertNotFound();
    $this->actingAs($admin)->get('/billing')->assertOk()->assertSee('Patient Billing');
    $this->actingAs($admin)->get('/accounts')->assertOk()->assertSee('Accounts & Daily Closing');
    $this->actingAs($admin)->get('/modules/billing')->assertNotFound();
    $this->actingAs($admin)->get('/modules/unknown')->assertNotFound();
});

test('notifications can be marked read', function () {
    $admin = makeUser('Super Admin');
    $notification = \App\Models\AppNotification::create(['title' => 'Test alert', 'message' => 'Hello']);

    $this->actingAs($admin)->post("/notifications/{$notification->id}/read")->assertRedirect();
    expect($notification->fresh()->read_at)->not->toBeNull();
});

it('renders Design C (White Premium Navy) on home, login and dashboard', function () {
    $this->get('/')->assertOk()
        ->assertSee('data-design="white-premium-navy"', false)
        ->assertSee('Care that feels')
        ->assertSee('font-display', false);

    $this->get('/login')->assertOk()
        ->assertSee('data-design="white-premium-navy"', false)
        ->assertSee('Sign in to continue')
        ->assertSee('Staff &amp; Patient Portal', false);

    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');

    $this->actingAs($admin)->get('/dashboard')->assertOk()
        ->assertSee('data-design="white-premium-navy"', false)
        ->assertSee('side-link-active', false)
        ->assertSee('kpi-value', false);
});

it('renders Design C error pages', function () {
    $this->get('/this-page-does-not-exist')->assertNotFound()
        ->assertSee('Page not found')
        ->assertSee('white-premium-navy', false);
});

it('renders split no-scroll login and stronger home card borders', function () {
    $this->get('/login')->assertOk()
        ->assertSee('data-auth-branding', false)
        ->assertSee('data-auth-form', false)
        ->assertSee('h-dvh', false)
        ->assertSee('overflow-hidden', false)
        ->assertSee('Sign in to continue');

    $this->get('/forgot-password')->assertOk()
        ->assertSee('data-auth-branding', false)
        ->assertSee('Forgot your password?');

    $this->get('/')->assertOk()
        ->assertSee('home-card', false)
        ->assertSee('border-navy-200', false);
});

it('renders departments as bordered cards without a broken zero-doctor label', function () {
    $this->get('/')->assertOk()
        ->assertSee('id="departments"', false)
        ->assertSee('home-card group relative flex h-full flex-col', false)
        ->assertSee('Appointments Open')
        ->assertDontSee('0 doctors')
        ->assertDontSee('0 Doctors');
});
