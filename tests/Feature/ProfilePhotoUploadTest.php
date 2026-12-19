<?php

use App\Models\Setting;
use App\Models\User;
use App\Services\ImageProcessor;
use App\Support\PublicImage;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Regression tests for the Laragon profile-photo crash:
 * "Path must not be empty" (PHP 8 ValueError) thrown when
 * UploadedFile::getRealPath() returned false for the upload temp file
 * and the coerced '' path reached GD.
 */
beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(SettingsSeeder::class);
    Storage::fake('public');

    $this->uploadsBefore = collect(glob(public_path('uploads/*/*')) ?: [])->all();
});

afterEach(function () {
    foreach (glob(public_path('uploads/*/*')) ?: [] as $file) {
        if (! in_array($file, $this->uploadsBefore ?? [], true)) {
            @unlink($file);
        }
    }
});

function photoFixUser(): User
{
    $user = User::create([
        'name' => 'Photo Fix Nurse',
        'email' => 'photo.fix@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
        'photo' => null,
    ]);
    $user->assignRole('Nurse');

    return $user;
}

test('first-time profile photo upload sets the photo and renders its URL', function () {
    $user = photoFixUser();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'photo' => UploadedFile::fake()->image('me.jpg', 400, 300),
        ])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->photo)->not->toBeNull()
        ->and(is_file(public_path($user->photo)))->toBeTrue()
        ->and($user->photoUrl())->toContain($user->photo);
});

test('a profile photo larger than 2 MB is accepted (phone photos)', function () {
    $user = photoFixUser();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'photo' => UploadedFile::fake()->image('phone.jpg', 800, 600)->size(3000),
        ])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->photo)->not->toBeNull();
});

test('replacing the profile photo stores the new file and deletes the old one', function () {
    $user = photoFixUser();

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => $user->email,
        'photo' => UploadedFile::fake()->image('first.jpg', 400, 300),
    ])->assertSessionHasNoErrors();

    $oldPath = $user->fresh()->photo;
    expect(is_file(public_path($oldPath)))->toBeTrue();

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => $user->email,
        'photo' => UploadedFile::fake()->image('second.jpg', 400, 300),
    ])->assertSessionHasNoErrors();

    $newPath = $user->fresh()->photo;
    expect($newPath)->not->toBe($oldPath)
        ->and(is_file(public_path($newPath)))->toBeTrue()
        ->and(is_file(public_path($oldPath)))->toBeFalse();
});

test('storeAvatar with an unresolvable temp path fails friendly, never with a ValueError', function () {
    $tmp = tempnam(sys_get_temp_dir(), 'upl');
    file_put_contents($tmp, 'not-an-image');
    $file = new UploadedFile($tmp, 'me.jpg', 'image/jpeg', UPLOAD_ERR_OK, true);
    unlink($tmp); // temp file vanished -> getRealPath() === false

    app(ImageProcessor::class)->storeAvatar($file);
})->throws(ValidationException::class);

test('profile upload exceeding the PHP size limit is a validation error, never a 500', function () {
    $user = photoFixUser();
    $file = new UploadedFile('', 'big.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'photo' => $file,
        ])
        ->assertStatus(302)
        ->assertSessionHasErrors('photo');

    expect($user->fresh()->photo)->toBeNull();
});

test('PublicImage store rejects an invalid upload with a validation error', function () {
    $file = new UploadedFile('', 'big.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    PublicImage::store($file, 'avatars', 'avatar');
})->throws(ValidationException::class);

test('PublicImage empty-path guards never crash', function () {
    expect(PublicImage::url('storage/'))->toBeNull()
        ->and(PublicImage::localPath('storage/'))->toBeNull()
        ->and(PublicImage::exists('storage/'))->toBeFalse()
        ->and(PublicImage::url(null))->toBeNull()
        ->and(PublicImage::url(''))->toBeNull();

    PublicImage::delete('storage/');
    PublicImage::delete(null);
    PublicImage::delete('');

    expect(true)->toBeTrue(); // reaching here means no crash
});

test('favicon upload still generates the 32 and 180 variants from the stored file', function () {
    $stored = app(ImageProcessor::class)->storeFavicon(
        UploadedFile::fake()->image('icon.png', 200, 200)
    );

    expect(is_file(public_path($stored['favicon_path'])))->toBeTrue();

    if (extension_loaded('gd')) {
        expect($stored['favicon_32_path'])->not->toBeNull()
            ->and($stored['apple_touch_icon_path'])->not->toBeNull()
            ->and(is_file(public_path($stored['favicon_32_path'])))->toBeTrue()
            ->and(is_file(public_path($stored['apple_touch_icon_path'])))->toBeTrue();
    }
});

test('settings logo can be replaced and the old file is removed after the new one is stored', function () {
    $admin = User::create([
        'name' => 'Photo Fix Admin',
        'email' => 'photo.fix.admin@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $admin->assignRole('Super Admin');

    $payload = [
        'hospital_name' => 'City Care Hospital',
        'tagline' => 'Compassionate Care, Advanced Medicine',
        'address' => 'Main Boulevard, Lahore, Pakistan',
        'phone' => '+92 42 3577 0000',
        'emergency_phone' => '1122',
        'email' => 'info@citycarehospital.pk',
        'website' => 'www.citycarehospital.pk',
        'currency' => 'PKR',
        'timezone' => 'Asia/Karachi',
        'date_format' => 'd-m-Y',
        'tax_percent' => '0',
        'opd_timings' => 'Mon–Sat, 8:00 AM – 10:00 PM',
        'about_text' => 'About text',
        'invoice_footer' => 'Thank you',
        'receipt_footer' => 'Computer-generated receipt.',
    ];

    $this->actingAs($admin)
        ->put(route('settings.update'), [...$payload, 'logo' => UploadedFile::fake()->image('logo1.png', 200, 200)])
        ->assertSessionHasNoErrors();

    $oldLogo = Setting::get('logo_path');
    expect($oldLogo)->not->toBeNull()
        ->and(is_file(public_path($oldLogo)))->toBeTrue();

    $this->actingAs($admin)
        ->put(route('settings.update'), [...$payload, 'logo' => UploadedFile::fake()->image('logo2.png', 200, 200)])
        ->assertSessionHasNoErrors();

    $newLogo = Setting::get('logo_path');
    expect($newLogo)->not->toBe($oldLogo)
        ->and(is_file(public_path($newLogo)))->toBeTrue()
        ->and(is_file(public_path($oldLogo)))->toBeFalse();
});
