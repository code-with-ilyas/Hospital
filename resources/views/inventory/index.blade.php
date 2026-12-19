<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Inventory</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 5B · Inventory &amp; Procurement</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">General Inventory &amp; Purchasing</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">General stock separate from Pharmacy — purchasing only through approved Purchase Orders and GRN receiving. Stock never goes negative.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('inventory.suppliers') }}" class="btn-ghost">Suppliers</a>
                <a href="{{ route('inventory.stores') }}" class="btn-ghost">Stores</a>
                <a href="{{ route('inventory.issues') }}" class="btn-ghost">Stock Issues</a>
                <a href="{{ route('inventory.report') }}" class="btn-ghost">Stock Report</a>
                @can('inventory.create')<a href="{{ route('inventory.purchase-orders.create') }}" class="btn-teal"><x-icon name="plus" class="h-4 w-4" /> New Purchase Order</a>@endcan
            </div>
        </div>
    </x-slot>
    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card border-t-4 !border-t-navy-900 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Items in Stock</p><p class="kpi-value mt-2">{{ $kpis['items_in_stock'] }}</p><p class="mt-1 text-xs text-slate-500">Stock value {{ $kpis['stock_value'] }}</p></div>
        <div class="card border-t-4 !border-t-red-500 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Low Stock Alerts</p><p class="kpi-value mt-2">{{ $kpis['low_stock'] }}</p><p class="mt-1 text-xs text-slate-500">At or below reorder level</p></div>
        <div class="card border-t-4 !border-t-amber-500 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">POs Pending Approval</p><p class="kpi-value mt-2">{{ $kpis['pending_pos'] }}</p><p class="mt-1 text-xs text-slate-500">{{ $kpis['pending_po_value'] }} total</p></div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Stock Value (Weighted Avg)</p><p class="kpi-value mt-2">{{ $kpis['stock_value'] }}</p><p class="mt-1 text-xs text-slate-500">Across all stores</p></div>
    </div>

    @if($lowStock->isNotEmpty())
        <div class="mt-5 flex items-start gap-3 rounded-3xl bg-red-50 px-5 py-4 ring-1 ring-red-200 dark:bg-red-950/30 dark:ring-red-900">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-red-500 text-white"><x-icon name="package" class="h-5 w-5" /></span>
            <p class="text-sm text-red-900 dark:text-red-200"><strong>Low stock:</strong>
                @foreach($lowStock->take(3) as $item){{ $item->name }} — {{ $item->stockLabel() }} (reorder {{ $item->reorder_level }})@if(! $loop->last); @endif @endforeach
                @if($lowStock->count() > 3) and {{ $lowStock->count() - 3 }} more.@endif
                <a href="{{ route('inventory.purchase-orders.create') }}" class="font-bold underline">Order now</a></p>
        </div>
    @endif

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2" x-data="invSearch()">
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <div class="relative w-full max-w-md">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                    <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off" placeholder="Live search — item, code, category…" class="hms-input pl-9">
                </div>
                @foreach(['' => 'All Items', 'low' => 'Low Stock'] as $key => $label)
                    <button @click="filter = '{{ $key }}'; fetchResults()" :class="filter === '{{ $key }}' ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 hover:bg-navy-50 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700'" class="rounded-full px-4 py-2 text-sm font-semibold transition">{{ $label }}</button>
                @endforeach
                @can('inventory.create')<a href="{{ route('inventory.items.create') }}" class="btn-ghost !py-2 text-sm">+ Add Item</a>@endcan
            </div>
            <div id="inv-list" @click="interceptPagination($event)">@include('inventory._items_list')</div>
        </div>
        <div class="card h-fit p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Purchase Orders</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4 space-y-3">
                @forelse($recentPos as $po)
                    <a href="{{ route('inventory.purchase-orders.show', $po) }}" class="block rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 hover:bg-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                        <div class="flex items-center justify-between gap-2"><span class="font-semibold">{{ $po->po_number }}</span><span class="badge {{ $po->statusBadgeClasses() }}">{{ $po->statusLabel() }}</span></div>
                        <p class="mt-1 truncate text-xs text-slate-500">{{ $po->supplier->name }} · {{ $po->totalLabel() }}</p>
                    </a>
                @empty<p class="text-sm text-slate-500">No purchase orders yet.</p>@endforelse
            </div>
            <a href="{{ route('inventory.purchase-orders.index') }}" class="btn-ghost mt-4 w-full justify-center">All Purchase Orders</a>
            <div class="mt-4 rounded-2xl bg-tealmed-50 px-4 py-3 text-xs text-tealmed-900 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:text-tealmed-200"><strong>Rule:</strong> PO → approval → GRN receiving → vendor bill in Accounts. The approver and receiver are recorded separately in the Audit Log.</div>
        </div>
    </div>

    <script>
        function invSearch() {
            return {
                q: '', filter: '',
                async fetchResults(url = null) {
                    const target = url || ('{{ route('inventory.index') }}?partial=1&q=' + encodeURIComponent(this.q) + '&filter=' + encodeURIComponent(this.filter));
                    try { const res = await fetch(target, { headers: { 'Accept': 'text/html' } }); document.getElementById('inv-list').innerHTML = await res.text(); } catch (e) {}
                },
                interceptPagination(event) {
                    const link = event.target.closest('a[href*="page="]'); if (!link) return; event.preventDefault();
                    const url = new URL(link.href); url.searchParams.set('partial', '1'); url.searchParams.set('q', this.q); url.searchParams.set('filter', this.filter);
                    this.fetchResults(url.toString());
                }
            };
        }
    </script>
</x-app-layout>
