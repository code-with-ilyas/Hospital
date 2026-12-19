<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('hr.index') }}" class="hover:text-navy-900 dark:hover:text-white">HR &amp; Staff</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Leave Requests</span>
        </nav>
        <p class="eyebrow">Phase 5B · HR</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Leave Requests</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Approval checks the yearly balance on the server and marks attendance “On Leave” — approved leave is never deducted in payroll.</p>
    </x-slot>
    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2" x-data="leaveSearch()">
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <div class="relative w-full max-w-md">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                    <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off" placeholder="Live search — employee, reason…" class="hms-input pl-9">
                </div>
                @foreach(['' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $key => $label)
                    <button @click="status = '{{ $key }}'; fetchResults()" :class="status === '{{ $key }}' ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-white text-navy-900 ring-1 ring-navy-200 hover:bg-navy-50 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700'" class="rounded-full px-4 py-2 text-sm font-semibold transition">{{ $label }}</button>
                @endforeach
            </div>
            <div id="leave-list" @click="interceptPagination($event)">@include('hr._leaves_list')</div>
        </div>
        @can('hr.create')
            <form method="POST" action="{{ route('hr.leaves.store') }}" class="card h-fit p-6">
                @csrf
                <h2 class="font-bold text-slate-900 dark:text-white">New Leave Request</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-4">
                    <div><label class="hms-label">Employee *</label><select name="employee_id" required class="hms-input"><option value="">— Select —</option>@foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->name }} ({{ $e->employee_number }})</option>@endforeach</select></div>
                    <div><label class="hms-label">Leave Type *</label><select name="leave_type" required class="hms-input">@foreach(\App\Models\HrLeaveRequest::TYPES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                    <div><label class="hms-label">From *</label><input name="from_date" type="date" required class="hms-input"></div>
                    <div><label class="hms-label">To *</label><input name="to_date" type="date" required class="hms-input"></div>
                    <div><label class="hms-label">Reason *</label><textarea name="reason" rows="2" required class="hms-input"></textarea></div>
                    <button class="btn-teal w-full justify-center">Record Request</button>
                </div>
            </form>
        @endcan
    </div>
    <script>
        function leaveSearch() {
            return {
                q: '', status: '',
                async fetchResults(url = null) {
                    const target = url || ('{{ route('hr.leaves') }}?partial=1&q=' + encodeURIComponent(this.q) + '&status=' + encodeURIComponent(this.status));
                    try { const res = await fetch(target, { headers: { 'Accept': 'text/html' } }); document.getElementById('leave-list').innerHTML = await res.text(); } catch (e) {}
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
