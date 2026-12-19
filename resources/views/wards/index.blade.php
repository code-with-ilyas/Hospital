<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Wards &amp; Beds</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 3A · Wards &amp; Beds</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Ward &amp; Bed Board</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Every bed at a glance — which bed is free, which patient is on which bed. Click a bed to see the patient details.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('wards.update')<a href="{{ route('wards.manage') }}" class="btn-ghost"><x-icon name="building-2" class="h-4 w-4" /> Manage Wards</a>@endcan
                @can('wards.create')<a href="{{ route('wards.create') }}" class="btn-ghost"><x-icon name="plus" class="h-4 w-4" /> Add Ward</a>@endcan
                @can('ipd.create')<a href="{{ route('admissions.create') }}" class="btn-teal"><x-icon name="bed-double" class="h-4 w-4" /> New Admission</a>@endcan
            </div>
        </div>
    </x-slot>

    @if($wards->isEmpty())
        <div class="card p-10 text-center">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="bed" class="h-7 w-7" /></span>
            <p class="mt-4 font-bold text-slate-900 dark:text-white">No wards yet</p>
            <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">Create your first ward (for example Medical Ward A or ICU), add beds to it, and the bed board will light up here.</p>
            @can('wards.create')<a href="{{ route('wards.create') }}" class="btn-teal mt-5"><x-icon name="plus" class="h-4 w-4" /> Add First Ward</a>@endcan
        </div>
    @else
        {{-- Ward tabs with occupied/available counts --}}
        <div class="flex flex-wrap gap-2">
            @foreach($wards as $w)
                @php $c = $counts[$w->id] ?? []; @endphp
                <a href="{{ route('wards.index', ['ward' => $w->id]) }}"
                   class="rounded-2xl px-4 py-2.5 text-left transition {{ $ward && $ward->id === $w->id ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 hover:bg-navy-50 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700' }}">
                    <span class="block text-sm font-bold">{{ $w->name }}</span>
                    <span class="block text-[11px] {{ $ward && $ward->id === $w->id ? 'text-tealmed-300 dark:text-tealmed-700' : 'text-slate-500' }}">{{ $c['occupied'] ?? 0 }} occupied · {{ $c['available'] ?? 0 }} available</span>
                </a>
            @endforeach
        </div>

        {{-- Legend --}}
        <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-1 text-xs font-medium text-slate-500">
            <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-navy-100 ring-1 ring-navy-200"></span> Occupied — patient on bed</span>
            <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-emerald-50 ring-1 ring-emerald-200"></span> Available — free bed</span>
            <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-amber-50 ring-1 ring-amber-200"></span> Cleaning — housekeeping</span>
            <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-slate-100 ring-1 ring-slate-300"></span> Reserved / Maintenance</span>
            <span class="ml-auto font-semibold text-slate-600 dark:text-slate-300">{{ $availableBeds }} of {{ $totalBeds }} beds available hospital-wide</span>
        </div>

        <div class="mt-4 grid items-start gap-6 xl:grid-cols-3">
            {{-- Bed grid --}}
            <div class="xl:col-span-2">
                @if($beds->isEmpty())
                    <div class="card p-10 text-center">
                        <p class="font-bold text-slate-900 dark:text-white">{{ $ward->name }} has no beds yet</p>
                        <p class="mt-1 text-sm text-slate-500">Add beds below — capacity is counted automatically from beds.</p>
                    </div>
                @else
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach($beds as $bed)
                            @php
                                $adm = $bed->activeAdmission;
                                $selected = $selectedBed && $selectedBed->id === $bed->id;
                                $tone = match ($bed->status) {
                                    'occupied' => 'bg-navy-50 ring-navy-200 dark:bg-navy-800/70 dark:ring-navy-700',
                                    'available' => 'bg-emerald-50/70 ring-emerald-200 dark:bg-emerald-950/20 dark:ring-emerald-900',
                                    'cleaning' => 'bg-amber-50 ring-amber-200 dark:bg-amber-950/20 dark:ring-amber-900',
                                    default => 'bg-slate-50 ring-slate-200 dark:bg-navy-900 dark:ring-navy-700',
                                };
                                $dot = match ($bed->status) {
                                    'occupied' => 'text-navy-700 dark:text-slate-200',
                                    'available' => 'text-emerald-600',
                                    'cleaning' => 'text-amber-600',
                                    default => 'text-slate-500',
                                };
                            @endphp
                            <a href="{{ route('wards.index', ['ward' => $ward->id, 'bed' => $bed->id]) }}"
                               class="block rounded-2xl p-4 ring-1 transition hover:shadow-lift {{ $tone }} {{ $selected ? '!ring-2 !ring-tealmed-600' : '' }}">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Bed {{ $bed->bed_number }}@if($selected) · Selected @endif</p>
                                <p class="mt-1 text-sm font-bold {{ $dot }}">● {{ $bed->statusLabel() }}</p>
                                @if($adm)
                                    <p class="mt-1 truncate font-bold text-slate-900 dark:text-white">{{ $adm->patient->full_name }}</p>
                                    <p class="truncate text-xs text-slate-500">{{ $adm->patient->mr_number }} · {{ $adm->patient->age_label }}</p>
                                    <p class="truncate text-xs text-slate-500">{{ $adm->doctor->name }} · Day {{ $adm->dayOfStay() }}</p>
                                    <p class="mt-1 truncate text-xs font-medium text-slate-600 dark:text-slate-300">{{ $adm->statusLabel() }}</p>
                                @elseif($bed->status === 'available')
                                    <p class="mt-1 text-sm text-slate-500">Ready for admission</p>
                                    <p class="text-xs text-slate-400">{{ $bed->typeLabel() }} · PKR {{ number_format($bed->effectiveDailyCharge()) }}/day</p>
                                @elseif($bed->status === 'cleaning')
                                    <p class="mt-1 text-sm text-slate-500">Housekeeping — mark Available when clean</p>
                                @else
                                    <p class="mt-1 text-sm text-slate-500">{{ $bed->typeLabel() }} bed</p>
                                    @if($bed->notes)<p class="truncate text-xs text-slate-400">{{ $bed->notes }}</p>@endif
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endif

                {{-- Add bed --}}
                @can('wards.create')
                    <div class="card mt-6 p-6" x-data="{ open: {{ $beds->isEmpty() ? 'true' : 'false' }} }">
                        <button type="button" @click="open = !open" class="flex w-full items-center justify-between text-left">
                            <span class="font-bold text-slate-900 dark:text-white">Add Bed to {{ $ward->name }}</span>
                            <x-icon name="plus" class="h-5 w-5 text-tealmed-600" />
                        </button>
                        <form x-show="open" x-cloak method="POST" action="{{ route('beds.store', $ward) }}" class="mt-4 grid gap-3 sm:grid-cols-4">
                            @csrf
                            <div><label class="hms-label">Bed number *</label><input name="bed_number" required class="hms-input" placeholder="e.g. 13"></div>
                            <div><label class="hms-label">Bed type</label>
                                <select name="bed_type" class="hms-input">@foreach(\App\Models\Bed::TYPES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
                            </div>
                            <div><label class="hms-label">Daily charge (PKR)</label><input name="daily_charge" type="number" step="0.01" min="0" class="hms-input" placeholder="Ward rate: {{ number_format($ward->daily_charge) }}"></div>
                            <div class="flex items-end"><button class="btn-teal w-full"><x-icon name="plus" class="h-4 w-4" /> Add Bed</button></div>
                            @error('bed_number')<p class="text-xs font-medium text-red-600 sm:col-span-4">{{ $message }}</p>@enderror
                        </form>
                    </div>
                @endcan
            </div>

            {{-- Selected bed detail panel --}}
            <div class="card p-6">
                @if($selectedBed)
                    @php $adm = $selectedBed->activeAdmission; @endphp
                    <p class="text-[11px] font-bold uppercase tracking-eyebrow text-tealmed-600">Bed {{ $selectedBed->bed_number }} · {{ $ward->name }}</p>
                    @if($adm)
                        <h2 class="mt-1 font-display text-2xl font-semibold text-navy-900 dark:text-white">{{ $adm->patient->full_name }}</h2>
                        <p class="text-sm text-slate-500">{{ $adm->patient->mr_number }} · {{ $adm->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$adm->patient->gender] ?? $adm->patient->gender }} · {{ $adm->patient->phone }}</p>
                        <dl class="mt-5 space-y-3 text-sm">
                            <div class="flex justify-between gap-3 border-b border-slate-50 pb-2 dark:border-navy-800"><dt class="text-slate-500">Admitted</dt><dd class="font-semibold">{{ $adm->admitted_at->format('d-m-Y') }} · Day {{ $adm->dayOfStay() }}</dd></div>
                            <div class="flex justify-between gap-3 border-b border-slate-50 pb-2 dark:border-navy-800"><dt class="text-slate-500">Doctor</dt><dd class="font-semibold">{{ $adm->doctor->name }}</dd></div>
                            <div class="flex justify-between gap-3 border-b border-slate-50 pb-2 dark:border-navy-800"><dt class="text-slate-500">Diagnosis</dt><dd class="max-w-[200px] truncate font-semibold" title="{{ $adm->diagnosis }}">{{ $adm->diagnosis ?: '—' }}</dd></div>
                            <div class="flex justify-between gap-3 border-b border-slate-50 pb-2 dark:border-navy-800"><dt class="text-slate-500">Came from</dt><dd class="font-semibold">{{ \App\Models\Admission::SOURCES[$adm->source] ?? $adm->source }}</dd></div>
                            <div class="flex justify-between gap-3 border-b border-slate-50 pb-2 dark:border-navy-800"><dt class="text-slate-500">Status</dt><dd><span class="badge ring-1 {{ $adm->statusBadgeClasses() }}">{{ $adm->statusLabel() }}</span></dd></div>
                            @if($adm->patient->allergies)
                                <div class="flex justify-between gap-3"><dt class="text-slate-500">Allergy</dt><dd class="font-bold text-red-600">⚠ {{ $adm->patient->allergies }}</dd></div>
                            @endif
                        </dl>
                        <div class="mt-5 space-y-2">
                            <a href="{{ route('admissions.show', $adm) }}" class="btn-teal w-full justify-center">Open Patient IPD <x-icon name="arrow-right" class="h-4 w-4" /></a>
                            @can('ipd.transfer')<a href="{{ route('admissions.transfer.form', $adm) }}" class="btn-ghost w-full justify-center"><x-icon name="arrow-right-left" class="h-4 w-4" /> Transfer to Another Bed</a>@endcan
                            @can('ipd.discharge')<a href="{{ route('admissions.discharge.form', $adm) }}" class="inline-flex w-full items-center justify-center gap-2 rounded-full px-4 py-2.5 text-sm font-semibold text-red-600 ring-1 ring-red-200 transition hover:bg-red-50 dark:ring-red-900 dark:hover:bg-red-950/40"><x-icon name="log-out" class="h-4 w-4" /> Discharge Patient</a>@endcan
                        </div>
                        <div class="mt-5 rounded-2xl bg-tealmed-50 px-4 py-3 text-xs leading-relaxed text-tealmed-800 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:text-tealmed-300 dark:ring-tealmed-900">
                            Transfer history is saved permanently — old bed, new bed, time and who moved the patient. On discharge this bed moves to Cleaning.
                        </div>
                    @else
                        <h2 class="mt-1 font-display text-2xl font-semibold text-navy-900 dark:text-white">{{ $selectedBed->statusLabel() }} Bed</h2>
                        <p class="text-sm text-slate-500">{{ $selectedBed->typeLabel() }} · PKR {{ number_format($selectedBed->effectiveDailyCharge()) }}/day</p>
                        @if($selectedBed->status === 'cleaning')
                            <p class="mt-4 text-sm text-slate-500">This bed is being cleaned after a discharge or transfer. Mark it Available once housekeeping is done — only then can the next patient be admitted here.</p>
                            @canany(['wards.update', 'ipd.update'])
                                <form method="POST" action="{{ route('beds.markAvailable', $selectedBed) }}" class="mt-4">
                                    @csrf
                                    <button class="btn-teal w-full justify-center"><x-icon name="check" class="h-4 w-4" /> Mark Available</button>
                                </form>
                            @endcanany
                        @elseif($selectedBed->status === 'available')
                            <p class="mt-4 text-sm text-slate-500">This bed is free and ready for the next admission.</p>
                            @can('ipd.create')<a href="{{ route('admissions.create', ['bed_id' => $selectedBed->id]) }}" class="btn-teal mt-4 w-full justify-center"><x-icon name="bed-double" class="h-4 w-4" /> Admit Patient Here</a>@endcan
                        @else
                            <p class="mt-4 text-sm text-slate-500">This bed is {{ $selectedBed->statusLabel() }} and cannot take a patient right now.</p>
                        @endif
                        @can('wards.update')<a href="{{ route('beds.edit', $selectedBed) }}" class="btn-ghost mt-3 w-full justify-center"><x-icon name="pencil" class="h-4 w-4" /> Edit Bed</a>@endcan
                    @endif
                @else
                    <p class="text-sm text-slate-500">Select a bed to see its details here.</p>
                @endif
            </div>
        </div>

        <p class="mt-5 text-xs text-slate-400">Bed charges (PKR/day) are stored now and billed in Phase 5, as approved in the Phase 3 plan.</p>
    @endif
</x-app-layout>
