<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('hr.index') }}" class="hover:text-navy-900 dark:hover:text-white">HR &amp; Staff</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Attendance</span>
        </nav>
        <p class="eyebrow">Phase 5B · HR</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Daily Attendance</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Mark the whole day in one save. Days covered by approved leave stay “On Leave” automatically.</p>
    </x-slot>
    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif

    <form method="GET" action="{{ route('hr.attendance') }}" class="mb-4 flex flex-wrap items-end gap-3">
        <div><label class="hms-label">Date</label><input name="date" type="date" value="{{ $date }}" onchange="this.form.submit()" class="hms-input"></div>
        <p class="pb-2 text-sm text-slate-500">{{ \Illuminate\Support\Carbon::parse($date)->format('l, d-m-Y') }}</p>
    </form>

    <form method="POST" action="{{ route('hr.attendance.store') }}">
        @csrf
        <input type="hidden" name="date" value="{{ $date }}">
        <div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
            <thead><tr><th>Employee</th><th class="hidden md:table-cell">Shift</th><th>Status</th><th class="hidden sm:table-cell">In Time</th><th class="hidden lg:table-cell">Notes</th></tr></thead>
            <tbody>
                @forelse($employees as $employee)
                    @php $row = $marked[$employee->id] ?? null; @endphp
                    <tr>
                        <td class="max-w-[220px]"><span class="block truncate font-semibold">{{ $employee->name }}</span><span class="block text-xs text-slate-500">{{ $employee->employee_number }} · {{ $employee->designation }}</span></td>
                        <td class="hidden md:table-cell">{{ $employee->shift?->label() ?? '—' }}</td>
                        <td>
                            <select name="rows[{{ $employee->id }}][status]" class="hms-input !w-auto min-w-[130px]">
                                <option value="">— Not marked —</option>
                                @foreach(\App\Models\HrAttendance::STATUSES as $key => $label)<option value="{{ $key }}" @selected($row?->status === $key)>{{ $label }}</option>@endforeach
                            </select>
                        </td>
                        <td class="hidden sm:table-cell"><input name="rows[{{ $employee->id }}][in_time]" type="time" value="{{ $row?->in_time ? substr((string) $row->in_time, 0, 5) : '' }}" class="hms-input !w-auto"></td>
                        <td class="hidden lg:table-cell"><input name="rows[{{ $employee->id }}][notes]" value="{{ $row?->notes }}" class="hms-input"></td>
                    </tr>
                @empty<tr><td colspan="5" class="py-10 text-center text-sm text-slate-500">No active employees.</td></tr>@endforelse
            </tbody>
        </table></div></div>
        <button class="btn-teal mt-4"><x-icon name="check" class="h-4 w-4" /> Save Attendance</button>
    </form>

    <div class="card mt-8 p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div><h2 class="font-bold text-slate-900 dark:text-white">Monthly Summary</h2><div class="teal-rule !mt-2"></div></div>
            <form method="GET" action="{{ route('hr.attendance') }}" class="flex items-end gap-2">
                <input type="hidden" name="date" value="{{ $date }}">
                <div><label class="hms-label">Month</label><input name="month" type="number" min="1" max="12" value="{{ $month }}" class="hms-input !w-20"></div>
                <div><label class="hms-label">Year</label><input name="year" type="number" value="{{ $year }}" class="hms-input !w-24"></div>
                <button class="btn-ghost">View</button>
            </form>
        </div>
        <div class="table-wrap mt-4"><div class="overflow-x-hidden"><table class="hms-table w-full">
            <thead><tr><th>Employee</th><th>Present</th><th>Absent</th><th class="hidden sm:table-cell">Late</th><th class="hidden sm:table-cell">Half Day</th><th>On Leave</th></tr></thead>
            <tbody>
                @foreach($summaries as $row)
                    <tr><td class="max-w-[220px]"><span class="block truncate font-semibold">{{ $row['employee']->name }}</span></td><td>{{ $row['summary']['present'] }}</td><td class="font-semibold text-red-600">{{ $row['summary']['absent'] }}</td><td class="hidden sm:table-cell">{{ $row['summary']['late'] }}</td><td class="hidden sm:table-cell">{{ $row['summary']['half_day'] }}</td><td>{{ $row['summary']['on_leave'] }}</td></tr>
                @endforeach
            </tbody>
        </table></div></div>
    </div>
</x-app-layout>
