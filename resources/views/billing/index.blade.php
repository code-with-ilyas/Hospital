<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Billing</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 5A · Billing</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Patient Billing &amp; Invoices</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Charges from OPD, IPD, Pharmacy, Lab, Radiology and OT gather on one invoice — no manual re-typing, no missed charge.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('billing.services.index') }}" class="btn-ghost"><x-icon name="receipt" class="h-4 w-4" /> Services</a>
                @canany(['billing.collect', 'billing.manage'])<a href="{{ route('billing.baqaya') }}" class="btn-ghost"><x-icon name="clock" class="h-4 w-4" /> Baqaya Follow-up</a>@endcanany
                @canany(['billing.collect', 'billing.manage'])<a href="{{ route('accounts.index') }}" class="btn-ghost"><x-icon name="banknote" class="h-4 w-4" /> Accounts</a>@endcanany
                @can('billing.create')<a href="{{ route('billing.create') }}" class="btn-teal"><x-icon name="plus" class="h-4 w-4" /> New Invoice</a>@endcan
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card border-t-4 !border-t-navy-900 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Invoices Today</p>
            <p class="kpi-value mt-2">{{ $kpis['invoices_today'] }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ \App\Support\Money::pkr($kpis['billed_today_paisa']) }} billed today</p>
        </div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Collected Today</p>
            <p class="kpi-value mt-2">{{ \App\Support\Money::pkr($kpis['collected_today_paisa']) }}</p>
            <p class="mt-1 text-xs text-slate-500">Payments + advances − refunds</p>
        </div>
        <div class="card border-t-4 !border-t-red-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Outstanding (Baqaya)</p>
            <p class="kpi-value mt-2">{{ \App\Support\Money::pkr($kpis['outstanding_paisa']) }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $kpis['outstanding_patients'] }} patient(s) with balance</p>
        </div>
        <div class="card border-t-4 !border-t-amber-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Discounts Today</p>
            <p class="kpi-value mt-2">{{ \App\Support\Money::pkr($kpis['discounts_today_paisa']) }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $kpis['pending_discounts'] }} approval request(s) pending</p>
        </div>
    </div>

    <div class="mt-5 flex items-start gap-3 rounded-3xl bg-amber-50 px-5 py-4 ring-1 ring-amber-200 dark:bg-amber-950/30 dark:ring-amber-900">
        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-amber-500 text-white"><x-icon name="shield-check" class="h-5 w-5" /></span>
        <p class="text-sm text-amber-900 dark:text-amber-200"><strong>Discount rule:</strong> a cashier can give up to {{ rtrim(rtrim(number_format(\App\Models\Setting::get('billing_discount_limit_percent', 5), 2), '0'), '.') }}% — anything above needs Admin approval with a reason. Every discount is recorded on the invoice and in the Audit Log. A paid invoice can never be edited; corrections are Void or Refund only.</p>
    </div>

    @if($pendingDiscounts->isNotEmpty())
        <div class="card mt-6 p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Discount Approvals Waiting</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4 space-y-3">
                @foreach($pendingDiscounts as $pending)
                    <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('billing.show', $pending->invoice) }}" class="font-semibold text-navy-900 hover:underline dark:text-white">{{ $pending->invoice->invoice_number }}</a>
                            <span class="text-sm text-slate-500"> · {{ $pending->invoice->patient->full_name }} ({{ $pending->invoice->patient->mr_number }})</span>
                            <p class="truncate text-xs text-slate-500">{{ number_format($pending->requested_percent, 2) }}% ({{ $pending->requestedLabel() }}) — {{ $pending->reason }} · requested by {{ $pending->requester?->name }}</p>
                        </div>
                        @can('billing.discount_approve')
                            <form method="POST" action="{{ route('billing.discount.approve', $pending) }}">@csrf<button class="btn-teal !px-4 !py-2 text-xs">Approve</button></form>
                            <form method="POST" action="{{ route('billing.discount.reject', $pending) }}">@csrf<button class="btn-ghost !px-4 !py-2 text-xs">Reject</button></form>
                        @else
                            <span class="badge bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300">Admin approval pending</span>
                        @endcan
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="mt-6" x-data="billingSearch()">
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <div class="relative w-full max-w-md">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off"
                       placeholder="Live search — patient, MR, phone, invoice…" class="hms-input pl-9">
            </div>
            @foreach(['' => 'All', 'unpaid' => 'Unpaid', 'partial' => 'Partial', 'paid' => 'Paid', 'void' => 'Void'] as $key => $label)
                <button @click="status = '{{ $key }}'; fetchResults()"
                        :class="status === '{{ $key }}' ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 hover:bg-navy-50 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700'"
                        class="rounded-full px-4 py-2 text-sm font-semibold transition">{{ $label }}</button>
            @endforeach
        </div>

        <div id="billing-list" @click="interceptPagination($event)">
            @include('billing._list')
        </div>
    </div>

    <script>
        function billingSearch() {
            return {
                q: '', status: '',
                async fetchResults(url = null) {
                    const target = url || ('{{ route('billing.index') }}?partial=1&q=' + encodeURIComponent(this.q) + '&status=' + encodeURIComponent(this.status));
                    try {
                        const res = await fetch(target, { headers: { 'Accept': 'text/html' } });
                        document.getElementById('billing-list').innerHTML = await res.text();
                    } catch (e) { /* keep current list on network hiccup */ }
                },
                interceptPagination(event) {
                    const link = event.target.closest('a[href*="page="]');
                    if (!link) return;
                    event.preventDefault();
                    const url = new URL(link.href);
                    url.searchParams.set('partial', '1');
                    url.searchParams.set('q', this.q);
                    url.searchParams.set('status', this.status);
                    this.fetchResults(url.toString());
                }
            };
        }
    </script>
</x-app-layout>
