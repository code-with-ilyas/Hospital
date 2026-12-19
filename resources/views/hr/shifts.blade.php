<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('hr.index') }}" class="hover:text-navy-900 dark:hover:text-white">HR &amp; Staff</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Shifts</span>
        </nav>
        <p class="eyebrow">Phase 5B · HR</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Shifts</h1><div class="teal-rule !mt-3"></div>
    </x-slot>
    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2">
            <div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
                <thead><tr><th>Shift</th><th>Timing</th><th>Employees</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse($shifts as $shift)
                        <tr><td class="font-semibold">{{ $shift->name }}</td><td>{{ $shift->label() }}</td><td>{{ $shift->employees_count }}</td><td><span class="badge {{ $shift->is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-100' : 'bg-slate-100 text-slate-600 ring-slate-200' }}">{{ $shift->is_active ? 'Active' : 'Inactive' }}</span></td></tr>
                    @empty<tr><td colspan="4" class="py-10 text-center text-sm text-slate-500">No shifts yet.</td></tr>@endforelse
                </tbody>
            </table></div></div>
            <div class="mt-4 flex items-center justify-between"><p class="text-xs text-slate-500">5 per page</p>{{ $shifts->links() }}</div>
        </div>
        @can('hr.create')
            <form method="POST" action="{{ route('hr.shifts.store') }}" class="card h-fit p-6">
                @csrf
                <h2 class="font-bold text-slate-900 dark:text-white">Add Shift</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-4">
                    <div><label class="hms-label">Name *</label><input name="name" required class="hms-input"></div>
                    <div><label class="hms-label">Start Time</label><input name="start_time" type="time" class="hms-input"></div>
                    <div><label class="hms-label">End Time</label><input name="end_time" type="time" class="hms-input"></div>
                    <button class="btn-teal w-full justify-center">Add Shift</button>
                </div>
            </form>
        @endcan
    </div>
</x-app-layout>
