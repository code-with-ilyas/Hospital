<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('inventory.index') }}" class="hover:text-navy-900 dark:hover:text-white">Inventory</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Suppliers</span>
        </nav>
        <p class="eyebrow">Phase 5B · Inventory</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Suppliers</h1><div class="teal-rule !mt-3"></div>
    </x-slot>
    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2" x-data="supSearch()">
            <div class="relative mb-4 w-full max-w-md">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off" placeholder="Live search — supplier, contact, phone…" class="hms-input pl-9">
            </div>
            <div id="sup-list" @click="interceptPagination($event)">@include('inventory._suppliers_list')</div>
        </div>
        @can('inventory.create')
            <form method="POST" action="{{ route('inventory.suppliers.store') }}" class="card h-fit p-6">
                @csrf
                <h2 class="font-bold text-slate-900 dark:text-white">Add Supplier</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-3">
                    <div><label class="hms-label">Name *</label><input name="name" required class="hms-input"></div>
                    <div><label class="hms-label">Contact Person</label><input name="contact_person" class="hms-input"></div>
                    <div><label class="hms-label">Phone</label><input name="phone" class="hms-input"></div>
                    <div><label class="hms-label">Email</label><input name="email" type="email" class="hms-input"></div>
                    <div><label class="hms-label">NTN</label><input name="ntn" class="hms-input"></div>
                    <div><label class="hms-label">Address</label><textarea name="address" rows="2" class="hms-input"></textarea></div>
                    <button class="btn-teal w-full justify-center">Add Supplier</button>
                </div>
            </form>
        @endcan
    </div>
    <script>
        function supSearch() {
            return {
                q: '',
                async fetchResults(url = null) {
                    const target = url || ('{{ route('inventory.suppliers') }}?partial=1&q=' + encodeURIComponent(this.q));
                    try { const res = await fetch(target, { headers: { 'Accept': 'text/html' } }); document.getElementById('sup-list').innerHTML = await res.text(); } catch (e) {}
                },
                interceptPagination(event) {
                    const link = event.target.closest('a[href*="page="]'); if (!link) return; event.preventDefault();
                    const url = new URL(link.href); url.searchParams.set('partial', '1'); url.searchParams.set('q', this.q);
                    this.fetchResults(url.toString());
                }
            };
        }
    </script>
</x-app-layout>
