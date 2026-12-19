<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('reports.index') }}" class="hover:text-navy-900 dark:hover:text-white">Reports</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $report['definition']['group'] }}</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">{{ $report['definition']['group'] }} Report</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $report['definition']['title'] }}</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $report['definition']['description'] }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('reports.print', array_merge(['report' => $report['definition']['key']], $report['filters'])) }}" class="btn-ghost"><x-icon name="printer" class="h-4 w-4" /> Print</a>
                @if($canExport)
                    <a href="{{ route('reports.pdf', array_merge(['report' => $report['definition']['key']], $report['filters'])) }}" class="btn-ghost"><x-icon name="file-text" class="h-4 w-4" /> PDF</a>
                    <a href="{{ route('reports.excel', array_merge(['report' => $report['definition']['key']], $report['filters'])) }}" class="btn-teal"><x-icon name="download" class="h-4 w-4" /> Excel</a>
                @endif
            </div>
        </div>
    </x-slot>

    {{-- Live-apply filter bar: changing any field reloads the report (no Filter/Apply buttons). --}}
    <form method="GET" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <label class="hms-label" for="from">From</label>
            <input type="date" id="from" name="from" value="{{ $report['filters']['from'] }}" class="hms-input" onchange="this.form.submit()">
        </div>
        <div>
            <label class="hms-label" for="to">To</label>
            <input type="date" id="to" name="to" value="{{ $report['filters']['to'] }}" class="hms-input" onchange="this.form.submit()">
        </div>
        @if($report['definition']['department'])
            <div>
                <label class="hms-label" for="department_id">Department</label>
                <select id="department_id" name="department_id" class="hms-input" onchange="this.form.submit()">
                    <option value="">All Departments</option>
                    @foreach($departments as $department)
                        <option value="{{ $department->id }}" @selected($report['filters']['department_id'] === $department->id)>{{ $department->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        @if($report['definition']['doctor'])
            <div>
                <label class="hms-label" for="doctor_id">Doctor</label>
                <select id="doctor_id" name="doctor_id" class="hms-input" onchange="this.form.submit()">
                    <option value="">All Doctors</option>
                    @foreach($doctors as $doctor)
                        <option value="{{ $doctor->id }}" @selected($report['filters']['doctor_id'] === $doctor->id)>{{ $doctor->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <p class="text-xs text-slate-500 sm:col-span-2 lg:col-span-4">{{ $report['filter_summary'] }} · Generated {{ $report['generated_at']->format('d-m-Y h:i A') }} · {{ $rows->total() }} row(s)</p>
    </form>

    <div class="table-wrap">
        <div class="overflow-x-auto">
            <table class="hms-table">
                <thead>
                    <tr>
                        @foreach($report['columns'] as $label)
                            <th>{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            @foreach($report['columns'] as $key => $label)
                                <td class="{{ $loop->first ? 'font-semibold text-navy-900 dark:text-white' : '' }}">{{ $row[$key] ?? '—' }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($report['columns']) }}" class="py-10 text-center text-slate-500">No data for this period. Try a wider date range.</td></tr>
                    @endforelse
                </tbody>
                @if($rows->total() > 0 && $report['totals'] !== [])
                    <tfoot>
                        <tr class="bg-navy-50 font-bold text-navy-900 dark:bg-navy-800/70 dark:text-white">
                            @foreach($report['columns'] as $key => $label)
                                <td>{{ $loop->first ? 'Total' : ($report['totals'][$key] ?? '') }}</td>
                            @endforeach
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
        <div class="border-t border-slate-200 px-4 py-3 dark:border-navy-800">{{ $rows->links() }}</div>
    </div>
</x-app-layout>
