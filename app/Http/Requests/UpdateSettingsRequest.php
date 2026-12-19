<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.update') ?? false;
    }

    public function rules(): array
    {
        return [
            'hospital_name' => ['required', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:200'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,svg,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico,svg', 'max:512'],
            'remove_favicon' => ['nullable', 'boolean'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'emergency_phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:120'],
            'website' => ['nullable', 'string', 'max:120'],
            'currency' => ['required', 'string', 'max:10'],
            'timezone' => ['required', 'string', 'max:60'],
            'date_format' => ['required', 'string', 'max:20'],
            'tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'billing_discount_limit_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'opd_timings' => ['nullable', 'string', 'max:120'],
            'about_text' => ['nullable', 'string', 'max:1000'],
            'invoice_footer' => ['nullable', 'string', 'max:255'],
            'receipt_footer' => ['nullable', 'string', 'max:255'],
            // Phase 6B SMS gateway (empty URL = SMS honestly skipped).
            'sms_gateway_url' => ['nullable', 'url', 'max:255'],
            'sms_gateway_token' => ['nullable', 'string', 'max:255'],
            // Phase 7 security: session timeout, password policy, backups.
            'session_timeout_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'password_min_length' => ['nullable', 'integer', 'min:6', 'max:64'],
            'password_require_mixed_case' => ['nullable', 'boolean'],
            'password_require_number' => ['nullable', 'boolean'],
            'backup_retention_count' => ['nullable', 'integer', 'min:1', 'max:30'],
        ];
    }
}
