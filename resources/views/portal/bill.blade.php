<x-portal-layout title="Bill {{ $invoice->invoice_number }}">
    <a href="{{ route('portal.bills') }}" class="text-xs font-semibold text-medical-600 hover:underline">← Back to my bills</a>
    <div class="mt-2 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="eyebrow">Patient Portal</p>
            <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900">{{ $invoice->invoice_number }}</h1><div class="teal-rule !mt-3"></div>
            <p class="mt-1 text-sm text-slate-500">{{ $invoice->invoice_date->format('d-m-Y') }}@if($invoice->doctor) · {{ $invoice->doctor->name }}@endif</p>
        </div>
        <span class="badge {{ $invoice->statusBadgeClasses() }} ring-1">{{ $invoice->statusLabel() }}</span>
    </div>

    <div class="card mt-5 overflow-hidden">
        <div class="divide-y divide-slate-100">
            @foreach($invoice->charges as $charge)
                <div class="flex flex-wrap items-center gap-3 p-4">
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-bold text-slate-800">{{ $charge->description }}</span>
                        <span class="block text-xs text-slate-500">{{ $charge->quantity }} × {{ \App\Support\Money::pkr((int) $charge->unit_price_paisa) }}</span>
                    </span>
                    <span class="text-sm font-bold text-slate-800">{{ \App\Support\Money::pkr((int) $charge->amount_paisa) }}</span>
                </div>
            @endforeach
        </div>
        <dl class="space-y-1.5 border-t border-slate-100 bg-slate-50 px-4 py-4 text-sm">
            <div class="flex justify-between"><dt class="text-slate-500">Subtotal</dt><dd class="font-semibold">{{ \App\Support\Money::pkr((int) $invoice->subtotal_paisa) }}</dd></div>
            @if((int) $invoice->discount_paisa > 0)
                <div class="flex justify-between"><dt class="text-slate-500">Discount</dt><dd class="font-semibold text-emerald-600">− {{ \App\Support\Money::pkr((int) $invoice->discount_paisa) }}</dd></div>
            @endif
            @if((int) $invoice->tax_paisa > 0)
                <div class="flex justify-between"><dt class="text-slate-500">Tax</dt><dd class="font-semibold">{{ \App\Support\Money::pkr((int) $invoice->tax_paisa) }}</dd></div>
            @endif
            <div class="flex justify-between border-t border-slate-200 pt-2 text-base"><dt class="font-bold text-navy-900">Total</dt><dd class="font-extrabold text-navy-900">{{ $invoice->totalLabel() }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Paid</dt><dd class="font-semibold text-emerald-600">{{ \App\Support\Money::pkr($invoice->netCollectedPaisa()) }}</dd></div>
            <div class="flex justify-between text-base"><dt class="font-bold {{ $invoice->balancePaisa() > 0 ? 'text-red-600' : 'text-navy-900' }}">Balance Due</dt><dd class="font-extrabold {{ $invoice->balancePaisa() > 0 ? 'text-red-600' : 'text-navy-900' }}">{{ $invoice->balanceLabel() }}</dd></div>
        </dl>
    </div>

    <div class="card mt-5 p-5">
        <h2 class="text-base font-extrabold text-navy-900">Payments &amp; Receipts</h2>
        <div class="mt-3 divide-y divide-slate-100">
            @forelse($invoice->payments as $payment)
                <div class="flex flex-wrap items-center gap-3 py-3">
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-bold text-slate-800">{{ $payment->receipt_number }} · {{ \App\Models\BillingPayment::METHODS[$payment->method] ?? $payment->method }}</span>
                        <span class="block text-xs text-slate-500">{{ $payment->payment_date->format('d-m-Y') }}</span>
                    </span>
                    <span class="text-sm font-bold text-emerald-600">{{ \App\Support\Money::pkr((int) $payment->amount_paisa) }}</span>
                    <a href="{{ route('portal.receipt', $payment) }}" class="btn-ghost px-3 py-1.5 text-xs">Receipt</a>
                </div>
            @empty
                <p class="py-4 text-center text-sm text-slate-500">No payments yet against this bill.</p>
            @endforelse
        </div>
    </div>
</x-portal-layout>
