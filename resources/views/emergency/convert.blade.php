<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('emergency.show', $visit) }}" class="hover:text-navy-900 dark:hover:text-white">{{ $visit->visit_number }}</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Complete Registration</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Unknown Patient · {{ $visit->patient->mr_number }}</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Complete Registration</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">The patient was registered as <strong>{{ $visit->patient->full_name }}</strong>. Fill in the real details — the same MR number ({{ $visit->patient->mr_number }}) and emergency history stay linked.</p>
            </div>
            <a href="{{ route('emergency.show', $visit) }}" class="btn-ghost"><x-icon name="arrow-left" class="h-4 w-4" /> Back to Visit</a>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('emergency.convert', $visit) }}" class="card max-w-3xl p-6">
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="hms-label">Full Name *</label><input name="full_name" required value="{{ old('full_name') }}" class="hms-input" placeholder="Patient's real name"></div>
            <div><label class="hms-label">Phone *</label><input name="phone" required value="{{ old('phone', $visit->patient->phone === 'Not available' ? '' : $visit->patient->phone) }}" class="hms-input" placeholder="0300-…"></div>
            <div><label class="hms-label">CNIC</label><input name="cnic" value="{{ old('cnic') }}" class="hms-input" placeholder="35202-…"></div>
            <div><label class="hms-label">Gender *</label><select name="gender" required class="hms-input"><option value="">Select…</option>@foreach(\App\Models\Patient::GENDERS as $v => $l)<option value="{{ $v }}" @selected(old('gender', $visit->patient->gender) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label class="hms-label">Date of Birth</label><input name="date_of_birth" type="date" value="{{ old('date_of_birth') }}" class="hms-input"></div>
            <div><label class="hms-label">…or Age approx.</label><input name="age_approx" type="number" min="0" max="130" value="{{ old('age_approx', $visit->age_approx) }}" class="hms-input"></div>
            <div><label class="hms-label">Blood Group</label><select name="blood_group" class="hms-input"><option value="">Unknown</option>@foreach(\App\Models\Patient::BLOOD_GROUPS as $g)<option value="{{ $g }}" @selected(old('blood_group') === $g)>{{ $g }}</option>@endforeach</select></div>
            <div><label class="hms-label">Allergies</label><input name="allergies" value="{{ old('allergies') }}" class="hms-input" placeholder="e.g. Penicillin"></div>
            <div class="sm:col-span-2"><label class="hms-label">Address</label><input name="address" value="{{ old('address') }}" class="hms-input"></div>
            <div><label class="hms-label">Emergency Contact Name</label><input name="emergency_contact_name" value="{{ old('emergency_contact_name') }}" class="hms-input"></div>
            <div><label class="hms-label">Emergency Contact Phone</label><input name="emergency_contact_phone" value="{{ old('emergency_contact_phone') }}" class="hms-input"></div>
        </div>
        <button class="btn-teal mt-6"><x-icon name="user-check" class="h-4 w-4" /> Save Full Registration</button>
    </form>
</x-app-layout>
