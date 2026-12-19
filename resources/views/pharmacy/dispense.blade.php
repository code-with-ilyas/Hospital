<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('pharmacy.index') }}" class="hover:text-navy-900 dark:hover:text-white">Pharmacy</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Dispense</span>
        </nav>
        <p class="eyebrow">Phase 4A · Pharmacy</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Dispense Medicine</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $sourceLabel }} · FEFO batch is picked automatically · partial dispense keeps the pending quantity in the queue.</p>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    @php
        $medicinesJson = $medicines->map(fn ($m) => [
            'id' => $m->id,
            'label' => $m->displayName(),
            'name' => $m->name,
            'generic' => $m->generic_name,
            'group' => $m->allergy_group,
            'unit' => $m->unit,
            'price_paisa' => $m->sale_price_paisa,
            'stock' => $m->stockQuantity(),
            'batches' => $m->batches->map(fn ($b) => [
                'id' => $b->id,
                'number' => $b->batch_number,
                'expiry' => $b->expiry_date->format('d-m-Y'),
                'qty' => $b->quantity,
                'expired' => $b->isExpired(),
                'status' => $b->status,
                'expiring_soon' => $b->isExpiringSoon(),
                'dispensable' => $b->isDispensable(),
            ])->values(),
        ])->values();
    @endphp

    <div class="grid gap-6 lg:grid-cols-5" x-data="dispenseForm()">
        <div class="space-y-6 lg:col-span-2">
            {{-- Patient + prescription --}}
            <div class="card overflow-hidden">
                <div class="bg-gradient-to-r from-navy-900 via-navy-800 to-tealmed-700 px-5 py-5 text-white">
                    <div class="flex items-center gap-3">
                        <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-white/15 text-lg font-extrabold ring-4 ring-white/20">{{ $patient->initials() }}</span>
                        <div class="min-w-0">
                            <p class="text-[11px] font-bold uppercase tracking-eyebrow text-tealmed-300">{{ $patient->mr_number }} · {{ $sourceLabel }}</p>
                            <h2 class="truncate font-display text-xl font-semibold text-white">{{ $patient->full_name }}</h2>
                            <p class="text-xs text-white/80">{{ $patient->age_label }} · {{ \App\Models\Patient::GENDERS[$patient->gender] ?? $patient->gender }}@if($patient->blood_group) · Blood {{ $patient->blood_group }}@endif</p>
                        </div>
                    </div>
                </div>
                <div class="p-5">
                    @if($patient->allergies)
                        <div class="flex items-start gap-3 rounded-2xl bg-red-50 px-4 py-3 ring-1 ring-red-200 dark:bg-red-950/30 dark:ring-red-900">
                            <x-icon name="siren" class="mt-0.5 h-5 w-5 shrink-0 text-red-600" />
                            <p class="text-sm font-bold text-red-800 dark:text-red-200">ALLERGY ALERT: {{ $patient->allergies }}<span class="block text-xs font-semibold">Check every medicine against this allergy before dispensing.</span></p>
                        </div>
                    @else
                        <p class="rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800 ring-1 ring-emerald-100 dark:bg-emerald-950/30 dark:text-emerald-300">No recorded allergies for this patient.</p>
                    @endif

                    <dl class="mt-5 space-y-3 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Prescribed</dt><dd class="text-right font-bold">{{ $medicineName }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Dose</dt><dd class="text-right font-semibold">{{ $doseLabel ?: '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Doctor</dt><dd class="text-right font-semibold">{{ $doctor?->name ?: '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Prescribed Qty</dt><dd class="font-bold">{{ $prescribed }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Already Dispensed</dt><dd class="font-bold">{{ $prescribed - $pending }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Pending Qty</dt><dd class="font-extrabold text-tealmed-700 dark:text-tealmed-300">{{ $pending }}</dd></div>
                    </dl>
                </div>
            </div>

            {{-- FEFO batches of selected medicine --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Stock Batches — FEFO</h2><div class="teal-rule !mt-2"></div>
                <p class="mt-2 text-xs text-slate-500">Earliest expiry dispenses first. Expired batches are BLOCKED.</p>
                <div class="mt-4 space-y-2">
                    <template x-for="b in selectedBatches()" :key="b.id">
                        <div class="flex flex-wrap items-center gap-2 rounded-2xl px-3.5 py-2.5 ring-1" :class="b.expired && b.status === 'active' ? 'bg-red-50 ring-red-200 dark:bg-red-950/30 dark:ring-red-900' : 'bg-slate-50 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800'">
                            <span class="text-sm font-bold" :class="b.expired && b.status === 'active' ? 'text-red-700 dark:text-red-300' : ''" x-text="b.number"></span>
                            <span class="text-xs text-slate-500" x-text="'Exp ' + b.expiry + ' · ' + b.qty + ' left'"></span>
                            <span x-show="b.expired && b.status === 'active'" class="badge bg-red-600 text-white ring-red-600">⛔ BLOCKED — Expired</span>
                            <span x-show="b.dispensable && isFefo(b)" class="badge bg-tealmed-50 text-tealmed-700 ring-1 ring-tealmed-100">FEFO — Dispense First</span>
                            <span x-show="b.dispensable && b.expiring_soon" class="badge bg-amber-50 text-amber-700 ring-1 ring-amber-100">Expiry Soon</span>
                            <span x-show="b.status !== 'active'" class="badge bg-slate-100 text-slate-500 ring-1 ring-slate-200" x-text="b.status"></span>
                        </div>
                    </template>
                    <p x-show="selectedBatches().length === 0" class="text-sm text-slate-500">No batches for this medicine — receive stock first.</p>
                </div>
            </div>
        </div>

        {{-- Dispense form --}}
        <div class="lg:col-span-3">
            <form method="POST" action="{{ $postUrl }}" class="card p-6">
                @csrf
                <h2 class="font-bold text-slate-900 dark:text-white">Dispense</h2><div class="teal-rule !mt-2"></div>

                <div x-show="allergyConflict()" x-cloak class="mt-4 flex items-start gap-3 rounded-2xl bg-red-50 px-4 py-3 ring-1 ring-red-200 dark:bg-red-950/30 dark:ring-red-900">
                    <x-icon name="siren" class="mt-0.5 h-5 w-5 shrink-0 text-red-600" />
                    <p class="text-sm font-bold text-red-800 dark:text-red-200">ALLERGY WARNING: the selected medicine matches this patient's allergy (<span x-text="allergyText"></span>).<span class="block text-xs font-semibold">Confirm with the doctor. To proceed, enter the override reason below — it is saved in the audit log.</span></p>
                </div>

                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="hms-label">Medicine *</label>
                        <select name="medicine_id" required x-model.number="medicineId" class="hms-input">
                            <option value="">Select medicine…</option>
                            @foreach($medicines as $m)
                                <option value="{{ $m->id }}" @selected(old('medicine_id', $selectedMedicine?->id) == $m->id)>{{ $m->displayName() }} — {{ $m->salePriceLabel() }} · {{ $m->stockQuantity() }} in stock</option>
                            @endforeach
                        </select>
                        @unless($selectedMedicine)<p class="mt-1 text-xs font-semibold text-amber-600">The prescribed name did not match the catalog — pick the correct medicine.</p>@endunless
                    </div>
                    <div>
                        <label class="hms-label">Quantity to Dispense *</label>
                        <input name="quantity" required type="number" min="1" x-model.number="quantity" class="hms-input">
                        <p class="mt-1 text-xs text-slate-400">Pending: {{ $pending }}. A smaller quantity = partial dispense (rest stays pending).</p>
                    </div>
                    <div>
                        <label class="hms-label">Batch (blank = FEFO auto)</label>
                        <select name="batch_id" x-model="batchId" class="hms-input">
                            <option value="">FEFO — earliest expiry first</option>
                            <template x-for="b in selectedBatches()" :key="b.id">
                                <option :value="b.id" :disabled="!b.dispensable" x-text="b.number + ' · Exp ' + b.expiry + ' · ' + b.qty + ' left' + (b.expired ? ' · BLOCKED (expired)' : '')"></option>
                            </template>
                        </select>
                    </div>
                    <div class="sm:col-span-2" x-show="allergyConflict()" x-cloak>
                        <label class="hms-label">Allergy Override Reason *</label>
                        <input name="allergy_override_reason" value="{{ old('allergy_override_reason') }}" class="hms-input" placeholder="e.g. Confirmed with Dr. … on phone — benefits outweigh risk">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="hms-label">Notes</label>
                        <input name="notes" value="{{ old('notes') }}" class="hms-input" placeholder="Optional note">
                    </div>
                </div>

                <div class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-navy-50 px-4 py-3 ring-1 ring-navy-100 dark:bg-navy-800/60 dark:ring-navy-700">
                    <p class="text-sm"><span class="font-semibold">Stock after dispense:</span> <span x-text="stockAfter()"></span> <span x-text="selected()?.unit || ''"></span></p>
                    <p class="text-sm"><span class="font-semibold">Bill amount:</span> <span class="font-extrabold text-navy-900 dark:text-white" x-text="billLabel()"></span> <span class="text-xs text-slate-400">(recorded for Phase 5 billing)</span></p>
                </div>
                <p x-show="quantity > availableStock()" x-cloak class="mt-3 rounded-2xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-800 ring-1 ring-red-100 dark:bg-red-950/30 dark:text-red-300">Not enough dispensable stock — expired batches cannot be used. Reduce the quantity for a partial dispense, or receive more stock.</p>

                <div class="mt-6 flex flex-wrap gap-2">
                    <button class="btn-teal flex-1 justify-center sm:flex-none sm:px-8"><x-icon name="pill" class="h-4 w-4" /> Dispense Medicine</button>
                    <a href="{{ route('pharmacy.index') }}" class="btn-ghost">Back to Queue</a>
                </div>
            </form>

            @php $history = $item?->dispensations ?? $order?->dispensations ?? collect(); @endphp
            @if($history->isNotEmpty())
                <div class="card mt-6 p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Dispensing History</h2><div class="teal-rule !mt-2"></div>
                    <div class="mt-4 space-y-2 text-sm">
                        @foreach($history as $d)
                            <div class="flex flex-wrap items-center gap-2 rounded-2xl bg-slate-50 px-3.5 py-2.5 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                                <span class="font-semibold">{{ $d->medicine->displayName() }} × {{ $d->quantity }}</span>
                                <span class="text-xs text-slate-500">Batch {{ $d->batch->batch_number }} · {{ $d->dispensed_at->format('d-m-Y g:i A') }} · {{ $d->dispenser?->name }}</span>
                                <span class="ml-auto font-semibold">{{ $d->totalLabel() }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    <script>
        function dispenseForm() {
            return {
                medicines: @json($medicinesJson),
                medicineId: {{ old('medicine_id', $selectedMedicine?->id ?? 'null') }},
                quantity: {{ old('quantity', $pending) }},
                batchId: '',
                allergyText: @json($patient->allergies ?? ''),
                selected() { return this.medicines.find(m => m.id === this.medicineId) || null; },
                selectedBatches() { return this.selected()?.batches || []; },
                isFefo(b) { const first = this.selectedBatches().find(x => x.dispensable); return first && first.id === b.id; },
                availableStock() {
                    if (this.batchId) { const b = this.selectedBatches().find(x => x.id == this.batchId); return b && b.dispensable ? b.qty : 0; }
                    return this.selected()?.stock || 0;
                },
                stockAfter() { return Math.max(0, this.availableStock() - (this.quantity || 0)); },
                billLabel() { const p = (this.selected()?.price_paisa || 0) * (this.quantity || 0) / 100; return 'Rs ' + p.toLocaleString('en-PK', { maximumFractionDigits: 2 }); },
                allergyConflict() {
                    const m = this.selected(); if (!m || !this.allergyText) return false;
                    const a = this.allergyText.toLowerCase();
                    const groups = { penicillin: ['penicillin','amoxicillin','ampicillin','augmentin'], cephalosporin: ['cephalosporin','cefixime','ceftriaxone'], sulfa: ['sulfa','sulfamethoxazole'], nsaid: ['nsaid','ibuprofen','diclofenac','aspirin'] };
                    if (m.group && a.includes(m.group)) return true;
                    if (m.group === 'cephalosporin' && a.includes('penicillin')) return true;
                    const text = ((m.name || '') + ' ' + (m.generic || '')).toLowerCase();
                    for (const [g, members] of Object.entries(groups)) {
                        if ((a.includes(g) || members.some(x => a.includes(x))) && members.some(x => text.includes(x))) return true;
                    }
                    return a.split(/[,;]/).some(t => t.trim().length >= 4 && text.includes(t.trim()));
                }
            };
        }
    </script>
</x-app-layout>
