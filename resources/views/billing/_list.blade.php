<div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
    <thead><tr><th>Invoice</th><th>Patient</th><th class="hidden md:table-cell">Encounter</th><th>Total</th><th class="hidden sm:table-cell">Received</th><th>Balance Due</th><th>Status</th><th class="text-right">Open</th></tr></thead>
    <tbody>
        @forelse($invoices as $invoice)
            <tr>
                <td class="whitespace-nowrap font-semibold">{{ $invoice->invoice_number }}<span class="block text-xs font-normal text-slate-400">{{ $invoice->invoice_date->format('d-m-Y') }}</span></td>
                <td class="max-w-[220px]"><span class="block truncate font-semibold">{{ $invoice->patient->full_name }}</span><span class="block text-xs text-slate-500">{{ $invoice->patient->mr_number }} · {{ $invoice->patient->phone }}</span></td>
                <td class="hidden md:table-cell">{{ $invoice->encounterLabel() }}<span class="block text-xs text-slate-400">{{ $invoice->doctor?->name }}</span></td>
                <td class="whitespace-nowrap font-semibold">{{ $invoice->totalLabel() }}</td>
                <td class="hidden whitespace-nowrap text-emerald-600 sm:table-cell">{{ $invoice->receivedLabel() }}</td>
                <td class="whitespace-nowrap font-bold {{ $invoice->balancePaisa() > 0 ? 'text-red-600' : 'text-slate-400' }}">{{ $invoice->balanceLabel() }}</td>
                <td><span class="badge {{ $invoice->statusBadgeClasses() }}">{{ $invoice->statusLabel() }}</span></td>
                <td class="text-right"><a href="{{ route('billing.show', $invoice) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Open</a></td>
            </tr>
        @empty
            <tr><td colspan="8" class="py-10 text-center text-sm text-slate-500">No invoices found. Create the first invoice with “New Invoice”.</td></tr>
        @endforelse
    </tbody>
</table></div></div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-xs text-slate-500">Showing {{ $invoices->firstItem() ?? 0 }}–{{ $invoices->lastItem() ?? 0 }} of {{ $invoices->total() }} invoices · 5 per page</p>
    <div>{{ $invoices->links() }}</div>
</div>
