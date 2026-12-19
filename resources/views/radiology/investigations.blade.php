<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('radiology.index') }}" class="hover:text-navy-900 dark:hover:text-white">Radiology</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Investigation Catalog</span>
        </nav>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Investigation Catalog</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">X-Ray, Ultrasound, CT, MRI and ECG investigations with PKR prices and preparation instructions. OPD requests matching a catalog name become studies automatically.</p>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    @can('radiology.create')
        <form method="POST" action="{{ route('radiology.investigations.store') }}" class="card mb-6 p-6">
            @csrf
            <h2 class="font-bold text-slate-900 dark:text-white">Add Investigation</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div><label class="hms-label">Name *</label><input name="name" required value="{{ old('name') }}" class="hms-input" placeholder="e.g. X-Ray Chest PA"></div>
                <div><label class="hms-label">Code *</label><input name="code" required value="{{ old('code') }}" class="hms-input" placeholder="e.g. XR-CHEST"></div>
                <div><label class="hms-label">Modality *</label>
                    <select name="modality" class="hms-input">@foreach(\App\Models\RadiologyInvestigation::MODALITIES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
                </div>
                <div><label class="hms-label">Price (PKR) *</label><input name="price" type="number" step="0.01" min="0" required value="{{ old('price') }}" class="hms-input" placeholder="1500"></div>
                <div><label class="hms-label">Default Room</label><input name="default_room" value="{{ old('default_room') }}" class="hms-input" placeholder="e.g. X-Ray 1"></div>
                <div><label class="hms-label">Duration (minutes)</label><input name="duration_minutes" type="number" min="5" max="480" value="{{ old('duration_minutes', 30) }}" class="hms-input"></div>
                <div class="sm:col-span-2 lg:col-span-3"><label class="hms-label">Preparation Instructions</label><textarea name="preparation_instructions" rows="2" class="hms-input" placeholder="e.g. Come on an empty stomach (6 hours fasting). Bring previous reports.">{{ old('preparation_instructions') }}</textarea></div>
            </div>
            <button class="btn-teal mt-5"><x-icon name="plus" class="h-4 w-4" /> Add to Catalog</button>
        </form>
    @endcan

    <div x-data="invSearch()">
        <div class="relative mb-4 w-full max-w-md">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
            <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off" placeholder="Live search — investigation, code, modality…" class="hms-input pl-9">
        </div>
        <div id="inv-list" @click="interceptPagination($event)">
            @include('radiology._investigations')
        </div>
    </div>

    <script>
        function invSearch() {
            return {
                q: '',
                async fetchResults(url = null) {
                    const target = url || ('{{ route('radiology.investigations') }}?partial=1&q=' + encodeURIComponent(this.q));
                    try {
                        const res = await fetch(target, { headers: { 'Accept': 'text/html' } });
                        document.getElementById('inv-list').innerHTML = await res.text();
                    } catch (e) {}
                },
                interceptPagination(event) {
                    const link = event.target.closest('a[href*="page="]');
                    if (!link) return;
                    event.preventDefault();
                    const url = new URL(link.href);
                    url.searchParams.set('partial', '1');
                    url.searchParams.set('q', this.q);
                    this.fetchResults(url.toString());
                }
            };
        }
    </script>
</x-app-layout>
