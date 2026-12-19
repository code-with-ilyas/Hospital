<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt {{ $payment->receipt_number }} · {{ $hospitalName }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #eef2f7; color: #0F2A4A; padding: 24px 12px; }
        .actions { max-width: 340px; margin: 0 auto 14px; display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; }
        .actions a, .actions button { border: 0; cursor: pointer; border-radius: 999px; padding: 9px 16px; font-size: 13px; font-weight: 600; text-decoration: none; }
        .btn-print { background: #0F2A4A; color: #fff; }
        .btn-pdf { background: #0D9488; color: #fff; }
        .btn-back { background: #fff; color: #0F2A4A; border: 1px solid #cbd5e1 !important; }
        /* Thermal receipt: 80mm roll width */
        .receipt { width: 80mm; max-width: 100%; margin: 0 auto; background: #fff; padding: 14px 12px; font-family: 'Courier New', monospace; font-size: 12px; line-height: 1.45; box-shadow: 0 12px 32px -12px rgba(15,42,74,.35); }
        .center { text-align: center; }
        .hospital { font-size: 16px; font-weight: 800; }
        .small { font-size: 10px; color: #475569; }
        .rule { border-top: 1px dashed #94a3b8; margin: 8px 0; }
        .row { display: flex; justify-content: space-between; gap: 8px; }
        .big { font-size: 15px; font-weight: 800; }
        .due { color: #dc2626; font-weight: 800; }
        .paid { color: #059669; font-weight: 800; }
        @page { size: 80mm auto; margin: 2mm; }
        @media print { body { background: #fff; padding: 0; } .actions { display: none; } .receipt { box-shadow: none; width: auto; } }
    </style>
</head>
<body>
    <div class="actions">
        <a class="btn-back" href="{{ route('billing.show', $invoice) }}">← Back to Invoice</a>
        <a class="btn-pdf" href="{{ route('billing.receipt.pdf', $payment) }}">A4 PDF</a>
        <button class="btn-print" onclick="window.print()">Print Receipt</button>
    </div>

    <div class="receipt">
        <p class="center hospital">{{ $hospitalName }}</p>
        <p class="center small">{{ $hospitalAddress }}<br>{{ $hospitalPhone }}</p>
        <div class="rule"></div>
        <p class="center big">PAYMENT RECEIPT</p>
        <p class="center">{{ $payment->receipt_number }}</p>
        <div class="rule"></div>
        <div class="row"><span>Patient</span><span>{{ $invoice->patient->full_name }}</span></div>
        <div class="row"><span>MR Number</span><span>{{ $invoice->patient->mr_number }}</span></div>
        <div class="row"><span>Invoice</span><span>{{ $invoice->invoice_number }}</span></div>
        <div class="row"><span>Date</span><span>{{ $payment->payment_date->format('d-m-Y') }} {{ $payment->received_at->format('g:i A') }}</span></div>
        <div class="row"><span>Method</span><span>{{ $payment->methodLabel() }}</span></div>
        @if($payment->reference)<div class="row"><span>Reference</span><span>{{ $payment->reference }}</span></div>@endif
        <div class="row"><span>Received by</span><span>{{ $payment->receiver?->name }}</span></div>
        <div class="rule"></div>
        <div class="row big"><span>RECEIVED</span><span>{{ $payment->amountLabel() }}</span></div>
        <div class="row"><span>Invoice Total</span><span>{{ $invoice->totalLabel() }}</span></div>
        <div class="row"><span>Total Received</span><span>{{ $invoice->receivedLabel() }}</span></div>
        <div class="row {{ $invoice->balancePaisa() > 0 ? 'due' : 'paid' }}"><span>BALANCE DUE</span><span>{{ $invoice->balanceLabel() }}</span></div>
        <div class="rule"></div>
        <p class="center small">{{ $footer }}<br>Get well soon.</p>
    </div>

    <script>
        // Print returns to the invoice page: close this print tab after printing.
        window.addEventListener('afterprint', function () { window.close(); });
    </script>
</body>
</html>
