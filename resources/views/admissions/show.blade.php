<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('admissions.index') }}" class="hover:text-navy-900 dark:hover:text-white">Admissions (IPD)</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $admission->admission_number }}</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Patient IPD Detail · {{ $admission->admission_number }}</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $admission->patient->full_name }}</h1><div class="teal-rule !mt-3"></div>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admissions.summary', $admission) }}" target="_blank" class="btn-ghost"><x-icon name="printer" class="h-4 w-4" /> Print Summary</a>
                <a href="{{ route('admissions.summary.pdf', $admission) }}" class="btn-ghost"><x-icon name="download" class="h-4 w-4" /> PDF</a>
                @can('billing.view')<a href="{{ route('billing.create', ['patient_id' => $admission->patient_id, 'admission_id' => $admission->id]) }}" class="btn-ghost"><x-icon name="receipt" class="h-4 w-4" /> Billing</a>@endcan
                @if($admission->isActive())
                    @can('ipd.transfer')<a href="{{ route('admissions.transfer.form', $admission) }}" class="btn-ghost"><x-icon name="arrow-right-left" class="h-4 w-4" /> Transfer Bed</a>@endcan
                    @if($canDischarge)<a href="{{ route('admissions.discharge.form', $admission) }}" class="inline-flex items-center gap-2 rounded-full bg-red-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-red-500"><x-icon name="log-out" class="h-4 w-4" /> Discharge Patient</a>@endif
                @endif
                <a href="{{ route('admissions.index') }}" class="btn-ghost"><x-icon name="arrow-left" class="h-4 w-4" /> Admissions</a>
            </div>
        </div>
    </x-slot>

    {{-- Hero card (preview Screen 4) --}}
    <div class="card overflow-hidden">
        <div class="bg-gradient-to-r from-navy-900 via-navy-800 to-tealmed-700 px-6 py-6 text-white">
            <div class="flex flex-wrap items-center gap-5">
                @if($admission->patient->photoUrl())
                    <img src="{{ $admission->patient->photoUrl() }}" class="h-20 w-20 rounded-3xl object-cover ring-4 ring-white/25" alt="">
                @else
                    <span class="flex h-20 w-20 items-center justify-center rounded-3xl bg-white/15 text-2xl font-extrabold ring-4 ring-white/20">{{ $admission->patient->initials() }}</span>
                @endif
                <div class="min-w-0 flex-1">
                    <p class="text-[11px] font-bold uppercase tracking-eyebrow text-tealmed-300">{{ $admission->patient->mr_number }} · {{ $admission->admission_number }}</p>
                    <h2 class="mt-1 font-display text-3xl font-semibold text-white">{{ $admission->patient->full_name }}</h2>
                    <div class="mt-3 flex flex-wrap gap-2 text-xs font-semibold">
                        <span class="rounded-full bg-white/15 px-3 py-1">{{ $admission->ward->name }} · Bed {{ $admission->bed?->bed_number }}</span>
                        <span class="rounded-full bg-white/15 px-3 py-1">Day {{ $admission->dayOfStay() }} of stay</span>
                        <span class="rounded-full bg-white/15 px-3 py-1">{{ $admission->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$admission->patient->gender] ?? $admission->patient->gender }}</span>
                        @if($admission->patient->blood_group)<span class="rounded-full bg-red-500/90 px-3 py-1">Blood {{ $admission->patient->blood_group }}</span>@endif
                        <span class="rounded-full bg-white px-3 py-1 text-navy-900">{{ $admission->statusLabel() }}</span>
                    </div>
                </div>
                <a href="{{ route('patients.show', $admission->patient) }}" class="inline-flex items-center gap-2 rounded-full bg-white px-4 py-2.5 text-sm font-semibold text-navy-900 transition hover:bg-navy-50">Full Patient Profile</a>
            </div>
        </div>
        @if($admission->patient->allergies)
            <div class="flex items-start gap-3 bg-red-50 px-6 py-3 text-sm font-semibold text-red-800 dark:bg-red-950/40 dark:text-red-300">
                <x-icon name="siren" class="mt-0.5 h-5 w-5 shrink-0" />
                <span>ALLERGY ALERT: {{ $admission->patient->allergies }} — check before giving any medicine.</span>
            </div>
        @endif
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Admission summary --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Admission Summary</h2><div class="teal-rule !mt-2"></div>
                <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Admitting Doctor</dt><dd class="mt-0.5 font-semibold">{{ $admission->doctor->name }}<span class="block text-xs font-normal text-slate-500">{{ $admission->department?->name ?? $admission->doctor->department?->name }}</span></dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Admitted</dt><dd class="mt-0.5 font-semibold">{{ $admission->admitted_at->format('d-m-Y') }} · {{ $admission->admitted_at->format('g:i A') }}<span class="block text-xs font-normal text-slate-500">Day {{ $admission->dayOfStay() }} of stay</span></dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Admission Type / Source</dt><dd class="mt-0.5 font-semibold">{{ \App\Models\Admission::TYPES[$admission->admission_type] ?? $admission->admission_type }} · {{ \App\Models\Admission::SOURCES[$admission->source] ?? $admission->source }}@if($admission->opdVisit)<span class="block text-xs font-normal text-slate-500">OPD Token {{ $admission->opdVisit->token }}</span>@endif @if($admission->emergencyVisit)<span class="block text-xs font-normal text-slate-500">Emergency <a href="{{ route('emergency.show', $admission->emergencyVisit) }}" class="font-semibold text-tealmed-700 hover:underline">{{ $admission->emergencyVisit->visit_number }}</a> · {{ $admission->emergencyVisit->triageLabel() }}</span>@endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Ward / Bed</dt><dd class="mt-0.5 font-semibold">{{ $admission->ward->name }} · Bed {{ $admission->bed?->bed_number }}<span class="block text-xs font-normal text-slate-500">{{ $admission->bed?->typeLabel() }} · PKR {{ number_format($admission->bed?->effectiveDailyCharge() ?? 0) }}/day (billed through Billing)</span></dd></div>
                    <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Diagnosis</dt><dd class="mt-0.5 font-medium">{{ $admission->diagnosis ?: '—' }}</dd></div>
                    @if($admission->reason)<div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Reason for Admission</dt><dd class="mt-0.5 font-medium">{{ $admission->reason }}</dd></div>@endif
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Attendant</dt><dd class="mt-0.5 font-semibold">{{ $admission->attendant_name ?: '—' }}@if($admission->attendant_relation) ({{ $admission->attendant_relation }})@endif<span class="block text-xs font-normal text-slate-500">{{ $admission->attendant_phone }}</span></dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Expected Discharge</dt><dd class="mt-0.5 font-semibold">{{ $admission->expected_discharge_at?->format('d-m-Y') ?: '—' }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Deposit Recorded</dt><dd class="mt-0.5 font-semibold">PKR {{ number_format($admission->deposit_amount) }}@if($admission->deposit_method) · {{ ucfirst($admission->deposit_method) }}@endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Admitted By</dt><dd class="mt-0.5 font-semibold">{{ $admission->creator?->name ?: '—' }}</dd></div>
                </dl>

                @if($admission->isActive())
                    @can('ipd.update')
                        <form method="POST" action="{{ route('admissions.status', $admission) }}" class="mt-6 flex flex-wrap items-end gap-2 border-t border-slate-100 pt-5 dark:border-navy-800">
                            @csrf
                            <div>
                                <label class="hms-label">Update status</label>
                                <select name="status" class="hms-input w-auto">
                                    @foreach(\App\Models\Admission::ACTIVE_STATUSES as $value)<option value="{{ $value }}" @selected($admission->status === $value)>{{ \App\Models\Admission::STATUSES[$value] }}</option>@endforeach
                                </select>
                            </div>
                            <button class="btn-teal">Save Status</button>
                        </form>
                    @endcan
                @else
                    <div class="mt-6 rounded-2xl bg-tealmed-50 px-4 py-4 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:ring-tealmed-900">
                        <p class="font-bold text-tealmed-800 dark:text-tealmed-300">{{ $admission->statusLabel() }} — {{ $admission->discharged_at?->format('d-m-Y') }} · {{ $admission->discharged_at?->format('g:i A') }}</p>
                        @if($admission->discharge_condition)<p class="mt-1 text-sm text-tealmed-700 dark:text-tealmed-400">Condition at discharge: {{ \App\Models\Admission::DISCHARGE_CONDITIONS[$admission->discharge_condition] ?? $admission->discharge_condition }}@if($admission->follow_up_date) · Follow-up: {{ $admission->follow_up_date->format('d-m-Y') }}@endif</p>@endif
                        @if($admission->discharge_summary)<p class="mt-2 whitespace-pre-line text-sm text-slate-600 dark:text-slate-300">{{ $admission->discharge_summary }}</p>@endif
                        <p class="mt-2 text-xs text-slate-500">Discharged by {{ $admission->dischargedBy?->name ?: '—' }} · Total stay: {{ $admission->dayOfStay() }} day(s)</p>
                    </div>
                @endif
            </div>

            @include('admissions._nursing')

            {{-- Phase 4B: Radiology — verified reports + request a study --}}
            <div class="card p-6" id="radiology">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-bold text-slate-900 dark:text-white">Radiology</h2>
                    @can('radiology.view')<a href="{{ route('radiology.index') }}" class="btn-ghost !px-3 !py-1.5 text-xs">Radiology Board</a>@endcan
                </div>
                <div class="teal-rule !mt-2"></div>
                <p class="mt-2 text-xs text-slate-500">Reports and images appear here only after Radiologist verification. Pending studies show status only.</p>

                @if(($verifiedRadStudies ?? collect())->isNotEmpty())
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
                @endif

                @if(($radStudies ?? collect())->isNotEmpty())
                    <div class="mt-4 space-y-2">
                        @foreach($radStudies as $radStudy)
                            <div class="flex flex-wrap items-center gap-2 rounded-2xl bg-white px-4 py-2.5 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                                <span class="text-sm font-semibold">{{ $radStudy->study_number }}</span>
                                <span class="text-xs text-slate-500">{{ $radStudy->investigation->name }}</span>
                                <span class="badge ring-1 {{ $radStudy->statusBadgeClasses() }}">{{ $radStudy->statusLabel() }}</span>
                                @can('radiology.view')<a href="{{ route('radiology.studies.show', $radStudy) }}" class="ml-auto text-xs font-semibold text-tealmed-700 hover:underline">Open</a>@endcan
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="mt-3 text-sm text-slate-500">No radiology studies for this admission yet.</p>
                @endif

                @if($admission->isActive())
                    @can('radiology.create')
                        <form method="POST" action="{{ route('radiology.studies.store') }}" class="mt-5 border-t border-slate-100 pt-5 dark:border-navy-800">
                            @csrf
                            <input type="hidden" name="patient_id" value="{{ $admission->patient_id }}">
                            <input type="hidden" name="admission_id" value="{{ $admission->id }}">
                            <input type="hidden" name="doctor_id" value="{{ $admission->doctor_id }}">
                            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">Request Radiology Study</h3>
                            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                                <div class="sm:col-span-2"><label class="hms-label">Investigation *</label>
                                    <select name="radiology_investigation_id" required class="hms-input">
                                        <option value="">Select investigation…</option>
                                        @foreach($radInvestigations ?? [] as $inv)<option value="{{ $inv->id }}">{{ $inv->name }} — {{ $inv->priceLabel() }}</option>@endforeach
                                    </select>
                                </div>
                                <div><label class="hms-label">Priority</label>
                                    <select name="priority" class="hms-input"><option value="routine">Routine</option><option value="urgent">Urgent</option></select>
                                </div>
                                <div class="sm:col-span-3"><label class="hms-label">Clinical Indication</label>
                                    <input name="clinical_indication" class="hms-input" placeholder="Why is this study needed?">
                                </div>
                            </div>
                            <button class="btn-teal mt-3">Request Study</button>
                        </form>
                    @endcan
                @endif
            </div>

            {{-- Phase 4B: Surgeries for this admission --}}
            <div class="card p-6" id="surgeries">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-bold text-slate-900 dark:text-white">Surgeries (OT)</h2>
                    @can('ot.view')<a href="{{ route('ot.index') }}" class="btn-ghost !px-3 !py-1.5 text-xs">OT Board</a>@endcan
                </div>
                <div class="teal-rule !mt-2"></div>
                @if(($surgeries ?? collect())->isNotEmpty())
                    <div class="mt-4 space-y-2">
                        @foreach($surgeries as $surgery)
                            <a href="{{ route('ot.surgeries.show', $surgery) }}" class="flex flex-wrap items-center gap-2 rounded-2xl bg-white px-4 py-2.5 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                                <span class="text-sm font-semibold">{{ $surgery->procedure_name }}</span>
                                <span class="text-xs text-slate-500">{{ $surgery->theatre->name }} · {{ $surgery->scheduled_at->format('d-m-Y g:i A') }} · {{ $surgery->surgeon->name }}</span>
                                <span class="ml-auto badge ring-1 {{ $surgery->statusBadgeClasses() }}">{{ $surgery->statusLabel() }}</span>
                            </a>
                            @if($surgery->status === 'completed' && $surgery->post_op_instructions)
                                <p class="rounded-2xl bg-tealmed-50 px-4 py-2.5 text-xs text-tealmed-800 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:text-tealmed-300"><span class="font-bold">Post-op:</span> {{ $surgery->post_op_instructions }}</p>
                            @endif
                        @endforeach
                    </div>
                @else
                    <p class="mt-3 text-sm text-slate-500">No surgeries booked for this admission yet.</p>
                @endif
                @if($admission->isActive())
                    @can('ot.schedule')
                        <a href="{{ route('ot.surgeries.create', ['admission_id' => $admission->id]) }}" class="btn-teal mt-4"><x-icon name="scissors" class="h-4 w-4" /> Schedule Surgery for this Patient</a>
                    @endcan
                @endif
            </div>

            {{-- Phase 4A: Laboratory — verified results + order a test --}}
            <div class="card p-6" id="lab">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-bold text-slate-900 dark:text-white">Laboratory</h2>
                    @can('lab.view')<a href="{{ route('lab.index') }}" class="btn-ghost !px-3 !py-1.5 text-xs">Lab Board</a>@endcan
                </div>
                <div class="teal-rule !mt-2"></div>
                <p class="mt-2 text-xs text-slate-500">Results appear here only after Pathologist verification. Pending orders show status only.</p>

                @if(($verifiedLabItems ?? collect())->isNotEmpty())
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
                @endif

                @if(($labOrders ?? collect())->isNotEmpty())
                    <div class="mt-4 space-y-2">
                        @foreach($labOrders as $labOrder)
                            <div class="flex flex-wrap items-center gap-2 rounded-2xl bg-white px-4 py-2.5 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                                <span class="text-sm font-semibold">{{ $labOrder->order_number }}</span>
                                <span class="text-xs text-slate-500">{{ $labOrder->items->map(fn ($i) => $i->test->name)->implode(', ') }}</span>
                                <span class="badge ring-1 {{ $labOrder->statusBadgeClasses() }}">{{ $labOrder->statusLabel() }}</span>
                                @can('lab.view')<a href="{{ route('lab.orders.show', $labOrder) }}" class="ml-auto text-xs font-semibold text-tealmed-700 hover:underline">Open</a>@endcan
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="mt-3 text-sm text-slate-500">No lab orders for this admission yet.</p>
                @endif

                @if($admission->isActive())
                    @can('lab.create')
                        <form method="POST" action="{{ route('lab.orders.store') }}" class="mt-5 border-t border-slate-100 pt-5 dark:border-navy-800">
                            @csrf
                            <input type="hidden" name="patient_id" value="{{ $admission->patient_id }}">
                            <input type="hidden" name="admission_id" value="{{ $admission->id }}">
                            <input type="hidden" name="doctor_id" value="{{ $admission->doctor_id }}">
                            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">Order Lab Test</h3>
                            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                                <div class="sm:col-span-2"><label class="hms-label">Tests *</label>
                                    <select name="test_ids[]" multiple required class="hms-input" size="4">
                                        @foreach($labTests ?? [] as $t)<option value="{{ $t->id }}">{{ $t->name }} — {{ $t->priceLabel() }}</option>@endforeach
                                    </select>
                                    <p class="mt-1 text-xs text-slate-400">Hold Ctrl/Cmd to select multiple tests.</p>
                                </div>
                                <div><label class="hms-label">Priority</label>
                                    <select name="priority" class="hms-input"><option value="routine">Routine</option><option value="urgent">Urgent</option></select>
                                    <button class="btn-teal mt-3 w-full justify-center">Order Test</button>
                                </div>
                            </div>
                        </form>
                    @endcan
                @endif
            </div>
        </div>

        <div class="space-y-6">
            {{-- Bed history timeline --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Bed History</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-5 space-y-0">
                    @foreach($admission->bedTransfers as $i => $transfer)
                        <div class="relative flex gap-3 pb-5 last:pb-0">
                            @if(! $loop->last)<span class="absolute left-[7px] top-5 h-full w-px bg-navy-100 dark:bg-navy-800"></span>@endif
                            <span class="relative mt-1 h-4 w-4 shrink-0 rounded-full {{ $loop->last && $admission->isActive() ? 'bg-tealmed-600 ring-4 ring-tealmed-100 dark:ring-tealmed-950' : 'bg-navy-200 dark:bg-navy-700' }}"></span>
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">
                                    @if($transfer->isInitialAllocation()) Admitted → {{ $transfer->toLabel() }}
                                    @else {{ $transfer->fromLabel() }} → {{ $transfer->toLabel() }} @endif
                                </p>
                                <p class="text-xs text-slate-500">{{ $transfer->transferred_at->format('d-m-Y') }} · {{ $transfer->transferred_at->format('g:i A') }}@if($transfer->transferredBy) · by {{ $transfer->transferredBy->name }}@endif</p>
                                @if($transfer->reason)<p class="mt-0.5 text-xs text-slate-400">{{ $transfer->reason }}</p>@endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Quick actions --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Actions</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-2">
                    <a href="{{ route('admissions.summary', $admission) }}" target="_blank" class="btn-ghost w-full justify-center"><x-icon name="printer" class="h-4 w-4" /> Print Summary</a>
                    @if($admission->isActive())
                        @can('ipd.transfer')<a href="{{ route('admissions.transfer.form', $admission) }}" class="btn-ghost w-full justify-center"><x-icon name="arrow-right-left" class="h-4 w-4" /> Transfer Bed</a>@endcan
                        @if($canDischarge)<a href="{{ route('admissions.discharge.form', $admission) }}" class="inline-flex w-full items-center justify-center gap-2 rounded-full bg-red-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-red-500"><x-icon name="log-out" class="h-4 w-4" /> Discharge Patient</a>@endif
                        @can('ipd.update')
                            <form method="POST" action="{{ route('admissions.cancel', $admission) }}" onsubmit="return confirm('Cancel this admission? The bed will move to Cleaning and the record stays in history.')">
                                @csrf
                                <button class="w-full rounded-full px-4 py-2.5 text-sm font-semibold text-slate-500 ring-1 ring-slate-200 transition hover:bg-slate-50 dark:ring-navy-700 dark:hover:bg-navy-800">Cancel Admission</button>
                            </form>
                        @endcan
                    @else
                        <p class="text-sm text-slate-500">This admission is closed. The full record and bed history stay available for print and audit.</p>
                    @endif
                </div>
            </div>

            {{-- Patient contact --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Patient Contact</h2><div class="teal-rule !mt-2"></div>
                <dl class="mt-4 space-y-3 text-sm">
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Phone</dt><dd class="mt-0.5 font-medium">{{ $admission->patient->phone }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Emergency Contact</dt><dd class="mt-0.5 font-medium">{{ $admission->patient->emergency_contact_name ?: '—' }}<span class="block text-xs text-slate-500">{{ $admission->patient->emergency_contact_phone }}</span></dd></div>
                    @if($admission->patient->existing_diseases)<div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Existing Diseases</dt><dd class="mt-0.5 font-medium">{{ $admission->patient->existing_diseases }}</dd></div>@endif
                </dl>
            </div>
        </div>
    </div>
</x-app-layout>
