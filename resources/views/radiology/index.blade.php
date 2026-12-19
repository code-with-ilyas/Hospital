<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Radiology</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 4B · Radiology</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Radiology</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">The doctor requests a study, reception books the room slot, the technician performs it and uploads images — but the report and images reach the doctor only after Radiologist verification.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('radiology.investigations') }}" class="btn-ghost"><x-icon name="scan" class="h-4 w-4" /> Investigation Catalog</a>
                @can('radiology.create')<a href="{{ route('radiology.studies.create') }}" class="btn-teal"><x-icon name="plus" class="h-4 w-4" /> New Study Request</a>@endcan
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    {{-- KPI cards (preview Screen 3) --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card border-t-4 !border-t-navy-900 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Requests Today</p>
            <p class="kpi-value mt-2">{{ $kpis['today'] }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $kpis['today_xray'] }} X-Ray · {{ $kpis['today_us'] }} Ultrasound · {{ $kpis['today_ct'] }} CT</p>
        </div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Scheduled Slots</p>
            <p class="kpi-value mt-2">{{ $kpis['scheduled'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Upcoming room slots booked</p>
        </div>
        <div class="card border-t-4 !border-t-amber-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Reports Pending</p>
            <p class="kpi-value mt-2">{{ $kpis['pending_reports'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Performed — awaiting report / verification</p>
        </div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Verified Reports Today</p>
            <p class="kpi-value mt-2">{{ $kpis['verified_today'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Visible to doctors now</p>
        </div>
    </div>

    @unless($isRadStaff)
        <div class="mt-5 flex items-start gap-3 rounded-3xl bg-tealmed-50 px-5 py-4 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:ring-tealmed-900">
            <x-icon name="shield-check" class="mt-0.5 h-5 w-5 shrink-0 text-tealmed-700 dark:text-tealmed-300" />
            <p class="text-sm text-tealmed-900 dark:text-tealmed-200"><strong>Verified-only view:</strong> you see reports and images only after the Radiologist verifies them. Studies still in radiology stay hidden here.</p>
        </div>
    @endunless

    {{-- Pending OPD radiology requests inbox (radiology staff) --}}
    @if($pendingOpdRequests->isNotEmpty())
        <div class="card mt-6 p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">OPD Radiology Requests — Awaiting Conversion</h2><div class="teal-rule !mt-2"></div>
            <p class="mt-2 text-xs text-slate-500">These OPD requests did not match the investigation catalog automatically. Pick the catalog investigation to create the study.</p>
            <div class="mt-4 space-y-2.5">
                @foreach($pendingOpdRequests as $req)
                    <form method="POST" action="{{ route('radiology.requests.convert', $req) }}" class="flex flex-wrap items-center gap-2 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                        @csrf
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-bold">{{ $req->test_name }}</span>
                            <span class="block text-xs text-slate-500">{{ $req->visit->patient->full_name }} ({{ $req->visit->patient->mr_number }}) · {{ $req->visit->doctor->name }} · Token {{ $req->visit->token }}</span>
                        </span>
                        <select name="radiology_investigation_id" required class="hms-input w-auto !py-2 text-xs">
                            <option value="">Catalog investigation…</option>
                            @foreach(\App\Models\RadiologyInvestigation::active()->orderBy('name')->get() as $inv)<option value="{{ $inv->id }}">{{ $inv->name }} ({{ $inv->code }})</option>@endforeach
                        </select>
                        <select name="priority" class="hms-input w-auto !py-2 text-xs"><option value="routine">Routine</option><option value="urgent">Urgent</option></select>
                        <button class="btn-teal !py-2 text-xs">Create Study</button>
                    </form>
                @endforeach
            </div>
        </div>
    @endif

    <div class="mt-6" x-data="radSearch('{{ $tab }}')">
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <div class="relative w-full max-w-md">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off" placeholder="Live search — patient, MR, study no, investigation…" class="hms-input pl-9">
            </div>
            @foreach(['all' => 'All Studies', 'requested' => 'Requested', 'scheduled' => 'Scheduled', 'reporting' => 'Reporting', 'verified' => 'Verified'] as $key => $label)
                <a href="{{ route('radiology.index', ['tab' => $key]) }}"
                   class="rounded-full px-4 py-2 text-sm font-semibold transition {{ $tab === $key ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 hover:bg-navy-50 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700' }}">
                    {{ $label }} <span class="ml-1 rounded-full {{ $tab === $key ? 'bg-white/20' : 'bg-navy-50 dark:bg-navy-800' }} px-1.5 py-0.5 text-[11px] font-bold">{{ $tabCounts[$key] ?? 0 }}</span>
                </a>
            @endforeach
        </div>

        <div id="rad-studies" @click="interceptPagination($event)">
            @include('radiology._studies')
        </div>

        <div class="mt-5 flex items-start gap-3 rounded-2xl bg-tealmed-50 px-4 py-3 text-sm text-tealmed-800 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:text-tealmed-300 dark:ring-tealmed-900">
            <x-icon name="shield-check" class="mt-0.5 h-5 w-5 shrink-0" />
            <p><strong>Verified-only protection:</strong> an unverified report or image never appears on the doctor's screen, the patient record, or any print — enforced at query level in the backend, and images are served only through an authorized route from private storage (PACS-ready Study UIDs). The radiologist's name and time print on the report.</p>
        </div>
    </div>

    <script>
        function radSearch(tab) {
            return {
                q: '', tab: tab,
                async fetchResults(url = null) {
                    const target = url || ('{{ route('radiology.index') }}?partial=1&tab=' + encodeURIComponent(this.tab) + '&q=' + encodeURIComponent(this.q));
                    try {
                        const res = await fetch(target, { headers: { 'Accept': 'text/html' } });
                        document.getElementById('rad-studies').innerHTML = await res.text();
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
