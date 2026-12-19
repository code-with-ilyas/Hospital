<x-portal-layout title="My Bills">
    <p class="eyebrow">Patient Portal</p>
    <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900">My Bills</h1><div class="teal-rule !mt-3"></div>

    <div class="card mt-5 border-t-4 !border-t-red-500 p-4">
        <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Total Balance Due</p>
        <p class="mt-1 text-2xl font-extrabold {{ $balanceDue > 0 ? 'text-red-600' : 'text-navy-900' }}">{{ \App\Support\Money::pkr($balanceDue) }}</p>
        <p class="mt-0.5 text-xs text-slate-500">Please pay at the hospital billing counter. Insurance-approved amounts are already adjusted on your bills.</p>
    </div>

    <form method="GET" class="card mt-4 flex items-center gap-3 p-4">
        <x-icon name="search" class="h-5 w-5 shrink-0 text-slate-400" />
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Search by invoice number…" class="hms-input w-full border-0 !shadow-none focus:!ring-0" @input.debounce.400ms="$el.form.requestSubmit()">
        <span class="shrink-0 text-xs font-bold text-tealmed-600">● Live</span>
    </form>

    <div class="mt-4 space-y-3">
        @forelse($invoices as $invoice)
            <a href="{{ route('portal.bill', $invoice) }}" class="card flex flex-wrap items-center gap-3 p-4 transition hover:ring-tealmed-300">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-medical-50 text-medical-600"><x-icon name="receipt" class="h-5 w-5" /></span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-bold text-slate-800">{{ $invoice->invoice_number }}</span>
                    <span class="block text-xs text-slate-500">{{ $invoice->invoice_date->format('d-m-Y') }} · Total {{ $invoice->totalLabel() }} · Paid {{ \App\Support\Money::pkr($invoice->netCollectedPaisa()) }}</span>
                </span>
                @if($invoice->balancePaisa() > 0)
                    <span class="text-sm font-extrabold text-red-600">{{ $invoice->balanceLabel() }} due</span>
                @endif
                <span class="badge {{ $invoice->statusBadgeClasses() }} ring-1">{{ $invoice->statusLabel() }}</span>
            </a>
        @empty
            <div class="card p-10 text-center">
                <p class="font-bold text-slate-800">No bills yet</p>
                <p class="mt-1 text-sm text-slate-500">Your hospital bills and payment receipts will appear here.</p>
            </div>
        @endforelse
    </div>
    <div class="mt-4">{{ $invoices->links() }}</div>
</x-portal-layout>
