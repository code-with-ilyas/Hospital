<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('billing.index') }}" class="hover:text-navy-900 dark:hover:text-white">Billing</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">New Invoice</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Billing</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">New Invoice</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Pick the patient and the encounter — OPD, bed, doctor visits, pharmacy, lab, radiology and OT charges are collected automatically.</p>
            </div>
            <a href="{{ route('billing.index') }}" class="btn-ghost"><x-icon name="arrow-left" class="h-4 w-4" /> Back to Billing</a>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <div x-data="newInvoice()" x-init="init()" class="grid gap-6 lg:grid-cols-3">
        <div class="card p-6 lg:col-span-2">
            <h2 class="font-bold text-slate-900 dark:text-white">1 · Patient</h2><div class="teal-rule !mt-2"></div>
            <div class="relative mt-4">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                <input x-model="q" @input.debounce.300ms="searchPatients()" @focus="open = results.length > 0" autocomplete="off"
                       placeholder="Search patient by name, MR number, phone or CNIC…" class="hms-input pl-9">
                <div x-show="open" x-cloak @click.outside="open = false" class="absolute inset-x-0 top-full z-30 mt-2 overflow-hidden rounded-2xl border border-navy-200/80 bg-white shadow-lift dark:border-navy-800 dark:bg-navy-900">
                    <template x-for="p in results" :key="p.id">
                        <button type="button" @click="selectPatient(p)" class="flex w-full items-center gap-3 px-4 py-2.5 text-left text-sm hover:bg-navy-50 dark:hover:bg-navy-800">
                            <span class="min-w-0 flex-1"><span class="block truncate font-semibold" x-text="p.full_name"></span><span class="block truncate text-xs text-slate-500" x-text="p.mr_number + ' · ' + (p.phone || '')"></span></span>
                        </button>
                    </template>
                    <p x-show="results.length === 0" class="px-4 py-3 text-sm text-slate-500">No patient found.</p>
                </div>
            </div>
            <div x-show="patient" x-cloak class="mt-4 flex flex-wrap items-center gap-3 rounded-2xl bg-tealmed-50 px-4 py-3 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:ring-tealmed-900">
                <x-icon name="user-check" class="h-5 w-5 shrink-0 text-tealmed-600" />
                <p class="min-w-0 flex-1 text-sm"><strong x-text="patient?.full_name"></strong> <span class="text-slate-500" x-text="patient ? '(' + patient.mr_number + ')' : ''"></span></p>
                <button type="button" @click="clearPatient()" class="btn-ghost !px-3 !py-1.5 text-xs">Change</button>
            </div>

            <h2 class="mt-8 font-bold text-slate-900 dark:text-white">2 · Encounter</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4 grid gap-3 sm:grid-cols-3">
                <button type="button" @click="setEncounter('admission')" :disabled="!patient"
                        :class="encounterType === 'admission' ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700'"
                        class="rounded-2xl px-4 py-3 text-sm font-semibold transition disabled:opacity-50">IPD Admission</button>
                <button type="button" @click="setEncounter('opd')" :disabled="!patient"
                        :class="encounterType === 'opd' ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700'"
                        class="rounded-2xl px-4 py-3 text-sm font-semibold transition disabled:opacity-50">OPD Visit</button>
                <button type="button" @click="setEncounter('general')" :disabled="!patient"
                        :class="encounterType === 'general' ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700'"
                        class="rounded-2xl px-4 py-3 text-sm font-semibold transition disabled:opacity-50">General (all pending)</button>
            </div>
            <div x-show="encounterType === 'admission'" x-cloak class="mt-3">
                <select x-model="admissionId" @change="loadPreview()" class="hms-input">
                    <option value="">Select admission…</option>
                    <template x-for="a in admissions" :key="a.id"><option :value="a.id" x-text="a.label"></option></template>
                </select>
                <p x-show="patient && admissions.length === 0" class="mt-2 text-xs text-slate-500">This patient has no admissions.</p>
            </div>
            <div x-show="encounterType === 'opd'" x-cloak class="mt-3">
                <select x-model="opdVisitId" @change="loadPreview()" class="hms-input">
                    <option value="">Select OPD visit…</option>
                    <template x-for="v in opdVisits" :key="v.id"><option :value="v.id" x-text="v.label"></option></template>
                </select>
                <p x-show="patient && opdVisits.length === 0" class="mt-2 text-xs text-slate-500">This patient has no OPD visits.</p>
            </div>

            <h2 class="mt-8 font-bold text-slate-900 dark:text-white">3 · Charges that will be collected</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4">
                <p x-show="!patient" class="text-sm text-slate-500">Select a patient to preview pending charges.</p>
                <p x-show="loading" x-cloak class="text-sm text-slate-500">Collecting charges…</p>
                <div x-show="patient && !loading" x-cloak>
                    <div class="table-scroll"><table class="hms-table w-full">
                        <thead><tr><th>Charge</th><th>Source</th><th>Qty</th><th>Rate</th><th class="text-right">Amount</th></tr></thead>
                        <tbody>
                            <template x-for="(c, i) in charges" :key="i">
                                <tr><td x-text="c.description"></td><td><span class="badge bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200" x-text="c.source_label"></span></td><td x-text="c.quantity"></td><td class="whitespace-nowrap" x-text="c.unit_price"></td><td class="whitespace-nowrap text-right font-semibold" x-text="c.amount"></td></tr>
                            </template>
                            <tr x-show="charges.length === 0"><td colspan="5" class="py-8 text-center text-sm text-slate-500">No pending charges for this encounter. You can still create the invoice and add manual charges.</td></tr>
                        </tbody>
                    </table></div>
                    <p class="mt-3 text-right text-sm font-bold text-navy-900 dark:text-white">Subtotal <span x-text="subtotal"></span></p>
                </div>
            </div>
        </div>

        <div class="space-y-6">
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Create Invoice</h2><div class="teal-rule !mt-2"></div>
                <p class="mt-3 text-sm text-slate-500">One invoice per admission / OPD visit. If an open invoice already exists for this encounter, these charges are added to it — a charge can never be billed twice.</p>
                <form method="POST" action="{{ route('billing.store') }}" class="mt-4">
                    @csrf
                    <input type="hidden" name="patient_id" :value="patient?.id || ''">
                    <input type="hidden" name="admission_id" :value="encounterType === 'admission' ? admissionId : ''">
                    <input type="hidden" name="opd_visit_id" :value="encounterType === 'opd' ? opdVisitId : ''">
                    <button :disabled="!canSubmit()" class="btn-teal w-full justify-center disabled:cursor-not-allowed disabled:opacity-50"><x-icon name="receipt" class="h-4 w-4" /> Create Invoice</button>
                </form>
                <p class="mt-3 text-xs text-slate-500">Emergency care is never blocked by billing — an Unknown emergency patient's bill can be created later from their patient record.</p>
            </div>
            <div class="rounded-3xl bg-tealmed-50 px-5 py-4 text-sm text-tealmed-800 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:text-tealmed-300">
                <p><strong>Money safety:</strong> every amount is calculated on the server in paisa-exact integers, prices are snapshotted, and the same charge can never land on two invoices.</p>
            </div>
        </div>
    </div>

    <script>
        function newInvoice() {
            return {
                q: '', results: [], open: false, patient: null,
                admissions: [], opdVisits: [], encounterType: 'general',
                admissionId: '', opdVisitId: '', charges: [], subtotal: '', loading: false,
                init() {
                    @if($patient)
                        @php($patientJson = ['id' => $patient->id, 'full_name' => $patient->full_name, 'mr_number' => $patient->mr_number, 'phone' => $patient->phone])
                        this.patient = @json($patientJson);
                        this.q = this.patient.full_name;
                        this.loadEncounters().then(() => {
                            @if($admissionId) this.encounterType = 'admission'; this.admissionId = '{{ $admissionId }}'; @endif
                            @if($opdVisitId) this.encounterType = 'opd'; this.opdVisitId = '{{ $opdVisitId }}'; @endif
                            this.loadPreview();
                        });
                    @endif
                },
                async searchPatients() {
                    if (this.q.trim().length < 2) { this.results = []; this.open = false; return; }
                    try {
                        const res = await fetch('{{ route('patients.search') }}?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } });
                        const data = await res.json();
                        this.results = data.results || [];
                        this.open = true;
                    } catch (e) { this.results = []; }
                },
                async selectPatient(p) {
                    this.patient = p; this.open = false; this.q = p.full_name;
                    this.admissionId = ''; this.opdVisitId = ''; this.encounterType = 'general';
                    await this.loadEncounters();
                    this.loadPreview();
                },
                clearPatient() { this.patient = null; this.q = ''; this.charges = []; this.admissions = []; this.opdVisits = []; },
                async loadEncounters() {
                    if (!this.patient) return;
                    try {
                        const res = await fetch('{{ route('billing.encounters') }}?patient_id=' + this.patient.id, { headers: { 'Accept': 'application/json' } });
                        const data = await res.json();
                        this.admissions = data.admissions || [];
                        this.opdVisits = data.opd_visits || [];
                    } catch (e) { this.admissions = []; this.opdVisits = []; }
                },
                setEncounter(type) { this.encounterType = type; this.loadPreview(); },
                async loadPreview() {
                    if (!this.patient) return;
                    this.loading = true;
                    const params = new URLSearchParams({ patient_id: this.patient.id });
                    if (this.encounterType === 'admission' && this.admissionId) params.set('admission_id', this.admissionId);
                    if (this.encounterType === 'opd' && this.opdVisitId) params.set('opd_visit_id', this.opdVisitId);
                    try {
                        const res = await fetch('{{ route('billing.previewCharges') }}?' + params.toString(), { headers: { 'Accept': 'application/json' } });
                        const data = await res.json();
                        this.charges = data.charges || [];
                        this.subtotal = data.subtotal || '';
                    } catch (e) { this.charges = []; }
                    this.loading = false;
                },
                canSubmit() {
                    if (!this.patient) return false;
                    if (this.encounterType === 'admission') return !!this.admissionId;
                    if (this.encounterType === 'opd') return !!this.opdVisitId;
                    return true;
                }
            };
        }
    </script>
</x-app-layout>
