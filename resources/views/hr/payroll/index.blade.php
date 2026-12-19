<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('hr.index') }}" class="hover:text-navy-900 dark:hover:text-white">HR &amp; Staff</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Payroll</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 5B · HR &amp; Payroll</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Monthly Payroll</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Basic + allowances + doctor commission (collected billing only) − absent &amp; advance deductions = net pay. Finalize locks the month.</p>
            </div>
            <a href="{{ route('hr.doctor-performance') }}" class="btn-ghost"><x-icon name="bar-chart-3" class="h-4 w-4" /> Doctor Performance</a>
        </div>
    </x-slot>
    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card border-t-4 !border-t-navy-900 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Total Staff</p><p class="kpi-value mt-2">{{ $kpis['total_staff'] }}</p><p class="mt-1 text-xs text-slate-500">Active employees</p></div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Payroll — {{ now()->format('M Y') }}</p><p class="kpi-value mt-2">{{ $kpis['current_net'] }}</p><p class="mt-1 text-xs text-slate-500">{{ $kpis['current_status'] }}</p></div>
        <div class="card border-t-4 !border-t-amber-500 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Pending Advances</p><p class="kpi-value mt-2">{{ $kpis['pending_advances'] }}</p><p class="mt-1 text-xs text-slate-500">To be deducted in payroll</p></div>
        <div class="card border-t-4 !border-t-red-500 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Payroll Status</p><p class="kpi-value mt-2">{{ $kpis['current_status'] }}</p><p class="mt-1 text-xs text-slate-500">Current month</p></div>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2">
            <div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
                <thead><tr><th>Month</th><th class="hidden sm:table-cell">Payslips</th><th>Net Total</th><th>Status</th><th class="text-right">Open</th></tr></thead>
                <tbody>
                    @forelse($payrolls as $payroll)
                        <tr>
                            <td class="font-semibold">{{ $payroll->periodLabel() }}<span class="block text-xs font-normal text-slate-400">{{ $payroll->period_start->format('d-m-Y') }} → {{ $payroll->period_end->format('d-m-Y') }}</span></td>
                            <td class="hidden sm:table-cell">{{ $payroll->payslips_count }}</td>
                            <td class="whitespace-nowrap font-bold">{{ $payroll->netLabel() }}</td>
                            <td><span class="badge {{ $payroll->statusBadgeClasses() }}">{{ $payroll->isFinalized() ? 'Finalized · Locked' : 'Draft' }}</span></td>
                            <td class="text-right"><a href="{{ route('hr.payroll.show', $payroll) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Open</a></td>
                        </tr>
                    @empty<tr><td colspan="5" class="py-10 text-center text-sm text-slate-500">No payroll runs yet. Generate the first month.</td></tr>@endforelse
                </tbody>
            </table></div></div>
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3"><p class="text-xs text-slate-500">5 per page</p>{{ $payrolls->links() }}</div>
        </div>
        <div class="space-y-6">
            <form method="POST" action="{{ route('hr.payroll.generate') }}" class="card h-fit p-6">
                @csrf
                <h2 class="font-bold text-slate-900 dark:text-white">Generate Payroll</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 grid grid-cols-2 gap-3">
                    <div><label class="hms-label">Month</label><input name="month" type="number" min="1" max="12" value="{{ now()->month }}" required class="hms-input"></div>
                    <div><label class="hms-label">Year</label><input name="year" type="number" value="{{ now()->year }}" required class="hms-input"></div>
                </div>
                <button class="btn-teal mt-4 w-full justify-center">Generate Draft</button>
                <p class="mt-2 text-xs text-slate-500">Regenerating a draft recalculates payslips; finalized months stay locked.</p>
            </form>
            @can('hr.advance')
                <form method="POST" action="{{ route('hr.advances.store') }}" class="card h-fit p-6">
                    @csrf
                    <h2 class="font-bold text-slate-900 dark:text-white">Salary Advance</h2><div class="teal-rule !mt-2"></div>
                    <div class="mt-4 space-y-3">
                        <div><label class="hms-label">Employee</label><select name="employee_id" required class="hms-input"><option value="">— Select —</option>@foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->name }} ({{ $e->employee_number }})</option>@endforeach</select></div>
                        <div><label class="hms-label">Amount (PKR)</label><input name="amount" type="number" step="0.01" min="0.01" required class="hms-input"></div>
                        <div><label class="hms-label">Date</label><input name="advance_date" type="date" value="{{ now()->toDateString() }}" required class="hms-input"></div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="hms-label">Deduct Month</label><input name="deduct_month" type="number" min="1" max="12" value="{{ now()->addMonth()->month }}" required class="hms-input"></div>
                            <div><label class="hms-label">Deduct Year</label><input name="deduct_year" type="number" value="{{ now()->addMonth()->year }}" required class="hms-input"></div>
                        </div>
                        <div><label class="hms-label">Method</label><select name="method" class="hms-input">@foreach(\App\Models\BillingExpense::METHODS as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                        <div><label class="hms-label">Reason</label><input name="reason" class="hms-input"></div>
                        <button class="btn-ghost w-full justify-center">Record Advance</button>
                    </div>
                </form>
            @endcan
        </div>
    </div>
</x-app-layout>
