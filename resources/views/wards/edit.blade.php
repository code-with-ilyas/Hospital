<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('wards.index') }}" class="hover:text-navy-900 dark:hover:text-white">Wards &amp; Beds</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Edit {{ $ward->name }}</span>
        </nav>
        <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Edit Ward</h1><div class="teal-rule !mt-3"></div>
    </x-slot>

    <form method="POST" action="{{ route('wards.update', $ward) }}" class="card max-w-3xl p-6">
        @csrf @method('PUT')
        @include('wards._form')
        <div class="mt-6 flex flex-wrap gap-2">
            <button class="btn-teal"><x-icon name="check" class="h-4 w-4" /> Save Ward</button>
            <a href="{{ route('wards.index', ['ward' => $ward->id]) }}" class="btn-ghost">Cancel</a>
        </div>
    </form>
</x-app-layout>
