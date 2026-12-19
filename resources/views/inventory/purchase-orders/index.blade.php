<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('inventory.index') }}" class="hover:text-navy-900 dark:hover:text-white">Inventory</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Purchase Orders</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 5B · Procurement</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Purchase Orders</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">PO → approval → GRN receiving → vendor bill in Accounts. No stock arrives without an approved PO.</p>
            </div>
            @can('inventory.create')<a href="{{ route('inventory.purchase-orders.create') }}" class="btn-teal"><x-icon name="plus" class="h-4 w-4" /> New Purchase Order</a>@endcan
        </div>
    </x-slot>
    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="card border-t-4 !border-t-amber-500 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Pending Approval</p><p class="kpi-value mt-2">{{ $kpis['pending'] }}</p><p class="mt-1 text-xs text-slate-500">{{ $kpis['pending_value'] }} total</p></div>
        <div class="card border-t-4 !border-t-navy-900 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Open POs</p><p class="kpi-value mt-2">{{ $kpis['open'] }}</p><p class="mt-1 text-xs text-slate-500">Approved / partially received</p></div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">GRNs This Week</p><p class="kpi-value mt-2">{{ $kpis['received_week'] }}</p><p class="mt-1 text-xs text-slate-500">Goods receipts recorded</p></div>
    </div>
    <div class="mt-6" x-data="poSearch()">
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <div class="relative w-full max-w-md">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off" placeholder="Live search — PO number, supplier…" class="hms-input pl-9">
            </div>
            @foreach(['' => 'All', 'draft' => 'Draft', 'pending' => 'Pending', 'approved' => 'Approved', 'received' => 'Received'] as $key => $label)
                <button @click="status = '{{ $key }}'; fetchResults()" :class="status === '{{ $key }}' ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 hover:bg-navy-50 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700'" class="rounded-full px-4 py-2 text-sm font-semibold transition">{{ $label }}</button>
            @endforeach
        </div>
        <div id="po-list" @click="interceptPagination($event)">@include('inventory._po_list')</div>
    </div>
    <script>
        function poSearch() {
            return {
                q: '', status: '',
                async fetchResults(url = null) {
                    const target = url || ('{{ route('inventory.purchase-orders.index') }}?partial=1&q=' + encodeURIComponent(this.q) + '&status=' + encodeURIComponent(this.status));
                    try { const res = await fetch(target, { headers: { 'Accept': 'text/html' } }); document.getElementById('po-list').innerHTML = await res.text(); } catch (e) {}
                },
                interceptPagination(event) {
                    const link = event.target.closest('a[href*="page="]'); if (!link) return; event.preventDefault();
                    const url = new URL(link.href); url.searchParams.set('partial', '1'); url.searchParams.set('q', this.q); url.searchParams.set('status', this.status);
                    this.fetchResults(url.toString());
                }
            };
        }
    </script>
</x-app-layout>
