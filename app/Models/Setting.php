<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Support\PublicImage;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $fillable = ['key', 'value', 'group'];

    public static function defaults(): array
    {
        return [
            'hospital_name' => 'City Care Hospital',
            'tagline' => 'Compassionate Care, Advanced Medicine',
            'logo_path' => null,
            'favicon_path' => null,
            'favicon_32_path' => null,
            'apple_touch_icon_path' => null,
            'address' => 'Main Boulevard, Lahore, Pakistan',
            'phone' => '+92 42 3577 0000',
            'emergency_phone' => '1122',
            'email' => 'info@citycarehospital.pk',
            'website' => 'www.citycarehospital.pk',
            'currency' => 'PKR',
            'timezone' => 'Asia/Karachi',
            'date_format' => 'd-m-Y',
            'tax_percent' => '0',
            'billing_discount_limit_percent' => '5',
            'opd_timings' => 'Mon–Sat, 8:00 AM – 10:00 PM',
            'about_text' => 'City Care Hospital provides round-the-clock emergency care, specialist consultations, modern diagnostics and compassionate inpatient services for the whole family.',
            // Phase 6A ambulance rates (integer paisa). Zero = free ambulance.
            'ambulance_base_charge_paisa' => '250000',
            'ambulance_per_km_paisa' => '15000',
            // Phase 6B SMS gateway (empty URL = SMS honestly skipped).
            'sms_gateway_url' => '',
            'sms_gateway_token' => '',
            'invoice_footer' => 'Thank you for choosing City Care Hospital. Get well soon.',
            'receipt_footer' => 'This is a computer-generated receipt.',
            // Phase 7 security: idle session timeout (minutes; 0 disables),
            // password policy for NEW passwords, backup retention count.
            'session_timeout_minutes' => '120',
            'password_min_length' => '10',
            'password_require_mixed_case' => '1',
            'password_require_number' => '1',
            'backup_retention_count' => '7',
        ];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::remember('hms_settings', 3600, fn () => static::query()->pluck('value', 'key')->all());
        $value = $all[$key] ?? null;

        return $value !== null && $value !== '' ? $value : ($default ?? static::defaults()[$key] ?? null);
    }

    public static function set(string $key, mixed $value, string $group = 'general'): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value, 'group' => $group]);
        Cache::forget('hms_settings');
    }

    public static function logoUrl(): ?string
    {
        return PublicImage::url(static::get('logo_path'));
    }

    /**
     * Browser favicon URL: the generated 32x32 PNG when available, else the
     * uploaded favicon itself, else the built-in default mark.
     */
    public static function faviconUrl(): string
    {
        $path = static::get('favicon_32_path') ?: static::get('favicon_path');

        return PublicImage::url($path) ?: asset('favicon.svg');
    }

    public static function faviconType(): string
    {
        $path = static::get('favicon_32_path') ?: static::get('favicon_path');

        return match (strtolower(pathinfo((string) $path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'ico' => 'image/x-icon',
            'svg' => 'image/svg+xml',
            default => 'image/svg+xml',
        };
    }

    public static function appleTouchIconUrl(): ?string
    {
        return PublicImage::url(static::get('apple_touch_icon_path'));
    }

    /** URL of the uploaded favicon file itself (for the Settings preview). */
    public static function uploadedFaviconUrl(): ?string
    {
        return PublicImage::url(static::get('favicon_path'));
    }
}
