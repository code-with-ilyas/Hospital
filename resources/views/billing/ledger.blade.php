<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('billing.index') }}" class="hover:text-navy-900 dark:hover:text-white">Billing</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Patient Ledger</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 5A · Patient Ledger</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $patient->full_name }} — Baqaya Ledger</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $patient->mr_number }} · {{ $patient->phone }} · every invoice, payment, advance and refund in one place.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('patients.show', $patient) }}" class="btn-ghost"><x-icon name="users" class="h-4 w-4" /> Patient Profile</a>
                @can('billing.create')<a href="{{ route('billing.create', ['patient_id' => $patient->id]) }}" class="btn-teal"><x-icon name="plus" class="h-4 w-4" /> New Invoice</a>@endcan
            </div>
        </div>
    </x-slot>

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="card border-t-4 !border-t-navy-900 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Total Billed</p>
            <p class="kpi-value mt-2">{{ \App\Support\Money::pkr($totalBilledPaisa) }}</p>
        </div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Total Received</p>
            <p class="kpi-value mt-2">{{ \App\Support\Money::pkr($totalCollectedPaisa) }}</p>
        </div>
        <div class="card border-t-4 !border-t-red-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Balance Due (Baqaya)</p>
            <p class="kpi-value mt-2 {{ $totalDuePaisa > 0 ? 'text-red-600' : '' }}">{{ \App\Support\Money::pkr($totalDuePaisa) }}</p>
        </div>
    </div>

    <div class="mt-6">
        @include('billing._list')
    </div>

    <div class="card mt-6 p-6">
        <h2 class="font-bold text-slate-900 dark:text-white">Advances</h2><div class="teal-rule !mt-2"></div>
        <div class="mt-4 overflow-x-hidden"><table class="hms-table w-full">
            <thead><tr><th>Advance</th><th class="hidden sm:table-cell">Source</th><th>Date</th><th class="text-right">Amount</th><th class="text-right">Remaining</th></tr></thead>
            <tbody>
                @forelse($advances as $advance)
                    <tr>
                        <td class="font-semibold">{{ $advance->advance_number }}<span class="block text-xs font-normal text-slate-400">{{ $advance->receiver?->name }}</span></td>
                        <td class="hidden sm:table-cell">{{ \App\Models\BillingAdvance::SOURCES[$advance->source] ?? $advance->source }}</td>
                        <td class="whitespace-nowrap">{{ $advance->payment_date->format('d-m-Y') }}</td>
                        <td class="whitespace-nowrap text-right">{{ $advance->amountLabel() }}</td>
                        <td class="whitespace-nowrap text-right font-semibold text-tealmed-600">{{ $advance->remainingLabel() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-sm text-slate-500">No advances recorded for this patient.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </div>
</x-app-layout>
