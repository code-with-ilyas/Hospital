<div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
    <thead><tr><th>Patient</th><th>Invoice</th><th class="hidden md:table-cell">Doctor</th><th>Balance Due</th><th>Age</th><th class="text-right">Follow-up</th></tr></thead>
    <tbody>
        @forelse($invoices as $invoice)
            <tr>
                <td class="max-w-[220px]"><span class="block truncate font-semibold">{{ $invoice->patient->full_name }}</span><span class="block text-xs text-slate-500">{{ $invoice->patient->mr_number }} · {{ $invoice->patient->phone }}</span></td>
                <td class="whitespace-nowrap"><a href="{{ route('billing.show', $invoice) }}" class="font-semibold hover:underline">{{ $invoice->invoice_number }}</a><span class="block text-xs text-slate-400">{{ $invoice->invoice_date->format('d-m-Y') }} · {{ $invoice->statusLabel() }}</span></td>
                <td class="hidden md:table-cell">{{ $invoice->doctor?->name ?: '—' }}<span class="block text-xs text-slate-400">{{ $invoice->encounterLabel() }}</span></td>
                <td class="whitespace-nowrap font-bold text-red-600">{{ $invoice->balanceLabel() }}</td>
                <td><span class="badge {{ $invoice->ageDays() > 90 ? 'bg-red-600 text-white ring-red-600' : ($invoice->ageDays() > 60 ? 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300' : ($invoice->ageDays() > 30 ? 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300' : 'bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200')) }}">{{ $invoice->ageDays() === 0 ? 'Today' : $invoice->ageDays().' day(s)' }} · {{ $invoice->agingBucket() }}</span></td>
                <td class="whitespace-nowrap text-right">
                    @if($invoice->whatsappReminderUrl())
                        <a href="{{ $invoice->whatsappReminderUrl() }}" target="_blank" rel="noopener" class="btn-ghost !px-3 !py-1.5 text-xs"><x-icon name="message-circle" class="h-3.5 w-3.5" /> WhatsApp</a>
                    @endif
                    <a href="{{ route('billing.ledger', $invoice->patient) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Statement</a>
                    <a href="{{ route('billing.show', $invoice) }}" class="btn-teal !px-3 !py-1.5 text-xs">Collect</a>
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">No outstanding baqaya — every invoice is settled.</td></tr>
        @endforelse
    </tbody>
</table></div></div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-xs text-slate-500">Showing {{ $invoices->firstItem() ?? 0 }}–{{ $invoices->lastItem() ?? 0 }} of {{ $invoices->total() }} outstanding · 5 per page</p>
    <div>{{ $invoices->links() }}</div>
</div>
