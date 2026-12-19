<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('patients.index') }}" class="hover:text-navy-900 dark:hover:text-white">Patients</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Edit · {{ $patient->mr_number }}</span>
        </nav>
        <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Edit Patient</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $patient->full_name }} · {{ $patient->mr_number }}</p>
    </x-slot>

    <form method="POST" action="{{ route('patients.update', $patient) }}" enctype="multipart/form-data">
        @csrf @method('PUT')
        @include('patients._form')
    </form>
</x-app-layout>
