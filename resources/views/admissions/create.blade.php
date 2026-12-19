<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('admissions.index') }}" class="hover:text-navy-900 dark:hover:text-white">Admissions (IPD)</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">New Admission</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">In-Patient Department</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">New Admission</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Admit an existing patient or quick-register a new one, then pick a free bed. The admission number (ADM-…) is generated automatically.</p>
            </div>
            <a href="{{ route('admissions.index') }}" class="btn-ghost"><x-icon name="arrow-left" class="h-4 w-4" /> Back to Admissions</a>
        </div>
    </x-slot>

    @if($opdVisit)
        <div class="mb-4 flex items-start gap-3 rounded-2xl bg-tealmed-50 px-4 py-3 text-sm font-medium text-tealmed-800 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:text-tealmed-300 dark:ring-tealmed-900">
            <x-icon name="clipboard-list" class="mt-0.5 h-5 w-5 shrink-0" />
            <p>Admitting from OPD — Token {{ $opdVisit->token }} · {{ $opdVisit->doctor->name }}@if($opdVisit->diagnosis) · Diagnosis: {{ $opdVisit->diagnosis }}@endif. Patient, doctor and diagnosis are pre-filled below.</p>
        </div>
    @endif

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('admissions.store') }}" x-data="admitForm()">
        @csrf
        <input type="hidden" name="patient_id" x-model="patientId">
        <input type="hidden" name="opd_visit_id" value="{{ $opdVisit?->id }}">

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                {{-- Patient --}}
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Patient</h2><div class="teal-rule !mt-2"></div>

                    <div class="mt-4 flex gap-2">
                        <button type="button" @click="mode = 'existing'" :class="mode === 'existing' ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700'" class="rounded-full px-4 py-2 text-sm font-semibold transition">Existing Patient</button>
                        <button type="button" @click="mode = 'new'; patientId = ''" :class="mode === 'new' ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700'" class="rounded-full px-4 py-2 text-sm font-semibold transition">Quick Register New</button>
                    </div>

                    <div x-show="mode === 'existing'" class="relative mt-4">
                        <label class="hms-label">Search by name, MR number or phone</label>
                        <input x-model="q" @input.debounce.300ms="searchPatients()" autocomplete="off" placeholder="e.g. Ahmed Raza, MR-000012, 0300…" class="hms-input">
                        <div x-show="results.length > 0" x-cloak @click.outside="results = []" class="absolute inset-x-0 top-full z-30 mt-2 overflow-hidden rounded-2xl border border-navy-200/80 bg-white shadow-lift dark:border-navy-800 dark:bg-navy-900">
                            <template x-for="r in results" :key="r.id">
                                <button type="button" @click="pickPatient(r)" class="flex w-full items-center gap-3 px-4 py-2.5 text-left text-sm hover:bg-navy-50 dark:hover:bg-navy-800">
                                    <span class="min-w-0">
                                        <span class="block truncate font-semibold text-slate-800 dark:text-slate-100" x-text="r.full_name + ' · ' + r.mr_number"></span>
                                        <span class="block truncate text-xs text-slate-500" x-text="r.phone + ' · ' + r.age_label"></span>
                                    </span>
                                </button>
                            </template>
                        </div>
                        <div x-show="patientId" x-cloak class="mt-3 flex flex-wrap items-center gap-3 rounded-2xl bg-tealmed-50 px-4 py-3 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:ring-tealmed-900">
                            <x-icon name="check" class="h-5 w-5 shrink-0 text-tealmed-600" />
                            <p class="text-sm"><span class="font-bold text-slate-900 dark:text-white" x-text="patientName"></span> <span class="text-slate-500" x-text="'· ' + patientMeta"></span></p>
                            <button type="button" @click="patientId = ''; patientName = ''; q = ''" class="ml-auto text-xs font-semibold text-red-600 hover:underline">Change</button>
                        </div>
                        @error('patient_id')<p class="mt-2 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <div x-show="mode === 'new'" x-cloak class="mt-4 grid gap-3 sm:grid-cols-3">
                        <div class="sm:col-span-1"><label class="hms-label">Patient name *</label><input name="quick_name" value="{{ old('quick_name') }}" class="hms-input" placeholder="Full name"></div>
                        <div><label class="hms-label">Phone *</label><input name="quick_phone" value="{{ old('quick_phone') }}" class="hms-input" placeholder="0300-1234567"></div>
                        <div><label class="hms-label">Gender</label>
                            <select name="quick_gender" class="hms-input">
                                @foreach(\App\Models\Patient::GENDERS as $value => $label)<option value="{{ $value }}" @selected(old('quick_gender') === $value)>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                        <p class="text-xs text-slate-500 sm:col-span-3">A new MR number is generated automatically. Complete the full profile later from Patients.</p>
                    </div>
                </div>

                {{-- Admission details --}}
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Admission Details</h2><div class="teal-rule !mt-2"></div>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="hms-label">Admitting doctor *</label>
                            <select name="doctor_id" x-model="doctorId" class="hms-input" required>
                                <option value="">Select doctor…</option>
                                @foreach($doctors as $doctor)<option value="{{ $doctor->id }}">{{ $doctor->name }} — {{ $doctor->department?->name }}</option>@endforeach
                            </select>
                            @error('doctor_id')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="hms-label">Department</label>
                            <select name="department_id" class="hms-input">
                                <option value="">Doctor's department</option>
                                @foreach($departments as $department)<option value="{{ $department->id }}" @selected(old('department_id') == $department->id)>{{ $department->name }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="hms-label">Admission type *</label>
                            <select name="admission_type" class="hms-input" required>
                                @foreach(\App\Models\Admission::TYPES as $value => $label)<option value="{{ $value }}" @selected(old('admission_type', $opdVisit ? 'elective' : 'elective') === $value)>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="hms-label">Came from *</label>
                            <select name="source" class="hms-input" required>
                                @foreach(\App\Models\Admission::SOURCES as $value => $label)<option value="{{ $value }}" @selected(old('source', $opdVisit ? 'opd' : 'direct') === $value)>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="hms-label">Admission date &amp; time</label>
                            <input name="admitted_at" type="datetime-local" value="{{ old('admitted_at', now()->format('Y-m-d\TH:i')) }}" class="hms-input">
                        </div>
                        <div>
                            <label class="hms-label">Expected discharge date</label>
                            <input name="expected_discharge_at" type="date" value="{{ old('expected_discharge_at') }}" class="hms-input">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="hms-label">Diagnosis</label>
                            <textarea name="diagnosis" rows="2" class="hms-input" placeholder="Working diagnosis…">{{ old('diagnosis', $opdVisit?->diagnosis) }}</textarea>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="hms-label">Reason for admission</label>
                            <textarea name="reason" rows="2" class="hms-input" placeholder="Why is this patient being admitted?">{{ old('reason', $opdVisit?->chief_complaint) }}</textarea>
                        </div>
                    </div>
                </div>

                {{-- Attendant + deposit --}}
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Attendant &amp; Deposit</h2><div class="teal-rule !mt-2"></div>
                    <div class="mt-4 grid gap-4 sm:grid-cols-3">
                        <div><label class="hms-label">Attendant / guardian name</label><input name="attendant_name" value="{{ old('attendant_name', $patient?->guardian_name) }}" class="hms-input" placeholder="Name"></div>
                        <div><label class="hms-label">Attendant phone</label><input name="attendant_phone" value="{{ old('attendant_phone', $patient?->guardian_phone) }}" class="hms-input" placeholder="0300-1234567"></div>
                        <div><label class="hms-label">Relation</label><input name="attendant_relation" value="{{ old('attendant_relation', $patient?->guardian_relation) }}" class="hms-input" placeholder="Father, Wife…"></div>
                        <div><label class="hms-label">Deposit (PKR)</label><input name="deposit_amount" type="number" step="0.01" min="0" value="{{ old('deposit_amount', 0) }}" class="hms-input"></div>
                        <div><label class="hms-label">Deposit method</label>
                            <select name="deposit_method" class="hms-input">
                                <option value="">—</option>
                                <option value="cash" @selected(old('deposit_method') === 'cash')>Cash</option>
                                <option value="card" @selected(old('deposit_method') === 'card')>Card</option>
                                <option value="bank" @selected(old('deposit_method') === 'bank')>Bank</option>
                            </select>
                        </div>
                        <p class="self-end text-xs text-slate-500">Deposit is recorded here — it is applied on the patient's invoice in Billing.</p>
                    </div>
                </div>
            </div>

            {{-- Ward & bed picker --}}
            <div class="space-y-6">
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Ward &amp; Bed</h2><div class="teal-rule !mt-2"></div>
                    <div class="mt-4 space-y-4">
                        <div>
                            <label class="hms-label">Ward *</label>
                            <select x-model="wardId" @change="loadBeds()" class="hms-input" required>
                                <option value="">Select ward…</option>
                                @foreach($wards as $ward)
                                    <option value="{{ $ward->id }}">{{ $ward->name }} ({{ $ward->beds->count() }} free)</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="hms-label">Available bed *</label>
                            <select name="bed_id" x-model="bedId" class="hms-input" required>
                                <option value="" x-text="wardId ? (beds.length ? 'Select bed…' : 'No free beds in this ward') : 'Select a ward first'"></option>
                                <template x-for="b in beds" :key="b.id">
                                    <option :value="b.id" x-text="'Bed ' + b.bed_number + ' · ' + b.bed_type + ' · PKR ' + Number(b.daily_charge).toLocaleString() + '/day'"></option>
                                </template>
                            </select>
                            @error('bed_id')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <p x-show="loading" x-cloak class="text-xs text-slate-500">Loading free beds…</p>
                        <div class="rounded-2xl bg-navy-50 px-4 py-3 text-xs leading-relaxed text-navy-700 ring-1 ring-navy-100 dark:bg-navy-800/60 dark:text-slate-300 dark:ring-navy-800">
                            Only <strong>Available</strong> beds are listed. The bed is locked the moment you save — no other user can take it at the same time.
                        </div>
                    </div>
                </div>

                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Admission Summary</h2><div class="teal-rule !mt-2"></div>
                    <dl class="mt-4 space-y-2.5 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Patient</dt><dd class="text-right font-semibold" x-text="mode === 'new' ? 'New patient (quick register)' : (patientName || '—')"></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Doctor</dt><dd class="text-right font-semibold" x-text="doctorName || '—'"></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Ward / Bed</dt><dd class="text-right font-semibold" x-text="bedLabel || '—'"></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Bed charge</dt><dd class="text-right font-semibold" x-text="bedCharge ? 'PKR ' + Number(bedCharge).toLocaleString() + '/day' : '—'"></dd></div>
                    </dl>
                    <button class="btn-teal mt-5 w-full"><x-icon name="bed-double" class="h-4 w-4" /> Admit Patient</button>
                    <p class="mt-2 text-center text-[11px] text-slate-400">Bed charges are billed through Billing on discharge.</p>
                </div>
            </div>
        </div>
    </form>

    @php $doctorsJson = $doctors->map(fn ($d) => ['id' => $d->id, 'name' => $d->name])->values(); @endphp
    <script>
        function admitForm() {
            const doctors = @json($doctorsJson);
            return {
                mode: 'existing', q: '', results: [],
                patientId: @json($patient?->id ?? ''), patientName: @json($patient?->full_name ?? ''), patientMeta: @json($patient ? $patient->mr_number.' · '.$patient->phone : ''),
                doctorId: @json($opdVisit?->doctor_id ?? ''), wardId: '', bedId: @json($preselectedBedId ?? ''),
                beds: [], loading: false,
                get doctorName() { const d = doctors.find(d => d.id == this.doctorId); return d ? d.name : ''; },
                get selectedBed() { return this.beds.find(b => b.id == this.bedId); },
                get bedLabel() { const s = document.querySelector('select[x-model="wardId"]'); const w = s ? s.options[s.selectedIndex]?.text : ''; return this.selectedBed ? (w.split(' (')[0] + ' · Bed ' + this.selectedBed.bed_number) : ''; },
                get bedCharge() { return this.selectedBed ? this.selectedBed.daily_charge : 0; },
                async searchPatients() {
                    if (this.q.length < 2) { this.results = []; return; }
                    const res = await fetch('{{ route('patients.search') }}?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();
                    this.results = data.results || [];
                },
                pickPatient(r) { this.patientId = r.id; this.patientName = r.full_name; this.patientMeta = r.mr_number + ' · ' + r.phone; this.q = r.full_name; this.results = []; },
                async loadBeds() {
                    this.bedId = ''; this.beds = [];
                    if (!this.wardId) return;
                    this.loading = true;
                    const res = await fetch('{{ route('admissions.availableBeds') }}?ward_id=' + this.wardId, { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();
                    this.beds = data.beds || [];
                    this.loading = false;
                }
            }
        }
    </script>
</x-app-layout>
