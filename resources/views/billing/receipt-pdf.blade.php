<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Receipt {{ $payment->receipt_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #0F2A4A; font-size: 12px; }
        .head { background: #0F2A4A; color: #fff; padding: 16px 20px; }
        .head h1 { font-size: 18px; margin: 0; }
        .head p { font-size: 10px; color: #99f6e4; margin: 2px 0 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        td { padding: 7px 4px; border-bottom: 1px solid #e8eef4; }
        .num { text-align: right; font-weight: bold; }
        .big { font-size: 15px; font-weight: bold; }
        .due { color: #dc2626; font-weight: bold; }
        .paid { color: #059669; font-weight: bold; }
        .foot { margin-top: 30px; border-top: 1px solid #e8eef4; padding-top: 8px; font-size: 9px; color: #94a3b8; }
    </style>
</head>
<body>
    <div class="head">
        <h1>{{ $hospitalName }}</h1>
        <p>{{ $hospitalAddress }} · {{ $hospitalPhone }}</p>
    </div>

    <h2 style="font-size:15px; margin-top:18px;">Payment Receipt {{ $payment->receipt_number }}</h2>

    <table>
        <tr><td>Patient</td><td class="num">{{ $invoice->patient->full_name }} ({{ $invoice->patient->mr_number }})</td></tr>
        <tr><td>Invoice</td><td class="num">{{ $invoice->invoice_number }} · {{ $invoice->invoice_date->format('d-m-Y') }}</td></tr>
        <tr><td>Payment Date</td><td class="num">{{ $payment->payment_date->format('d-m-Y') }} {{ $payment->received_at->format('g:i A') }}</td></tr>
        <tr><td>Method</td><td class="num">{{ $payment->methodLabel() }}</td></tr>
        @if($payment->reference)<tr><td>Reference</td><td class="num">{{ $payment->reference }}</td></tr>@endif
        <tr><td>Received By</td><td class="num">{{ $payment->receiver?->name }}</td></tr>
        <tr><td class="big">Received</td><td class="num big">{{ $payment->amountLabel() }}</td></tr>
        <tr><td>Invoice Total</td><td class="num">{{ $invoice->totalLabel() }}</td></tr>
        <tr><td>Total Received</td><td class="num">{{ $invoice->receivedLabel() }}</td></tr>
        <tr><td class="{{ $invoice->balancePaisa() > 0 ? 'due' : 'paid' }}">Balance Due</td><td class="num {{ $invoice->balancePaisa() > 0 ? 'due' : 'paid' }}">{{ $invoice->balanceLabel() }}</td></tr>
    </table>

    <div class="foot">{{ $footer }} · Printed {{ now()->format('d-m-Y') }}</div>
</body>
</html>
