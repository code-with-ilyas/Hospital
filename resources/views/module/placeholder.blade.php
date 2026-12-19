<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">{{ $title }}</span>
        </nav>
        <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $title }}</h1><div class="teal-rule !mt-3"></div>
    </x-slot>

    <div class="card mx-auto max-w-2xl p-10 text-center">
        <span class="mx-auto flex h-20 w-20 items-center justify-center rounded-full bg-navy-900 text-white shadow-lift dark:bg-white dark:text-navy-900">
            <x-icon :name="$icon" class="h-10 w-10" />
        </span>
        <span class="badge mt-6 bg-medical-50 text-medical-700 ring-1 ring-medical-100 dark:bg-medical-950/50">Coming in Phase {{ $phase }}</span>
        <h2 class="mt-3 text-xl font-extrabold text-slate-900 dark:text-white">{{ $title }} module is on the roadmap</h2>
        <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-slate-600 dark:text-slate-300">{{ $description }}</p>
        <div class="mt-6 flex flex-wrap justify-center gap-2 text-xs font-semibold">
            @foreach([1 => 'Foundation', 2 => 'Patients & OPD', 3 => 'IPD & Emergency', 4 => 'Pharmacy & Lab', 5 => 'Billing & HR', 6 => 'Portal & Insurance', 7 => 'Reports', 8 => 'Final Polish'] as $p => $label)
                <span class="badge {{ $p < $phase ? 'bg-emerald-50 text-emerald-700' : ($p === $phase ? 'bg-medical-600 text-white' : 'bg-slate-100 text-slate-500 dark:bg-navy-800') }}">
                    {{ $p < $phase ? '✓' : '' }} Phase {{ $p }} · {{ $label }}
                </span>
            @endforeach
        </div>
        <a href="{{ route('dashboard') }}" class="btn-primary mt-8"><x-icon name="arrow-right" class="h-4 w-4 rotate-180" /> Back to Dashboard</a>
    </div>
</x-app-layout>
