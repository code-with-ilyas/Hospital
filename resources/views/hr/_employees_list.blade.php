<div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
    <thead><tr><th>Employee</th><th class="hidden md:table-cell">Department</th><th class="hidden sm:table-cell">Shift</th>@can('hr.salary_view')<th class="hidden lg:table-cell">Basic Salary</th>@endcan<th>Status</th><th class="text-right">Open</th></tr></thead>
    <tbody>
        @forelse($employees as $employee)
            <tr>
                <td class="max-w-[240px]"><span class="block truncate font-semibold">{{ $employee->name }}</span><span class="block text-xs text-slate-500">{{ $employee->employee_number }} · {{ $employee->designation }} · Joined {{ $employee->joining_date->format('d-m-Y') }}</span></td>
                <td class="hidden md:table-cell">{{ $employee->departmentLabel() }}</td>
                <td class="hidden sm:table-cell">{{ $employee->shift?->label() ?? '—' }}</td>
                @can('hr.salary_view')<td class="hidden whitespace-nowrap font-semibold lg:table-cell">{{ $employee->basicLabel() }}</td>@endcan
                <td><span class="badge {{ $employee->is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 ring-slate-200 dark:bg-navy-800 dark:text-slate-300' }}">{{ $employee->is_active ? 'Active' : 'Inactive' }}</span></td>
                <td class="text-right"><a href="{{ route('hr.employees.show', $employee) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Open</a></td>
            </tr>
        @empty
            <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">No employees found. Add the first employee with “Add Employee”.</td></tr>
        @endforelse
    </tbody>
</table></div></div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-xs text-slate-500">Showing {{ $employees->firstItem() ?? 0 }}–{{ $employees->lastItem() ?? 0 }} of {{ $employees->total() }} employees · 5 per page</p>
    <div>{{ $employees->links() }}</div>
</div>
