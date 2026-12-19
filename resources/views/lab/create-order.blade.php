<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('lab.index') }}" class="hover:text-navy-900 dark:hover:text-white">Laboratory</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">New Test Order</span>
        </nav>
        <p class="eyebrow">Phase 4A · Laboratory</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">New Test Order</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Order lab tests for a patient. The lab then collects the sample, enters results, and the Pathologist verifies before the report is released.</p>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-5" x-data="labOrderForm()">
        <div class="lg:col-span-3">
            <form method="POST" action="{{ route('lab.orders.store') }}" class="card p-6">
                @csrf
                <h2 class="font-bold text-slate-900 dark:text-white">Order Details</h2><div class="teal-rule !mt-2"></div>

                <div class="mt-5 space-y-4">
                    <div>
                        <label class="hms-label">Patient *</label>
                        @if($patient)
                            <p class="hms-input flex items-center font-semibold">{{ $patient->full_name }} · {{ $patient->mr_number }}@if($admission) · {{ $admission->admission_number }} ({{ $admission->ward?->name }} Bed {{ $admission->bed?->bed_number }})@endif</p>
                            <input type="hidden" name="patient_id" value="{{ $patient->id }}">
                        @else
                            <div class="relative">
                                <input x-model="patientQ" @input.debounce.300ms="searchPatients()" autocomplete="off" class="hms-input" placeholder="Search name, MR number, phone…">
                                <div x-show="patientResults.length > 0" x-cloak class="absolute inset-x-0 top-full z-30 mt-2 overflow-hidden rounded-2xl border border-navy-200/80 bg-white shadow-lift dark:border-navy-800 dark:bg-navy-900">
                                    <template x-for="p in patientResults" :key="p.id">
                                        <button type="button" @click="pickPatient(p)" class="block w-full px-4 py-2.5 text-left text-sm hover:bg-navy-50 dark:hover:bg-navy-800">
                                            <span class="font-semibold" x-text="p.full_name"></span>
                                            <span class="block text-xs text-slate-500" x-text="p.mr_number + ' · ' + p.age_label + ' · ' + (p.phone || '')"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                            <input type="hidden" name="patient_id" x-model="patientId">
                            <p x-show="patientId" x-cloak class="mt-1 text-xs font-semibold text-tealmed-700">Selected: <span x-text="patientLabel"></span></p>
                        @endif
                        @if($admission)<input type="hidden" name="admission_id" value="{{ $admission->id }}">@endif
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="hms-label">Ordering Doctor</label>
                            <select name="doctor_id" class="hms-input">
                                <option value="">—</option>
                                @foreach($doctors as $d)<option value="{{ $d->id }}" @selected(old('doctor_id', $admission?->doctor_id ?? auth()->user()->doctorProfile?->id) == $d->id)>{{ $d->name }} — {{ $d->specialization }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="hms-label">Priority</label>
                            <select name="priority" class="hms-input"><option value="routine">Routine</option><option value="urgent">Urgent</option></select>
                        </div>
                    </div>

                    <div>
                        <label class="hms-label">Tests *</label>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach($tests as $t)
                                <label class="flex cursor-pointer items-start gap-2.5 rounded-2xl bg-slate-50 px-3.5 py-3 ring-1 ring-slate-100 transition hover:ring-tealmed-200 dark:bg-navy-800/60 dark:ring-navy-800">
                                    <input type="checkbox" name="test_ids[]" value="{{ $t->id }}" x-model="selectedTests" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-tealmed-600">
                                    <span class="min-w-0">
                                        <span class="block text-sm font-bold">{{ $t->name }} <span class="text-xs font-semibold text-slate-400">({{ $t->code }})</span></span>
                                        <span class="block text-xs text-slate-500">{{ $t->sample_type ?: 'Sample' }} · {{ $t->turnaroundLabel() }} · {{ $t->priceLabel() }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @if($tests->isEmpty())<p class="mt-2 text-sm font-semibold text-amber-600">No lab tests in the catalog yet — add tests from the Test Catalog page.</p>@endif
                    </div>

                    <div>
                        <label class="hms-label">Notes</label>
                        <input name="notes" value="{{ old('notes') }}" class="hms-input" placeholder="Clinical notes for the lab (optional)">
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-navy-50 px-4 py-3 ring-1 ring-navy-100 dark:bg-navy-800/60 dark:ring-navy-700">
                        <p class="text-sm"><span class="font-semibold">Order total:</span> <span class="font-extrabold text-navy-900 dark:text-white" x-text="totalLabel()"></span></p>
                        <p class="text-xs text-slate-500">Recorded now; billing in Phase 5</p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button class="btn-teal flex-1 justify-center sm:flex-none sm:px-8"><x-icon name="flask-conical" class="h-4 w-4" /> Create Lab Order</button>
                        <a href="{{ route('lab.index') }}" class="btn-ghost">Back to Lab</a>
                    </div>
                </div>
            </form>
        </div>
        <div class="lg:col-span-2">
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Workflow</h2><div class="teal-rule !mt-2"></div>
                <ol class="mt-4 space-y-3 text-sm text-slate-600 dark:text-slate-300">
                    <li class="flex gap-2.5"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-navy-900 text-xs font-bold text-white dark:bg-white dark:text-navy-900">1</span> Order created — sample pending.</li>
                    <li class="flex gap-2.5"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-navy-900 text-xs font-bold text-white dark:bg-white dark:text-navy-900">2</span> Technician collects the sample and prints the sample label.</li>
                    <li class="flex gap-2.5"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-navy-900 text-xs font-bold text-white dark:bg-white dark:text-navy-900">3</span> Results entered — abnormal values auto-flag red against reference ranges.</li>
                    <li class="flex gap-2.5"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-tealmed-600 text-xs font-bold text-white">4</span> Pathologist verifies — only then does the report reach the doctor and patient.</li>
                </ol>
            </div>
        </div>
    </div>

    <script>
        function labOrderForm() {
            return {
                prices: @json($tests->pluck('price_paisa', 'id')),
                selectedTests: [],
                patientQ: '', patientResults: [], patientId: null, patientLabel: '',
                totalLabel() {
                    const total = this.selectedTests.reduce((sum, id) => sum + (this.prices[id] || 0), 0) / 100;
                    return 'Rs ' + total.toLocaleString('en-PK', { maximumFractionDigits: 2 });
                },
                async searchPatients() {
                    if (this.patientQ.trim().length < 2) { this.patientResults = []; return; }
                    try {
                        const res = await fetch('{{ route('patients.search') }}?q=' + encodeURIComponent(this.patientQ), { headers: { 'Accept': 'application/json' } });
                        const data = await res.json();
                        this.patientResults = data.results || [];
                    } catch (e) { this.patientResults = []; }
                },
                pickPatient(p) { this.patientId = p.id; this.patientLabel = p.full_name + ' · ' + p.mr_number; this.patientResults = []; this.patientQ = this.patientLabel; }
            };
        }
    </script>
</x-app-layout>
