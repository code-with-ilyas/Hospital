<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Ambulance</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 6A · Ambulance</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Ambulance Fleet &amp; Dispatch</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Live fleet board, emergency call entry and trip history. A completed trip's charge lands on the patient's Phase 5 bill by itself.</p>
            </div>
            @can('ambulance.manage')
            <form method="POST" action="{{ route('ambulance.rates.update') }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <div><label class="mb-1 block text-[11px] font-bold uppercase tracking-widest text-slate-500">Base charge (PKR)</label>
                <input type="number" step="0.01" min="0" name="base_charge" value="{{ \App\Support\Money::rupees($baseChargePaisa) }}" class="hms-input w-32"></div>
                <div><label class="mb-1 block text-[11px] font-bold uppercase tracking-widest text-slate-500">Per km (PKR)</label>
                <input type="number" step="0.01" min="0" name="per_km_charge" value="{{ \App\Support\Money::rupees($perKmPaisa) }}" class="hms-input w-28"></div>
                <button class="btn-ghost">Save Rates</button>
            </form>
            @endcan
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card border-t-4 !border-t-emerald-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Available Now</p>
            <p class="kpi-value mt-2">{{ $kpis['available'] }}<span class="text-base text-slate-400"> / {{ $kpis['fleet_total'] }}</span></p>
            <p class="mt-1 text-xs text-slate-500">{{ $kpis['requested'] }} trip request(s) waiting for dispatch</p>
        </div>
        <div class="card border-t-4 !border-t-navy-900 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">On Trip Now</p>
            <p class="kpi-value mt-2">{{ $kpis['active_trips'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Dispatched, en route, picked up or arrived</p>
        </div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Trips Today</p>
            <p class="kpi-value mt-2">{{ $kpis['trips_today'] }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $kpis['completed_today'] }} completed @if($kpis['avg_response'] !== null)· avg response {{ $kpis['avg_response'] }} min @endif</p>
        </div>
        <div class="card border-t-4 !border-t-red-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">In Maintenance</p>
            <p class="kpi-value mt-2">{{ $kpis['maintenance'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Dispatch stays blocked until marked fit</p>
        </div>
    </div>

    <div class="mt-5 flex items-start gap-3 rounded-3xl bg-amber-50 px-5 py-4 ring-1 ring-amber-200 dark:bg-amber-950/30 dark:ring-amber-900">
        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-amber-500 text-white"><x-icon name="shield-check" class="h-5 w-5" /></span>
        <p class="text-sm text-amber-900 dark:text-amber-200"><strong>Safety rules:</strong> one ambulance and one driver can run only one active trip at a time (the database itself refuses a second assignment); a maintenance ambulance cannot be dispatched; a trip cannot close without a hospital arrival time, and times must stay in order. Charge = base {{ \App\Support\Money::pkr($baseChargePaisa) }} + {{ \App\Support\Money::pkr($perKmPaisa) }} per km, posted to the Phase 5 bill on completion.</p>
    </div>

    {{-- Fleet board --}}
    <div class="card mt-6 p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><h2 class="font-bold text-slate-900 dark:text-white">Fleet Board — Live Status</h2><div class="teal-rule !mt-2"></div></div>
            @can('ambulance.manage')
            <details class="w-full sm:w-auto">
                <summary class="btn-teal cursor-pointer list-none"><x-icon name="plus" class="h-4 w-4" /> Add Ambulance</summary>
                <form method="POST" action="{{ route('ambulance.store') }}" class="mt-3 grid gap-3 rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700 sm:grid-cols-2">
                    @csrf
                    <input name="code" required placeholder="Code — AMB-07" class="hms-input">
                    <input name="plate_number" required placeholder="Plate — LHR-1234" class="hms-input">
                    <select name="type" class="hms-input">@foreach(\App\Models\Ambulance::TYPES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
                    <select name="driver_employee_id" class="hms-input"><option value="">Usual driver (optional)</option>@foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}{{ $e->designation ? ' — '.$e->designation : '' }}</option>@endforeach</select>
                    <select name="paramedic_employee_id" class="hms-input"><option value="">Paramedic (optional)</option>@foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}{{ $e->designation ? ' — '.$e->designation : '' }}</option>@endforeach</select>
                    <input name="fuel_notes" placeholder="Fuel status — e.g. Full tank" class="hms-input">
                    <input name="oxygen_notes" placeholder="Oxygen status — e.g. 2 cylinders full" class="hms-input">
                    <button class="btn-teal sm:col-span-2">Add to Fleet</button>
                </form>
            </details>
            @endcan
        </div>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @forelse($fleet as $ambulance)
                <div class="rounded-2xl p-4 ring-1 {{ $ambulance->status === 'available' ? 'bg-emerald-50/60 ring-emerald-100 dark:bg-emerald-950/20 dark:ring-emerald-900' : ($ambulance->status === 'on_trip' ? 'bg-navy-50 ring-navy-100 dark:bg-navy-800/60 dark:ring-navy-700' : 'bg-red-50/60 ring-red-100 dark:bg-red-950/20 dark:ring-red-900') }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-display text-lg font-semibold text-navy-900 dark:text-white">{{ $ambulance->code }} <span class="text-sm font-normal text-slate-500">{{ $ambulance->plate_number }}</span></p>
                        <span class="badge {{ $ambulance->statusBadgeClasses() }}">{{ $ambulance->statusLabel() }}</span>
                    </div>
                    <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $ambulance->typeLabel() }}</p>
                    <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">Driver: <strong>{{ $ambulance->activeTrip?->driver?->name ?? $ambulance->driver?->name ?? '—' }}</strong>@if($ambulance->activeTrip?->paramedic ?? $ambulance->paramedic) · Paramedic: {{ ($ambulance->activeTrip?->paramedic ?? $ambulance->paramedic)?->name }}@endif</p>
                    @if($ambulance->fuel_notes || $ambulance->oxygen_notes)
                        <p class="mt-1 text-xs text-slate-500">{{ $ambulance->fuel_notes }}{{ $ambulance->fuel_notes && $ambulance->oxygen_notes ? ' · ' : '' }}{{ $ambulance->oxygen_notes }}</p>
                    @endif
                    @if($ambulance->activeTrip)
                        <a href="{{ route('ambulance.trips.show', $ambulance->activeTrip) }}" class="mt-2 block rounded-xl bg-white/70 px-3 py-2 text-xs font-semibold text-navy-900 ring-1 ring-navy-100 dark:bg-navy-900/50 dark:text-slate-100 dark:ring-navy-700">
                            {{ $ambulance->activeTrip->trip_number }} — {{ $ambulance->activeTrip->statusLabel() }} · {{ $ambulance->activeTrip->pickup_location }}
                        </a>
                    @endif
                    @if($ambulance->openMaintenance)
                        <p class="mt-2 rounded-xl bg-white/70 px-3 py-2 text-xs font-semibold text-red-700 ring-1 ring-red-100 dark:bg-navy-900/50 dark:text-red-300 dark:ring-red-900">
                            {{ $ambulance->openMaintenance->description }}@if($ambulance->openMaintenance->expected_back_date) · expected back {{ $ambulance->openMaintenance->expected_back_date->format('d-m-Y') }}@endif
                        </p>
                        @can('ambulance.manage')
                        <form method="POST" action="{{ route('ambulance.maintenance.fit', $ambulance->openMaintenance) }}" class="mt-2">@csrf<button class="btn-teal w-full justify-center">Mark Fit — Back in Service</button></form>
                        @endcan
                    @endif
                </div>
            @empty
                <p class="py-8 text-center text-sm text-slate-500 sm:col-span-2 xl:col-span-3">No ambulances yet. Add the first one to the fleet.</p>
            @endforelse
        </div>
    </div>

    {{-- Emergency quick entry --}}
    @can('ambulance.dispatch')
    <div class="card mt-6 p-6">
        <h2 class="font-bold text-slate-900 dark:text-white">Emergency Call — Quick Entry &amp; Dispatch</h2><div class="teal-rule !mt-2"></div>
        <form method="POST" action="{{ route('ambulance.trips.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @csrf
            <div><label class="mb-1 block text-xs font-bold text-slate-500">Caller phone</label><input name="caller_phone" placeholder="0300-1234567" class="hms-input w-full"></div>
            <div><label class="mb-1 block text-xs font-bold text-slate-500">Caller name</label><input name="caller_name" placeholder="Caller name (optional)" class="hms-input w-full"></div>
            <div><label class="mb-1 block text-xs font-bold text-slate-500">Source</label>
                <select name="source" class="hms-input w-full">@foreach(\App\Models\AmbulanceTrip::SOURCES as $key => $label)<option value="{{ $key }}" @selected($key === 'direct_call')>{{ $label }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="mb-1 block text-xs font-bold text-slate-500">Pickup location *</label><input name="pickup_location" required placeholder="House / street / area" class="hms-input w-full"></div>
            <div><label class="mb-1 block text-xs font-bold text-slate-500">Condition</label><input name="condition" placeholder="e.g. Road accident, chest pain" class="hms-input w-full"></div>
            <div><label class="mb-1 block text-xs font-bold text-slate-500">Patient (if known)</label>
                <select name="patient_id" class="hms-input w-full"><option value="">Not registered yet — link later</option>@foreach($patients as $p)<option value="{{ $p->id }}">{{ $p->full_name }} · {{ $p->mr_number }}</option>@endforeach</select></div>
            <div><label class="mb-1 block text-xs font-bold text-slate-500">Ambulance (dispatch now)</label>
                <select name="ambulance_id" class="hms-input w-full"><option value="">Record request only</option>@foreach($fleet as $a)<option value="{{ $a->id }}" @disabled(! $a->isDispatchable())>{{ $a->code }} · {{ $a->plate_number }} — {{ $a->statusLabel() }}</option>@endforeach</select></div>
            <div><label class="mb-1 block text-xs font-bold text-slate-500">Driver</label>
                <select name="driver_employee_id" class="hms-input w-full"><option value="">Ambulance's usual driver</option>@foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}{{ $e->designation ? ' — '.$e->designation : '' }}</option>@endforeach</select></div>
            <div><label class="mb-1 block text-xs font-bold text-slate-500">Distance (km, for charge)</label><input type="number" step="0.01" min="0" name="distance_km" placeholder="0" class="hms-input w-full"></div>
            <div class="sm:col-span-2 xl:col-span-3"><button class="btn-teal"><x-icon name="siren" class="h-4 w-4" /> Record Call &amp; Dispatch</button></div>
        </form>
    </div>
    @endcan

    {{-- Trips --}}
    <div class="card mt-6 p-6" x-data="ambulanceSearch()" x-init="init()">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><h2 class="font-bold text-slate-900 dark:text-white">Trip Log @if($patientFilter)— {{ $patientFilter->full_name }} ({{ $patientFilter->mr_number }}) @endif</h2><div class="teal-rule !mt-2"></div></div>
            @if($patientFilter)<a href="{{ route('ambulance.index') }}" class="btn-ghost">Show All Trips</a>@endif
        </div>
        <div class="mt-4 flex flex-wrap gap-3">
            <div class="relative min-w-[220px] flex-1">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                <input type="text" x-model="q" @input.debounce.300ms="fetchResults()" placeholder="Live search — trip, patient, MR, phone, location…" class="hms-input w-full pl-9">
            </div>
            <select x-model="status" @change="fetchResults()" class="hms-input">
                <option value="">All statuses</option>
                @foreach(\App\Models\AmbulanceTrip::STATUSES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
            </select>
        </div>
        <div id="trips-list" class="mt-4" @click="interceptPagination($event)">
            @include('ambulance._trips_list', ['trips' => $trips])
        </div>
    </div>

    {{-- Maintenance + fuel --}}
    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Maintenance Log</h2><div class="teal-rule !mt-2"></div>
            @canany(['ambulance.manage', 'ambulance.trip.update'])
            <form method="POST" action="{{ route('ambulance.maintenance.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2">
                @csrf
                <select name="ambulance_id" required class="hms-input"><option value="">Select ambulance</option>@foreach($fleet as $a)<option value="{{ $a->id }}">{{ $a->code }} · {{ $a->plate_number }}</option>@endforeach</select>
                <input name="description" required placeholder="Problem — e.g. Brake service" class="hms-input">
                <div><label class="mb-1 block text-xs font-bold text-slate-500">From</label><input type="date" name="from_date" value="{{ now()->toDateString() }}" class="hms-input w-full"></div>
                <div><label class="mb-1 block text-xs font-bold text-slate-500">Expected back</label><input type="date" name="expected_back_date" class="hms-input w-full"></div>
                <div><label class="mb-1 block text-xs font-bold text-slate-500">Cost (PKR)</label><input type="number" step="0.01" min="0" name="cost" class="hms-input w-full"></div>
                <div class="flex items-end"><button class="btn-ghost w-full justify-center">Send to Maintenance</button></div>
            </form>
            @endcanany
            <div class="mt-4 space-y-2">
                @forelse($maintenances as $record)
                    <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $record->ambulance->code }} — {{ $record->description }}</p>
                            <p class="text-xs text-slate-500">{{ $record->from_date->format('d-m-Y') }}@if($record->expected_back_date) → expected {{ $record->expected_back_date->format('d-m-Y') }}@endif · {{ $record->costLabel() }}</p>
                        </div>
                        @if($record->isOpen())
                            <span class="badge bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900">In Maintenance</span>
                            @can('ambulance.manage')<form method="POST" action="{{ route('ambulance.maintenance.fit', $record) }}">@csrf<button class="btn-teal !px-3 !py-1.5 text-xs">Mark Fit</button></form>@endcan
                        @else
                            <span class="badge bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900">Fit {{ $record->marked_fit_at->format('d-m-Y') }}</span>
                        @endif
                    </div>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">No maintenance records yet.</p>
                @endforelse
            </div>
        </div>

        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Fuel Log</h2><div class="teal-rule !mt-2"></div>
            @canany(['ambulance.manage', 'ambulance.trip.update'])
            <form method="POST" action="{{ route('ambulance.fuel.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2">
                @csrf
                <select name="ambulance_id" required class="hms-input"><option value="">Select ambulance</option>@foreach($fleet as $a)<option value="{{ $a->id }}">{{ $a->code }} · {{ $a->plate_number }}</option>@endforeach</select>
                <div><label class="mb-1 block text-xs font-bold text-slate-500">Date</label><input type="date" name="fuel_date" value="{{ now()->toDateString() }}" class="hms-input w-full"></div>
                <div><label class="mb-1 block text-xs font-bold text-slate-500">Litres</label><input type="number" step="0.01" min="0" name="litres" required class="hms-input w-full"></div>
                <div><label class="mb-1 block text-xs font-bold text-slate-500">Cost (PKR)</label><input type="number" step="0.01" min="0" name="cost" class="hms-input w-full"></div>
                <div><label class="mb-1 block text-xs font-bold text-slate-500">Odometer (km)</label><input type="number" min="0" name="odometer_km" class="hms-input w-full"></div>
                <div class="flex items-end"><button class="btn-ghost w-full justify-center">Record Fuel</button></div>
            </form>
            @endcanany
            <div class="mt-4 space-y-2">
                @forelse($fuelLogs as $log)
                    <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $log->ambulance->code }} — {{ rtrim(rtrim(number_format((float) $log->litres, 2), '0'), '.') }} litres · {{ $log->costLabel() }}</p>
                            <p class="text-xs text-slate-500">{{ $log->fuel_date->format('d-m-Y') }}@if($log->odometer_km) · odometer {{ number_format($log->odometer_km) }} km @endif</p>
                        </div>
                    </div>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">No fuel entries yet.</p>
                @endforelse
            </div>
        </div>
    </div>

    <script>
        function ambulanceSearch() {
            return {
                q: '', status: '',
                init() {},
                async fetchResults(url = null) {
                    const target = url || ('{{ route('ambulance.index') }}?partial=1&q=' + encodeURIComponent(this.q) + '&status=' + encodeURIComponent(this.status));
                    try {
                        const res = await fetch(target, { headers: { 'Accept': 'text/html' } });
                        document.getElementById('trips-list').innerHTML = await res.text();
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
