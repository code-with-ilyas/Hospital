<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('hr.payroll.index') }}" class="hover:text-navy-900 dark:hover:text-white">Payroll</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $payroll->periodLabel() }}</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Payroll · {{ $payroll->period_start->format('d-m-Y') }} → {{ $payroll->period_end->format('d-m-Y') }}</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $payroll->periodLabel() }} <span class="badge {{ $payroll->statusBadgeClasses() }} align-middle">{{ $payroll->isFinalized() ? 'Finalized · Locked' : 'Draft' }}</span></h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Doctor commission is calculated only on collected billing (payments + advances − refunds); baqaya earns nothing. Approved leave is never deducted.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if(! $payroll->isFinalized())
                    <form method="POST" action="{{ route('hr.payroll.regenerate', $payroll) }}">@csrf<button class="btn-ghost"><x-icon name="refresh-cw" class="h-4 w-4" /> Regenerate</button></form>
                    @can('hr.payroll_finalize')<form method="POST" action="{{ route('hr.payroll.finalize', $payroll) }}" onsubmit="return confirm('Finalize and lock this payroll? Figures will no longer change.')">@csrf<button class="btn-teal"><x-icon name="lock" class="h-4 w-4" /> Finalize Payroll</button></form>@endcan
                @else
                    <span class="btn-ghost pointer-events-none">Finalized {{ $payroll->finalized_at?->format('d-m-Y') }} by {{ $payroll->finalizer?->name }}</span>
                @endif
            </div>
        </div>
    </x-slot>
    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="card border-t-4 !border-t-navy-900 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Total Gross</p><p class="kpi-value mt-2">{{ \App\Support\Money::pkr((int) $payroll->total_gross_paisa) }}</p></div>
        <div class="card border-t-4 !border-t-red-500 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Total Deductions</p><p class="kpi-value mt-2">{{ \App\Support\Money::pkr((int) $payroll->total_deductions_paisa) }}</p></div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5"><p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Total Net Pay</p><p class="kpi-value mt-2">{{ $payroll->netLabel() }}</p></div>
    </div>

    <div class="mt-6" x-data="payrollSearch()">
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <div class="relative w-full max-w-md">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off" placeholder="Live search — employee…" class="hms-input pl-9">
            </div>
        </div>
        <div id="payslip-list" @click="interceptPagination($event)">@include('hr.payroll._payslips_list')</div>
    </div>

    <div class="mt-8 grid gap-6 xl:grid-cols-2">
        @if(! $payroll->isFinalized())
            <form method="POST" action="{{ route('hr.payroll.adjustments.store', $payroll) }}" class="card h-fit p-6">
                @csrf
                <h2 class="font-bold text-slate-900 dark:text-white">Overtime / Addition / Deduction</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-3">
                    <div><label class="hms-label">Employee</label><select name="employee_id" required class="hms-input"><option value="">— Select —</option>@foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}</option>@endforeach</select></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="hms-label">Type</label><select name="type" required class="hms-input">@foreach(\App\Models\HrPayrollAdjustment::TYPES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                        <div><label class="hms-label">Amount (PKR)</label><input name="amount" type="number" step="0.01" min="0.01" required class="hms-input"></div>
                    </div>
                    <div><label class="hms-label">Description</label><input name="description" required class="hms-input"></div>
                    <button class="btn-teal w-full justify-center">Add &amp; Recalculate</button>
                </div>
            </form>
        @endif
        <div class="card h-fit p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Adjustments</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4 space-y-2">
                @forelse($adjustments as $adj)
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                        <span class="text-sm"><strong>{{ $adj->employee->name }}</strong> · {{ \App\Models\HrPayrollAdjustment::TYPES[$adj->type] }} · {{ $adj->description }}</span>
                        <span class="flex items-center gap-2"><span class="font-semibold {{ $adj->type === 'deduction' ? 'text-red-600' : 'text-emerald-600' }}">{{ $adj->type === 'deduction' ? '−' : '+' }}{{ $adj->amountLabel() }}</span>
                        @if(! $payroll->isFinalized())<form method="POST" action="{{ route('hr.payroll.adjustments.destroy', [$payroll, $adj]) }}">@csrf @method('DELETE')<button class="btn-ghost !px-2 !py-1 text-xs text-red-600">Remove</button></form>@endif</span>
                    </div>
                @empty<p class="text-sm text-slate-500">No adjustments for this month.</p>@endforelse
            </div>
            <div class="mt-3">{{ $adjustments->links() }}</div>
        </div>
    </div>

    @if($payroll->isFinalized())
        @can('hr.payroll_unlock')
            <form method="POST" action="{{ route('hr.payroll.unlock', $payroll) }}" class="card mt-6 border-red-200 p-6" onsubmit="return confirm('Unlock this finalized payroll? This is recorded in the Audit Log.')">
                @csrf
                <h2 class="font-bold text-red-700 dark:text-red-300">Admin Unlock</h2><div class="teal-rule !mt-2"></div>
                <p class="mt-2 text-sm text-slate-500">Unlocking is Admin-only, needs a reason, and is blocked once any payslip is paid.</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <input name="unlock_reason" required placeholder="Reason for unlocking…" class="hms-input max-w-md">
                    <button class="btn-ghost text-red-600">Unlock Payroll</button>
                </div>
            </form>
        @endcan
    @endif

    <script>
        function payrollSearch() {
            return {
                q: '',
                async fetchResults(url = null) {
                    const target = url || ('{{ route('hr.payroll.show', $payroll) }}?partial=1&q=' + encodeURIComponent(this.q));
                    try { const res = await fetch(target, { headers: { 'Accept': 'text/html' } }); document.getElementById('payslip-list').innerHTML = await res.text(); } catch (e) {}
                },
                interceptPagination(event) {
                    const link = event.target.closest('a[href*="page="]'); if (!link) return; event.preventDefault();
                    const url = new URL(link.href); url.searchParams.set('partial', '1'); url.searchParams.set('q', this.q);
                    this.fetchResults(url.toString());
                }
            };
        }
    </script>
</x-app-layout>
