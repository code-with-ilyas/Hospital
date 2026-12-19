<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Pharmacy</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 4A · Pharmacy</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Pharmacy — Dispensing</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">OPD and IPD prescriptions in one queue. Allergy, batch and expiry are checked by the system before every dispense — expired medicine can never be dispensed.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('pharmacy.medicines') }}" class="btn-ghost"><x-icon name="pill" class="h-4 w-4" /> Medicines</a>
                <a href="{{ route('pharmacy.stock') }}" class="btn-ghost"><x-icon name="package" class="h-4 w-4" /> Stock &amp; Batches</a>
                @can('pharmacy.dispense')<a href="{{ route('pharmacy.walkIn') }}" class="btn-ghost"><x-icon name="receipt" class="h-4 w-4" /> Walk-in Sale</a>@endcan
                @can('pharmacy.create')<a href="{{ route('pharmacy.stock') }}" class="btn-teal"><x-icon name="plus" class="h-4 w-4" /> Receive Stock</a>@endcan
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    {{-- KPI cards (preview Screen 1) --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card border-t-4 !border-t-amber-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Prescriptions Waiting</p>
            <p class="kpi-value mt-2">{{ $kpis['waiting'] }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $kpis['waiting_opd'] }} OPD · {{ $kpis['waiting_ipd'] }} IPD (ward)</p>
        </div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Dispensed Today</p>
            <p class="kpi-value mt-2">{{ $kpis['dispensed_today'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Medicine lines handed out today</p>
        </div>
        <div class="card border-t-4 !border-t-red-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Low Stock Alerts</p>
            <p class="kpi-value mt-2">{{ $kpis['low_stock'] }} <span class="text-base font-semibold text-slate-400">medicines</span></p>
            <p class="mt-1 text-xs text-slate-500">@if($lowStock->isNotEmpty()){{ $lowStock->first()->displayName() }} — {{ $lowStock->first()->stockQuantity() }} left @else All medicines above reorder level @endif</p>
        </div>
        <div class="card border-t-4 !border-t-red-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Expiring in 30 Days</p>
            <p class="kpi-value mt-2">{{ $kpis['expiring'] }} <span class="text-base font-semibold text-slate-400">batches</span></p>
            <p class="mt-1 text-xs text-slate-500">{{ $kpis['expired'] }} batch(es) expired — blocked</p>
        </div>
    </div>

    {{-- Allergy alert first (preview Screen 1) --}}
    @if($allergyAlert)
        <div class="mt-5 flex items-start gap-3 rounded-3xl bg-red-50 px-5 py-4 ring-1 ring-red-200 dark:bg-red-950/30 dark:ring-red-900">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-red-600 text-white"><x-icon name="siren" class="h-5 w-5" /></span>
            <p class="text-sm text-red-900 dark:text-red-200"><strong>ALLERGY ALERT — {{ $allergyAlert['patient']->full_name }} ({{ $allergyAlert['patient']->mr_number }}): {{ $allergyAlert['patient']->allergies }} allergy.</strong>
            The waiting prescription matches this allergy. The system will stop the dispense — confirm with the doctor first, then record the override reason.</p>
        </div>
    @endif

    <div class="mt-6" x-data="pharmacySearch('{{ $tab }}')">
        {{-- Live search + tabs (no Filter/Apply buttons) --}}
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <div class="relative w-full max-w-md">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off"
                       placeholder="Live search — patient, MR, medicine, doctor…" class="hms-input pl-9">
            </div>
            @foreach(['waiting' => ['Waiting', $kpis['waiting']], 'dispensed' => ['Dispensed', $kpis['dispensed_today']], 'ipd' => ['IPD / Ward', $kpis['waiting_ipd']], 'stock' => ['Stock & Batches', null]] as $key => [$label, $count])
                <a href="{{ route('pharmacy.index', ['tab' => $key]) }}"
                   class="rounded-full px-4 py-2 text-sm font-semibold transition {{ $tab === $key ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 hover:bg-navy-50 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700' }}">
                    {{ $label }}@if($count !== null) <span class="ml-1 rounded-full {{ $tab === $key ? 'bg-white/20' : 'bg-navy-50 dark:bg-navy-800' }} px-1.5 py-0.5 text-[11px] font-bold">{{ $count }}</span>@endif
                </a>
            @endforeach
        </div>

        @if($tab === 'dispensed')
            <div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
                <thead><tr><th>Patient</th><th>Medicine</th><th class="hidden md:table-cell">Batch</th><th>Qty</th><th>Amount</th><th>Dispensed</th><th class="text-right">Bill</th></tr></thead>
                <tbody>
                    @forelse($dispensed as $d)
                        <tr>
                            <td class="max-w-[220px]"><span class="block truncate font-semibold">{{ $d->patient?->full_name ?? ($d->bill?->walk_in_name ?: 'Walk-in') }}</span><span class="block text-xs text-slate-500">{{ $d->patient?->mr_number }} · {{ $d->sourceLabel() }}</span></td>
                            <td class="font-semibold">{{ $d->medicine->displayName() }}@if($d->allergy_warning)<span class="badge ml-1 bg-red-600 text-white ring-red-600">Allergy override</span>@endif</td>
                            <td class="hidden md:table-cell">{{ $d->batch->batch_number }}<span class="block text-xs text-slate-400">Exp {{ $d->batch->expiry_date->format('d-m-Y') }}</span></td>
                            <td>{{ $d->quantity }}</td>
                            <td class="whitespace-nowrap">{{ $d->totalLabel() }}</td>
                            <td class="whitespace-nowrap">{{ $d->dispensed_at->format('d-m-Y g:i A') }}<span class="block text-xs text-slate-400">{{ $d->dispenser?->name }}</span></td>
                            <td class="text-right">@if($d->bill)<a href="{{ route('pharmacy.bills.show', $d->bill) }}" class="btn-ghost !px-3 !py-1.5 text-xs">{{ $d->bill->bill_number }}</a>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-10 text-center text-sm text-slate-500">Nothing dispensed yet.</td></tr>
                    @endforelse
                </tbody>
            </table></div></div>
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <p class="text-xs text-slate-500">Showing {{ $dispensed->firstItem() ?? 0 }}–{{ $dispensed->lastItem() ?? 0 }} of {{ $dispensed->total() }} dispensed · 5 per page</p>
                <div>{{ $dispensed->links() }}</div>
            </div>
        @elseif($tab === 'stock')
            @include('pharmacy._batches')
        @else
            <div id="pharmacy-queue" @click="interceptPagination($event)">
                @include('pharmacy._queue')
            </div>
        @endif
    </div>

    @if($tab !== 'stock')
        {{-- Stock batches (FEFO) + Alerts (preview Screen 1 bottom) --}}
        <div class="mt-6 grid gap-6 xl:grid-cols-3">
            <div class="xl:col-span-2">
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Stock Batches — FEFO (first expiry, first use)</h2>
                    <p class="mt-1 text-sm text-slate-500">The system always dispenses the earliest-expiry batch first, so medicine never expires unused.</p>
                    <div class="teal-rule !mt-2"></div>
                    <div class="mt-4">
                        @include('pharmacy._batches', ['compact' => true])
                    </div>
                    <div class="mt-4 flex items-start gap-3 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-100 dark:bg-red-950/30 dark:text-red-300">
                        <x-icon name="shield-check" class="mt-0.5 h-5 w-5 shrink-0" />
                        <p><strong>An expired batch can never be dispensed</strong> — not by anyone, admin included. The check runs inside the dispensing transaction at database level. Expired batches only appear for Return / Destroy with a recorded reason.</p>
                    </div>
                </div>
            </div>
            <div>
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Alerts</h2><div class="teal-rule !mt-2"></div>
                    <p class="mt-2 text-xs text-slate-500">The pharmacist sees these every morning.</p>
                    <div class="mt-4 space-y-2.5 text-sm">
                        @foreach($lowStock as $m)
                            <div class="flex items-center gap-2"><span class="h-2.5 w-2.5 shrink-0 rounded-full bg-red-500"></span><span class="min-w-0 flex-1 truncate font-medium">{{ $m->displayName() }}</span><span class="whitespace-nowrap font-bold text-red-600">{{ $m->stockQuantity() }} {{ $m->unit }}s — reorder</span></div>
                        @endforeach
                        @foreach($expiring as $b)
                            <div class="flex items-center gap-2"><span class="h-2.5 w-2.5 shrink-0 rounded-full bg-amber-500"></span><span class="min-w-0 flex-1 truncate font-medium">{{ $b->medicine->displayName() }} · {{ $b->batch_number }}</span><span class="whitespace-nowrap font-bold text-amber-600">Expiry {{ $b->expiry_date->format('d-m-Y') }}</span></div>
                        @endforeach
                        @foreach($expired as $b)
                            <div class="flex items-center gap-2"><span class="h-2.5 w-2.5 shrink-0 rounded-full bg-red-600"></span><span class="min-w-0 flex-1 truncate font-medium">{{ $b->medicine->displayName() }} · {{ $b->batch_number }}</span><span class="whitespace-nowrap font-bold text-red-600">Expired — blocked</span></div>
                        @endforeach
                        @if($lowStock->isEmpty() && $expiring->isEmpty() && $expired->isEmpty())
                            <div class="flex items-center gap-2"><span class="h-2.5 w-2.5 shrink-0 rounded-full bg-emerald-500"></span><span class="font-medium">All stock healthy</span></div>
                        @endif
                    </div>
                    <div class="mt-5 rounded-2xl bg-tealmed-50 px-4 py-3 text-sm text-tealmed-800 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:text-tealmed-300">
                        <p><strong>On dispense:</strong> batch stock decreases, IPD medicine goes to the Nursing MAR, the pharmacy bill amount is recorded for Phase 5 billing, and after printing the label you return to this page.</p>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <script>
        function pharmacySearch(tab) {
            return {
                q: '', tab: tab,
                async fetchResults(url = null) {
                    const target = url || ('{{ route('pharmacy.index') }}?partial=1&tab=' + encodeURIComponent(this.tab) + '&q=' + encodeURIComponent(this.q));
                    try {
                        const res = await fetch(target, { headers: { 'Accept': 'text/html' } });
                        const el = document.getElementById('pharmacy-queue');
                        if (el) el.innerHTML = await res.text();
                    } catch (e) { /* keep current list on network hiccup */ }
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
