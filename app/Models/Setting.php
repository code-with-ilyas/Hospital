<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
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
            'about_text' => 'City Care Hospital provides round-the-clock emergency care, specialist consultations, modern diagnostics and compassionate inpatient services for the whole family.',
            'invoice_footer' => 'Thank you for choosing City Care Hospital. Get well soon.',
            'receipt_footer' => 'This is a computer-generated receipt.',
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
        $path = static::get('logo_path');

        return $path ? asset('storage/'.$path) : null;
    }
}
