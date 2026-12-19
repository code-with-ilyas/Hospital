<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('billing.index') }}" class="hover:text-navy-900 dark:hover:text-white">Billing</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Baqaya Follow-up</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 5A · Baqaya</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Outstanding Baqaya Follow-up</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Every unpaid balance, oldest first. Discharge is never blocked by baqaya — the balance stays here for follow-up.</p>
            </div>
            <a href="{{ route('accounts.index') }}" class="btn-ghost"><x-icon name="banknote" class="h-4 w-4" /> Accounts</a>
        </div>
    </x-slot>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach($aging as $bucket => $data)
            <div class="card border-t-4 {{ $bucket === '90+' ? '!border-t-red-600' : ($bucket === '61-90' ? '!border-t-red-400' : ($bucket === '31-60' ? '!border-t-amber-500' : '!border-t-tealmed-600')) }} p-5">
                <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">{{ $bucket }} Days</p>
                <p class="kpi-value mt-2">{{ \App\Support\Money::pkr($data['amount_paisa']) }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $data['count'] }} invoice(s)</p>
            </div>
        @endforeach
    </div>
    <p class="mt-3 text-sm font-semibold text-slate-600 dark:text-slate-300">Total outstanding: <span class="text-red-600">{{ \App\Support\Money::pkr($totalDuePaisa) }}</span></p>

    <div class="mt-6" x-data="baqayaSearch()">
        <div class="mb-4">
            <div class="relative w-full max-w-md">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off"
                       placeholder="Live search — patient, MR, phone, invoice…" class="hms-input pl-9">
            </div>
        </div>
        <div id="baqaya-list" @click="interceptPagination($event)">
            @include('billing._baqaya_list')
        </div>
    </div>

    <script>
        function baqayaSearch() {
            return {
                q: '',
                async fetchResults(url = null) {
                    const target = url || ('{{ route('billing.baqaya') }}?partial=1&q=' + encodeURIComponent(this.q));
                    try {
                        const res = await fetch(target, { headers: { 'Accept': 'text/html' } });
                        document.getElementById('baqaya-list').innerHTML = await res.text();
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
