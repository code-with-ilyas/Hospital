<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('pharmacy.index') }}" class="hover:text-navy-900 dark:hover:text-white">Pharmacy</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Walk-in Sale</span>
        </nav>
        <p class="eyebrow">Phase 4A · Pharmacy</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Walk-in Counter Sale</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Counter sale without a prescription. Linking a registered patient is optional — when linked, the allergy check runs automatically.</p>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    @php
        $medicinesJson = $medicines->map(fn ($m) => [
            'id' => $m->id, 'label' => $m->displayName(), 'name' => $m->name, 'generic' => $m->generic_name,
            'group' => $m->allergy_group, 'unit' => $m->unit, 'price_paisa' => $m->sale_price_paisa, 'stock' => $m->stockQuantity(),
        ])->values();
    @endphp

    <div class="grid gap-6 lg:grid-cols-5" x-data="walkInForm()">
        <div class="lg:col-span-3">
            <form method="POST" action="{{ route('pharmacy.walkIn.store') }}" class="card p-6">
                @csrf
                <h2 class="font-bold text-slate-900 dark:text-white">Counter Sale</h2><div class="teal-rule !mt-2"></div>

                <div class="mt-5 space-y-4">
                    <div>
                        <label class="hms-label">Registered Patient (optional)</label>
                        <div class="relative">
                            <input x-model="patientQ" @input.debounce.300ms="searchPatients()" autocomplete="off" class="hms-input" placeholder="Search name, MR number, phone…">
                            <div x-show="patientResults.length > 0" x-cloak class="absolute inset-x-0 top-full z-30 mt-2 overflow-hidden rounded-2xl border border-navy-200/80 bg-white shadow-lift dark:border-navy-800 dark:bg-navy-900">
                                <template x-for="p in patientResults" :key="p.id">
                                    <button type="button" @click="pickPatient(p)" class="block w-full px-4 py-2.5 text-left text-sm hover:bg-navy-50 dark:hover:bg-navy-800">
                                        <span class="font-semibold" x-text="p.label"></span>
                                        <span x-show="p.allergies" class="block text-xs font-bold text-red-600" x-text="'ALLERGY: ' + p.allergies"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                        <input type="hidden" name="patient_id" x-model="patientId">
                        <p x-show="patientId" x-cloak class="mt-1 text-xs font-semibold text-tealmed-700">Linked: <span x-text="patientLabel"></span> <button type="button" @click="clearPatient()" class="ml-1 text-red-600 hover:underline">clear</button></p>
                    </div>
                    <div x-show="!patientId">
                        <label class="hms-label">Walk-in Name (optional)</label>
                        <input name="walk_in_name" value="{{ old('walk_in_name') }}" class="hms-input" placeholder="Customer name">
                    </div>

                    <div x-show="allergyConflict()" x-cloak class="flex items-start gap-3 rounded-2xl bg-red-50 px-4 py-3 ring-1 ring-red-200 dark:bg-red-950/30 dark:ring-red-900">
                        <x-icon name="siren" class="mt-0.5 h-5 w-5 shrink-0 text-red-600" />
                        <p class="text-sm font-bold text-red-800 dark:text-red-200">ALLERGY WARNING: this medicine matches the linked patient's allergy (<span x-text="patientAllergies"></span>).<span class="block text-xs font-semibold">Enter the override reason to proceed — it is saved in the audit log.</span></p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label class="hms-label">Medicine *</label>
                            <select name="medicine_id" required x-model.number="medicineId" class="hms-input">
                                <option value="">Select medicine…</option>
                                @foreach($medicines as $m)<option value="{{ $m->id }}" @selected(old('medicine_id') == $m->id)>{{ $m->displayName() }} — {{ $m->salePriceLabel() }} · {{ $m->stockQuantity() }} in stock</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="hms-label">Quantity *</label>
                            <input name="quantity" required type="number" min="1" x-model.number="quantity" class="hms-input">
                        </div>
                        <div>
                            <label class="hms-label">Amount</label>
                            <p class="hms-input flex items-center font-extrabold text-navy-900 dark:text-white" x-text="billLabel()"></p>
                        </div>
                        <div class="sm:col-span-2" x-show="allergyConflict()" x-cloak>
                            <label class="hms-label">Allergy Override Reason *</label>
                            <input name="allergy_override_reason" value="{{ old('allergy_override_reason') }}" class="hms-input" placeholder="Reason confirmed with doctor/patient">
                        </div>
                    </div>

                    <p x-show="quantity > (selected()?.stock || 0)" x-cloak class="rounded-2xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-800 ring-1 ring-red-100 dark:bg-red-950/30 dark:text-red-300">Not enough dispensable stock (expired batches cannot be sold).</p>

                    <div class="flex flex-wrap gap-2">
                        <button class="btn-teal flex-1 justify-center sm:flex-none sm:px-8"><x-icon name="receipt" class="h-4 w-4" /> Complete Sale</button>
                        <a href="{{ route('pharmacy.index') }}" class="btn-ghost">Back to Pharmacy</a>
                    </div>
                </div>
            </form>
        </div>
        <div class="lg:col-span-2">
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">How it works</h2><div class="teal-rule !mt-2"></div>
                <ul class="mt-4 space-y-2.5 text-sm text-slate-600 dark:text-slate-300">
                    <li class="flex gap-2"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-tealmed-600" /> FEFO batch is picked automatically; expired batches are blocked.</li>
                    <li class="flex gap-2"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-tealmed-600" /> Stock decreases transactionally — it can never go negative.</li>
                    <li class="flex gap-2"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-tealmed-600" /> A pharmacy bill is created (amount recorded for Phase 5 billing) with a printable medicine label.</li>
                    <li class="flex gap-2"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-tealmed-600" /> Link a registered patient to run the allergy check and save the sale in their pharmacy history.</li>
                </ul>
            </div>
        </div>
    </div>

    <script>
        function walkInForm() {
            return {
                medicines: @json($medicinesJson),
                medicineId: {{ old('medicine_id', 'null') }},
                quantity: {{ old('quantity', 1) }},
                patientQ: '', patientResults: [], patientId: {{ $patient?->id ?? 'null' }},
                patientLabel: @json($patient ? $patient->full_name.' · '.$patient->mr_number : ''),
                patientAllergies: @json($patient->allergies ?? ''),
                selected() { return this.medicines.find(m => m.id === this.medicineId) || null; },
                billLabel() { const p = (this.selected()?.price_paisa || 0) * (this.quantity || 0) / 100; return 'Rs ' + p.toLocaleString('en-PK', { maximumFractionDigits: 2 }); },
                async searchPatients() {
                    if (this.patientQ.trim().length < 2) { this.patientResults = []; return; }
                    try {
                        const res = await fetch('{{ route('pharmacy.patientSearch') }}?q=' + encodeURIComponent(this.patientQ), { headers: { 'Accept': 'application/json' } });
                        this.patientResults = await res.json();
                    } catch (e) { this.patientResults = []; }
                },
                pickPatient(p) { this.patientId = p.id; this.patientLabel = p.label; this.patientAllergies = p.allergies || ''; this.patientResults = []; this.patientQ = p.label; },
                clearPatient() { this.patientId = null; this.patientLabel = ''; this.patientAllergies = ''; this.patientQ = ''; },
                allergyConflict() {
                    const m = this.selected(); if (!m || !this.patientAllergies) return false;
                    const a = this.patientAllergies.toLowerCase();
                    if (m.group && a.includes(m.group)) return true;
                    if (m.group === 'cephalosporin' && a.includes('penicillin')) return true;
                    const text = ((m.name || '') + ' ' + (m.generic || '')).toLowerCase();
                    return a.split(/[,;]/).some(t => t.trim().length >= 4 && text.includes(t.trim()));
                }
            };
        }
    </script>
</x-app-layout>
