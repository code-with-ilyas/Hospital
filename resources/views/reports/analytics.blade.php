<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('reports.index') }}" class="hover:text-navy-900 dark:hover:text-white">Reports</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Analytics</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 7 · Analytics</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Hospital Analytics</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Last 30 days at a glance — revenue, patients, appointments, beds and collections, computed live from hospital data.</p>
            </div>
            <a href="{{ route('reports.index') }}" class="btn-ghost"><x-icon name="arrow-left" class="h-4 w-4" /> All Reports</a>
        </div>
    </x-slot>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach($kpis as $kpi)
            <x-kpi-card :kpi="$kpi" />
        @endforeach
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Revenue Trend — 30 Days</h2><div class="teal-rule !mt-2"></div>
            <div class="relative mt-4 h-64"><canvas data-chart-config='{!! $charts['revenue_trend'] !!}'></canvas></div>
            @if($charts['revenue_trend_empty'])<p class="mt-2 text-center text-xs text-slate-500">No payments recorded in the last 30 days yet.</p>@endif
        </div>
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Patient Registrations — 30 Days</h2><div class="teal-rule !mt-2"></div>
            <div class="relative mt-4 h-64"><canvas data-chart-config='{!! $charts['registrations_trend'] !!}'></canvas></div>
            @if($charts['registrations_trend_empty'])<p class="mt-2 text-center text-xs text-slate-500">No new registrations in the last 30 days yet.</p>@endif
        </div>
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Appointment Status — 30 Days</h2><div class="teal-rule !mt-2"></div>
            <div class="relative mt-4 h-64"><canvas data-chart-config='{!! $charts['appointment_status'] !!}'></canvas></div>
            @if($charts['appointment_status_empty'])<p class="mt-2 text-center text-xs text-slate-500">No appointments in the last 30 days yet.</p>@endif
        </div>
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Department Load — Appointments (30 Days)</h2><div class="teal-rule !mt-2"></div>
            <div class="relative mt-4 h-64"><canvas data-chart-config='{!! $charts['department_load'] !!}'></canvas></div>
            @if($charts['department_load_empty'])<p class="mt-2 text-center text-xs text-slate-500">No department appointments in the last 30 days yet.</p>@endif
        </div>
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Bed Occupancy by Ward (%)</h2><div class="teal-rule !mt-2"></div>
            <div class="relative mt-4 h-64"><canvas data-chart-config='{!! $charts['bed_occupancy'] !!}'></canvas></div>
            @if($charts['bed_occupancy_empty'])<p class="mt-2 text-center text-xs text-slate-500">No wards configured yet.</p>@endif
        </div>
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Collection by Payment Method — 30 Days</h2><div class="teal-rule !mt-2"></div>
            <div class="relative mt-4 h-64"><canvas data-chart-config='{!! $charts['collection_method'] !!}'></canvas></div>
            @if($charts['collection_method_empty'])<p class="mt-2 text-center text-xs text-slate-500">No collections in the last 30 days yet.</p>@endif
        </div>
    </div>
</x-app-layout>
