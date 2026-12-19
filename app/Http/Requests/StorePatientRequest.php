<?php

namespace App\Http\Requests;

use App\Models\Patient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        $patient = $this->route('patient');

        return $patient
            ? ($this->user()?->can('update', $patient) ?? false)
            : ($this->user()?->can('create', Patient::class) ?? false);
    }

    protected function prepareForValidation(): void
    {
        // Normalize CNIC: accept 3520212345671 or 35202-1234567-1, store dashed.
        $cnic = preg_replace('/\D+/', '', (string) $this->input('cnic', ''));
        $this->merge([
            'cnic' => strlen($cnic) === 13
                ? substr($cnic, 0, 5).'-'.substr($cnic, 5, 7).'-'.substr($cnic, 12, 1)
                : ($this->input('cnic') ?: null),
            'email' => $this->input('email') ?: null,
        ]);
    }

    public function rules(): array
    {
        $patientId = $this->route('patient')?->id;

        return [
            'full_name' => ['required', 'string', 'max:150'],
            'gender' => ['required', Rule::in(array_keys(Patient::GENDERS))],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'blood_group' => ['nullable', Rule::in(Patient::BLOOD_GROUPS)],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'cnic' => [
                'nullable', 'string', 'regex:/^\d{5}-\d{7}-\d{1}$/',
                Rule::unique('patients', 'cnic')
                    ->ignore($patientId)
                    ->whereNull('deleted_at'),
            ],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'address' => ['nullable', 'string', 'max:500'],
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
            'emergency_contact_relation' => ['nullable', 'string', 'max:100'],
            'guardian_name' => ['nullable', 'string', 'max:150'],
            'guardian_phone' => ['nullable', 'string', 'max:30'],
            'guardian_relation' => ['nullable', 'string', 'max:100'],
            'medical_history' => ['nullable', 'string', 'max:3000'],
            'allergies' => ['nullable', 'string', 'max:1000'],
            'existing_diseases' => ['nullable', 'string', 'max:2000'],
            'previous_operations' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', Rule::in(array_keys(Patient::STATUSES))],
        ];
    }

    public function messages(): array
    {
        return [
            'cnic.regex' => 'CNIC must be in the format 35202-1234567-1.',
            'cnic.unique' => 'A patient with this CNIC is already registered.',
        ];
    }
}
