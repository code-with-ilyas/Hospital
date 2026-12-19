<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('radiology.index') }}" class="hover:text-navy-900 dark:hover:text-white">Radiology</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">New Study Request</span>
        </nav>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">New Radiology Request</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Request a study directly, or for an admitted patient. OPD requests convert automatically from the consultation.</p>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('radiology.studies.store') }}" class="card max-w-3xl p-6">
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label class="hms-label">Patient *</label>
                @if($patient)
                    <input type="hidden" name="patient_id" value="{{ $patient->id }}">
                    <p class="hms-input bg-slate-50 font-semibold dark:bg-navy-800">{{ $patient->full_name }} ({{ $patient->mr_number }})</p>
                @else
                    <input name="patient_id" list="patient-ids" required class="hms-input" placeholder="Patient ID (search from Patients page for the ID)">
                    <datalist id="patient-ids"></datalist>
                @endif
                @if($admission)<input type="hidden" name="admission_id" value="{{ $admission->id }}"><p class="mt-1 text-xs text-tealmed-700">IPD admission {{ $admission->admission_number }} — the study will be linked to this admission.</p>@endif
            </div>
            <div class="sm:col-span-2">
                <label class="hms-label">Investigation *</label>
                <select name="radiology_investigation_id" required class="hms-input">
                    <option value="">Select investigation…</option>
                    @foreach($investigations as $inv)
                        <option value="{{ $inv->id }}">{{ $inv->name }} — {{ $inv->modalityLabel() }} — {{ $inv->priceLabel() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="hms-label">Referring Doctor</label>
                <select name="doctor_id" class="hms-input">
                    <option value="">— Myself / none —</option>
                    @foreach($doctors as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="hms-label">Priority</label>
                <select name="priority" class="hms-input"><option value="routine">Routine</option><option value="urgent">Urgent</option></select>
            </div>
            <div class="sm:col-span-2">
                <label class="hms-label">Clinical Indication</label>
                <textarea name="clinical_indication" rows="3" class="hms-input" placeholder="Why is this study needed? e.g. Persistent cough 3 weeks, rule out TB…">{{ old('clinical_indication') }}</textarea>
            </div>
        </div>
        <div class="mt-6 flex flex-wrap gap-2">
            <button class="btn-teal"><x-icon name="scan" class="h-4 w-4" /> Create Study Request</button>
            <a href="{{ route('radiology.index') }}" class="btn-ghost">Back to Radiology</a>
        </div>
    </form>
</x-app-layout>
