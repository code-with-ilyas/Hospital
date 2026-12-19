<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('nursing.ward') }}" class="hover:text-navy-900 dark:hover:text-white">Nursing</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">My Patients</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Doctor IPD View</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $myDoctor ? 'My Admitted Patients' : 'Admitted Patients' }}</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $myDoctor ? 'Patients admitted under '.$myDoctor->name.'. Open a patient to write rounds notes, orders, or discharge (own patients).' : 'All currently admitted patients. Open a patient to write rounds notes and orders.' }}</p>
            </div>
            <a href="{{ route('nursing.ward') }}" class="btn-ghost">Nurse Ward View</a>
        </div>
    </x-slot>

    <div class="space-y-4">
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
                        <p class="mt-1 text-xs text-slate-500">{{ $adm->admission_number }} · {{ $adm->patient->mr_number }} · {{ $adm->ward->name }} Bed {{ $adm->bed?->bed_number }} · Day {{ $adm->dayOfStay() }}@if(! $myDoctor) · {{ $adm->doctor->name }}@endif</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('admissions.show', $adm) }}#rounds" class="btn-teal !px-3 !py-1.5 text-xs">Rounds Note</a>
                        <a href="{{ route('admissions.show', $adm) }}#orders" class="btn-ghost !px-3 !py-1.5 text-xs">Orders</a>
                        <a href="{{ route('admissions.show', $adm) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Open IPD</a>
                    </div>
                </div>
            </div>
        @empty
            <div class="card p-10 text-center">
                <x-icon name="stethoscope" class="mx-auto h-10 w-10 text-slate-300" />
                <p class="mt-3 font-semibold text-slate-700 dark:text-slate-200">No admitted patients right now</p>
            </div>
        @endforelse
    </div>
</x-app-layout>
