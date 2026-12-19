<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('pharmacy.index') }}" class="hover:text-navy-900 dark:hover:text-white">Pharmacy</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $bill->bill_number }}</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 4A · Pharmacy Bill</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $bill->bill_number }}</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ \App\Models\PharmacyBill::SOURCES[$bill->source_type] ?? $bill->source_type }} · {{ $bill->created_at->format('d-m-Y g:i A') }} · Amount recorded for Phase 5 billing.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('pharmacy.bills.label', $bill) }}" target="_blank" class="btn-teal"><x-icon name="printer" class="h-4 w-4" /> Print Medicine Label</a>
                <a href="{{ route('pharmacy.index') }}" class="btn-ghost">Back to Pharmacy</a>
            </div>
        </div>
    </x-slot>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
                <thead><tr><th>Medicine</th><th>Qty</th><th>Unit Price</th><th class="text-right">Amount</th></tr></thead>
                <tbody>
                    @foreach($bill->lines as $line)
                        <tr>
                            <td class="font-semibold">{{ $line->description }}</td>
                            <td>{{ $line->quantity }}</td>
                            <td class="whitespace-nowrap">{{ \App\Support\Money::format($line->unit_price_paisa) }}</td>
                            <td class="whitespace-nowrap text-right font-semibold">{{ $line->totalLabel() }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><td colspan="3" class="text-right font-bold">Total</td><td class="whitespace-nowrap text-right font-extrabold text-navy-900 dark:text-white">{{ $bill->totalLabel() }}</td></tr>
                </tfoot>
            </table></div></div>
        </div>
        <div>
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Details</h2><div class="teal-rule !mt-2"></div>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Customer</dt><dd class="text-right font-semibold">{{ $bill->customerLabel() }}@if($bill->patient)<span class="block text-xs text-slate-400">{{ $bill->patient->mr_number }}</span>@endif</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Source</dt><dd class="font-semibold">{{ \App\Models\PharmacyBill::SOURCES[$bill->source_type] ?? $bill->source_type }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Dispensed by</dt><dd class="font-semibold">{{ $bill->creator?->name ?: '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Status</dt><dd><span class="badge bg-amber-50 text-amber-700 ring-1 ring-amber-100">{{ ucfirst($bill->status) }} — Phase 5 billing</span></dd></div>
                    <div class="flex justify-between gap-3 border-t border-slate-100 pt-3 dark:border-navy-800"><dt class="font-semibold">Total</dt><dd class="font-extrabold text-navy-900 dark:text-white">{{ $bill->totalLabel() }}</dd></div>
                </dl>
                @foreach($bill->dispensations->where('allergy_warning', true) as $d)
                    <p class="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-xs font-semibold text-red-800 ring-1 ring-red-100 dark:bg-red-950/30 dark:text-red-300">Allergy override recorded for {{ $d->medicine->displayName() }}: {{ $d->allergy_override_reason }}</p>
                @endforeach
            </div>
        </div>
    </div>
</x-app-layout>
