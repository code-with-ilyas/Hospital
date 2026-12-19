<?php

use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Setting;
use App\Models\User;
use App\Support\PublicImage;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/*
 * Jalil pattern: public images live in public/uploads and their URLs are
 * built from the request host, so they display on any host (Laragon
 * .test, localhost, LAN IP, production) without a storage symlink.
 */

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(SettingsSeeder::class);
    $this->seed(\Database\Seeders\DepartmentSeeder::class);
    $this->uploadsBefore = collect(glob(public_path('uploads/*/*')) ?: [])->all();
});

afterEach(function () {
    foreach (glob(public_path('uploads/*/*')) ?: [] as $file) {
        if (! in_array($file, $this->uploadsBefore ?? [], true)) {
            @unlink($file);
        }
    }
});

function imageTestUser(string $role = 'Super Admin'): User
{
    $user = User::create([
        'name' => 'Image Tester',
        'email' => 'image.tester@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $user->assignRole($role);

    return $user;
}

test('uploaded doctor photo is stored under public/uploads and renders on the doctors page', function () {
    $admin = imageTestUser();
    $department = \App\Models\Department::first();

    $this->actingAs($admin)->post(route('doctors.store'), [
        'name' => 'Dr. Image Test',
        'department_id' => $department->id,
        'specialization' => 'Cardiology',
        'consultation_fee' => 2000,
        'photo' => UploadedFile::fake()->image('doctor.jpg', 200, 200),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $doctor = Doctor::where('name', 'Dr. Image Test')->firstOrFail();
    expect($doctor->photo)->toStartWith('uploads/doctors/doctor-')
        ->and(is_file(public_path($doctor->photo)))->toBeTrue()
        ->and($doctor->photoUrl())->toContain('/'.$doctor->photo);

    $this->actingAs($admin)->get(route('doctors.index'))
        ->assertOk()
        ->assertSee($doctor->photo, false);
});

test('image URLs follow the request host, not APP_URL', function () {
    $admin = imageTestUser();

    $this->actingAs($admin)->put(route('settings.update'), [
        'hospital_name' => 'City Care Hospital',
        'tagline' => 'Care',
        'address' => 'Lahore',
        'phone' => '+92 42 3577 0000',
        'emergency_phone' => '1122',
        'email' => 'info@citycarehospital.pk',
        'website' => 'www.citycarehospital.pk',
        'currency' => 'PKR',
        'timezone' => 'Asia/Karachi',
        'date_format' => 'd-m-Y',
        'tax_percent' => '0',
        'opd_timings' => 'Mon-Sat',
        'about_text' => 'About',
        'invoice_footer' => 'Thanks',
        'receipt_footer' => 'Receipt',
        'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
    ])->assertSessionHasNoErrors();

    $logoPath = Setting::get('logo_path');

    // Open the site from a completely different host than APP_URL.
    $this->call('GET', 'http://hospital.example.test:8080/')
        ->assertOk()
        ->assertSee('http://hospital.example.test:8080/'.$logoPath, false)
        ->assertDontSee('storage/'.$logoPath, false);
});

test('legacy public-disk paths still resolve, and missing files fall back to null', function () {
    Storage::fake('public');
    Storage::disk('public')->put('doctors/legacy.jpg', 'fake-image-bytes');

    $doctor = Doctor::create([
        'name' => 'Dr. Legacy',
        'department_id' => \App\Models\Department::first()->id,
        'specialization' => 'ENT',
        'consultation_fee' => 1500,
        'photo' => 'doctors/legacy.jpg',
    ]);

    expect($doctor->photoUrl())->toContain('/storage/doctors/legacy.jpg');

    $doctor->update(['photo' => 'doctors/missing.jpg']);
    expect($doctor->fresh()->photoUrl())->toBeNull();

    $doctor->update(['photo' => null]);
    expect($doctor->fresh()->photoUrl())->toBeNull();
});

test('images:migrate-to-public moves legacy files into public/uploads and rewrites DB paths', function () {
    Storage::fake('public');
    Storage::disk('public')->put('patients/legacy-patient.jpg', 'fake-image-bytes');
    Storage::disk('public')->put('hospital/legacy-logo.png', 'fake-image-bytes');

    $patient = Patient::create([
        'full_name' => 'Legacy Patient',
        'gender' => 'male',
        'phone' => '03001234567',
        'photo' => 'patients/legacy-patient.jpg',
        'status' => 'active',
    ]);
    Setting::set('logo_path', 'hospital/legacy-logo.png');

    $this->artisan('images:migrate-to-public')->assertSuccessful();

    expect($patient->fresh()->photo)->toBe('uploads/patients/legacy-patient.jpg')
        ->and(is_file(public_path('uploads/patients/legacy-patient.jpg')))->toBeTrue()
        ->and(Setting::get('logo_path'))->toBe('uploads/hospital/legacy-logo.png')
        ->and(is_file(public_path('uploads/hospital/legacy-logo.png')))->toBeTrue()
        ->and($patient->fresh()->photoUrl())->toContain('/uploads/patients/legacy-patient.jpg');

    // Idempotent: a second run changes nothing.
    $this->artisan('images:migrate-to-public')->assertSuccessful();
    expect($patient->fresh()->photo)->toBe('uploads/patients/legacy-patient.jpg');
});

test('patient card PDF still generates with a photo stored in public/uploads', function () {
    $admin = imageTestUser();

    $this->actingAs($admin)->post(route('patients.store'), [
        'full_name' => 'Card Photo Patient',
        'gender' => 'female',
        'phone' => '03007654321',
        'photo' => UploadedFile::fake()->image('patient.jpg', 200, 240),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $patient = Patient::where('full_name', 'Card Photo Patient')->firstOrFail();
    expect($patient->photo)->toStartWith('uploads/patients/patient-')
        ->and(PublicImage::dataUri($patient->photo))->toStartWith('data:image/');

    $this->actingAs($admin)->get(route('patients.card.pdf', $patient))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});
