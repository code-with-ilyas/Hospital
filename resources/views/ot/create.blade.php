<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('ot.index') }}" class="hover:text-navy-900 dark:hover:text-white">Operation Theatre</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Schedule Surgery</span>
        </nav>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Schedule Surgery</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Pick a free time and expected duration — the system rejects any overlap in the same theatre or with the same surgeon/anaesthetist.</p>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('ot.surgeries.store') }}" class="card max-w-4xl p-6" x-data="{ admissionId: '{{ old('admission_id', $admission?->id) }}' }">
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label class="hms-label">Admitted Patient (IPD)</label>
                <select name="admission_id" x-model="admissionId" class="hms-input">
                    <option value="">— Direct patient (not admitted) —</option>
                    @foreach($admissions as $adm)
                        <option value="{{ $adm->id }}">{{ $adm->patient->full_name }} ({{ $adm->patient->mr_number }}) — {{ $adm->admission_number }}, {{ $adm->ward->name }} Bed {{ $adm->bed->bed_number }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="hms-label">Patient *</label>
                @if($patient)
                    <input type="hidden" name="patient_id" value="{{ $patient->id }}">
                    <p class="hms-input bg-slate-50 font-semibold dark:bg-navy-800">{{ $patient->full_name }} ({{ $patient->mr_number }})</p>
                @else
                    <input name="patient_id" required class="hms-input" placeholder="Patient ID (for admitted patients, pick the admission above and enter the same patient ID)">
                @endif
            </div>
            <div><label class="hms-label">Procedure *</label><input name="procedure_name" required value="{{ old('procedure_name') }}" class="hms-input" placeholder="e.g. Appendectomy, C-Section, Hernia Repair"></div>
            <div><label class="hms-label">Surgery Price (PKR)</label><input name="price" type="number" step="0.01" min="0" value="{{ old('price') }}" class="hms-input" placeholder="Billed when the surgery is completed"></div>
            <div><label class="hms-label">Operation Theatre *</label>
                <select name="operation_theatre_id" required class="hms-input">
                    <option value="">Select theatre…</option>
                    @foreach($theatres as $t)<option value="{{ $t->id }}">{{ $t->name }}@if($t->type) — {{ $t->type }}@endif</option>@endforeach
                </select>
            </div>
            <div><label class="hms-label">Date &amp; Start Time *</label><input type="datetime-local" name="scheduled_at" required value="{{ old('scheduled_at') }}" class="hms-input"></div>
            <div><label class="hms-label">Expected Duration (minutes) *</label><input type="number" name="expected_minutes" required min="10" max="1440" value="{{ old('expected_minutes', 60) }}" class="hms-input"></div>
            <div><label class="hms-label">Type</label>
                <select name="type" class="hms-input"><option value="elective">Elective</option><option value="emergency">Emergency</option></select>
            </div>
            <div><label class="hms-label">Surgeon *</label>
                <select name="surgeon_id" required class="hms-input">
                    <option value="">Select surgeon…</option>
                    @foreach($doctors as $d)<option value="{{ $d->id }}">{{ $d->name }} — {{ $d->specialization }}</option>@endforeach
                </select>
            </div>
            <div><label class="hms-label">Anaesthetist</label>
                <select name="anaesthetist_id" class="hms-input">
                    <option value="">— Select —</option>
                    @foreach($doctors as $d)<option value="{{ $d->id }}">{{ $d->name }} — {{ $d->specialization }}</option>@endforeach
                </select>
            </div>
            <div><label class="hms-label">Assistant Surgeon</label>
                <select name="assistant_id" class="hms-input">
                    <option value="">— Select —</option>
                    @foreach($doctors as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                </select>
            </div>
            <div><label class="hms-label">Scrub Nurse</label>
                <select name="scrub_nurse_id" class="hms-input">
                    <option value="">— Select —</option>
                    @foreach($nurses as $n)<option value="{{ $n->id }}">{{ $n->name }}</option>@endforeach
                </select>
            </div>
            <div class="sm:col-span-2"><label class="hms-label">Notes</label><textarea name="notes" rows="2" class="hms-input" placeholder="Special requirements: blood units, equipment, positioning…">{{ old('notes') }}</textarea></div>
        </div>
        <div class="mt-6 flex flex-wrap gap-2">
            <button class="btn-teal"><x-icon name="scissors" class="h-4 w-4" /> Schedule Surgery</button>
            <a href="{{ route('ot.index') }}" class="btn-ghost">Back to OT Board</a>
        </div>
        <p class="mt-3 text-xs text-slate-400">After scheduling, the nurse completes the pre-op checklist (consent, fasting, blood, allergy, lab reports, anaesthesia assessment) — the surgery cannot start until it is complete.</p>
    </form>
</x-app-layout>
