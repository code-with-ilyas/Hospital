<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDoctorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->routeIs('doctors.store') ? 'doctors.create' : 'doctors.update') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'specialization' => ['required', 'string', 'max:120'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'user_id' => [
                'nullable', 'exists:users,id',
                // One user account links to at most one doctor profile.
                \Illuminate\Validation\Rule::unique('doctors', 'user_id')->ignore($this->route('doctor')?->id),
            ],
            'qualifications' => ['nullable', 'string', 'max:200'],
            'photo' => ['nullable', 'image', 'max:2048'],
            'consultation_fee' => ['nullable', 'numeric', 'min:0'],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:60'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'is_featured' => ['nullable', 'boolean'],
            'is_available' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_featured' => $this->boolean('is_featured'),
            'is_available' => $this->boolean('is_available'),
            'is_active' => $this->boolean('is_active'),
            'consultation_fee' => $this->input('consultation_fee') ?: 0,
            'commission_percent' => $this->input('commission_percent') ?: 0,
            'experience_years' => $this->input('experience_years') ?: 0,
        ]);
    }
}
