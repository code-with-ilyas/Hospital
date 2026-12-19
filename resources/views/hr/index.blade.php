<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">HR &amp; Staff</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 5B · HR &amp; Payroll</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Employees, Attendance &amp; Payroll</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Staff records, daily attendance, leave approvals and monthly payroll — finalized payroll is locked, bank details stay HR/Admin only.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('hr.attendance')<a href="{{ route('hr.attendance') }}" class="btn-ghost"><x-icon name="calendar-days" class="h-4 w-4" /> Attendance</a>@endcan
                <a href="{{ route('hr.leaves') }}" class="btn-ghost"><x-icon name="file-text" class="h-4 w-4" /> Leave Requests</a>
                @can('hr.payroll')<a href="{{ route('hr.payroll.index') }}" class="btn-ghost"><x-icon name="wallet" class="h-4 w-4" /> Payroll</a>@endcan
                @can('hr.create')<a href="{{ route('hr.employees.create') }}" class="btn-teal"><x-icon name="plus" class="h-4 w-4" /> Add Employee</a>@endcan
            </div>
        </div>
    </x-slot>

    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card border-t-4 !border-t-navy-900 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Total Staff</p><p class="kpi-value mt-2">{{ $kpis['total_staff'] }}</p><p class="mt-1 text-xs text-slate-500">Active employees</p></div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Present Today</p><p class="kpi-value mt-2">{{ $kpis['present_today'] }}</p><p class="mt-1 text-xs text-slate-500">{{ $kpis['on_leave_today'] }} on approved leave</p></div>
        <div class="card border-t-4 !border-t-amber-500 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Leaves Pending</p><p class="kpi-value mt-2">{{ $kpis['pending_leaves'] }}</p><p class="mt-1 text-xs text-slate-500">Awaiting HR approval</p></div>
        <div class="card border-t-4 !border-t-red-500 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">On Leave Today</p><p class="kpi-value mt-2">{{ $kpis['on_leave_today'] }}</p><p class="mt-1 text-xs text-slate-500">Approved leave only</p></div>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2" x-data="hrSearch()">
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <div class="relative w-full max-w-md">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                    <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off" placeholder="Live search — name, employee no, CNIC, designation…" class="hms-input pl-9">
                </div>
                @foreach(['' => 'All', 'active' => 'Active', 'inactive' => 'Inactive'] as $key => $label)
                    <button @click="status = '{{ $key }}'; fetchResults()" :class="status === '{{ $key }}' ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 hover:bg-navy-50 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700'" class="rounded-full px-4 py-2 text-sm font-semibold transition">{{ $label }}</button>
                @endforeach
            </div>
            <div id="hr-list" @click="interceptPagination($event)">@include('hr._employees_list')</div>
        </div>

        <div class="space-y-6">
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Today's Attendance</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-3">
                    @forelse($todayAttendance as $att)
                        <div class="flex items-center justify-between gap-3"><span class="truncate text-sm font-medium">{{ $att->employee->name }}</span><span class="badge {{ $att->statusBadgeClasses() }}">{{ $att->statusLabel() }}</span></div>
                    @empty
                        <p class="text-sm text-slate-500">No attendance marked yet today.</p>
                    @endforelse
                </div>
                @can('hr.attendance')<a href="{{ route('hr.attendance') }}" class="btn-teal mt-4 w-full justify-center">Mark Attendance</a>@endcan
            </div>
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Leave Requests</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-3">
                    @forelse($pendingLeaves as $leave)
                        <div class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                            <p class="truncate text-sm font-semibold">{{ $leave->employee->name }}</p>
                            <p class="text-xs text-slate-500">{{ $leave->typeLabel() }} · {{ $leave->datesLabel() }}</p>
                            @can('hr.leave_approve')
                                <div class="mt-2 flex gap-2">
                                    <form method="POST" action="{{ route('hr.leaves.approve', $leave) }}">@csrf<button class="btn-teal !px-3 !py-1.5 text-xs">Approve</button></form>
                                    <form method="POST" action="{{ route('hr.leaves.reject', $leave) }}">@csrf<button class="btn-ghost !px-3 !py-1.5 text-xs">Reject</button></form>
                                </div>
                            @endcan
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No pending leave requests.</p>
                    @endforelse
                </div>
                <a href="{{ route('hr.leaves') }}" class="btn-ghost mt-4 w-full justify-center">All Leave Requests</a>
            </div>
        </div>
    </div>

    <script>
        function hrSearch() {
            return {
                q: '', status: '',
                async fetchResults(url = null) {
                    const target = url || ('{{ route('hr.index') }}?partial=1&q=' + encodeURIComponent(this.q) + '&status=' + encodeURIComponent(this.status));
                    try { const res = await fetch(target, { headers: { 'Accept': 'text/html' } }); document.getElementById('hr-list').innerHTML = await res.text(); } catch (e) {}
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
