<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Nursing</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 3B · Nursing</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Nurse Ward View</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Admitted patients by ward. Patients without vitals in the last 4 hours are flagged — record vitals right away.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <span class="badge {{ $overdue->isNotEmpty() ? 'bg-amber-500 text-white ring-amber-500' : 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900' }} px-3 py-1.5"><x-icon name="heart-pulse" class="h-4 w-4" /> {{ $overdue->count() }} vitals overdue</span>
                @can('orders.view')<a href="{{ route('nursing.doctor') }}" class="btn-ghost">Doctor: My Patients</a>@endcan
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    {{-- Ward tabs --}}
    <div class="flex flex-wrap gap-2">
        @foreach($wards as $ward)
            <a href="{{ route('nursing.ward', ['ward' => $ward->id]) }}" class="rounded-full px-4 py-2 text-sm font-semibold transition {{ $wardId == $ward->id ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 hover:ring-tealmed-300 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700' }}">{{ $ward->name }}</a>
        @endforeach
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @forelse($patients as $adm)
                <div class="card p-5">
                    <div class="flex flex-wrap items-start gap-4">
                        <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-navy-50 text-base font-extrabold text-navy-700 ring-1 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700">{{ $adm->patient->initials() }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('admissions.show', $adm) }}" class="font-bold text-slate-900 hover:text-tealmed-700 dark:text-white">{{ $adm->patient->full_name }}</a>
                                <span class="badge {{ $adm->statusBadgeClasses() }}">{{ $adm->statusLabel() }}</span>
                                @if($adm->vitals_overdue)<span class="badge bg-amber-500 text-white ring-amber-500">Vitals overdue</span>@endif
                                @if($adm->patient->allergies)<span class="badge bg-red-600 text-white ring-red-600">Allergy: {{ $adm->patient->allergies }}</span>@endif
                            </p>
                            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $adm->diagnosis ?: '—' }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $adm->admission_number }} · {{ $adm->patient->mr_number }} · {{ $adm->ward->name }} Bed {{ $adm->bed?->bed_number }} · Day {{ $adm->dayOfStay() }} · {{ $adm->doctor->name }}</p>
                            <p class="mt-2 text-xs">
                                @if($adm->latestVital)
                                    <span class="font-semibold text-slate-600 dark:text-slate-300">Last vitals:</span>
                                    <span class="text-slate-500">{{ $adm->latestVital->recorded_at->format('d-m-Y') }} {{ $adm->latestVital->recorded_at->format('g:i A') }} by {{ $adm->latestVital->recorder?->name ?: '—' }}</span>
                                    @if($adm->latestVital->bpLabel())<span class="ml-2 font-semibold {{ $adm->latestVital->isAbnormal('bp_systolic') || $adm->latestVital->isAbnormal('bp_diastolic') ? 'text-orange-600' : 'text-slate-600 dark:text-slate-300' }}">BP {{ $adm->latestVital->bpLabel() }}</span>@endif
                                    @if($adm->latestVital->temperature_f)<span class="ml-2 font-semibold {{ $adm->latestVital->isAbnormal('temperature_f') ? 'text-orange-600' : 'text-slate-600 dark:text-slate-300' }}">{{ $adm->latestVital->temperature_f }}°F</span>@endif
                                    @if($adm->latestVital->pulse)<span class="ml-2 font-semibold {{ $adm->latestVital->isAbnormal('pulse') ? 'text-orange-600' : 'text-slate-600 dark:text-slate-300' }}">Pulse {{ $adm->latestVital->pulse }}</span>@endif
                                    @if($adm->latestVital->spo2)<span class="ml-2 font-semibold {{ $adm->latestVital->isAbnormal('spo2') ? 'text-orange-600' : 'text-slate-600 dark:text-slate-300' }}">SpO₂ {{ $adm->latestVital->spo2 }}%</span>@endif
                                @else
                                    <span class="font-semibold text-amber-600">No vitals recorded yet</span>
                                @endif
                            </p>
                        </div>
                    </div>
                    <div class="mt-4 flex flex-wrap gap-2 border-t border-slate-100 pt-4 dark:border-navy-800">
                        @can('nursing.record')
                            <a href="{{ route('admissions.show', $adm) }}#vitals" class="btn-teal !px-3 !py-1.5 text-xs"><x-icon name="heart-pulse" class="h-3.5 w-3.5" /> Record Vitals</a>
                            <a href="{{ route('admissions.show', $adm) }}#nursing-notes" class="btn-ghost !px-3 !py-1.5 text-xs">Add Note</a>
                            <a href="{{ route('admissions.show', $adm) }}#mar" class="btn-ghost !px-3 !py-1.5 text-xs">MAR</a>
                        @endcan
                        <a href="{{ route('admissions.show', $adm) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Open IPD Detail</a>
                    </div>
                </div>
            @empty
                <div class="card p-10 text-center">
                    <x-icon name="bed-double" class="mx-auto h-10 w-10 text-slate-300" />
                    <p class="mt-3 font-semibold text-slate-700 dark:text-slate-200">No admitted patients in this ward</p>
                    <p class="mt-1 text-sm text-slate-500">Admissions from OPD, Emergency or direct entry will appear here.</p>
                </div>
            @endforelse
        </div>

        <div class="space-y-6">
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Vitals Overdue (4h+)</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-2">
                    @forelse($overdue as $adm)
                        <a href="{{ route('admissions.show', $adm) }}#vitals" class="flex items-center gap-3 rounded-2xl bg-amber-50 px-4 py-3 ring-1 ring-amber-100 transition hover:ring-amber-300 dark:bg-amber-950/30 dark:ring-amber-900">
                            <x-icon name="heart-pulse" class="h-5 w-5 shrink-0 text-amber-600" />
                            <span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $adm->patient->full_name }}</span><span class="block truncate text-xs text-slate-500">{{ $adm->ward->name }} · Bed {{ $adm->bed?->bed_number }}</span></span>
                        </a>
                    @empty
                        <p class="text-sm text-slate-500">All patients have fresh vitals.</p>
                    @endforelse
                </div>
            </div>

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Shift Handover</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-3">
                    @forelse($handovers as $h)
                        <div class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                            <p class="text-xs"><span class="font-bold text-slate-800 dark:text-slate-100">{{ $h->recorder?->name ?: '—' }}</span> <span class="badge bg-navy-50 text-navy-600 ring-navy-100 dark:bg-navy-800 dark:text-slate-300 dark:ring-navy-700">{{ \App\Models\NursingNote::SHIFTS[$h->shift] ?? $h->shift }}</span> <span class="text-slate-400">{{ $h->recorded_at->format('d-m-Y') }} {{ $h->recorded_at->format('g:i A') }}</span>@if($h->admission)<span class="block text-slate-500">{{ $h->admission->patient->full_name }}</span>@endif</p>
                            <p class="mt-1 whitespace-pre-line text-sm text-slate-700 dark:text-slate-200">{{ $h->note }}</p>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No handover notes for this ward yet.</p>
                    @endforelse
                </div>
                @can('nursing.record')
                <form method="POST" action="{{ route('nursing.handover.store') }}" class="mt-5 border-t border-slate-100 pt-5 dark:border-navy-800">
                    @csrf
                    <input type="hidden" name="ward_id" value="{{ $wardId }}">
                    <label class="hms-label">Ward handover note</label>
                    <select name="shift" class="hms-input">@foreach(\App\Models\NursingNote::SHIFTS as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                    <textarea name="note" rows="3" required placeholder="e.g. Bed 12 fever settling, watch SpO2 overnight…" class="hms-input mt-3"></textarea>
                    <button class="btn-teal mt-3 w-full justify-center">Save Handover</button>
                </form>
                @endcan
            </div>
        </div>
    </div>
</x-app-layout>
