<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('hr.index') }}" class="hover:text-navy-900 dark:hover:text-white">HR &amp; Staff</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $employee->name }}</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">{{ $employee->employee_number }} · {{ $employee->designation }}</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $employee->name }}</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $employee->departmentLabel() }} · Joined {{ $employee->joining_date->format('d-m-Y') }} · {{ $employee->shift?->label() ?? 'No shift' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('hr.update')<a href="{{ route('hr.employees.edit', $employee) }}" class="btn-teal"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>@endcan
                @can('hr.delete')<form method="POST" action="{{ route('hr.employees.destroy', $employee) }}" onsubmit="return confirm('Deactivate / delete this employee?')">@csrf @method('DELETE')<button class="btn-ghost text-red-600">Deactivate</button></form>@endcan
            </div>
        </div>
    </x-slot>

    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Employee Record</h2><div class="teal-rule !mt-2"></div>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs font-bold uppercase tracking-widest text-slate-400">CNIC</dt><dd class="mt-1 font-medium">{{ $employee->cnic ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase tracking-widest text-slate-400">Phone</dt><dd class="mt-1 font-medium">{{ $employee->phone ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase tracking-widest text-slate-400">Email</dt><dd class="mt-1 font-medium">{{ $employee->email ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase tracking-widest text-slate-400">Status</dt><dd class="mt-1"><span class="badge {{ $employee->is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-100' : 'bg-slate-100 text-slate-600 ring-slate-200' }}">{{ $employee->is_active ? 'Active' : 'Inactive' }}</span></dd></div>
                    @if($employee->doctor)<div><dt class="text-xs font-bold uppercase tracking-widest text-slate-400">Doctor Commission</dt><dd class="mt-1 font-medium">{{ rtrim(rtrim(number_format($employee->doctor->commission_percent, 2), '0'), '.') }}% on collected billing</dd></div>@endif
                    @if($employee->user)<div><dt class="text-xs font-bold uppercase tracking-widest text-slate-400">Login User</dt><dd class="mt-1 font-medium">{{ $employee->user->name }} · {{ $employee->user->email }}</dd></div>@endif
                    <div class="sm:col-span-2"><dt class="text-xs font-bold uppercase tracking-widest text-slate-400">Address</dt><dd class="mt-1 font-medium">{{ $employee->address ?? '—' }}</dd></div>
                </dl>
            </div>

            @if($canSeeSalary)
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Salary &amp; Bank Details <span class="text-xs font-medium text-slate-400">(HR/Admin only)</span></h2><div class="teal-rule !mt-2"></div>
                    <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs font-bold uppercase tracking-widest text-slate-400">Basic Salary</dt><dd class="mt-1 font-semibold">{{ $employee->basicLabel() }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase tracking-widest text-slate-400">Allowances</dt><dd class="mt-1 font-semibold">{{ \App\Support\Money::pkr($employee->allowancesPaisa()) }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase tracking-widest text-slate-400">Monthly Gross</dt><dd class="mt-1 font-semibold">{{ $employee->grossLabel() }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase tracking-widest text-slate-400">Bank</dt><dd class="mt-1 font-medium">{{ $employee->bank_name ?? '—' }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase tracking-widest text-slate-400">Account Title</dt><dd class="mt-1 font-medium">{{ $employee->bank_account_title ?? '—' }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase tracking-widest text-slate-400">Account / IBAN</dt><dd class="mt-1 font-medium">{{ $employee->bank_iban ?? $employee->bank_account_number ?? '—' }}</dd></div>
                    </dl>
                </div>
            @endif

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Leave History</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4">@include('hr._leaves_list', ['leaves' => $leaves])</div>
            </div>

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Salary Advances</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-2">
                    @forelse($advances as $advance)
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                            <span class="text-sm font-medium">{{ $advance->amountLabel() }} · {{ $advance->advance_date->format('d-m-Y') }}</span>
                            <span class="text-xs text-slate-500">Deduct {{ str_pad($advance->deduct_month, 2, '0', STR_PAD_LEFT) }}/{{ $advance->deduct_year }} · {{ ucfirst($advance->status) }} · remaining {{ \App\Support\Money::pkr($advance->remainingPaisa()) }}</span>
                        </div>
                    @empty<p class="text-sm text-slate-500">No salary advances.</p>@endforelse
                </div>
                <div class="mt-3">{{ $advances->links() }}</div>
                @can('hr.advance')
                    <form method="POST" action="{{ route('hr.advances.store') }}" class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @csrf
                        <input type="hidden" name="employee_id" value="{{ $employee->id }}">
                        <div><label class="hms-label">Advance Amount (PKR)</label><input name="amount" type="number" step="0.01" min="0.01" required class="hms-input"></div>
                        <div><label class="hms-label">Date</label><input name="advance_date" type="date" value="{{ now()->toDateString() }}" required class="hms-input"></div>
                        <div><label class="hms-label">Method</label><select name="method" class="hms-input">@foreach(\App\Models\BillingExpense::METHODS as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                        <div><label class="hms-label">Deduct Month</label><input name="deduct_month" type="number" min="1" max="12" value="{{ now()->addMonth()->month }}" required class="hms-input"></div>
                        <div><label class="hms-label">Deduct Year</label><input name="deduct_year" type="number" value="{{ now()->addMonth()->year }}" required class="hms-input"></div>
                        <div><label class="hms-label">Reason</label><input name="reason" class="hms-input"></div>
                        <div class="sm:col-span-2 lg:col-span-3"><button class="btn-teal">Record Advance</button></div>
                    </form>
                @endcan
            </div>
        </div>

        <div class="space-y-6">
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Attendance — {{ now()->format('F Y') }}</h2><div class="teal-rule !mt-2"></div>
                <dl class="mt-4 space-y-2 text-sm">
                    <div class="flex justify-between"><dt>Present</dt><dd class="font-bold">{{ $summary['present'] }}</dd></div>
                    <div class="flex justify-between"><dt>Absent</dt><dd class="font-bold text-red-600">{{ $summary['absent'] }}</dd></div>
                    <div class="flex justify-between"><dt>Late</dt><dd class="font-bold">{{ $summary['late'] }}</dd></div>
                    <div class="flex justify-between"><dt>Half Day</dt><dd class="font-bold">{{ $summary['half_day'] }}</dd></div>
                    <div class="flex justify-between"><dt>On Leave</dt><dd class="font-bold">{{ $summary['on_leave'] }}</dd></div>
                </dl>
            </div>
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Leave Balances {{ now()->year }}</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-3">
                    @foreach($balances as $type => $b)
                        <div>
                            <div class="flex justify-between text-sm"><span class="font-medium">{{ \App\Models\HrLeaveRequest::TYPES[$type] }}</span><span>{{ $b['balance'] }} / {{ $b['allowance'] }} left</span></div>
                            <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-navy-800"><div class="h-full bg-tealmed-600" style="width: {{ $b['allowance'] > 0 ? round($b['balance'] / $b['allowance'] * 100) : 0 }}%"></div></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
