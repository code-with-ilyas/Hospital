<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('pharmacy.index') }}" class="hover:text-navy-900 dark:hover:text-white">Pharmacy</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Medicines</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 4A · Pharmacy</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Medicines Catalog</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Brand + generic name, form, strength, sale price and reorder level. The allergy group (e.g. penicillin) powers the dispense allergy check.</p>
            </div>
            <a href="{{ route('pharmacy.stock') }}" class="btn-teal"><x-icon name="package" class="h-4 w-4" /> Stock &amp; Batches</a>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    @can('pharmacy.create')
        <div class="card mb-6 p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Add Medicine</h2><div class="teal-rule !mt-2"></div>
            <form method="POST" action="{{ route('pharmacy.medicines.store') }}" class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @csrf
                <div><label class="hms-label">Brand Name *</label><input name="name" required value="{{ old('name') }}" class="hms-input" placeholder="e.g. Panadol"></div>
                <div><label class="hms-label">Generic Name</label><input name="generic_name" value="{{ old('generic_name') }}" class="hms-input" placeholder="e.g. Paracetamol"></div>
                <div><label class="hms-label">Form</label><select name="form" class="hms-input"><option value="">Select…</option>@foreach(\App\Models\Medicine::FORMS as $f)<option value="{{ $f }}" @selected(old('form') === $f)>{{ $f }}</option>@endforeach</select></div>
                <div><label class="hms-label">Strength</label><input name="strength" value="{{ old('strength') }}" class="hms-input" placeholder="e.g. 500mg"></div>
                <div><label class="hms-label">Unit *</label><select name="unit" class="hms-input">@foreach(\App\Models\Medicine::UNITS as $u)<option value="{{ $u }}" @selected(old('unit') === $u)>{{ $u }}</option>@endforeach</select></div>
                <div><label class="hms-label">Category</label><input name="category" value="{{ old('category') }}" class="hms-input" placeholder="e.g. Analgesic"></div>
                <div><label class="hms-label">Sale Price (Rs) *</label><input name="sale_price" required type="number" step="0.01" min="0" value="{{ old('sale_price') }}" class="hms-input" placeholder="e.g. 15"></div>
                <div><label class="hms-label">Reorder Level</label><input name="reorder_level" type="number" min="0" value="{{ old('reorder_level') }}" class="hms-input" placeholder="e.g. 100"></div>
                <div><label class="hms-label">Allergy Group</label><input name="allergy_group" value="{{ old('allergy_group') }}" class="hms-input" placeholder="e.g. penicillin"></div>
                <div class="flex items-end gap-3">
                    <label class="flex items-center gap-2 pb-2 text-sm font-medium"><input type="checkbox" name="is_active" value="1" checked class="h-4 w-4 rounded border-slate-300 text-tealmed-600"> Active</label>
                    <button class="btn-teal flex-1 justify-center"><x-icon name="plus" class="h-4 w-4" /> Save Medicine</button>
                </div>
            </form>
        </div>
    @endcan

    <div x-data="medicineSearch()">
        <div class="relative mb-4 w-full max-w-md">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
            <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off" placeholder="Live search — medicine, generic, category…" class="hms-input pl-9">
        </div>
        <div id="medicines-list" @click="interceptPagination($event)">
            @include('pharmacy._medicines')
        </div>
    </div>

    <script>
        function medicineSearch() {
            return {
                q: '',
                async fetchResults(url = null) {
                    const target = url || ('{{ route('pharmacy.medicines') }}?partial=1&q=' + encodeURIComponent(this.q));
                    try {
                        const res = await fetch(target, { headers: { 'Accept': 'text/html' } });
                        document.getElementById('medicines-list').innerHTML = await res.text();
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
