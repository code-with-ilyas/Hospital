<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Operation Theatre</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 4B · Operation Theatre</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Operation Theatre</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Free time + expected duration scheduling with database-level double-booking protection. A surgery starts only when the pre-op checklist is complete; post-op care continues in IPD.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('ot.schedule')<a href="{{ route('ot.surgeries.create') }}" class="btn-teal"><x-icon name="plus" class="h-4 w-4" /> Schedule Surgery</a>@endcan
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    {{-- KPI cards (preview Screen 4) --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card border-t-4 !border-t-navy-900 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Surgeries Today</p>
            <p class="kpi-value mt-2">{{ $kpis['today'] }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $kpis['emergency_today'] }} emergency · {{ $kpis['completed_today'] }} completed</p>
        </div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Now In Surgery</p>
            <p class="kpi-value mt-2">{{ $kpis['in_progress'] ? $kpis['in_progress']->theatre->name : '—' }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $kpis['in_progress'] ? $kpis['in_progress']->procedure_name.' · '.$kpis['in_progress']->patient->full_name : 'No surgery running' }}</p>
        </div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">{{ $kpis['next_free']['theatre'] ?? 'Theatre' }} Free From</p>
            <p class="kpi-value mt-2">{{ $kpis['next_free'] ? $kpis['next_free']['free_from']->format('g:i A') : '—' }}</p>
            <p class="mt-1 text-xs text-slate-500">Next free slot today</p>
        </div>
        <div class="card border-t-4 !border-t-amber-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Theatre Hours Used · Post-Op in IPD</p>
            <p class="kpi-value mt-2">{{ $kpis['hours_used'] }}h · {{ $kpis['post_op_ipd'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Completed surgery time today · patients in post-op beds</p>
        </div>
    </div>

    {{-- OT board: day view per theatre --}}
    <div class="card mt-6 p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-slate-900 dark:text-white">OT Schedule Board — {{ $date->format('l, d-m-Y') }}</h2><div class="teal-rule !mt-2"></div>
            </div>
            <form method="GET" action="{{ route('ot.index') }}" class="flex items-center gap-2">
                <input type="date" name="date" value="{{ $date->toDateString() }}" class="hms-input !py-2 text-xs" onchange="this.form.submit()">
                <a href="{{ route('ot.index') }}" class="btn-ghost !py-2 text-xs">Today</a>
            </form>
        </div>

        @if($theatres->isEmpty())
            <p class="mt-4 text-sm text-slate-500">No operation theatres yet. Add OT-1, OT-2 below to start scheduling.</p>
        @endif

        <div class="mt-5 grid gap-5 lg:grid-cols-2">
            @foreach($theatres as $theatre)
                @php $blocks = $daySurgeries->where('operation_theatre_id', $theatre->id); @endphp
                <div class="rounded-3xl bg-slate-50 p-4 ring-1 ring-slate-100 dark:bg-navy-800/50 dark:ring-navy-800">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="font-bold text-slate-900 dark:text-white">{{ $theatre->name }}@if($theatre->type) <span class="text-xs font-medium text-slate-400">· {{ $theatre->type }}</span>@endif</h3>
                        <span class="badge ring-1 {{ $theatre->status === 'active' ? 'bg-emerald-50 text-emerald-700 ring-emerald-100' : 'bg-amber-50 text-amber-700 ring-amber-100' }}">{{ $theatre->statusLabel() }}</span>
                    </div>
                    <div class="mt-3 space-y-2.5">
                        @forelse($blocks as $surgery)
                            <a href="{{ route('ot.surgeries.show', $surgery) }}" class="block rounded-2xl px-4 py-3 ring-1 transition hover:ring-tealmed-300 {{ $surgery->status === 'in_progress' ? 'bg-tealmed-50 ring-tealmed-200 dark:bg-tealmed-950/30' : ($surgery->status === 'completed' ? 'bg-navy-50 ring-navy-100 dark:bg-navy-900' : 'bg-white ring-slate-100 dark:bg-navy-900 dark:ring-navy-700') }} {{ in_array($surgery->status, ['cancelled', 'postponed'], true) ? 'opacity-55' : '' }}">
                                <span class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-bold">{{ $surgery->scheduled_at->format('g:i A') }}–{{ $surgery->scheduledEnd()->format('g:i A') }}</span>
                                    <span class="badge ring-1 {{ $surgery->statusBadgeClasses() }}">{{ $surgery->statusLabel() }}</span>
                                    @if($surgery->type === 'emergency')<span class="badge bg-red-600 text-white ring-red-600">EMERGENCY</span>@endif
                                    @if($surgery->status === 'scheduled' && ! $surgery->checklistComplete())<span class="badge bg-amber-50 text-amber-700 ring-1 ring-amber-100">Checklist {{ $surgery->checklistDoneCount() }}/{{ count(\App\Models\Surgery::CHECKLIST) }}</span>@endif
                                </span>
                                <span class="mt-1 block truncate text-sm font-semibold">{{ $surgery->procedure_name }} — {{ $surgery->patient->full_name }}</span>
                                <span class="block truncate text-xs text-slate-500">{{ $surgery->surgeon->name }}@if($surgery->anaesthetist) · Anaesthesia: {{ $surgery->anaesthetist->name }}@endif</span>
                            </a>
                        @empty
                            <p class="rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700 ring-1 ring-emerald-100 dark:bg-emerald-950/30 dark:text-emerald-300">Available — no surgeries booked this day.</p>
                        @endforelse
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-5 flex items-start gap-3 rounded-2xl bg-tealmed-50 px-4 py-3 text-sm text-tealmed-800 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:text-tealmed-300 dark:ring-tealmed-900">
            <x-icon name="shield-check" class="mt-0.5 h-5 w-5 shrink-0" />
            <p><strong>Double-booking protection:</strong> an overlapping surgery in the same theatre (or with the same surgeon/anaesthetist) is rejected by the database transaction — cancelled and completed surgeries free their slot automatically.</p>
        </div>
    </div>

    {{-- Theatres --}}
    <div class="card mt-6 p-6">
        <h2 class="font-bold text-slate-900 dark:text-white">Operation Theatres</h2><div class="teal-rule !mt-2"></div>
        <div class="mt-4 space-y-2.5">
            @foreach($theatres as $theatre)
                <div class="flex flex-wrap items-center gap-2 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-bold">{{ $theatre->name }}</span>
                        <span class="block text-xs text-slate-500">{{ $theatre->type ?: 'General' }} · {{ $theatre->statusLabel() }}</span>
                    </span>
                    @can('ot.update')
                        <form method="POST" action="{{ route('ot.theatres.update', $theatre) }}" class="flex flex-wrap gap-2">
                            @csrf @method('PUT')
                            <input name="name" required value="{{ $theatre->name }}" class="hms-input w-28 !py-2 text-xs">
                            <input name="type" value="{{ $theatre->type }}" class="hms-input w-32 !py-2 text-xs" placeholder="Type">
                            <select name="status" class="hms-input w-auto !py-2 text-xs">
                                <option value="active" @selected($theatre->status === 'active')>Active</option>
                                <option value="maintenance" @selected($theatre->status === 'maintenance')>Maintenance</option>
                            </select>
                            <button class="btn-ghost !py-2 text-xs">Save</button>
                        </form>
                    @endcan
                    @can('ot.delete')
                        <form method="POST" action="{{ route('ot.theatres.destroy', $theatre) }}" onsubmit="return confirm('Remove {{ $theatre->name }}?')">@csrf @method('DELETE')<button class="btn-ghost !py-2 text-xs !text-red-600">Delete</button></form>
                    @endcan
                </div>
            @endforeach
        </div>
        @can('ot.create')
            <form method="POST" action="{{ route('ot.theatres.store') }}" class="mt-4 flex flex-wrap gap-2 border-t border-slate-100 pt-4 dark:border-navy-800">
                @csrf
                <input name="name" required class="hms-input w-32 !py-2 text-xs" placeholder="OT-3">
                <input name="type" class="hms-input w-40 !py-2 text-xs" placeholder="Type (e.g. Ortho)">
                <button class="btn-teal !py-2 text-xs"><x-icon name="plus" class="h-4 w-4" /> Add Theatre</button>
            </form>
        @endcan
    </div>

    {{-- Surgery list --}}
    <div class="mt-6" x-data="otSearch('{{ $tab }}')">
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <div class="relative w-full max-w-md">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off" placeholder="Live search — patient, MR, procedure, surgeon…" class="hms-input pl-9">
            </div>
            @foreach(['upcoming' => 'Upcoming', 'in_progress' => 'In Surgery', 'completed' => 'Completed', 'all' => 'All Surgeries'] as $key => $label)
                <a href="{{ route('ot.index', ['tab' => $key, 'date' => $date->toDateString()]) }}"
                   class="rounded-full px-4 py-2 text-sm font-semibold transition {{ $tab === $key ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 hover:bg-navy-50 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700' }}">
                    {{ $label }} <span class="ml-1 rounded-full {{ $tab === $key ? 'bg-white/20' : 'bg-navy-50 dark:bg-navy-800' }} px-1.5 py-0.5 text-[11px] font-bold">{{ $tabCounts[$key] ?? 0 }}</span>
                </a>
            @endforeach
        </div>
        <div id="ot-surgeries" @click="interceptPagination($event)">
            @include('ot._surgeries')
        </div>
    </div>

    <script>
        function otSearch(tab) {
            return {
                q: '', tab: tab,
                async fetchResults(url = null) {
                    const target = url || ('{{ route('ot.index') }}?partial=1&tab=' + encodeURIComponent(this.tab) + '&q=' + encodeURIComponent(this.q));
                    try {
                        const res = await fetch(target, { headers: { 'Accept': 'text/html' } });
                        document.getElementById('ot-surgeries').innerHTML = await res.text();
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
