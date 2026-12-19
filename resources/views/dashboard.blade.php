<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <span>Home</span> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Dashboard</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Overview</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Hospital Dashboard</h1>
                <div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Welcome back, {{ auth()->user()->name }} · {{ now()->format(\App\Models\Setting::get('date_format', 'd-m-Y')) }}</p>
            </div>
            <span class="badge bg-tealmed-50 px-3 py-1.5 text-tealmed-700 ring-1 ring-tealmed-100 dark:bg-tealmed-950/50 dark:ring-tealmed-900">
                <x-icon name="activity" class="h-4 w-4" /> System Live · Phase 1
            </span>
        </div>
    </x-slot>

    {{-- KPI cards --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
        @foreach($kpis as $kpi)
            <x-kpi-card :kpi="$kpi" />
        @endforeach
    </div>


    {{-- Phase 3B: Emergency queue + vitals overdue --}}
    @if(auth()->user()->can('emergency.view') || auth()->user()->can('nursing.view'))
    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        @can('emergency.view')
        <div class="card p-6">
            <div class="flex items-center justify-between">
                <h2 class="font-bold text-slate-900 dark:text-white">Emergency Queue</h2>
                <a href="{{ route('emergency.index') }}" class="text-xs font-semibold text-tealmed-600 hover:underline">Open Emergency →</a>
            </div>
            <div class="mt-4 space-y-2">
                @forelse($erQueue as $visit)
                    <a href="{{ route('emergency.show', $visit) }}" class="flex items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 transition hover:ring-tealmed-200 dark:bg-navy-800/60 dark:ring-navy-700">
                        <span class="h-3 w-3 shrink-0 rounded-full {{ $visit->triageDotClasses() }}"></span>
                        <span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $visit->patient->full_name }}</span><span class="block truncate text-xs text-slate-500">{{ $visit->visit_number }} · {{ $visit->chief_complaint ?: '—' }}</span></span>
                        <span class="badge {{ $visit->triageBadgeClasses() }}">{{ $visit->triageLabel() }}</span>
                        <span class="text-xs font-semibold text-slate-500">{{ $visit->waitingLabel() }}</span>
                    </a>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">No patients in Emergency right now.</p>
                @endforelse
            </div>
        </div>
        @endcan
        @can('nursing.view')
        <div class="card p-6">
            <div class="flex items-center justify-between">
                <h2 class="font-bold text-slate-900 dark:text-white">Vitals Overdue (4 hours+)</h2>
                <a href="{{ route('nursing.ward') }}" class="text-xs font-semibold text-tealmed-600 hover:underline">Open Nursing →</a>
            </div>
            <div class="mt-4 space-y-2">
                @forelse($vitalsOverdue as $adm)
                    <a href="{{ route('admissions.show', $adm) }}#vitals" class="flex items-center gap-3 rounded-2xl bg-amber-50 px-4 py-3 ring-1 ring-amber-100 transition hover:ring-amber-300 dark:bg-amber-950/30 dark:ring-amber-900">
                        <x-icon name="heart-pulse" class="h-5 w-5 shrink-0 text-amber-600" />
                        <span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $adm->patient->full_name }}</span><span class="block truncate text-xs text-slate-500">{{ $adm->ward->name }} · Bed {{ $adm->bed?->bed_number }} · {{ $adm->admission_number }}</span></span>
                        <span class="badge bg-amber-500 text-white ring-amber-500">Record Vitals</span>
                    </a>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">All admitted patients have fresh vitals. Good.</p>
                @endforelse
            </div>
        </div>
        @endcan
    </div>
    @endif

    {{-- Phase 7: Backup status (admins) --}}
    @if($backupStatus)
    <div class="card mt-6 p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="flex items-center gap-2 font-bold text-slate-900 dark:text-white"><x-icon name="database" class="h-5 w-5 text-medical-600" /> Backup Status</h2>
            <a href="{{ route('backups.index') }}" class="text-xs font-semibold text-tealmed-600 hover:underline">Open Backups →</a>
        </div>
        <div class="mt-4 grid gap-4 sm:grid-cols-3">
            <div class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Last Backup</p>
                <p class="mt-1 font-bold text-navy-900 dark:text-white">{{ $backupStatus['last'] ? $backupStatus['last']->created_at->format('d-m-Y h:i A') : 'Never' }}</p>
                <p class="text-xs text-slate-500">{{ $backupStatus['last'] ? $backupStatus['last']->typeLabel() : 'Create the first backup now.' }}</p>
            </div>
            <div class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Size</p>
                <p class="mt-1 font-bold text-navy-900 dark:text-white">{{ $backupStatus['last'] ? $backupStatus['last']->sizeLabel() : '—' }}</p>
                <p class="text-xs text-slate-500">{{ $backupStatus['count'] }} backup(s) stored · keeping {{ $backupStatus['retention'] }}</p>
            </div>
            <div class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Status</p>
                <p class="mt-1 font-bold {{ $backupStatus['last'] ? 'text-tealmed-600' : 'text-red-600' }}">{{ $backupStatus['last'] ? 'Protected' : 'No backup yet' }}</p>
                <p class="text-xs text-slate-500">Daily 02:00 automatic · Asia/Karachi</p>
            </div>
        </div>
    </div>
    @endif

    {{-- Charts --}}
    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="card p-6 lg:col-span-2">
            <div class="flex items-center justify-between">
                <h2 class="font-bold text-slate-900 dark:text-white">Daily Revenue (Last 7 Days)</h2>
                <span class="badge bg-navy-50 text-navy-600 ring-1 ring-navy-100 dark:bg-navy-800 dark:text-slate-300 dark:ring-navy-700">Billing · Phase 5A</span>
            </div>
            <div class="relative mt-4 h-64">
                <canvas data-chart-config='{!! $charts['revenue'] !!}'></canvas>
                @if($charts['revenue_empty'])
                    <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                        <p class="rounded-full bg-white/90 px-4 py-1.5 text-xs font-semibold text-navy-700 ring-1 ring-navy-100 dark:bg-navy-900/90 dark:text-slate-300 dark:ring-navy-700">No collection yet in the last 7 days</p>
                    </div>
                @endif
            </div>
        </div>

        <div class="card p-6">
            <div class="flex items-center justify-between">
                <h2 class="font-bold text-slate-900 dark:text-white">Bed Occupancy</h2>
                @can('wards.view')<a href="{{ route('wards.index') }}" class="text-xs font-semibold text-tealmed-600 hover:underline">Open Bed Board →</a>@endcan
            </div>
            <div class="relative mt-4 h-64">
                <canvas data-chart-config='{!! $charts['beds'] !!}'></canvas>
                @if($charts['beds_empty'])
                    <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                        <p class="rounded-full bg-white/90 px-4 py-1.5 text-xs font-semibold text-navy-700 ring-1 ring-navy-100 dark:bg-navy-900/90 dark:text-slate-300 dark:ring-navy-700">No beds yet — add wards &amp; beds to see occupancy</p>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Patient Registrations</h2>
            <div class="relative mt-4 h-52">
                <canvas data-chart-config='{!! $charts['registrations'] !!}'></canvas>
                @if($charts['registrations_empty'])
                    <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                        <p class="rounded-full bg-white/90 px-4 py-1.5 text-xs font-semibold text-navy-700 ring-1 ring-navy-100 dark:bg-navy-900/90 dark:text-slate-300 dark:ring-navy-700">Patients module · Phase 2</p>
                    </div>
                @endif
            </div>
        </div>

        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Doctors by Department</h2>
            <div class="relative mt-4 h-52">
                <canvas data-chart-config='{!! $charts['departments'] !!}'></canvas>
            </div>
        </div>

        <div class="card p-6">
            <div class="flex items-center justify-between">
                <h2 class="font-bold text-slate-900 dark:text-white">Latest Notifications</h2>
                <a href="{{ route('notifications.index') }}" class="text-xs font-semibold text-medical-600 hover:underline">View all</a>
            </div>
            <div class="mt-4 space-y-3">
                @forelse($notifications as $n)
                    <div class="flex gap-3 rounded-xl bg-slate-50 p-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg {{ $n->type === 'warning' ? 'bg-amber-100 text-amber-600' : ($n->type === 'success' ? 'bg-emerald-100 text-emerald-600' : 'bg-medical-100 text-medical-600') }}">
                            <x-icon name="bell" class="h-4 w-4" />
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $n->title }}</p>
                            <p class="line-clamp-2 text-xs text-slate-500">{{ $n->message }}</p>
                            <p class="mt-1 text-[11px] text-slate-400">{{ $n->created_at->diffForHumans() }}</p>
                        </div>
                    </div>
                @empty
                    <div class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-navy-700">
                        No notifications yet. System alerts will appear here.
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Recent lists --}}
    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="card p-6">
            <div class="flex items-center justify-between">
                <h2 class="font-bold text-slate-900 dark:text-white">Today's Appointments</h2>
                <a href="{{ route('appointments.index') }}" class="text-xs font-semibold text-medical-600 hover:underline">View all</a>
            </div>
            <div class="relative mx-auto mt-2 h-36 max-w-[220px]">
                <canvas data-chart-config='{!! $charts['appointments_status'] !!}'></canvas>
                @if($charts['appointments_status_empty'])
                    <div class="pointer-events-none absolute inset-0 flex items-center justify-center"><p class="rounded-full bg-white/90 px-3 py-1 text-[11px] font-semibold text-navy-700 ring-1 ring-navy-100 dark:bg-navy-900/90 dark:text-slate-300 dark:ring-navy-700">No appointments today yet</p></div>
                @endif
            </div>
            <div class="mt-3 space-y-2">
                @forelse($todayAppointments as $appointment)
                    <a href="{{ route('appointments.index', ['date' => $appointment->date->toDateString()]) }}" class="flex items-center gap-3 rounded-xl bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-100 transition hover:bg-navy-50 dark:bg-navy-800/60 dark:ring-navy-800 dark:hover:bg-navy-800">
                        <span class="shrink-0 font-bold text-tealmed-600">{{ \Illuminate\Support\Carbon::parse($appointment->slot_start)->format('g:i A') }}</span>
                        <span class="min-w-0 flex-1"><span class="block truncate font-semibold">{{ $appointment->patient->full_name }}</span><span class="block truncate text-xs text-slate-400">{{ $appointment->doctor->name }}</span></span>
                        <span class="badge shrink-0 ring-1 {{ $appointment->status === 'completed' ? 'bg-emerald-50 text-emerald-700 ring-emerald-100' : ($appointment->status === 'checked_in' ? 'bg-amber-50 text-amber-700 ring-amber-100' : 'bg-navy-50 text-navy-700 ring-navy-100') }}">{{ $appointment->statusLabel() }}</span>
                    </a>
                @empty
                    <p class="rounded-xl border border-dashed border-slate-300 p-5 text-center text-xs text-slate-500 dark:border-navy-700">No appointments booked for today. <a href="{{ route('appointments.create') }}" class="font-semibold text-tealmed-600 hover:underline">Book one</a>.</p>
                @endforelse
            </div>
        </div>
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Recent Admissions</h2>
            <div class="mt-4 rounded-xl border border-dashed border-slate-300 p-8 text-center dark:border-navy-700">
                <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-tealmed-50 text-tealmed-600 dark:bg-navy-800"><x-icon name="bed-double" class="h-6 w-6" /></span>
                <p class="mt-3 text-sm font-semibold text-slate-700 dark:text-slate-200">IPD module — Phase 3</p>
                <p class="mt-1 text-xs text-slate-500">Admissions and discharges will appear here.</p>
            </div>
        </div>
        <div class="card p-6">
            <div class="flex items-center justify-between">
                <h2 class="font-bold text-slate-900 dark:text-white">Doctors on Record</h2>
                <a href="{{ route('doctors.index') }}" class="text-xs font-semibold text-medical-600 hover:underline">View all</a>
            </div>
            <div class="mt-4 space-y-3">
                @forelse($recentDoctors as $doctor)
                    <div class="flex items-center gap-3">
                        @if($doctor->photoUrl())
                            <img src="{{ $doctor->photoUrl() }}" class="h-10 w-10 rounded-full object-cover" alt="">
                        @else
                            <span class="flex h-10 w-10 items-center justify-center rounded-full bg-gradient-to-br from-medical-600 to-tealmed-600 text-xs font-bold text-white">{{ $doctor->initials() }}</span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $doctor->name }}</p>
                            <p class="truncate text-xs text-slate-500">{{ $doctor->specialization }}</p>
                        </div>
                        <span class="badge {{ $doctor->is_available ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ $doctor->is_available ? 'Available' : 'On Leave' }}</span>
                    </div>
                @empty
                    <p class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-navy-700">No doctors yet. Add doctors from the Doctors page.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
