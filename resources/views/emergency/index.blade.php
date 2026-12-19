<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Emergency</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 3B · Emergency &amp; Triage</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Emergency &amp; Triage</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Quick registration on the left, live triage queue on the right. Critical patients always stay on top.</p>
            </div>
            <div class="flex flex-wrap gap-2 text-sm">
                <span class="badge bg-red-600 px-3 py-1.5 text-white ring-red-600"><x-icon name="siren" class="h-4 w-4" /> {{ $kpis['critical'] }} Critical</span>
                <span class="badge bg-amber-50 px-3 py-1.5 text-amber-700 ring-1 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900">{{ $kpis['waiting'] }} Waiting</span>
                <span class="badge bg-tealmed-50 px-3 py-1.5 text-tealmed-700 ring-1 ring-tealmed-100 dark:bg-tealmed-950/50 dark:ring-tealmed-900">{{ $kpis['in_treatment'] }} In Treatment</span>
                <span class="badge bg-navy-50 px-3 py-1.5 text-navy-700 ring-1 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700">{{ $kpis['today'] }} Today</span>
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-5">
        {{-- Quick registration (preview Screen 3 left) --}}
        <div class="lg:col-span-2">
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Quick Registration</h2><div class="teal-rule !mt-2"></div>
                <p class="mt-3 text-sm text-slate-500">Only name (or Unknown) + phone are required. The MR number is created automatically; if the phone already exists, that patient is linked — no duplicate.</p>

                @can('emergency.create')
                <form method="POST" action="{{ route('emergency.store') }}" class="mt-5 space-y-4" x-data="erForm()">
                    @csrf
                    <input type="hidden" name="existing_patient_id" x-model="existingId">

                    <label class="flex items-start gap-3 rounded-2xl bg-amber-50 px-4 py-3 ring-1 ring-amber-100 dark:bg-amber-950/30 dark:ring-amber-900">
                        <input type="checkbox" name="unknown_mode" value="1" x-model="unknown" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-tealmed-600 focus:ring-tealmed-500">
                        <span class="text-sm"><span class="font-bold text-slate-800 dark:text-slate-100">Unknown patient</span><span class="block text-xs text-slate-500">Name not known — system will register as Unknown-####. Full details can be completed later.</span></span>
                    </label>

                    <div x-show="!unknown">
                        <label class="hms-label">Patient Name *</label>
                        <input name="full_name" value="{{ old('full_name') }}" placeholder="e.g. Ahmed Raza" class="hms-input" :disabled="unknown">
                    </div>
                    <div>
                        <label class="hms-label">Phone <span x-show="!unknown">*</span></label>
                        <input name="phone" value="{{ old('phone') }}" x-model="phone" @input.debounce.400ms="lookup()" placeholder="e.g. 0300-1234567" class="hms-input" inputmode="tel">
                        <div x-show="found" x-cloak class="mt-2 rounded-2xl bg-tealmed-50 px-4 py-3 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:ring-tealmed-900">
                            <p class="text-sm"><span class="font-bold text-slate-900 dark:text-white" x-text="foundName"></span> <span class="text-slate-500" x-text="foundMeta"></span></p>
                            <p class="mt-0.5 text-xs font-semibold text-tealmed-700 dark:text-tealmed-300">Existing patient found — this visit will link to the same MR number.</p>
                            <p x-show="foundAllergy" x-cloak class="mt-1 text-xs font-bold text-red-600" x-text="'ALLERGY: ' + foundAllergy"></p>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="hms-label">Age approx.</label><input name="age_approx" type="number" min="0" max="130" value="{{ old('age_approx') }}" placeholder="e.g. 45" class="hms-input"></div>
                        <div><label class="hms-label">Gender</label>
                            <select name="gender" class="hms-input"><option value="">Select…</option>@foreach(\App\Models\Patient::GENDERS as $v => $l)<option value="{{ $v }}" @selected(old('gender') === $v)>{{ $l }}</option>@endforeach</select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="hms-label">Arrival</label>
                            <select name="arrival_mode" class="hms-input">@foreach(\App\Models\EmergencyVisit::ARRIVAL_MODES as $v => $l)<option value="{{ $v }}" @selected(old('arrival_mode', 'walk_in') === $v)>{{ $l }}</option>@endforeach</select>
                        </div>
                        <div><label class="hms-label">ER Doctor</label>
                            <select name="er_doctor_id" class="hms-input"><option value="">Assign later</option>@foreach($doctors as $d)<option value="{{ $d->id }}" @selected(old('er_doctor_id') == $d->id)>{{ $d->name }}</option>@endforeach</select>
                        </div>
                    </div>
                    <div><label class="hms-label">Chief Complaint</label><textarea name="chief_complaint" rows="2" placeholder="e.g. Chest pain since 1 hour" class="hms-input">{{ old('chief_complaint') }}</textarea></div>

                    <div>
                        <label class="hms-label">Triage Level *</label>
                        <div class="grid grid-cols-3 gap-2" x-data="{ level: '{{ old('triage_level', 'stable') }}' }">
                            <input type="hidden" name="triage_level" x-model="level">
                            <button type="button" @click="level = 'critical'" :class="level === 'critical' ? 'bg-red-600 text-white ring-red-600' : 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/30 dark:text-red-300 dark:ring-red-900'" class="rounded-2xl px-3 py-2.5 text-sm font-bold ring-1 transition">🔴 Critical<span class="block text-[11px] font-semibold opacity-80">Immediate</span></button>
                            <button type="button" @click="level = 'urgent'" :class="level === 'urgent' ? 'bg-orange-500 text-white ring-orange-500' : 'bg-orange-50 text-orange-700 ring-orange-200 dark:bg-orange-950/30 dark:text-orange-300 dark:ring-orange-900'" class="rounded-2xl px-3 py-2.5 text-sm font-bold ring-1 transition">🟠 Urgent<span class="block text-[11px] font-semibold opacity-80">Within 30 min</span></button>
                            <button type="button" @click="level = 'stable'" :class="level === 'stable' ? 'bg-emerald-600 text-white ring-emerald-600' : 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/30 dark:text-emerald-300 dark:ring-emerald-900'" class="rounded-2xl px-3 py-2.5 text-sm font-bold ring-1 transition">🟢 Stable<span class="block text-[11px] font-semibold opacity-80">Can wait</span></button>
                        </div>
                    </div>

                    <details class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                        <summary class="cursor-pointer text-sm font-semibold text-slate-700 dark:text-slate-200">Vitals at triage (optional)</summary>
                        <div class="mt-3 grid grid-cols-3 gap-3">
                            <div><label class="hms-label">BP Sys</label><input name="bp_systolic" type="number" class="hms-input" placeholder="120"></div>
                            <div><label class="hms-label">BP Dia</label><input name="bp_diastolic" type="number" class="hms-input" placeholder="80"></div>
                            <div><label class="hms-label">Temp °F</label><input name="temperature_f" type="number" step="0.1" class="hms-input" placeholder="98.6"></div>
                            <div><label class="hms-label">Pulse</label><input name="pulse" type="number" class="hms-input" placeholder="72"></div>
                            <div><label class="hms-label">SpO₂ %</label><input name="spo2" type="number" class="hms-input" placeholder="98"></div>
                            <div><label class="hms-label">Resp. Rate</label><input name="respiratory_rate" type="number" class="hms-input" placeholder="16"></div>
                        </div>
                    </details>

                    <button class="btn-teal w-full justify-center"><x-icon name="siren" class="h-4 w-4" /> Register in Emergency</button>
                </form>
                @else
                    <p class="mt-4 text-sm text-slate-500">You can view the queue. Registration needs the Emergency Create permission.</p>
                @endcan
            </div>
        </div>

        {{-- Triage queue (preview Screen 3 right) --}}
        <div class="space-y-6 lg:col-span-3">
            <div class="card p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-bold text-slate-900 dark:text-white">Triage Queue</h2>
                    <span class="text-xs font-semibold text-slate-500">Critical → Urgent → Stable · then arrival time</span>
                </div>
                <div class="teal-rule !mt-2"></div>
                <div class="mt-5 space-y-3" x-data="{ tick: 0 }" x-init="setInterval(() => tick++, 30000)">
                    @forelse($queue as $visit)
                        <div class="rounded-2xl bg-white px-4 py-4 ring-1 ring-slate-200 dark:bg-navy-800/60 dark:ring-navy-700">
                            <div class="flex flex-wrap items-start gap-3">
                                <span class="mt-1.5 h-3.5 w-3.5 shrink-0 rounded-full {{ $visit->triageDotClasses() }}"></span>
                                <div class="min-w-0 flex-1">
                                    <p class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('emergency.show', $visit) }}" class="font-bold text-slate-900 hover:text-tealmed-700 dark:text-white">{{ $visit->patient->full_name }}</a>
                                        <span class="badge {{ $visit->triageBadgeClasses() }}">{{ $visit->triageLabel() }}</span>
                                        @if($visit->patient->is_unknown)<span class="badge bg-amber-500 text-white ring-amber-500">Unknown</span>@endif
                                        <span class="badge {{ $visit->status === 'in_treatment' ? 'bg-tealmed-50 text-tealmed-700 ring-tealmed-100 dark:bg-tealmed-950/40 dark:text-tealmed-300 dark:ring-tealmed-900' : 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900' }}">{{ $visit->statusLabel() }}</span>
                                    </p>
                                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $visit->chief_complaint ?: '—' }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ $visit->visit_number }} · {{ $visit->patient->mr_number }} · {{ \App\Models\EmergencyVisit::ARRIVAL_MODES[$visit->arrival_mode] ?? $visit->arrival_mode }} · Arrived {{ $visit->arrived_at->format('g:i A') }}@if($visit->erDoctor) · {{ $visit->erDoctor->name }}@endif</p>
                                </div>
                                <div class="text-right">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Waiting</p>
                                    <p class="text-lg font-extrabold {{ $visit->triage_level === 'critical' ? 'text-red-600' : 'text-slate-800 dark:text-slate-100' }}">{{ $visit->waitingLabel() }}</p>
                                </div>
                            </div>
                            <div class="mt-3 flex flex-wrap gap-2 border-t border-slate-100 pt-3 dark:border-navy-700">
                                <a href="{{ route('emergency.show', $visit) }}" class="btn-teal !px-3 !py-1.5 text-xs">Open Visit</a>
                                @can('emergency.disposition')
                                    <a href="{{ route('emergency.show', $visit) }}#disposition" class="btn-ghost !px-3 !py-1.5 text-xs">Admit</a>
                                    <a href="{{ route('emergency.show', $visit) }}#disposition" class="btn-ghost !px-3 !py-1.5 text-xs">Send to OPD</a>
                                    <a href="{{ route('emergency.show', $visit) }}#disposition" class="btn-ghost !px-3 !py-1.5 text-xs">Discharge</a>
                                @endcan
                                @if($visit->status === 'waiting')
                                    @can('emergency.update')
                                        <form method="POST" action="{{ route('emergency.startTreatment', $visit) }}">@csrf<button class="btn-ghost !px-3 !py-1.5 text-xs">Start Treatment</button></form>
                                    @endcan
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="py-10 text-center">
                            <x-icon name="siren" class="mx-auto h-10 w-10 text-slate-300" />
                            <p class="mt-3 font-semibold text-slate-700 dark:text-slate-200">Emergency queue is empty</p>
                            <p class="mt-1 text-sm text-slate-500">Register a patient on the left — Critical cases will appear here first.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            @if($recent->isNotEmpty())
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Recent Outcomes</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-2">
                    @foreach($recent as $visit)
                        <a href="{{ route('emergency.show', $visit) }}" class="flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 transition hover:ring-tealmed-200 dark:bg-navy-800/60 dark:ring-navy-700">
                            <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $visit->triageDotClasses() }}"></span>
                            <span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $visit->patient->full_name }}</span><span class="block truncate text-xs text-slate-500">{{ $visit->visit_number }} · {{ $visit->arrived_at->format('d-m-Y') }} {{ $visit->arrived_at->format('g:i A') }}</span></span>
                            <span class="badge bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700">{{ $visit->statusLabel() }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
    </div>

    <script>
        function erForm() {
            return {
                unknown: false, phone: '', existingId: '', found: false, foundName: '', foundMeta: '', foundAllergy: '',
                async lookup() {
                    this.found = false; this.existingId = '';
                    if (this.unknown || this.phone.replace(/\D/g, '').length < 7) return;
                    try {
                        const r = await fetch('{{ route('emergency.lookupPhone') }}?phone=' + encodeURIComponent(this.phone), { headers: { 'Accept': 'application/json' } });
                        const d = await r.json();
                        if (d.found) {
                            this.found = true; this.existingId = d.patient.id;
                            this.foundName = d.patient.name;
                            this.foundMeta = '· ' + d.patient.mr_number + ' · ' + d.patient.age_label;
                            this.foundAllergy = d.patient.allergies || '';
                        }
                    } catch (e) { /* lookup is a helper only — registration still works */ }
                }
            };
        }
    </script>
</x-app-layout>
