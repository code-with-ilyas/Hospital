{{-- Shared patient registration form (create + edit) --}}
@php $p = $patient; @endphp

<div class="grid gap-6 lg:grid-cols-3">
    <div class="card p-6 lg:col-span-2">
        <h2 class="font-bold text-slate-900 dark:text-white">Personal Information</h2>
        <div class="teal-rule !mt-2"></div>
        <div class="mt-5 grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label class="hms-label">Full Name *</label>
                <input name="full_name" value="{{ old('full_name', $p->full_name) }}" required class="hms-input" placeholder="e.g. Muhammad Ahmad">
                @error('full_name')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="hms-label">Gender *</label>
                <select name="gender" required class="hms-input">
                    @foreach(\App\Models\Patient::GENDERS as $value => $label)
                        <option value="{{ $value }}" @selected(old('gender', $p->gender) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('gender')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="hms-label">Date of Birth</label>
                <input name="date_of_birth" type="date" max="{{ now()->toDateString() }}" value="{{ old('date_of_birth', $p->date_of_birth?->format('Y-m-d')) }}" class="hms-input">
                @error('date_of_birth')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="hms-label">Blood Group</label>
                <select name="blood_group" class="hms-input">
                    <option value="">— Unknown —</option>
                    @foreach(\App\Models\Patient::BLOOD_GROUPS as $group)
                        <option value="{{ $group }}" @selected(old('blood_group', $p->blood_group) === $group)>{{ $group }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="hms-label">CNIC</label>
                <input name="cnic" value="{{ old('cnic', $p->cnic) }}" class="hms-input" placeholder="35202-1234567-1" inputmode="numeric">
                @error('cnic')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="hms-label">Phone *</label>
                <input name="phone" value="{{ old('phone', $p->phone) }}" required class="hms-input" placeholder="03XX-XXXXXXX">
                @error('phone')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="hms-label">Email</label>
                <input name="email" type="email" value="{{ old('email', $p->email) }}" class="hms-input" placeholder="patient@example.com">
                @error('email')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <label class="hms-label">Address</label>
                <textarea name="address" rows="2" class="hms-input" placeholder="House, street, area, city">{{ old('address', $p->address) }}</textarea>
            </div>
            <div>
                <label class="hms-label">Photo</label>
                <input name="photo" type="file" accept="image/*" class="hms-input file:mr-3 file:rounded-lg file:border-0 file:bg-medical-50 file:px-3 file:py-1 file:text-sm file:font-semibold file:text-medical-700">
                @error('photo')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="hms-label">Status</label>
                <select name="status" class="hms-input">
                    @foreach(\App\Models\Patient::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $p->status ?? 'active') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <h2 class="mt-8 font-bold text-slate-900 dark:text-white">Emergency Contact &amp; Guardian</h2>
        <div class="teal-rule !mt-2"></div>
        <div class="mt-5 grid gap-4 sm:grid-cols-3">
            <div>
                <label class="hms-label">Emergency Contact Name</label>
                <input name="emergency_contact_name" value="{{ old('emergency_contact_name', $p->emergency_contact_name) }}" class="hms-input">
            </div>
            <div>
                <label class="hms-label">Emergency Phone</label>
                <input name="emergency_contact_phone" value="{{ old('emergency_contact_phone', $p->emergency_contact_phone) }}" class="hms-input">
            </div>
            <div>
                <label class="hms-label">Relation</label>
                <input name="emergency_contact_relation" value="{{ old('emergency_contact_relation', $p->emergency_contact_relation) }}" class="hms-input" placeholder="Father, Wife…">
            </div>
            <div>
                <label class="hms-label">Guardian Name</label>
                <input name="guardian_name" value="{{ old('guardian_name', $p->guardian_name) }}" class="hms-input">
            </div>
            <div>
                <label class="hms-label">Guardian Phone</label>
                <input name="guardian_phone" value="{{ old('guardian_phone', $p->guardian_phone) }}" class="hms-input">
            </div>
            <div>
                <label class="hms-label">Guardian Relation</label>
                <input name="guardian_relation" value="{{ old('guardian_relation', $p->guardian_relation) }}" class="hms-input">
            </div>
        </div>
    </div>

    <div class="space-y-6">
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Medical Background</h2>
            <div class="teal-rule !mt-2"></div>
            <div class="mt-5 space-y-4">
                <div>
                    <label class="hms-label">Allergies</label>
                    <textarea name="allergies" rows="2" class="hms-input" placeholder="e.g. Penicillin, peanuts…">{{ old('allergies', $p->allergies) }}</textarea>
                </div>
                <div>
                    <label class="hms-label">Existing Diseases</label>
                    <textarea name="existing_diseases" rows="2" class="hms-input" placeholder="e.g. Diabetes, Hypertension…">{{ old('existing_diseases', $p->existing_diseases) }}</textarea>
                </div>
                <div>
                    <label class="hms-label">Medical History</label>
                    <textarea name="medical_history" rows="3" class="hms-input">{{ old('medical_history', $p->medical_history) }}</textarea>
                </div>
                <div>
                    <label class="hms-label">Previous Operations</label>
                    <textarea name="previous_operations" rows="2" class="hms-input">{{ old('previous_operations', $p->previous_operations) }}</textarea>
                </div>
            </div>
        </div>

        <div class="card p-6">
            <p class="text-sm text-slate-500 dark:text-slate-400">
                @if($p->exists)
                    MR Number <strong class="text-navy-900 dark:text-white">{{ $p->mr_number }}</strong> stays the same after editing.
                @else
                    An MR number (MR-000001 format) is generated automatically when you save.
                @endif
            </p>
            <div class="mt-4 flex flex-wrap gap-2">
                <button type="submit" class="btn-primary flex-1">{{ $p->exists ? 'Save Changes' : 'Register Patient' }}</button>
                <a href="{{ $p->exists ? route('patients.show', $p) : route('patients.index') }}" class="btn-ghost">Cancel</a>
            </div>
        </div>
    </div>
</div>
