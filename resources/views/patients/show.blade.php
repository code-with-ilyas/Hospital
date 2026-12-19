<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('patients.index') }}" class="hover:text-navy-900 dark:hover:text-white">Patients</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $patient->mr_number }}</span>
        </nav>
    </x-slot>

    {{-- Identity card --}}
    <div class="card overflow-hidden">
        <div class="bg-gradient-to-r from-navy-900 via-navy-800 to-tealmed-700 px-6 py-6 text-white">
            <div class="flex flex-wrap items-center gap-5">
                @if($patient->photoUrl())
                    <img src="{{ $patient->photoUrl() }}" class="h-24 w-24 rounded-3xl object-cover ring-4 ring-white/25" alt="">
                @else
                    <span class="flex h-24 w-24 items-center justify-center rounded-3xl bg-white/15 text-3xl font-extrabold ring-4 ring-white/20">{{ $patient->initials() }}</span>
                @endif
                <div class="min-w-0 flex-1">
                    <p class="text-[11px] font-bold uppercase tracking-eyebrow text-tealmed-300">Patient · {{ $patient->mr_number }}</p>
                    <h1 class="mt-1 font-display text-3xl font-semibold text-white">{{ $patient->full_name }}</h1>
                    <div class="mt-3 flex flex-wrap gap-2 text-xs font-semibold">
                        <span class="rounded-full bg-white/15 px-3 py-1">{{ $patient->age_label }} · {{ \App\Models\Patient::GENDERS[$patient->gender] ?? $patient->gender }}</span>
                        @if($patient->blood_group)<span class="rounded-full bg-red-500/90 px-3 py-1">Blood {{ $patient->blood_group }}</span>@endif
                        <span class="rounded-full bg-white/15 px-3 py-1">{{ $patient->phone }}</span>
                        @if($patient->cnic)<span class="rounded-full bg-white/15 px-3 py-1">CNIC {{ $patient->cnic }}</span>@endif
                        <span class="rounded-full {{ $patient->status === 'active' ? 'bg-emerald-500/90' : 'bg-slate-500/90' }} px-3 py-1">{{ ucfirst($patient->status) }}</span>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('patients.card', $patient) }}" target="_blank" class="inline-flex items-center gap-2 rounded-full bg-white px-4 py-2.5 text-sm font-semibold text-navy-900 transition hover:bg-navy-50"><x-icon name="printer" class="h-4 w-4" /> Print Card</a>
                    <a href="{{ route('patients.card.pdf', $patient) }}" class="inline-flex items-center gap-2 rounded-full bg-tealmed-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-tealmed-500"><x-icon name="download" class="h-4 w-4" /> Card PDF</a>
                    @can('patients.update')
                        <a href="{{ route('patients.edit', $patient) }}" class="inline-flex items-center gap-2 rounded-full border border-white/40 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-white/10"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>
                    @endcan
                </div>
            </div>
        </div>
    </div>

    <div x-data="{ tab: 'overview' }" class="mt-6">
        <div class="flex flex-wrap gap-2">
            @foreach(['overview' => 'Overview', 'documents' => 'Documents', 'visits' => 'Visit History', 'appointments' => 'Appointments', 'admissions' => 'Admissions (IPD)', 'lab' => 'Lab History', 'radiology' => 'Radiology', 'pharmacy' => 'Pharmacy', 'billing' => 'Billing'] as $key => $label)
                <button @click="tab = '{{ $key }}'" :class="tab === '{{ $key }}' ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 hover:bg-navy-50 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700'"
                        class="rounded-full px-4 py-2 text-sm font-semibold transition">{{ $label }}@if($key === 'documents') ({{ $patient->documents->count() }})@endif @if($key === 'admissions' && ($admissions ?? collect())->isNotEmpty()) ({{ $admissions->count() }})@endif @if($key === 'billing' && ($billingDuePaisa ?? 0) > 0) <span class="ml-1 rounded-full bg-red-600 px-1.5 py-0.5 text-[11px] font-bold text-white">{{ \App\Support\Money::pkr($billingDuePaisa) }}</span>@endif</button>
            @endforeach
        </div>

        {{-- Overview --}}
        <div x-show="tab === 'overview'" class="mt-4 grid gap-6 lg:grid-cols-3">
            <div class="card p-6 lg:col-span-2">
                <h2 class="font-bold text-slate-900 dark:text-white">Medical Background</h2><div class="teal-rule !mt-2"></div>
                <dl class="mt-5 space-y-4 text-sm">
                    <div>
                        <dt class="font-semibold text-navy-900 dark:text-slate-200">Allergies</dt>
                        <dd class="mt-1 {{ $patient->allergies ? 'rounded-xl bg-red-50 px-3 py-2 font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900' : 'text-slate-500' }}">{{ $patient->allergies ?: 'None recorded' }}</dd>
                    </div>
                    <div>
                        <dt class="font-semibold text-navy-900 dark:text-slate-200">Existing Diseases</dt>
                        <dd class="mt-1 text-slate-600 dark:text-slate-300">{{ $patient->existing_diseases ?: 'None recorded' }}</dd>
                    </div>
                    <div>
                        <dt class="font-semibold text-navy-900 dark:text-slate-200">Medical History</dt>
                        <dd class="mt-1 whitespace-pre-line text-slate-600 dark:text-slate-300">{{ $patient->medical_history ?: 'None recorded' }}</dd>
                    </div>
                    <div>
                        <dt class="font-semibold text-navy-900 dark:text-slate-200">Previous Operations</dt>
                        <dd class="mt-1 whitespace-pre-line text-slate-600 dark:text-slate-300">{{ $patient->previous_operations ?: 'None recorded' }}</dd>
                    </div>
                </dl>
            </div>
            <div class="space-y-6">
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Contact</h2><div class="teal-rule !mt-2"></div>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Phone</dt><dd class="mt-0.5 font-medium">{{ $patient->phone }}</dd></div>
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Email</dt><dd class="mt-0.5 font-medium">{{ $patient->email ?: '—' }}</dd></div>
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Date of Birth</dt><dd class="mt-0.5 font-medium">{{ $patient->date_of_birth?->format('d-m-Y') ?: '—' }} ({{ $patient->age_label }})</dd></div>
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Address</dt><dd class="mt-0.5 font-medium">{{ $patient->address ?: '—' }}</dd></div>
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Registered</dt><dd class="mt-0.5 font-medium">{{ $patient->created_at->format('d-m-Y') }}@if($patient->creator) by {{ $patient->creator->name }}@endif</dd></div>
                    </dl>
                </div>
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Emergency &amp; Guardian</h2><div class="teal-rule !mt-2"></div>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Emergency Contact</dt>
                            <dd class="mt-0.5 font-medium">{{ $patient->emergency_contact_name ?: '—' }}@if($patient->emergency_contact_relation) ({{ $patient->emergency_contact_relation }})@endif<br><span class="text-slate-500">{{ $patient->emergency_contact_phone }}</span></dd></div>
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Guardian</dt>
                            <dd class="mt-0.5 font-medium">{{ $patient->guardian_name ?: '—' }}@if($patient->guardian_relation) ({{ $patient->guardian_relation }})@endif<br><span class="text-slate-500">{{ $patient->guardian_phone }}</span></dd></div>
                    </dl>
                </div>
            </div>
        </div>

        {{-- Documents (private storage) --}}
        <div x-show="tab === 'documents'" x-cloak class="mt-4">
            <div class="card p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-bold text-slate-900 dark:text-white">Patient Documents</h2>
                        <p class="mt-1 text-sm text-slate-500">Stored privately — files open only through this authorized screen, never by public link.</p>
                    </div>
                </div>
                @can('patients.update')
                    <form method="POST" action="{{ route('patients.documents.store', $patient) }}" enctype="multipart/form-data" class="mt-5 flex flex-wrap gap-2">
                        @csrf
                        <input name="title" required placeholder="Document title (e.g. CNIC Copy, Lab Report)" class="hms-input w-full max-w-xs">
                        <input name="file" type="file" required accept=".pdf,.jpg,.jpeg,.png" class="hms-input w-auto file:mr-3 file:rounded-lg file:border-0 file:bg-medical-50 file:px-3 file:py-1 file:text-sm file:font-semibold file:text-medical-700">
                        <button class="btn-teal"><x-icon name="upload" class="h-4 w-4" /> Upload</button>
                        @error('file')<p class="w-full text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                        @error('title')<p class="w-full text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                    </form>
                @endcan
                <div class="mt-5 space-y-2">
                    @forelse($patient->documents as $document)
                        <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="file-text" class="h-5 w-5" /></span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $document->title }}</p>
                                <p class="truncate text-xs text-slate-500">{{ $document->original_name }} · {{ $document->humanSize() }} · {{ $document->created_at->format('d-m-Y') }}@if($document->uploader) · {{ $document->uploader->name }}@endif</p>
                            </div>
                            <a href="{{ route('patients.documents.download', [$patient, $document]) }}" class="btn-ghost !px-3 !py-2 text-xs"><x-icon name="download" class="h-4 w-4" /> Download</a>
                            @can('patients.update')
                                <form method="POST" action="{{ route('patients.documents.destroy', [$patient, $document]) }}" onsubmit="return confirm('Delete this document?')">
                                    @csrf @method('DELETE')
                                    <button class="rounded-lg p-2 text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40"><x-icon name="trash-2" class="h-4 w-4" /></button>
                                </form>
                            @endcan
                        </div>
                    @empty
                        <div class="rounded-2xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500 dark:border-navy-700">No documents uploaded yet.</div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- Visit history (Phase 2B OPD) --}}
        <div x-show="tab === 'visits'" x-cloak class="mt-4">
            @if($visits->isNotEmpty())
                <div class="table-wrap"><div class="table-scroll"><table class="hms-table">
                    <thead><tr><th>Date</th><th>Doctor</th><th>Diagnosis</th><th>Status</th><th class="text-right">Prescription</th></tr></thead>
                    <tbody>
                        @foreach($visits as $visit)
                            <tr>
                                <td class="whitespace-nowrap font-semibold">{{ $visit->visit_date->format('d-m-Y') }}<span class="block text-xs font-normal text-slate-400">Token {{ $visit->token }}</span></td>
                                <td>{{ $visit->doctor->name }}</td>
                                <td class="max-w-[260px] truncate" title="{{ $visit->diagnosis }}">{{ $visit->diagnosis ?: '—' }}</td>
                                <td><span class="badge ring-1 {{ $visit->status === 'completed' ? 'bg-emerald-50 text-emerald-700 ring-emerald-100' : ($visit->status === 'cancelled' ? 'bg-red-50 text-red-700 ring-red-100' : 'bg-amber-50 text-amber-700 ring-amber-100') }}">{{ $visit->statusLabel() }}</span></td>
                                <td class="text-right">
                                    @if($visit->prescription)
                                        <a href="{{ route('opd.prescription.print', $visit) }}" target="_blank" class="rounded-full bg-tealmed-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-tealmed-500">View Rx</a>
                                    @else
                                        <span class="text-xs text-slate-400">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div></div>
            @else
                <div class="card p-10 text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="clipboard-list" class="h-7 w-7" /></span>
                    <p class="mt-4 font-bold text-slate-900 dark:text-white">No visits yet</p>
                    <p class="mt-1 text-sm text-slate-500">Completed OPD visits with diagnosis and prescriptions will appear here.</p>
                </div>
            @endif
        </div>

        {{-- Appointments (Phase 2B) --}}
        <div x-show="tab === 'appointments'" x-cloak class="mt-4">
            <div class="mb-3 flex justify-end">
                @can('appointments.create')<a href="{{ route('appointments.create', ['patient_id' => $patient->id]) }}" class="btn-teal !px-4 !py-2 text-xs"><x-icon name="plus" class="h-4 w-4" /> Book Appointment</a>@endcan
            </div>
            @if($hasAppointmentsTable && $appointments->isNotEmpty())
                <div class="table-wrap"><div class="table-scroll"><table class="hms-table">
                    <thead><tr><th>Date &amp; Slot</th><th>Doctor</th><th>Type</th><th>Fee</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach($appointments as $appointment)
                            <tr>
                                <td class="whitespace-nowrap font-semibold">{{ $appointment->date->format('d-m-Y') }}<span class="block text-xs font-normal text-slate-400">{{ $appointment->slotLabel() }}</span></td>
                                <td>{{ $appointment->doctor->name }}<span class="block text-xs text-slate-400">{{ $appointment->department?->name }}</span></td>
                                <td>{{ \App\Models\Appointment::TYPES[$appointment->type] ?? $appointment->type }}</td>
                                <td class="whitespace-nowrap">Rs {{ number_format($appointment->fee) }}</td>
                                <td><span class="badge ring-1 {{ ['scheduled'=>'bg-navy-50 text-navy-700 ring-navy-100','confirmed'=>'bg-tealmed-50 text-tealmed-700 ring-tealmed-100','checked_in'=>'bg-amber-50 text-amber-700 ring-amber-100','completed'=>'bg-emerald-50 text-emerald-700 ring-emerald-100','cancelled'=>'bg-red-50 text-red-700 ring-red-100','no_show'=>'bg-slate-100 text-slate-500 ring-slate-200'][$appointment->status] ?? 'bg-slate-100 text-slate-500' }}">{{ $appointment->statusLabel() }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div></div>
            @else
                <div class="card p-10 text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="calendar-days" class="h-7 w-7" /></span>
                    <p class="mt-4 font-bold text-slate-900 dark:text-white">No appointments yet</p>
                    <p class="mt-1 text-sm text-slate-500">Book this patient's first appointment from the button above.</p>
                </div>
            @endif
        </div>

        {{-- Admissions history (Phase 3A IPD) --}}
        <div x-show="tab === 'admissions'" x-cloak class="mt-4">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                @if($activeAdmission ?? null)
                    <p class="flex items-center gap-2 text-sm font-semibold text-tealmed-700 dark:text-tealmed-300"><x-icon name="bed-double" class="h-5 w-5" /> Currently admitted — {{ $activeAdmission->ward->name }} Bed {{ $activeAdmission->bed?->bed_number }} (Day {{ $activeAdmission->dayOfStay() }})</p>
                @else
                    <p class="text-sm text-slate-500">This patient is not admitted right now.</p>
                @endif
                @can('ipd.create')
                    @unless($activeAdmission ?? null)
                        <a href="{{ route('admissions.create', ['patient_id' => $patient->id]) }}" class="btn-teal !px-4 !py-2 text-xs"><x-icon name="plus" class="h-4 w-4" /> Admit Patient</a>
                    @endunless
                @endcan
            </div>
            @if(($admissions ?? collect())->isNotEmpty())
                <div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
                    <thead><tr><th>Admission</th><th class="hidden sm:table-cell">Ward / Bed</th><th class="hidden md:table-cell">Doctor</th><th class="hidden lg:table-cell">Diagnosis</th><th>Status</th><th class="text-right">IPD</th></tr></thead>
                    <tbody>
                        @foreach($admissions as $admission)
                            <tr>
                                <td class="whitespace-nowrap font-semibold">{{ $admission->admitted_at->format('d-m-Y') }}<span class="block text-xs font-normal text-slate-400">{{ $admission->admission_number }} · {{ $admission->dayOfStay() }} day(s)@if($admission->discharged_at) · out {{ $admission->discharged_at->format('d-m-Y') }}@endif</span></td>
                                <td class="hidden sm:table-cell">{{ $admission->ward->name }}<span class="block text-xs text-slate-400">Bed {{ $admission->bed?->bed_number }}</span></td>
                                <td class="hidden md:table-cell">{{ $admission->doctor->name }}</td>
                                <td class="hidden max-w-[220px] lg:table-cell"><span class="block truncate" title="{{ $admission->diagnosis }}">{{ $admission->diagnosis ?: '—' }}</span></td>
                                <td><span class="badge whitespace-nowrap ring-1 {{ $admission->statusBadgeClasses() }}">{{ $admission->statusLabel() }}</span></td>
                                <td class="text-right"><a href="{{ route('admissions.show', $admission) }}" class="rounded-full bg-tealmed-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-tealmed-500">View IPD</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div></div>
            @else
                <div class="card p-10 text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="bed-double" class="h-7 w-7" /></span>
                    <p class="mt-4 font-bold text-slate-900 dark:text-white">No admissions yet</p>
                    <p class="mt-1 text-sm text-slate-500">IPD admissions with ward, bed, doctor and discharge summaries will appear here.</p>
                </div>
            @endif
        </div>

        {{-- Lab history (Phase 4A) — verified reports only --}}
        <div x-show="tab === 'lab'" x-cloak class="mt-4">
            @if(($pendingLabCount ?? 0) > 0)
                <p class="mb-3 rounded-2xl bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 ring-1 ring-amber-100 dark:bg-amber-950/30 dark:text-amber-300">{{ $pendingLabCount }} lab test(s) are in process. Results appear here only after Pathologist verification.</p>
            @endif
            @if(($labHistory ?? collect())->isNotEmpty())
                <div class="space-y-3">
                    @foreach($labHistory as $labItem)
                        <div class="card p-5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="flask-conical" class="h-5 w-5" /></span>
                                <div class="min-w-0 flex-1">
                                    <p class="font-bold text-slate-900 dark:text-white">{{ $labItem->test->name }}</p>
                                    <p class="text-xs text-slate-500">{{ $labItem->order->order_number }} · Sample {{ $labItem->sample_id }} · Verified {{ $labItem->verified_at->format('d-m-Y g:i A') }} by {{ $labItem->verifier?->name }}</p>
                                </div>
                                @if($labItem->has_critical)<span class="badge bg-red-600 text-white ring-red-600">CRITICAL</span>@endif
                                <a href="{{ route('lab.orders.report', $labItem->order) }}" target="_blank" class="btn-ghost !px-3 !py-2 text-xs"><x-icon name="printer" class="h-4 w-4" /> Report</a>
                                <a href="{{ route('lab.orders.report.pdf', $labItem->order) }}" class="btn-ghost !px-3 !py-2 text-xs"><x-icon name="download" class="h-4 w-4" /> PDF</a>
                            </div>
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                @foreach($labItem->results as $result)
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold ring-1 {{ $result->flagBadgeClasses() }}">{{ $result->parameter_name }}: {{ $result->value }}{{ $result->unit ? ' '.$result->unit : '' }}@if($result->isAbnormal()) {{ $result->flagLabel() }}@endif</span>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="card p-10 text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="flask-conical" class="h-7 w-7" /></span>
                    <p class="mt-4 font-bold text-slate-900 dark:text-white">No verified lab reports yet</p>
                    <p class="mt-1 text-sm text-slate-500">Verified laboratory reports will appear here with their results.</p>
                </div>
            @endif
        </div>

        {{-- Radiology history (Phase 4B) — verified reports + images only --}}
        <div x-show="tab === 'radiology'" x-cloak class="mt-4">
            @if(($pendingRadCount ?? 0) > 0)
                <p class="mb-3 rounded-2xl bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 ring-1 ring-amber-100 dark:bg-amber-950/30 dark:text-amber-300">{{ $pendingRadCount }} radiology study(ies) are in process. Reports and images appear here only after Radiologist verification.</p>
            @endif
            @if(($radHistory ?? collect())->isNotEmpty())
                <div class="space-y-3">
                    @foreach($radHistory as $radStudy)
                        <div class="card p-5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="scan" class="h-5 w-5" /></span>
                                <div class="min-w-0 flex-1">
                                    <p class="font-bold text-slate-900 dark:text-white">{{ $radStudy->investigation->name }}</p>
                                    <p class="text-xs text-slate-500">{{ $radStudy->study_number }} · Verified {{ $radStudy->report->verified_at->format('d-m-Y g:i A') }} by {{ $radStudy->report->verifier?->name }}</p>
                                </div>
                                @if($radStudy->report->is_critical)<span class="badge bg-red-600 text-white ring-red-600">CRITICAL</span>@endif
                                <a href="{{ route('radiology.studies.report', $radStudy) }}" target="_blank" class="btn-ghost !px-3 !py-2 text-xs"><x-icon name="printer" class="h-4 w-4" /> Report</a>
                                <a href="{{ route('radiology.studies.report.pdf', $radStudy) }}" class="btn-ghost !px-3 !py-2 text-xs"><x-icon name="download" class="h-4 w-4" /> PDF</a>
                                <a href="{{ route('radiology.studies.show', $radStudy) }}" class="btn-ghost !px-3 !py-2 text-xs">Images</a>
                            </div>
                            <p class="mt-3 text-sm"><span class="font-semibold">Impression:</span> {{ $radStudy->report->impression }}</p>
                            @if($radStudy->images->isNotEmpty())
                                <div class="mt-3 flex flex-wrap gap-2">
                                    @foreach($radStudy->images as $img)
                                        @if($img->isPreviewable())
                                            <a href="{{ route('radiology.studies.show', $radStudy) }}"><img src="{{ route('radiology.studies.images.show', [$radStudy, $img]) }}" alt="{{ $img->original_name }}" class="h-20 w-24 rounded-xl bg-navy-950 object-contain ring-1 ring-slate-100"></a>
                                        @else
                                            <a href="{{ route('radiology.studies.images.show', [$radStudy, $img, 'download' => 1]) }}" class="badge bg-navy-50 text-navy-700 ring-1 ring-navy-100">DICOM · {{ $img->original_name }}</a>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @else
                <div class="card p-10 text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="scan" class="h-7 w-7" /></span>
                    <p class="mt-4 font-bold text-slate-900 dark:text-white">No verified radiology reports yet</p>
                    <p class="mt-1 text-sm text-slate-500">Verified radiology reports with images will appear here.</p>
                </div>
            @endif

            @if(($surgeries ?? collect())->isNotEmpty())
                <h3 class="mt-6 font-bold text-slate-900 dark:text-white">Surgeries</h3><div class="teal-rule !mt-2"></div>
                <div class="mt-3 space-y-2.5">
                    @foreach($surgeries as $surgery)
                        <a href="{{ route('ot.surgeries.show', $surgery) }}" class="card flex flex-wrap items-center gap-2 p-4">
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-bold">{{ $surgery->procedure_name }}</span>
                                <span class="block text-xs text-slate-500">{{ $surgery->surgery_number }} · {{ $surgery->theatre->name }} · {{ $surgery->scheduled_at->format('d-m-Y g:i A') }} · {{ $surgery->surgeon->name }}</span>
                            </span>
                            <span class="badge ring-1 {{ $surgery->statusBadgeClasses() }}">{{ $surgery->statusLabel() }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>


        {{-- Billing (Phase 5A) --}}
        <div x-show="tab === 'billing'" x-cloak class="mt-4">
            @can('billing.view')
                <div class="card p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="font-bold text-slate-900 dark:text-white">Billing &amp; Baqaya</h2><div class="teal-rule !mt-2"></div>
                            <p class="mt-2 text-sm text-slate-500">Balance due: <strong class="{{ ($billingDuePaisa ?? 0) > 0 ? 'text-red-600' : 'text-emerald-600' }}">{{ \App\Support\Money::pkr($billingDuePaisa ?? 0) }}</strong></p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ route('billing.ledger', $patient) }}" class="btn-ghost"><x-icon name="scroll-text" class="h-4 w-4" /> Full Ledger</a>
                            @can('billing.create')<a href="{{ route('billing.create', ['patient_id' => $patient->id]) }}" class="btn-teal"><x-icon name="plus" class="h-4 w-4" /> New Invoice</a>@endcan
                        </div>
                    </div>
                    @if(($billingInvoices ?? collect())->isNotEmpty())
                        <div class="mt-4 table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
                            <thead><tr><th>Invoice</th><th class="hidden md:table-cell">Encounter</th><th>Total</th><th>Balance Due</th><th>Status</th><th class="text-right">Open</th></tr></thead>
                            <tbody>
                                @foreach($billingInvoices as $invoice)
                                    <tr>
                                        <td class="whitespace-nowrap font-semibold">{{ $invoice->invoice_number }}<span class="block text-xs font-normal text-slate-400">{{ $invoice->invoice_date->format('d-m-Y') }}</span></td>
                                        <td class="hidden md:table-cell">{{ $invoice->encounterLabel() }}</td>
                                        <td class="whitespace-nowrap font-semibold">{{ $invoice->totalLabel() }}</td>
                                        <td class="whitespace-nowrap font-bold {{ $invoice->balancePaisa() > 0 ? 'text-red-600' : 'text-slate-400' }}">{{ $invoice->balanceLabel() }}</td>
                                        <td><span class="badge {{ $invoice->statusBadgeClasses() }}">{{ $invoice->statusLabel() }}</span></td>
                                        <td class="text-right"><a href="{{ route('billing.show', $invoice) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Open</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div></div>
                    @else
                        <p class="mt-4 rounded-2xl bg-slate-50 px-4 py-6 text-center text-sm text-slate-500 dark:bg-navy-800/60">No invoices yet for this patient.</p>
                    @endif
                </div>

                {{-- Phase 6A: ambulance trips + insurance claims --}}
                @can('ambulance.view')
                <div class="card mt-4 p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div><h2 class="font-bold text-slate-900 dark:text-white">Ambulance Trip History</h2><div class="teal-rule !mt-2"></div></div>
                        <a href="{{ route('ambulance.index', ['patient_id' => $patient->id]) }}" class="btn-ghost">All Trips</a>
                    </div>
                    @if(($ambulanceTrips ?? collect())->isNotEmpty())
                        <div class="mt-4 space-y-2">
                            @foreach($ambulanceTrips as $trip)
                                <a href="{{ route('ambulance.trips.show', $trip) }}" class="flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $trip->trip_number }} — {{ $trip->pickup_location }}</p>
                                        <p class="text-xs text-slate-500">{{ $trip->call_at->format('d-m-Y H:i') }} · {{ $trip->ambulance?->code ?? '—' }} · charge {{ $trip->chargeLabel() }} ({{ $trip->chargeStatusLabel() }})</p>
                                    </div>
                                    <span class="badge {{ $trip->statusBadgeClasses() }}">{{ $trip->statusLabel() }}</span>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <p class="mt-4 rounded-2xl bg-slate-50 px-4 py-6 text-center text-sm text-slate-500 dark:bg-navy-800/60">No ambulance trips for this patient yet.</p>
                    @endif
                </div>
                @endcan
                @can('insurance.view')
                <div class="card mt-4 p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div><h2 class="font-bold text-slate-900 dark:text-white">Insurance Claims</h2><div class="teal-rule !mt-2"></div></div>
                        <a href="{{ route('insurance.index') }}" class="btn-ghost">Insurance Desk</a>
                    </div>
                    @if(($insuranceClaims ?? collect())->isNotEmpty())
                        <div class="mt-4 space-y-2">
                            @foreach($insuranceClaims as $claim)
                                <a href="{{ route('insurance.claims.show', $claim) }}" class="flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $claim->claim_number }} — {{ $claim->policy?->company?->name }} · {{ $claim->invoice?->invoice_number }}</p>
                                        <p class="text-xs text-slate-500">Claimed {{ $claim->claimedLabel() }} · approved {{ $claim->approvedLabel() }} · patient payable {{ $claim->patientPayableLabel() }}</p>
                                    </div>
                                    <span class="badge {{ $claim->statusBadgeClasses() }}">{{ $claim->statusLabel() }}</span>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <p class="mt-4 rounded-2xl bg-slate-50 px-4 py-6 text-center text-sm text-slate-500 dark:bg-navy-800/60">No insurance claims for this patient yet.</p>
                    @endif
                </div>
                @endcan
            @else
                <div class="card p-10 text-center"><p class="text-sm text-slate-500">You do not have permission to view billing.</p></div>
            @endcan
        </div>

        {{-- Pharmacy dispensing history (Phase 4A) --}}
        <div x-show="tab === 'pharmacy'" x-cloak class="mt-4">
            @if(($dispensations ?? collect())->isNotEmpty())
                <div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
                    <thead><tr><th>Dispensed</th><th>Medicine</th><th class="hidden sm:table-cell">Batch</th><th>Qty</th><th>Amount</th><th class="hidden md:table-cell">Source</th><th class="text-right">Bill</th></tr></thead>
                    <tbody>
                        @foreach($dispensations as $d)
                            <tr>
                                <td class="whitespace-nowrap font-semibold">{{ $d->dispensed_at->format('d-m-Y') }}<span class="block text-xs font-normal text-slate-400">{{ $d->dispensed_at->format('g:i A') }} · {{ $d->dispenser?->name }}</span></td>
                                <td class="font-semibold">{{ $d->medicine->displayName() }}@if($d->allergy_warning)<span class="badge ml-1 bg-red-600 text-white ring-red-600">Allergy override</span>@endif</td>
                                <td class="hidden sm:table-cell">{{ $d->batch->batch_number }}<span class="block text-xs text-slate-400">Exp {{ $d->batch->expiry_date->format('d-m-Y') }}</span></td>
                                <td>{{ $d->quantity }}</td>
                                <td class="whitespace-nowrap">{{ $d->totalLabel() }}</td>
                                <td class="hidden md:table-cell">{{ $d->sourceLabel() }}</td>
                                <td class="text-right">@if($d->bill)<a href="{{ route('pharmacy.bills.show', $d->bill) }}" class="rounded-full bg-tealmed-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-tealmed-500">{{ $d->bill->bill_number }}</a>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div></div>
            @else
                <div class="card p-10 text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="pill" class="h-7 w-7" /></span>
                    <p class="mt-4 font-bold text-slate-900 dark:text-white">No medicines dispensed yet</p>
                    <p class="mt-1 text-sm text-slate-500">Pharmacy dispensing history for this patient will appear here.</p>
                </div>
            @endif
        </div>
    </div>

    @can('delete', $patient)
        <div class="mt-6 card border-red-200 p-5 dark:border-red-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="font-bold text-red-700 dark:text-red-300">Delete patient record</p>
                    <p class="text-sm text-slate-500">The record is soft-deleted and the MR number is never reused.</p>
                </div>
                <form method="POST" action="{{ route('patients.destroy', $patient) }}" onsubmit="return confirm('Delete this patient record?')">
                    @csrf @method('DELETE')
                    <button class="btn-danger">Delete Patient</button>
                </form>
            </div>
        </div>
    @endcan
</x-app-layout>
