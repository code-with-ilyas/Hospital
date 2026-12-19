<div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
    <thead><tr><th>Employee</th><th class="hidden md:table-cell">Basic + Allow.</th><th class="hidden sm:table-cell">Commission / OT</th><th class="hidden lg:table-cell">Deductions</th><th>Net Pay</th><th class="text-right">Payslip</th></tr></thead>
    <tbody>
        @forelse($payslips as $payslip)
            <tr>
                <td class="max-w-[220px]"><span class="block truncate font-semibold">{{ $payslip->employee->name }}</span><span class="block text-xs text-slate-500">{{ $payslip->employee->designation }} · P {{ $payslip->present_days }} / A {{ $payslip->absent_days }} / L {{ $payslip->leave_days }}</span></td>
                <td class="hidden whitespace-nowrap md:table-cell">{{ \App\Support\Money::pkr((int) $payslip->basic_paisa + (int) $payslip->allowances_paisa) }}</td>
                <td class="hidden whitespace-nowrap text-emerald-600 sm:table-cell">+{{ \App\Support\Money::pkr((int) $payslip->commission_paisa + (int) $payslip->overtime_paisa + (int) $payslip->additions_paisa) }}</td>
                <td class="hidden whitespace-nowrap text-red-600 lg:table-cell">−{{ \App\Support\Money::pkr((int) $payslip->total_deductions_paisa) }}</td>
                <td class="whitespace-nowrap font-bold">{{ $payslip->netLabel() }}@if($payslip->isPaid())<span class="block text-xs font-medium text-emerald-600">Paid {{ $payslip->paid_at->format('d-m-Y') }}</span>@endif</td>
                <td class="text-right">
                    <div class="flex flex-wrap justify-end gap-1.5">
                        <a href="{{ route('hr.payslips.print', $payslip) }}" target="_blank" class="btn-ghost !px-3 !py-1.5 text-xs">Print</a>
                        <a href="{{ route('hr.payslips.pdf', $payslip) }}" class="btn-ghost !px-3 !py-1.5 text-xs">PDF</a>
                        @if($payroll->isFinalized() && ! $payslip->isPaid())
                            @can('hr.payroll_pay')
                                <form method="POST" action="{{ route('hr.payslips.pay', $payslip) }}" class="flex gap-1">@csrf
                                    <select name="method" class="hms-input !w-auto !px-2 !py-1.5 text-xs">@foreach(\App\Models\BillingExpense::METHODS as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select>
                                    <button class="btn-teal !px-3 !py-1.5 text-xs">Pay</button>
                                </form>
                            @endcan
                        @endif
                    </div>
                </td>
            </tr>
        @empty<tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">No payslips. Generate the payroll first.</td></tr>@endforelse
    </tbody>
</table></div></div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-xs text-slate-500">Showing {{ $payslips->firstItem() ?? 0 }}–{{ $payslips->lastItem() ?? 0 }} of {{ $payslips->total() }} payslips · 5 per page</p>
    <div>{{ $payslips->links() }}</div>
</div>
