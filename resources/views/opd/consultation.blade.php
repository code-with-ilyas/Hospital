<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('opd.index') }}" class="hover:text-navy-900 dark:hover:text-white">OPD</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Token {{ $visit->token }}</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Consultation · {{ $visit->visit_date->format('d-m-Y') }}</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $visit->patient->full_name }}</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Token {{ $visit->token }} · {{ $visit->doctor->name }} ({{ $visit->doctor->department?->name }}) · {{ $visit->statusLabel() }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('ipd.create')
                    @if($visit->admission)
                        <a href="{{ route('admissions.show', $visit->admission) }}" class="btn-teal"><x-icon name="bed-double" class="h-4 w-4" /> View IPD Admission</a>
                    @elseif($visit->status !== 'cancelled')
                        <a href="{{ route('admissions.create', ['opd_visit_id' => $visit->id]) }}" class="btn-teal"><x-icon name="bed-double" class="h-4 w-4" /> Admit Patient (IPD)</a>
                    @endif
                @endcan
                @if($visit->prescription)
                    <a href="{{ route('opd.prescription.print', $visit) }}" target="_blank" class="btn-ghost"><x-icon name="printer" class="h-4 w-4" /> Prescription</a>
                    <a href="{{ route('opd.prescription.pdf', $visit) }}" class="btn-ghost"><x-icon name="download" class="h-4 w-4" /> PDF</a>
                @endif
                @if($visit->bill)
                    <a href="{{ route('opd.receipt', $visit) }}" target="_blank" class="btn-ghost"><x-icon name="receipt" class="h-4 w-4" /> Receipt</a>
                @endif
                <a href="{{ route('opd.index', ['doctor_id' => $visit->doctor_id]) }}" class="btn-ghost"><x-icon name="arrow-left" class="h-4 w-4" /> Back to Queue</a>
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    {{-- Patient summary --}}
    <div class="card overflow-hidden">
        <div class="bg-gradient-to-r from-navy-900 via-navy-800 to-tealmed-700 px-6 py-5 text-white">
            <div class="flex flex-wrap items-center gap-4">
                <span class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-white/15 text-xl font-extrabold ring-4 ring-white/20">{{ $visit->patient->initials() }}</span>
                <div class="min-w-0 flex-1">
                    <p class="text-[11px] font-bold uppercase tracking-eyebrow text-tealmed-300">{{ $visit->patient->mr_number }} · Token {{ $visit->token }}</p>
                    <p class="font-display text-2xl font-semibold">{{ $visit->patient->full_name }}</p>
                    <div class="mt-2 flex flex-wrap gap-2 text-xs font-semibold">
                        <span class="rounded-full bg-white/15 px-3 py-1">{{ $visit->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$visit->patient->gender] ?? $visit->patient->gender }}</span>
                        @if($visit->patient->blood_group)<span class="rounded-full bg-red-500/90 px-3 py-1">Blood {{ $visit->patient->blood_group }}</span>@endif
                        <span class="rounded-full bg-white/15 px-3 py-1">{{ $visit->patient->phone }}</span>
                        <span class="rounded-full bg-white/15 px-3 py-1">Checked in {{ $visit->checked_in_at?->format('g:i A') }}</span>
                    </div>
                </div>
                <a href="{{ route('patients.show', $visit->patient) }}" class="inline-flex items-center gap-2 rounded-full bg-white px-4 py-2.5 text-sm font-semibold text-navy-900 hover:bg-navy-50">Full Profile</a>
            </div>
        </div>
        @if($visit->patient->allergies)
            <div class="flex items-start gap-3 bg-red-50 px-6 py-3 text-sm font-semibold text-red-800 dark:bg-red-950/40 dark:text-red-300">
                <x-icon name="siren" class="mt-0.5 h-5 w-5 shrink-0" />
                <span>ALLERGY ALERT: {{ $visit->patient->allergies }} — check before prescribing.</span>
            </div>
        @endif
        @if($visit->patient->existing_diseases || $visit->patient->medical_history)
            <div class="grid gap-4 px-6 py-4 text-sm sm:grid-cols-2">
                @if($visit->patient->existing_diseases)<div><p class="text-xs font-bold uppercase tracking-wide text-slate-400">Existing Diseases</p><p class="mt-1 font-medium">{{ $visit->patient->existing_diseases }}</p></div>@endif
                @if($visit->patient->medical_history)<div><p class="text-xs font-bold uppercase tracking-wide text-slate-400">Medical History</p><p class="mt-1 font-medium">{{ $visit->patient->medical_history }}</p></div>@endif
            </div>
        @endif
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Vitals (nurse + doctor) --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Vitals</h2><div class="teal-rule !mt-2"></div>
                <form method="POST" action="{{ route('opd.vitals', $visit) }}" class="mt-4">
                    @csrf
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div><label class="hms-label">BP Systolic</label><input name="bp_systolic" type="number" value="{{ old('bp_systolic', $visit->bp_systolic) }}" class="hms-input" placeholder="120"></div>
                        <div><label class="hms-label">BP Diastolic</label><input name="bp_diastolic" type="number" value="{{ old('bp_diastolic', $visit->bp_diastolic) }}" class="hms-input" placeholder="80"></div>
                        <div><label class="hms-label">Temperature °F</label><input name="temperature" type="number" step="0.1" value="{{ old('temperature', $visit->temperature) }}" class="hms-input" placeholder="98.6"></div>
                        <div><label class="hms-label">Pulse /min</label><input name="pulse" type="number" value="{{ old('pulse', $visit->pulse) }}" class="hms-input" placeholder="72"></div>
                        <div><label class="hms-label">Weight kg</label><input name="weight" type="number" step="0.01" value="{{ old('weight', $visit->weight) }}" class="hms-input" placeholder="70"></div>
                        <div><label class="hms-label">Height cm</label><input name="height" type="number" step="0.01" value="{{ old('height', $visit->height) }}" class="hms-input" placeholder="170"></div>
                        <div><label class="hms-label">SpO2 %</label><input name="spo2" type="number" value="{{ old('spo2', $visit->spo2) }}" class="hms-input" placeholder="98"></div>
                        <div><label class="hms-label">Resp. Rate /min</label><input name="respiratory_rate" type="number" value="{{ old('respiratory_rate', $visit->respiratory_rate) }}" class="hms-input" placeholder="16"></div>
                    </div>
                    <div class="mt-3"><label class="hms-label">Chief complaint</label><input name="chief_complaint" value="{{ old('chief_complaint', $visit->chief_complaint) }}" class="hms-input" placeholder="Main reason for visit"></div>
                    @can('opd.update')<button class="btn-teal mt-4">Save Vitals</button>@endcan
                </form>
            </div>

            {{-- Consultation --}}
            @if($canConsult && in_array($visit->status, ['waiting','in_consultation']))
                <form method="POST" action="{{ route('opd.consultation.save', $visit) }}" class="card p-6" x-data="consultForm()">
                    @csrf
                    <h2 class="font-bold text-slate-900 dark:text-white">Consultation</h2><div class="teal-rule !mt-2"></div>
                    <div class="mt-4 grid gap-4">
                        <div><label class="hms-label">Symptoms</label><textarea name="symptoms" rows="2" class="hms-input" placeholder="Symptoms reported by the patient…">{{ old('symptoms', $visit->symptoms) }}</textarea></div>
                        <div><label class="hms-label">Diagnosis</label><textarea name="diagnosis" rows="2" class="hms-input" placeholder="Clinical diagnosis…">{{ old('diagnosis', $visit->diagnosis) }}</textarea></div>
                        <div><label class="hms-label">Clinical notes / advice</label><textarea name="clinical_notes" rows="3" class="hms-input" placeholder="Examination findings, advice, diet, rest…">{{ old('clinical_notes', $visit->clinical_notes) }}</textarea></div>
                    </div>

                    <h3 class="mt-8 font-bold text-slate-900 dark:text-white">Prescription</h3><div class="teal-rule !mt-2"></div>
                    <div class="mt-4 space-y-3">
                        <template x-for="(row, i) in medicines" :key="i">
                            <div class="rounded-2xl bg-slate-50 p-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-6">
                                    <div class="lg:col-span-2"><label class="hms-label">Medicine</label><input :name="`medicines[${i}][medicine_name]`" x-model="row.medicine_name" list="medicine-names" class="hms-input" placeholder="e.g. Paracetamol 500mg"></div>
                                    <div><label class="hms-label">Dosage</label><input :name="`medicines[${i}][dosage]`" x-model="row.dosage" class="hms-input" placeholder="1 tablet"></div>
                                    <div><label class="hms-label">Frequency</label><input :name="`medicines[${i}][frequency]`" x-model="row.frequency" class="hms-input" placeholder="1+0+1"></div>
                                    <div><label class="hms-label">Days</label><input :name="`medicines[${i}][duration_days]`" x-model="row.duration_days" type="number" min="1" class="hms-input" placeholder="5"></div>
                                    <div><label class="hms-label">Qty (pharmacy)</label><input :name="`medicines[${i}][quantity]`" x-model="row.quantity" type="number" min="1" class="hms-input" placeholder="Auto"></div>
                                </div>
                                <div class="mt-2 flex gap-2">
                                    <input :name="`medicines[${i}][instructions]`" x-model="row.instructions" class="hms-input" placeholder="Instructions: after food, at bedtime…">
                                    <button type="button" @click="medicines.splice(i, 1)" class="shrink-0 rounded-xl px-3 text-red-600 ring-1 ring-red-100 hover:bg-red-50 dark:ring-red-900" title="Remove row"><x-icon name="trash-2" class="h-4 w-4" /></button>
                                </div>
                            </div>
                        </template>
                        <button type="button" @click="medicines.push({ medicine_name: '', dosage: '', frequency: '', duration_days: '', quantity: '', instructions: '' })" class="btn-ghost w-full"><x-icon name="plus" class="h-4 w-4" /> Add Medicine</button>
                        <datalist id="medicine-names">@foreach($medicineNames ?? [] as $name)<option value="{{ $name }}">@endforeach</datalist>
                        <p class="text-xs text-slate-400">Medicines matching the pharmacy catalog go straight to the dispensing queue. Qty blank = frequency × days.</p>
                    </div>

                    <h3 class="mt-8 font-bold text-slate-900 dark:text-white">Lab / Radiology Requests</h3><div class="teal-rule !mt-2"></div>
                    <div class="mt-4 space-y-3">
                        <template x-for="(row, i) in requests" :key="i">
                            <div class="flex flex-wrap gap-2">
                                <select :name="`requests[${i}][type]`" x-model="row.type" class="hms-input w-auto"><option value="lab">Laboratory</option><option value="radiology">Radiology</option></select>
                                <input :name="`requests[${i}][test_name]`" x-model="row.test_name" list="lab-test-names" class="hms-input min-w-[180px] flex-1" placeholder="Test name: CBC, Chest X-Ray…">
                                <input :name="`requests[${i}][notes]`" x-model="row.notes" class="hms-input min-w-[140px] flex-1" placeholder="Notes (optional)">
                                <button type="button" @click="requests.splice(i, 1)" class="shrink-0 rounded-xl px-3 text-red-600 ring-1 ring-red-100 hover:bg-red-50 dark:ring-red-900" title="Remove"><x-icon name="trash-2" class="h-4 w-4" /></button>
                            </div>
                        </template>
                        <button type="button" @click="requests.push({ type: 'lab', test_name: '', notes: '' })" class="btn-ghost w-full"><x-icon name="plus" class="h-4 w-4" /> Add Test Request</button>
                        <datalist id="lab-test-names">@foreach($labTestNames ?? [] as $name)<option value="{{ $name }}">@endforeach @foreach($radInvestigationNames ?? [] as $name)<option value="{{ $name }}">@endforeach</datalist>
                        <p class="text-xs text-slate-400">Lab tests and radiology investigations matching the catalog become orders/studies immediately. Results appear here after Pathologist / Radiologist verification.</p>
                    </div>

                    <div class="mt-6 max-w-xs">
                        <label class="hms-label">Follow-up date (optional)</label>
                        <input type="date" name="follow_up_date" min="{{ now()->addDay()->toDateString() }}" value="{{ old('follow_up_date', $visit->follow_up_date?->toDateString()) }}" class="hms-input">
                        <p class="mt-1 text-xs text-slate-400">A follow-up appointment is booked automatically in the first free slot.</p>
                    </div>

                    <button class="btn-primary mt-6"><x-icon name="check" class="h-4 w-4" /> Save Consultation</button>
                </form>
            @else
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Consultation Notes</h2><div class="teal-rule !mt-2"></div>
                    <dl class="mt-4 space-y-4 text-sm">
                        <div><dt class="font-semibold text-navy-900 dark:text-slate-200">Symptoms</dt><dd class="mt-1 text-slate-600 dark:text-slate-300">{{ $visit->symptoms ?: '—' }}</dd></div>
                        <div><dt class="font-semibold text-navy-900 dark:text-slate-200">Diagnosis</dt><dd class="mt-1 text-slate-600 dark:text-slate-300">{{ $visit->diagnosis ?: '—' }}</dd></div>
                        <div><dt class="font-semibold text-navy-900 dark:text-slate-200">Clinical Notes</dt><dd class="mt-1 whitespace-pre-line text-slate-600 dark:text-slate-300">{{ $visit->clinical_notes ?: '—' }}</dd></div>
                        @if($visit->follow_up_date)<div><dt class="font-semibold text-navy-900 dark:text-slate-200">Follow-up</dt><dd class="mt-1 text-slate-600 dark:text-slate-300">{{ $visit->follow_up_date->format('d-m-Y') }}</dd></div>@endif
                    </dl>
                    @unless($canConsult)<p class="mt-4 rounded-xl bg-navy-50 px-3 py-2 text-xs text-navy-700 dark:bg-navy-800 dark:text-slate-300">Only the assigned doctor can write the consultation. You can record vitals above.</p>@endunless
                </div>
            @endif

            @if($visit->prescription)
                <div class="card p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-bold text-slate-900 dark:text-white">Prescription</h2>
                        <div class="flex gap-2">
                            <a href="{{ route('opd.prescription.print', $visit) }}" target="_blank" class="btn-ghost !px-3 !py-2 text-xs"><x-icon name="printer" class="h-4 w-4" /> Print</a>
                            <a href="{{ route('opd.prescription.pdf', $visit) }}" class="btn-ghost !px-3 !py-2 text-xs"><x-icon name="download" class="h-4 w-4" /> PDF</a>
                        </div>
                    </div>
                    <div class="teal-rule !mt-2"></div>
                    <div class="mt-4 overflow-x-auto"><table class="hms-table">
                        <thead><tr><th>Medicine</th><th>Dosage</th><th>Frequency</th><th>Days</th><th>Pharmacy</th><th>Instructions</th></tr></thead>
                        <tbody>
                            @foreach($visit->prescription->items as $item)
                                <tr><td class="font-semibold">{{ $item->medicine_name }}</td><td>{{ $item->dosage ?: '—' }}</td><td>{{ $item->frequency ?: '—' }}</td><td>{{ $item->duration_days ?: '—' }}</td>
                                <td><span class="badge ring-1 {{ $item->dispense_status === 'dispensed' ? 'bg-emerald-50 text-emerald-700 ring-emerald-100' : ($item->dispense_status === 'partial' ? 'bg-amber-50 text-amber-700 ring-amber-100' : 'bg-slate-100 text-slate-500 ring-slate-200') }}">{{ $item->dispenseStatusLabel() }}@if($item->dispense_status === 'partial') ({{ $item->dispensed_quantity }}/{{ $item->prescribedQuantity() }})@endif</span></td>
                                <td>{{ $item->instructions ?: '—' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table></div>
                </div>
            @endif

            @if($visit->requests->isNotEmpty())
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Test Requests</h2><div class="teal-rule !mt-2"></div>
                    <div class="mt-4 space-y-2">
                        @foreach($visit->requests as $req)
                            <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon :name="$req->type === 'lab' ? 'flask-conical' : 'scan'" class="h-5 w-5" /></span>
                                <div class="min-w-0 flex-1"><p class="truncate text-sm font-semibold">{{ $req->test_name }}</p><p class="text-xs text-slate-500">{{ \App\Models\OpdRequest::TYPES[$req->type] ?? $req->type }}@if($req->notes) · {{ $req->notes }}@endif</p></div>
                                <span class="badge bg-amber-50 text-amber-700 ring-1 ring-amber-100">{{ ucfirst($req->status) }}</span>
                                @if($req->lab_order_id)<a href="{{ route('lab.orders.show', $req->lab_order_id) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Lab Order</a>@endif
                                @if($req->radiology_study_id)<a href="{{ route('radiology.studies.show', $req->radiology_study_id) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Study</a>@endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Phase 4A: verified lab results (unverified never shown to doctors) --}}
            @if(($verifiedLabItems ?? collect())->isNotEmpty())
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Verified Lab Results</h2><div class="teal-rule !mt-2"></div>
                    <p class="mt-2 text-xs text-slate-500">Only Pathologist-verified reports appear here.</p>
                    <div class="mt-4 space-y-3">
                        @foreach($verifiedLabItems as $labItem)
                            <div class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-bold text-slate-900 dark:text-white">{{ $labItem->test->name }}</p>
                                    <span class="badge bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100">Verified {{ $labItem->verified_at->format('d-m-Y g:i A') }}</span>
                                    @if($labItem->has_critical)<span class="badge bg-red-600 text-white ring-red-600">CRITICAL</span>@endif
                                    <a href="{{ route('lab.orders.report', $labItem->order) }}" target="_blank" class="ml-auto btn-ghost !px-3 !py-1.5 text-xs"><x-icon name="printer" class="h-3.5 w-3.5" /> Report</a>
                                </div>
                                <div class="mt-2 flex flex-wrap gap-1.5">
                                    @foreach($labItem->results as $result)
                                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold ring-1 {{ $result->flagBadgeClasses() }}">{{ $result->parameter_name }}: {{ $result->value }}{{ $result->unit ? ' '.$result->unit : '' }}@if($result->isAbnormal()) {{ $result->flagLabel() }}@endif</span>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Phase 4B: verified radiology reports (unverified never shown to doctors) --}}
            @if(($verifiedRadStudies ?? collect())->isNotEmpty())
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Verified Radiology Reports</h2><div class="teal-rule !mt-2"></div>
                    <p class="mt-2 text-xs text-slate-500">Only Radiologist-verified reports and images appear here.</p>
                    <div class="mt-4 space-y-3">
                        @foreach($verifiedRadStudies as $radStudy)
                            <div class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-bold text-slate-900 dark:text-white">{{ $radStudy->investigation->name }}</p>
                                    <span class="badge bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100">Verified {{ $radStudy->report->verified_at->format('d-m-Y g:i A') }}</span>
                                    @if($radStudy->report->is_critical)<span class="badge bg-red-600 text-white ring-red-600">CRITICAL</span>@endif
                                    <a href="{{ route('radiology.studies.report', $radStudy) }}" target="_blank" class="ml-auto btn-ghost !px-3 !py-1.5 text-xs"><x-icon name="printer" class="h-3.5 w-3.5" /> Report</a>
                                    <a href="{{ route('radiology.studies.show', $radStudy) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Images</a>
                                </div>
                                <p class="mt-2 text-sm"><span class="font-semibold">Impression:</span> {{ $radStudy->report->impression }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="space-y-6">
            {{-- Visit actions + billing --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Visit</h2><div class="teal-rule !mt-2"></div>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Token</dt><dd class="font-extrabold text-navy-900 dark:text-white">{{ $visit->token }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Source</dt><dd class="font-semibold">{{ \App\Models\OpdVisit::SOURCES[$visit->source] ?? $visit->source }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Status</dt><dd class="font-semibold">{{ $visit->statusLabel() }}</dd></div>
                    @if($visit->appointment)<div class="flex justify-between"><dt class="text-slate-500">Appointment</dt><dd class="font-semibold">{{ $visit->appointment->date->format('d-m-Y') }} {{ $visit->appointment->slotLabel() }}</dd></div>@endif
                </dl>
                @if($canConsult && in_array($visit->status, ['waiting','in_consultation']))
                    <form method="POST" action="{{ route('opd.complete', $visit) }}" class="mt-4" onsubmit="return confirm('Complete this visit? The OPD bill will be generated.')">@csrf<button class="btn-teal w-full"><x-icon name="check" class="h-4 w-4" /> Complete Visit &amp; Generate Bill</button></form>
                @endif
                @if(in_array($visit->status, ['waiting','in_consultation']))
                    @can('opd.update')
                        <form method="POST" action="{{ route('opd.cancel', $visit) }}" class="mt-2" onsubmit="return confirm('Cancel this visit?')">@csrf<button class="w-full rounded-full border border-red-200 px-4 py-2.5 text-sm font-semibold text-red-600 hover:bg-red-50 dark:border-red-900 dark:hover:bg-red-950/40">Cancel Visit</button></form>
                    @endcan
                @endif
            </div>

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">OPD Bill</h2><div class="teal-rule !mt-2"></div>
                @if($visit->bill)
                    <dl class="mt-4 space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">Consultation fee</dt><dd class="font-semibold">Rs {{ number_format($visit->bill->consultation_fee) }}</dd></div>
                        @if($visit->bill->services_total > 0)<div class="flex justify-between"><dt class="text-slate-500">Services</dt><dd class="font-semibold">Rs {{ number_format($visit->bill->services_total) }}</dd></div>@endif
                        @if($visit->bill->discount > 0)<div class="flex justify-between"><dt class="text-slate-500">Discount</dt><dd class="font-semibold text-emerald-600">− Rs {{ number_format($visit->bill->discount) }}</dd></div>@endif
                        <div class="flex justify-between border-t border-slate-200 pt-2 dark:border-navy-800"><dt class="font-bold">Total</dt><dd class="font-extrabold text-navy-900 dark:text-white">Rs {{ number_format($visit->bill->total) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Paid</dt><dd class="font-semibold text-emerald-600">Rs {{ number_format($visit->bill->paid) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Balance</dt><dd class="font-semibold {{ $visit->bill->balance() > 0 ? 'text-red-600' : 'text-emerald-600' }}">Rs {{ number_format($visit->bill->balance()) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Status</dt><dd><span class="badge ring-1 {{ $visit->bill->status === 'paid' ? 'bg-emerald-50 text-emerald-700 ring-emerald-100' : ($visit->bill->status === 'partial' ? 'bg-amber-50 text-amber-700 ring-amber-100' : 'bg-red-50 text-red-700 ring-red-100') }}">{{ ucfirst($visit->bill->status) }}</span></dd></div>
                    </dl>
                    @if($visit->bill->balance() > 0)
                        @canany(['opd.update', 'billing.update'])
                            <form method="POST" action="{{ route('opd.payment', $visit) }}" class="mt-4 space-y-2">
                                @csrf
                                <div class="grid grid-cols-2 gap-2">
                                    <div><label class="hms-label">Amount</label><input name="amount" type="number" step="0.01" min="0.01" value="{{ $visit->bill->balance() }}" required class="hms-input"></div>
                                    <div><label class="hms-label">Method</label><select name="payment_method" class="hms-input"><option value="cash">Cash</option><option value="card">Card</option><option value="bank">Bank Transfer</option></select></div>
                                </div>
                                <div><label class="hms-label">Discount (optional)</label><input name="discount" type="number" step="0.01" min="0" value="{{ $visit->bill->discount }}" class="hms-input"></div>
                                <button class="btn-primary w-full">Collect Payment</button>
                            </form>
                        @endcanany
                    @endif
                    <a href="{{ route('opd.receipt', $visit) }}" target="_blank" class="btn-ghost mt-3 w-full"><x-icon name="receipt" class="h-4 w-4" /> Print Receipt</a>
                @else
                    <p class="mt-3 rounded-2xl border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500 dark:border-navy-700">The bill is generated automatically when the visit is completed.</p>
                @endif
            </div>

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Previous Visits</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-2">
                    @forelse($history as $past)
                        <a href="{{ route('opd.consultation', $past) }}" class="block rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 transition hover:bg-navy-50 dark:bg-navy-800/60 dark:ring-navy-800 dark:hover:bg-navy-800">
                            <p class="text-sm font-semibold">{{ $past->visit_date->format('d-m-Y') }} · {{ $past->doctor->name }}</p>
                            <p class="truncate text-xs text-slate-500">{{ $past->diagnosis ?: 'No diagnosis recorded' }}</p>
                        </a>
                    @empty
                        <p class="text-sm text-slate-500">No previous completed visits.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    @php
        $defaultMedicines = old('medicines', [['medicine_name' => '', 'dosage' => '', 'frequency' => '', 'duration_days' => '', 'instructions' => '']]);
        $defaultRequests = old('requests', []);
    @endphp
    <script>
        function consultForm() {
            return {
                medicines: @json($defaultMedicines),
                requests: @json($defaultRequests),
            }
        }
    </script>
</x-app-layout>
