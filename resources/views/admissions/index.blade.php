<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Admissions (IPD)</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 3A · In-Patient Department</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Admissions (IPD)</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Every admitted patient in one place — ward, bed, doctor and admission date. Type a name or MR number and the list filters instantly.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('wards.view')<a href="{{ route('wards.index') }}" class="btn-ghost"><x-icon name="bed" class="h-4 w-4" /> Bed Board</a>@endcan
                @can('ipd.create')<a href="{{ route('admissions.create') }}" class="btn-teal"><x-icon name="plus" class="h-4 w-4" /> New Admission</a>@endcan
            </div>
        </div>
    </x-slot>

    {{-- KPI cards (preview Screen 1) --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card border-t-4 !border-t-navy-900 p-5">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Currently Admitted</p>
            <p class="kpi-value mt-2">{{ $kpis['currently_admitted'] }} <span class="text-sm font-medium text-slate-400">patients</span></p>
            <p class="mt-1 text-xs text-slate-500">Across all wards</p>
        </div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Beds Available</p>
            <p class="kpi-value mt-2">{{ $kpis['beds_available'] }} <span class="text-sm font-medium text-slate-400">/ {{ $kpis['beds_total'] }}</span></p>
            <p class="mt-1 text-xs text-slate-500">Live from the bed board</p>
        </div>
        <div class="card border-t-4 !border-t-amber-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Admissions Today</p>
            <p class="kpi-value mt-2">{{ $kpis['admissions_today'] }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ now()->format('d-m-Y') }}</p>
        </div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Discharges Today</p>
            <p class="kpi-value mt-2">{{ $kpis['discharges_today'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Beds move to Cleaning on discharge</p>
        </div>
    </div>

    <div class="mt-6" x-data="admissionSearch('{{ $status }}')">
        {{-- Live search + status tabs (no Filter/Apply buttons) --}}
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <div class="relative w-full max-w-md">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off"
                       placeholder="Live search — patient name, MR number, phone, bed…" class="hms-input pl-9">
            </div>
            @foreach(['active' => 'All Admitted', 'under_observation' => 'Under Observation', 'under_treatment' => 'Under Treatment', 'discharge_planned' => 'Discharge Planned', 'discharged' => 'Discharged', 'all' => 'All'] as $key => $label)
                <a href="{{ route('admissions.index', ['status' => $key]) }}"
                   class="rounded-full px-4 py-2 text-sm font-semibold transition {{ $status === $key ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 hover:bg-navy-50 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700' }}">
                    {{ $label }} <span class="ml-1 rounded-full {{ $status === $key ? 'bg-white/20' : 'bg-navy-50 dark:bg-navy-800' }} px-1.5 py-0.5 text-[11px] font-bold">{{ $statusCounts[$key] ?? 0 }}</span>
                </a>
            @endforeach
        </div>

        <div id="admissions-list" @click="interceptPagination($event)">
            @include('admissions._list')
        </div>

        <div class="mt-5 flex items-start gap-3 rounded-2xl bg-tealmed-50 px-4 py-3 text-sm text-tealmed-800 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:text-tealmed-300 dark:ring-tealmed-900">
            <x-icon name="shield-check" class="mt-0.5 h-5 w-5 shrink-0" />
            <p><strong>Safety rule — a bed can never be double-allocated.</strong> A bed with a patient on it cannot be given to anyone else; this protection runs at database level, exactly like appointment double-booking protection. On discharge the bed moves to Cleaning, then staff mark it Available with one click.</p>
        </div>
    </div>

    <script>
        function admissionSearch(status) {
            return {
                q: '', status: status,
                async fetchResults(url = null) {
                    const target = url || ('{{ route('admissions.index') }}?partial=1&status=' + encodeURIComponent(this.status) + '&q=' + encodeURIComponent(this.q));
                    try {
                        const res = await fetch(target, { headers: { 'Accept': 'text/html' } });
                        document.getElementById('admissions-list').innerHTML = await res.text();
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
