<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('pharmacy.index') }}" class="hover:text-navy-900 dark:hover:text-white">Pharmacy</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Stock &amp; Batches</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 4A · Pharmacy</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Stock &amp; Batches — FEFO</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Receive stock by batch and expiry. The earliest-expiry batch dispenses first; expired batches are blocked automatically.</p>
            </div>
            <a href="{{ route('pharmacy.medicines') }}" class="btn-ghost"><x-icon name="pill" class="h-4 w-4" /> Medicines</a>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-5">
        <div class="lg:col-span-2">
            @can('pharmacy.create')
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Receive Stock</h2><div class="teal-rule !mt-2"></div>
                    <form method="POST" action="{{ route('pharmacy.stock.store') }}" class="mt-5 space-y-3">
                        @csrf
                        <div><label class="hms-label">Medicine *</label>
                            <select name="medicine_id" required class="hms-input">
                                <option value="">Select medicine…</option>
                                @foreach($medicines as $m)<option value="{{ $m->id }}" @selected(old('medicine_id', request('medicine_id')) == $m->id)>{{ $m->displayName() }} — {{ $m->stockQuantity() }} in stock</option>@endforeach
                            </select>
                            @if($medicines->isEmpty())<p class="mt-1 text-xs font-semibold text-amber-600">Add a medicine first from the Medicines page.</p>@endif
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="hms-label">Batch Number *</label><input name="batch_number" required value="{{ old('batch_number') }}" class="hms-input" placeholder="e.g. PCM-118"></div>
                            <div><label class="hms-label">Expiry Date *</label><input name="expiry_date" required type="date" value="{{ old('expiry_date') }}" class="hms-input"></div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="hms-label">Quantity *</label><input name="quantity" required type="number" min="1" value="{{ old('quantity') }}" class="hms-input" placeholder="e.g. 500"></div>
                            <div><label class="hms-label">Purchase Price (Rs/unit)</label><input name="purchase_price" type="number" step="0.01" min="0" value="{{ old('purchase_price') }}" class="hms-input" placeholder="e.g. 8"></div>
                        </div>
                        <div><label class="hms-label">Supplier</label><input name="supplier" value="{{ old('supplier') }}" class="hms-input" placeholder="e.g. ABC Pharma Distributors"></div>
                        <div><label class="hms-label">Received Date</label><input name="received_at" type="date" value="{{ old('received_at', now()->toDateString()) }}" class="hms-input"></div>
                        <button class="btn-teal w-full justify-center"><x-icon name="package" class="h-4 w-4" /> Receive Stock</button>
                    </form>
                    <div class="mt-5 rounded-2xl bg-tealmed-50 px-4 py-3 text-sm text-tealmed-800 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:text-tealmed-300">
                        <p><strong>FEFO:</strong> when several batches exist, the system dispenses the earliest expiry first. An already-expired batch is received as BLOCKED — it can only be returned or destroyed with a reason.</p>
                    </div>
                </div>
            @else
                <div class="card p-6"><p class="text-sm text-slate-500">You can view stock. Receiving stock needs the Pharmacy Create permission.</p></div>
            @endcan

            @if($adjustments->isNotEmpty())
                <div class="card mt-6 p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Recent Adjustments</h2><div class="teal-rule !mt-2"></div>
                    <div class="mt-4 space-y-2.5 text-sm">
                        @foreach($adjustments as $adj)
                            <div class="rounded-2xl bg-slate-50 px-3.5 py-2.5 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                                <p class="font-semibold">{{ $adj->batch->medicine->displayName() }} · {{ $adj->batch->batch_number }}</p>
                                <p class="text-xs text-slate-500">{{ $adj->typeLabel() }} · {{ $adj->quantity_change >= 0 ? '+' : '' }}{{ $adj->quantity_change }} → {{ $adj->quantity_after }} · {{ $adj->created_at->format('d-m-Y g:i A') }} · {{ $adj->adjuster?->name }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">{{ $adj->reason }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="lg:col-span-3" x-data="stockSearch()">
            <div class="relative mb-4 w-full max-w-md">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off" placeholder="Live search — medicine, batch, supplier…" class="hms-input pl-9">
            </div>
            <div id="batches-list" @click="interceptPagination($event)">
                @include('pharmacy._batches')
            </div>
        </div>
    </div>

    <script>
        function stockSearch() {
            return {
                q: '',
                async fetchResults(url = null) {
                    const target = url || ('{{ route('pharmacy.stock') }}?partial=1&q=' + encodeURIComponent(this.q));
                    try {
                        const res = await fetch(target, { headers: { 'Accept': 'text/html' } });
                        document.getElementById('batches-list').innerHTML = await res.text();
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
