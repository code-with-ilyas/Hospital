<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('emergency.index') }}" class="hover:text-navy-900 dark:hover:text-white">Emergency</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $visit->visit_number }}</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Emergency Visit · {{ $visit->visit_number }}</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $visit->patient->full_name }}</h1><div class="teal-rule !mt-3"></div>
            </div>
            <div class="flex flex-wrap gap-2">
                @if($visit->patient->is_unknown)
                    @can('emergency.update')<a href="{{ route('emergency.convert.form', $visit) }}" class="inline-flex items-center gap-2 rounded-full bg-amber-500 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-amber-400"><x-icon name="user-check" class="h-4 w-4" /> Complete Registration</a>@endcan
                @endif
                <a href="{{ route('patients.show', $visit->patient) }}" class="btn-ghost">Patient Profile</a>
                <a href="{{ route('emergency.index') }}" class="btn-ghost"><x-icon name="arrow-left" class="h-4 w-4" /> Emergency Board</a>
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    {{-- Hero --}}
    <div class="card overflow-hidden">
        <div class="bg-gradient-to-r from-red-700 via-navy-900 to-navy-800 px-6 py-6 text-white">
            <div class="flex flex-wrap items-center gap-5">
                <span class="flex h-20 w-20 items-center justify-center rounded-3xl bg-white/15 text-2xl font-extrabold ring-4 ring-white/20">{{ $visit->patient->initials() }}</span>
                <div class="min-w-0 flex-1">
                    <p class="text-[11px] font-bold uppercase tracking-eyebrow text-red-200">{{ $visit->visit_number }} · {{ $visit->patient->mr_number }}</p>
                    <h2 class="mt-1 font-display text-3xl font-semibold text-white">{{ $visit->patient->full_name }}</h2>
                    <div class="mt-3 flex flex-wrap gap-2 text-xs font-semibold">
                        <span class="badge {{ $visit->triageBadgeClasses() }}">{{ $visit->triageLabel() }}</span>
                        <span class="rounded-full bg-white/15 px-3 py-1">{{ $visit->statusLabel() }}</span>
                        <span class="rounded-full bg-white/15 px-3 py-1">{{ \App\Models\EmergencyVisit::ARRIVAL_MODES[$visit->arrival_mode] ?? $visit->arrival_mode }} · {{ $visit->arrived_at->format('d-m-Y') }} {{ $visit->arrived_at->format('g:i A') }}</span>
                        <span class="rounded-full bg-white/15 px-3 py-1">Waiting {{ $visit->waitingLabel() }}</span>
                        @if($visit->patient->is_unknown)<span class="rounded-full bg-amber-400 px-3 py-1 text-amber-950">Unknown — registration incomplete</span>@endif
                    </div>
                </div>
                @if($visit->admission)
                    <a href="{{ route('admissions.show', $visit->admission) }}" class="inline-flex items-center gap-2 rounded-full bg-white px-4 py-2.5 text-sm font-semibold text-navy-900 transition hover:bg-navy-50">Open IPD — {{ $visit->admission->admission_number }}</a>
                @elseif($visit->opdVisit)
                    <a href="{{ route('opd.consultation', $visit->opdVisit) }}" class="inline-flex items-center gap-2 rounded-full bg-white px-4 py-2.5 text-sm font-semibold text-navy-900 transition hover:bg-navy-50">OPD Token {{ $visit->opdVisit->token }}</a>
                @endif
            </div>
        </div>
        @if($visit->patient->allergies)
            <div class="flex items-start gap-3 bg-red-50 px-6 py-3 text-sm font-semibold text-red-800 dark:bg-red-950/40 dark:text-red-300">
                <x-icon name="siren" class="mt-0.5 h-5 w-5 shrink-0" /><span>ALLERGY ALERT: {{ $visit->patient->allergies }} — check before giving any medicine.</span>
            </div>
        @endif
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Visit details --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Visit Details</h2><div class="teal-rule !mt-2"></div>
                <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Chief Complaint</dt><dd class="mt-0.5 font-medium">{{ $visit->chief_complaint ?: '—' }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">ER Doctor</dt><dd class="mt-0.5 font-semibold">{{ $visit->erDoctor?->name ?: 'Not assigned' }}@if($visit->erDoctor?->department)<span class="block text-xs font-normal text-slate-500">{{ $visit->erDoctor->department->name }}</span>@endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Patient</dt><dd class="mt-0.5 font-semibold">{{ $visit->patient->full_name }}<span class="block text-xs font-normal text-slate-500">{{ $visit->patient->mr_number }} · {{ $visit->patient->phone }} · {{ $visit->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$visit->patient->gender] ?? $visit->patient->gender }}</span></dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Registered By</dt><dd class="mt-0.5 font-semibold">{{ $visit->creator?->name ?: '—' }}<span class="block text-xs font-normal text-slate-500">{{ $visit->arrived_at->format('d-m-Y') }} · {{ $visit->arrived_at->format('g:i A') }}</span></dd></div>
                </dl>

                @if($visit->bp_systolic || $visit->temperature_f || $visit->pulse || $visit->spo2)
                <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-5">
                    @if($visit->bp_systolic)<div class="rounded-2xl bg-slate-50 px-3 py-3 text-center ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700"><p class="text-[11px] font-bold uppercase tracking-wide text-slate-400">BP</p><p class="mt-1 font-extrabold text-slate-900 dark:text-white">{{ $visit->bp_systolic }}/{{ $visit->bp_diastolic }}</p></div>@endif
                    @if($visit->temperature_f)<div class="rounded-2xl bg-slate-50 px-3 py-3 text-center ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700"><p class="text-[11px] font-bold uppercase tracking-wide text-slate-400">Temp °F</p><p class="mt-1 font-extrabold {{ (float) $visit->temperature_f >= 100.4 ? 'text-orange-600' : 'text-slate-900 dark:text-white' }}">{{ $visit->temperature_f }}</p></div>@endif
                    @if($visit->pulse)<div class="rounded-2xl bg-slate-50 px-3 py-3 text-center ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700"><p class="text-[11px] font-bold uppercase tracking-wide text-slate-400">Pulse</p><p class="mt-1 font-extrabold {{ $visit->pulse > 100 ? 'text-orange-600' : 'text-slate-900 dark:text-white' }}">{{ $visit->pulse }}</p></div>@endif
                    @if($visit->spo2)<div class="rounded-2xl bg-slate-50 px-3 py-3 text-center ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700"><p class="text-[11px] font-bold uppercase tracking-wide text-slate-400">SpO₂</p><p class="mt-1 font-extrabold {{ $visit->spo2 < 95 ? 'text-orange-600' : 'text-slate-900 dark:text-white' }}">{{ $visit->spo2 }}%</p></div>@endif
                    @if($visit->respiratory_rate)<div class="rounded-2xl bg-slate-50 px-3 py-3 text-center ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700"><p class="text-[11px] font-bold uppercase tracking-wide text-slate-400">Resp.</p><p class="mt-1 font-extrabold text-slate-900 dark:text-white">{{ $visit->respiratory_rate }}</p></div>@endif
                </div>
                <p class="mt-2 text-xs text-slate-400">Vitals at triage — full nursing vitals are recorded on the IPD page after admission.</p>
                @endif

                @if($visit->isActive())
                <div class="mt-6 flex flex-wrap items-end gap-3 border-t border-slate-100 pt-5 dark:border-navy-800">
                    @if($visit->status === 'waiting')
                        @can('emergency.update')<form method="POST" action="{{ route('emergency.startTreatment', $visit) }}">@csrf<button class="btn-teal">Start Treatment</button></form>@endcan
                    @endif
                    @can('emergency.update')
                    <form method="POST" action="{{ route('emergency.assignDoctor', $visit) }}" class="flex items-end gap-2">
                        @csrf
                        <div><label class="hms-label">Assign ER Doctor</label>
                            <select name="er_doctor_id" class="hms-input w-auto"><option value="">Unassigned</option>@foreach($doctors as $d)<option value="{{ $d->id }}" @selected($visit->er_doctor_id == $d->id)>{{ $d->name }}</option>@endforeach</select>
                        </div>
                        <button class="btn-ghost">Save</button>
                    </form>
                    @endcan
                </div>
                @else
                    <div class="mt-6 rounded-2xl bg-navy-50 px-4 py-4 ring-1 ring-navy-100 dark:bg-navy-800 dark:ring-navy-700">
                        <p class="font-bold text-navy-800 dark:text-slate-100">{{ $visit->statusLabel() }} — {{ $visit->disposed_at?->format('d-m-Y') }} · {{ $visit->disposed_at?->format('g:i A') }}</p>
                        @if($visit->disposition_notes)<p class="mt-1 whitespace-pre-line text-sm text-slate-600 dark:text-slate-300">{{ $visit->disposition_notes }}</p>@endif
                        @if($visit->admission)<p class="mt-2 text-sm">IPD: <a href="{{ route('admissions.show', $visit->admission) }}" class="font-semibold text-tealmed-700 hover:underline">{{ $visit->admission->admission_number }} — {{ $visit->admission->ward->name }} Bed {{ $visit->admission->bed?->bed_number }}</a></p>@endif
                        @if($visit->opdVisit)<p class="mt-2 text-sm">OPD token: <a href="{{ route('opd.consultation', $visit->opdVisit) }}" class="font-semibold text-tealmed-700 hover:underline">{{ $visit->opdVisit->token }} — {{ $visit->opdVisit->doctor->name }}</a></p>@endif
                    </div>
                @endif
            </div>

            {{-- Treatment notes timeline --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Treatment Notes</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-5 space-y-4">
                    @forelse($visit->notes as $note)
                        <div class="flex gap-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-navy-50 text-xs font-extrabold text-navy-700 ring-1 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700">{{ $note->recorder ? collect(explode(' ', $note->recorder->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('') : '—' }}</span>
                            <div class="min-w-0 flex-1 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                                <p class="flex flex-wrap items-center gap-2 text-xs"><span class="font-bold text-slate-800 dark:text-slate-100">{{ $note->recorder?->name ?: 'System' }}</span><span class="badge bg-navy-50 text-navy-600 ring-navy-100 dark:bg-navy-800 dark:text-slate-300 dark:ring-navy-700">{{ \App\Models\EmergencyNote::TYPES[$note->note_type] ?? $note->note_type }}</span><span class="text-slate-400">{{ $note->recorded_at->format('d-m-Y') }} · {{ $note->recorded_at->format('g:i A') }}</span></p>
                                <p class="mt-1 whitespace-pre-line text-sm text-slate-700 dark:text-slate-200">{{ $note->note }}</p>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No treatment notes yet.</p>
                    @endforelse
                </div>
                @can('emergency.update')
                <form method="POST" action="{{ route('emergency.notes.store', $visit) }}" class="mt-5 border-t border-slate-100 pt-5 dark:border-navy-800">
                    @csrf
                    <label class="hms-label">Add treatment note</label>
                    <textarea name="note" rows="3" required placeholder="e.g. IV line placed, ECG done, pain reduced…" class="hms-input"></textarea>
                    <button class="btn-teal mt-3">Add Note</button>
                </form>
                @endcan
            </div>
        </div>

        {{-- Disposition --}}
        <div class="space-y-6" id="disposition">
            @if($visit->isActive())
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Disposition</h2><div class="teal-rule !mt-2"></div>
                @can('emergency.disposition')
                <div x-data="{ tab: 'admit' }" class="mt-4">
                    <div class="flex flex-wrap gap-2">
                        <button type="button" @click="tab = 'admit'" :class="tab === 'admit' ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700'" class="rounded-full px-3.5 py-2 text-sm font-semibold transition">Admit to IPD</button>
                        <button type="button" @click="tab = 'opd'" :class="tab === 'opd' ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700'" class="rounded-full px-3.5 py-2 text-sm font-semibold transition">Send to OPD</button>
                        <button type="button" @click="tab = 'close'" :class="tab === 'close' ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700'" class="rounded-full px-3.5 py-2 text-sm font-semibold transition">Close Visit</button>
                    </div>

                    <form x-show="tab === 'admit'" method="POST" action="{{ route('emergency.admit', $visit) }}" class="mt-4 space-y-3">
                        @csrf
                        @if($activeAdmission)
                            <p class="rounded-2xl bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 ring-1 ring-amber-100 dark:bg-amber-950/30 dark:text-amber-300">This patient is already admitted at {{ $activeAdmission->ward->name }} Bed {{ $activeAdmission->bed?->bed_number }} ({{ $activeAdmission->admission_number }}). Discharge that admission first.</p>
                        @endif
                        <div><label class="hms-label">Admitting Doctor *</label>
                            <select name="doctor_id" required class="hms-input"><option value="">Select doctor…</option>@foreach($doctors as $d)<option value="{{ $d->id }}" @selected($visit->er_doctor_id == $d->id)>{{ $d->name }}@if($d->department) — {{ $d->department->name }}@endif</option>@endforeach</select>
                        </div>
                        <div><label class="hms-label">Bed * (available only)</label>
                            <select name="bed_id" required class="hms-input">
                                <option value="">Select bed…</option>
                                @foreach($wards as $ward)
                                    @if($ward->beds->isNotEmpty())<optgroup label="{{ $ward->name }}">@foreach($ward->beds as $bed)<option value="{{ $bed->id }}">Bed {{ $bed->bed_number }} — {{ $bed->typeLabel() }}</option>@endforeach</optgroup>@endif
                                @endforeach
                            </select>
                        </div>
                        <div><label class="hms-label">Diagnosis</label><input name="diagnosis" value="{{ old('diagnosis', $visit->chief_complaint) }}" class="hms-input" placeholder="Working diagnosis"></div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="hms-label">Attendant</label><input name="attendant_name" class="hms-input"></div>
                            <div><label class="hms-label">Attendant Phone</label><input name="attendant_phone" class="hms-input"></div>
                        </div>
                        <div><label class="hms-label">Notes</label><textarea name="disposition_notes" rows="2" class="hms-input" placeholder="Optional"></textarea></div>
                        <button class="btn-teal w-full justify-center" @disabled($activeAdmission)>Admit to IPD</button>
                    </form>

                    <form x-show="tab === 'opd'" x-cloak method="POST" action="{{ route('emergency.sendToOpd', $visit) }}" class="mt-4 space-y-3">
                        @csrf
                        <p class="text-sm text-slate-500">Creates today's OPD token in the Phase 2B queue. Triage vitals carry over.</p>
                        <div><label class="hms-label">OPD Doctor *</label>
                            <select name="doctor_id" required class="hms-input"><option value="">Select doctor…</option>@foreach($doctors as $d)<option value="{{ $d->id }}" @selected($visit->er_doctor_id == $d->id)>{{ $d->name }}@if($d->department) — {{ $d->department->name }}@endif</option>@endforeach</select>
                        </div>
                        <div><label class="hms-label">Notes</label><textarea name="disposition_notes" rows="2" class="hms-input" placeholder="Optional"></textarea></div>
                        <button class="btn-teal w-full justify-center">Send to OPD</button>
                    </form>

                    <form x-show="tab === 'close'" x-cloak method="POST" action="{{ route('emergency.close', $visit) }}" class="mt-4 space-y-3">
                        @csrf
                        <div><label class="hms-label">Outcome *</label>
                            <select name="outcome" required class="hms-input">
                                <option value="discharged">Discharge from Emergency</option>
                                <option value="transferred_out">Transfer Out (another hospital)</option>
                                <option value="deceased">Deceased</option>
                            </select>
                        </div>
                        <div><label class="hms-label">Notes *</label><textarea name="disposition_notes" rows="3" required class="hms-input" placeholder="Condition, advice, referral hospital…"></textarea></div>
                        <button class="inline-flex w-full items-center justify-center gap-2 rounded-full bg-red-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-red-500">Close Visit</button>
                    </form>
                </div>
                @else
                    <p class="mt-4 text-sm text-slate-500">Dispositions need the Emergency Disposition permission (doctor / admin).</p>
                @endcan
            </div>
            @endif

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Patient History</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-2 text-sm">
                    <a href="{{ route('patients.show', $visit->patient) }}" class="btn-ghost w-full justify-center">Full Patient Profile</a>
                    @if($visit->admission)<a href="{{ route('admissions.show', $visit->admission) }}" class="btn-ghost w-full justify-center">IPD Detail — {{ $visit->admission->admission_number }}</a>@endif
                    @if($visit->opdVisit)<a href="{{ route('opd.consultation', $visit->opdVisit) }}" class="btn-ghost w-full justify-center">OPD Consultation — {{ $visit->opdVisit->token }}</a>@endif
                </div>
                <p class="mt-4 text-xs text-slate-400">Every disposition is written to the Audit Log with the user and time.</p>
            </div>
        </div>
    </div>
</x-app-layout>
