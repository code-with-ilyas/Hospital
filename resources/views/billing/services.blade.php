<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('billing.index') }}" class="hover:text-navy-900 dark:hover:text-white">Billing</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Services</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 5A · Services Catalog</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Billable Services</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Catalog prices are snapshotted onto charges — changing a price here never changes an invoice already billed.</p>
            </div>
            <a href="{{ route('billing.index') }}" class="btn-ghost"><x-icon name="arrow-left" class="h-4 w-4" /> Back to Billing</a>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    @can('billing.manage')
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Add Service</h2><div class="teal-rule !mt-2"></div>
            <form method="POST" action="{{ route('billing.services.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                @csrf
                <div class="lg:col-span-2"><label class="hms-label">Name *</label><input name="name" class="hms-input" placeholder="e.g. ECG" required></div>
                <div><label class="hms-label">Code</label><input name="code" class="hms-input" placeholder="ECG"></div>
                <div><label class="hms-label">Category *</label>
                    <select name="category" class="hms-input">
                        @foreach(\App\Models\BillingService::CATEGORIES as $category)<option value="{{ $category }}">{{ $category }}</option>@endforeach
                    </select></div>
                <div><label class="hms-label">Price (PKR) *</label><input name="price" type="number" step="0.01" min="0" class="hms-input" required></div>
                <div class="flex items-end gap-3 sm:col-span-2 lg:col-span-5">
                    <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-tealmed-600"> Active</label>
                    <button class="btn-teal"><x-icon name="plus" class="h-4 w-4" /> Add Service</button>
                </div>
            </form>
            <p class="mt-3 text-xs text-slate-500">Tip: create a service named exactly like an OT procedure (e.g. “Appendectomy”) to price completed surgeries, or code <strong>DOCTOR-VISIT</strong> to set the IPD doctor-visit rate.</p>
        </div>
    @endcan

    <div class="mt-6" x-data="servicesSearch()">
        <div class="mb-4">
            <div class="relative w-full max-w-md">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off"
                       placeholder="Live search — service, code, category…" class="hms-input pl-9">
            </div>
        </div>
        <div id="services-list" @click="interceptPagination($event)">
            @include('billing._services_list')
        </div>
    </div>

    <script>
        function servicesSearch() {
            return {
                q: '',
                async fetchResults(url = null) {
                    const target = url || ('{{ route('billing.services.index') }}?partial=1&q=' + encodeURIComponent(this.q));
                    try {
                        const res = await fetch(target, { headers: { 'Accept': 'text/html' } });
                        document.getElementById('services-list').innerHTML = await res.text();
                    } catch (e) { /* keep current list */ }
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
