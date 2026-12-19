<?php

use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(SettingsSeeder::class);
    Storage::fake('public');

    // Uploads now land in public/uploads (Jalil pattern) — remember what
    // was already there so afterEach can remove only this test's files.
    $this->uploadsBefore = collect(glob(public_path('uploads/*/*')) ?: [])->all();
});

afterEach(function () {
    foreach (glob(public_path('uploads/*/*')) ?: [] as $file) {
        if (! in_array($file, $this->uploadsBefore ?? [], true)) {
            @unlink($file);
        }
    }
});

function brandingUser(string $role): User
{
    $user = User::create([
        'name' => $role.' Branding',
        'email' => strtolower(str_replace(' ', '.', $role)).'.branding@test.local',
        'password' => Hash::make('password'),
        'is_active' => true,
    ]);
    $user->assignRole($role);

    return $user;
}

function brandingSettingsPayload(array $overrides = []): array
{
    return [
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
        ...$overrides,
    ];
}

test('admin can upload a logo and it renders on the home page', function () {
    $admin = brandingUser('Super Admin');

    $this->actingAs($admin)
        ->put(route('settings.update'), brandingSettingsPayload([
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $logoPath = Setting::get('logo_path');
    expect($logoPath)->not->toBeNull();
    expect($logoPath)->toStartWith('uploads/hospital/logo-')
        ->and(is_file(public_path($logoPath)))->toBeTrue();

    $this->get('/')->assertOk()->assertSee($logoPath, false);
    $this->actingAs($admin)->get('/settings')->assertOk()->assertSee($logoPath, false);
});

test('replacing the logo deletes the old file and removing it falls back to the default mark', function () {
    $admin = brandingUser('Super Admin');

    $this->actingAs($admin)->put(route('settings.update'), brandingSettingsPayload([
        'logo' => UploadedFile::fake()->image('first.png', 120, 120),
    ]));
    $firstPath = Setting::get('logo_path');

    $this->actingAs($admin)->put(route('settings.update'), brandingSettingsPayload([
        'logo' => UploadedFile::fake()->image('second.png', 120, 120),
    ]));
    $secondPath = Setting::get('logo_path');

    expect($secondPath)->not->toBe($firstPath)
        ->and(is_file(public_path($firstPath)))->toBeFalse()
        ->and(is_file(public_path($secondPath)))->toBeTrue();

    $this->actingAs($admin)->put(route('settings.update'), brandingSettingsPayload([
        'remove_logo' => '1',
    ]))->assertSessionHasNoErrors();

    expect(Setting::get('logo_path'))->toBeNull()
        ->and(Setting::logoUrl())->toBeNull();
    expect(is_file(public_path($secondPath)))->toBeFalse();
    $this->get('/')->assertOk()->assertDontSee($secondPath, false);
});

test('admin can upload a png favicon and the link tag appears on dashboard and login', function () {
    $admin = brandingUser('Super Admin');

    $this->actingAs($admin)
        ->put(route('settings.update'), brandingSettingsPayload([
            'favicon' => UploadedFile::fake()->image('favicon.png', 256, 256),
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Setting::get('favicon_path'))->not->toBeNull()
        ->and(is_file(public_path(Setting::get('favicon_path'))))->toBeTrue();

    if (extension_loaded('gd')) {
        expect(Setting::get('favicon_32_path'))->not->toBeNull()
            ->and(Setting::get('apple_touch_icon_path'))->not->toBeNull();
        expect(is_file(public_path(Setting::get('favicon_32_path'))))->toBeTrue()
            ->and(is_file(public_path(Setting::get('apple_touch_icon_path'))))->toBeTrue();

        $size32 = getimagesize(public_path(Setting::get('favicon_32_path')));
        $size180 = getimagesize(public_path(Setting::get('apple_touch_icon_path')));
        expect([$size32[0], $size32[1]])->toBe([32, 32])
            ->and([$size180[0], $size180[1]])->toBe([180, 180]);
    }

    $this->actingAs($admin)->get('/dashboard')
        ->assertOk()
        ->assertSee('rel="icon"', false)
        ->assertSee(Setting::get('favicon_32_path'), false)
        ->assertSee('apple-touch-icon', false);

    auth()->logout();
    $this->get('/login')
        ->assertOk()
        ->assertSee('rel="icon"', false)
        ->assertSee(Setting::get('favicon_32_path'), false);
});

test('svg favicon upload works without generated variants and removal restores the default', function () {
    $admin = brandingUser('Super Admin');

    $svg = UploadedFile::fake()->createWithContent('mark.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#0B2545"/></svg>');

    $this->actingAs($admin)->put(route('settings.update'), brandingSettingsPayload([
        'favicon' => $svg,
    ]))->assertSessionHasNoErrors();

    expect(Setting::get('favicon_path'))->toEndWith('.svg')
        ->and(Setting::get('favicon_32_path'))->toBeNull()
        ->and(Setting::faviconType())->toBe('image/svg+xml');
    $svgPath = Setting::get('favicon_path');

    $this->actingAs($admin)->put(route('settings.update'), brandingSettingsPayload([
        'remove_favicon' => '1',
    ]))->assertSessionHasNoErrors();

    expect(Setting::get('favicon_path'))->toBeNull()
        ->and(Setting::faviconUrl())->toBe(asset('favicon.svg'));
    Storage::disk('public')->assertMissing($svgPath);

    auth()->logout();
    $this->get('/login')->assertOk()->assertSee('favicon.svg', false);
});

test('invalid logo and favicon file types are rejected', function () {
    $admin = brandingUser('Super Admin');

    $this->actingAs($admin)->put(route('settings.update'), brandingSettingsPayload([
        'logo' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
    ]))->assertSessionHasErrors('logo');

    $this->actingAs($admin)->put(route('settings.update'), brandingSettingsPayload([
        'logo' => UploadedFile::fake()->image('huge.png', 50, 50)->size(3000),
    ]))->assertSessionHasErrors('logo');

    $this->actingAs($admin)->put(route('settings.update'), brandingSettingsPayload([
        'favicon' => UploadedFile::fake()->image('photo.jpg', 64, 64),
    ]))->assertSessionHasErrors('favicon');

    $this->actingAs($admin)->put(route('settings.update'), brandingSettingsPayload([
        'favicon' => UploadedFile::fake()->image('big.png', 64, 64)->size(600),
    ]))->assertSessionHasErrors('favicon');

    expect(Setting::get('logo_path'))->toBeNull()
        ->and(Setting::get('favicon_path'))->toBeNull();
});

test('user can upload and remove a profile photo', function () {
    $user = brandingUser('Nurse');

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'photo' => UploadedFile::fake()->image('me.jpg', 400, 300),
        ])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->photo)->not->toBeNull();
    expect($user->photo)->toStartWith('uploads/avatars/')
        ->and(is_file(public_path($user->photo)))->toBeTrue();

    if (extension_loaded('gd')) {
        $size = getimagesize(public_path($user->photo));
        expect([$size[0], $size[1]])->toBe([256, 256]);
    }

    $this->actingAs($user)->get('/profile')->assertOk()->assertSee($user->photo, false);
    $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee($user->photo, false);

    $photoPath = $user->photo;

    // Saving the profile without touching the photo keeps it.
    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Renamed Nurse',
        'email' => $user->email,
    ])->assertSessionHasNoErrors();
    expect($user->fresh()->photo)->toBe($photoPath);

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Renamed Nurse',
        'email' => $user->email,
        'remove_photo' => '1',
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->photo)->toBeNull()
        ->and($user->fresh()->photoUrl())->toBeNull();
    Storage::disk('public')->assertMissing($photoPath);
});

test('invalid profile photo type is rejected', function () {
    $user = brandingUser('Doctor');

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => $user->email,
        'photo' => UploadedFile::fake()->create('document.pdf', 20, 'application/pdf'),
    ])->assertSessionHasErrors('photo');

    expect($user->fresh()->photo)->toBeNull();
});

test('receptionist cannot view or update branding settings', function () {
    $receptionist = brandingUser('Receptionist');

    $this->actingAs($receptionist)->get('/settings')->assertForbidden();

    $this->actingAs($receptionist)->put(route('settings.update'), brandingSettingsPayload([
        'logo' => UploadedFile::fake()->image('logo.png', 100, 100),
    ]))->assertForbidden();

    expect(Setting::get('logo_path'))->toBeNull();
});
