<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">My Payslips</span>
        </nav>
        <p class="eyebrow">{{ $employee->employee_number }} · {{ $employee->designation }}</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">My Payslips</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Finalized payslips only. Commission is calculated on collected billing.</p>
    </x-slot>
    <div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
        <thead><tr><th>Month</th><th class="hidden sm:table-cell">Gross</th><th class="hidden md:table-cell">Commission</th><th>Net Pay</th><th>Status</th><th class="text-right">Payslip</th></tr></thead>
        <tbody>
            @forelse($payslips as $payslip)
                <tr>
                    <td class="font-semibold">{{ $payslip->payroll->periodLabel() }}</td>
                    <td class="hidden sm:table-cell">{{ \App\Support\Money::pkr((int) $payslip->gross_paisa) }}</td>
                    <td class="hidden md:table-cell">{{ \App\Support\Money::pkr((int) $payslip->commission_paisa) }}</td>
                    <td class="font-bold">{{ $payslip->netLabel() }}</td>
                    <td>@if($payslip->isPaid())<span class="badge bg-emerald-50 text-emerald-700 ring-emerald-100">Paid {{ $payslip->paid_at->format('d-m-Y') }}</span>@else<span class="badge bg-amber-50 text-amber-700 ring-amber-100">Payment pending</span>@endif</td>
                    <td class="text-right"><a href="{{ route('hr.payslips.print', $payslip) }}" target="_blank" class="btn-ghost !px-3 !py-1.5 text-xs">Print</a> <a href="{{ route('hr.payslips.pdf', $payslip) }}" class="btn-ghost !px-3 !py-1.5 text-xs">PDF</a></td>
                </tr>
            @empty<tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">No finalized payslips yet.</td></tr>@endforelse
        </tbody>
    </table></div></div>
    <div class="mt-4 flex items-center justify-between"><p class="text-xs text-slate-500">5 per page</p>{{ $payslips->links() }}</div>
    <a href="{{ route('hr.doctor-performance') }}" class="btn-ghost mt-6"><x-icon name="bar-chart-3" class="h-4 w-4" /> My Performance</a>
</x-app-layout>
