<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #0F2A4A; font-size: 12px; }
        .head { background: #0F2A4A; color: #fff; padding: 16px 20px; }
        .head h1 { font-size: 18px; margin: 0; }
        .head p { font-size: 10px; color: #99f6e4; margin: 2px 0 0; }
        .meta { width: 100%; margin: 14px 0; }
        .meta td { padding: 3px 0; }
        .label { font-size: 9px; text-transform: uppercase; letter-spacing: 1px; color: #64748b; }
        .value { font-weight: bold; font-size: 12px; }
        table.charges { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table.charges th { text-align: left; font-size: 9px; text-transform: uppercase; letter-spacing: 1px; border-bottom: 2px solid #0D9488; padding: 6px 4px; }
        table.charges td { border-bottom: 1px solid #e8eef4; padding: 6px 4px; }
        .num { text-align: right; }
        .totals { width: 45%; margin: 14px 0 0 auto; }
        .totals td { padding: 3px 0; }
        .grand td { border-top: 2px solid #0D9488; font-weight: bold; font-size: 13px; }
        .due { color: #dc2626; font-weight: bold; }
        .paid { color: #059669; font-weight: bold; }
        .foot { margin-top: 30px; border-top: 1px solid #e8eef4; padding-top: 8px; font-size: 9px; color: #94a3b8; }
        .void { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 8px 10px; font-weight: bold; margin-top: 10px; }
    </style>
</head>
<body>
    <div class="head">
        <h1>{{ $hospitalName }}</h1>
        <p>{{ $hospitalAddress }} · {{ $hospitalPhone }} · {{ $hospitalEmail }}</p>
    </div>

    <table class="meta">
        <tr>
            <td><span class="label">Patient</span><br><span class="value">{{ $invoice->patient->full_name }} ({{ $invoice->patient->mr_number }})</span></td>
            <td><span class="label">Invoice</span><br><span class="value">{{ $invoice->invoice_number }} · {{ $invoice->invoice_date->format('d-m-Y') }} · {{ $invoice->statusLabel() }}</span></td>
        </tr>
        <tr>
            <td><span class="label">Encounter</span><br><span class="value">{{ $invoice->encounterLabel() }}</span></td>
            <td><span class="label">Doctor</span><br><span class="value">{{ $invoice->doctor?->name ?: '—' }}</span></td>
        </tr>
    </table>

    @if($invoice->isVoid())<div class="void">VOID — {{ $invoice->void_reason }}</div>@endif

    <table class="charges">
        <thead><tr><th>Charge</th><th>Source</th><th>Qty</th><th class="num">Rate</th><th class="num">Amount</th></tr></thead>
        <tbody>
            @foreach($invoice->charges as $charge)
                <tr><td>{{ $charge->description }}</td><td>{{ $charge->sourceLabel() }}</td><td>{{ $charge->quantity }}</td><td class="num">{{ $charge->unitPriceLabel() }}</td><td class="num">{{ $charge->amountLabel() }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Subtotal</td><td class="num">{{ \App\Support\Money::pkr((int) $invoice->subtotal_paisa) }}</td></tr>
        @if($invoice->discount_paisa > 0)<tr><td>Discount</td><td class="num">−{{ \App\Support\Money::pkr((int) $invoice->discount_paisa) }}</td></tr>@endif
        @if($invoice->tax_paisa > 0)<tr><td>Tax</td><td class="num">{{ \App\Support\Money::pkr((int) $invoice->tax_paisa) }}</td></tr>@endif
        <tr class="grand"><td>Total</td><td class="num">{{ $invoice->totalLabel() }}</td></tr>
        <tr><td>Received</td><td class="num">{{ $invoice->receivedLabel() }}</td></tr>
        <tr><td class="{{ $invoice->balancePaisa() > 0 ? 'due' : 'paid' }}">Balance Due</td><td class="num {{ $invoice->balancePaisa() > 0 ? 'due' : 'paid' }}">{{ $invoice->balanceLabel() }}</td></tr>
    </table>

    @if($invoice->payments->isNotEmpty())
        <table class="charges">
            <thead><tr><th>Receipt</th><th>Method</th><th>Date</th><th class="num">Amount</th></tr></thead>
            <tbody>
                @foreach($invoice->payments as $payment)
                    <tr><td>{{ $payment->receipt_number }}</td><td>{{ $payment->methodLabel() }}</td><td>{{ $payment->payment_date->format('d-m-Y') }}</td><td class="num">{{ $payment->amountLabel() }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="foot">{{ $footer }} · Printed {{ now()->format('d-m-Y') }}</div>
</body>
</html>
