<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice {{ $invoice->invoice_number }} · {{ $hospitalName }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #eef2f7; color: #0F2A4A; padding: 32px 16px; }
        .actions { max-width: 820px; margin: 0 auto 16px; display: flex; gap: 8px; justify-content: flex-end; flex-wrap: wrap; }
        .actions a, .actions button { border: 0; cursor: pointer; border-radius: 999px; padding: 10px 18px; font-size: 14px; font-weight: 600; text-decoration: none; }
        .btn-print { background: #0F2A4A; color: #fff; }
        .btn-pdf { background: #0D9488; color: #fff; }
        .btn-back { background: #fff; color: #0F2A4A; border: 1px solid #cbd5e1 !important; }
        .sheet { max-width: 820px; margin: 0 auto; background: #fff; border-radius: 20px; overflow: hidden; box-shadow: 0 24px 48px -20px rgba(15,42,74,.35); border: 1px solid #dbe4ef; }
        .head { background: linear-gradient(120deg, #0F2A4A, #123a63 55%, #0D9488); color: #fff; padding: 22px 28px; display: flex; align-items: center; gap: 14px; }
        .head .cross { width: 48px; height: 48px; border-radius: 50%; background: rgba(255,255,255,.16); display: flex; align-items: center; justify-content: center; font-size: 28px; font-weight: 800; flex-shrink: 0; }
        .head h1 { font-size: 22px; font-weight: 700; }
        .head p { font-size: 12px; color: #99f6e4; margin-top: 2px; }
        .head .rx { margin-left: auto; font-size: 15px; font-weight: 800; color: #99f6e4; text-align: right; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 24px; padding: 20px 28px; border-bottom: 2px solid #0D9488; }
        .meta .label { font-size: 10px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #64748b; }
        .meta .value { font-size: 15px; font-weight: 700; margin-top: 2px; }
        table { width: calc(100% - 56px); margin: 18px 28px 0; border-collapse: collapse; font-size: 14px; }
        th { text-align: left; font-size: 11px; letter-spacing: .1em; text-transform: uppercase; color: #0F2A4A; border-bottom: 2px solid #0D9488; padding: 8px 6px; }
        td { padding: 9px 6px; border-bottom: 1px solid #e8eef4; color: #334155; vertical-align: top; }
        .num { text-align: right; white-space: nowrap; }
        .totals { width: 320px; margin: 16px 28px 0 auto; font-size: 14px; }
        .totals .row { display: flex; justify-content: space-between; padding: 6px 0; }
        .totals .grand { border-top: 2px solid #0D9488; font-weight: 800; font-size: 16px; }
        .totals .due { color: #dc2626; font-weight: 800; font-size: 16px; }
        .totals .paid { color: #059669; font-weight: 800; font-size: 16px; }
        .void { margin: 16px 28px 0; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 12px; padding: 10px 14px; font-size: 13px; font-weight: 700; }
        .sign { padding: 36px 28px 26px; display: flex; justify-content: space-between; align-items: flex-end; }
        .sign .line { width: 220px; border-top: 1px solid #0F2A4A; padding-top: 6px; font-size: 13px; font-weight: 700; }
        .sign .line span { display: block; font-weight: 500; color: #64748b; font-size: 12px; }
        .foot { border-top: 1px solid #e8eef4; padding: 12px 28px; font-size: 11px; color: #94a3b8; display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        @media print { body { background: #fff; padding: 0; } .actions { display: none; } .sheet { box-shadow: none; border-radius: 0; } }
        @media (max-width: 560px) { .meta { grid-template-columns: 1fr; } table { width: calc(100% - 24px); margin: 14px 12px 0; font-size: 12px; } .totals { width: auto; margin: 16px 12px 0; } .meta { padding-left: 16px; padding-right: 16px; } }
    </style>
</head>
<body>
    <div class="actions">
        <a class="btn-back" href="{{ route('billing.show', $invoice) }}">← Back to Invoice</a>
        <a class="btn-pdf" href="{{ route('billing.pdf', $invoice) }}">Download PDF</a>
        <button class="btn-print" onclick="window.print()">Print Invoice</button>
    </div>

    <div class="sheet">
        <div class="head">
            <div class="cross">✚</div>
            <div>
                <h1>{{ $hospitalName }}</h1>
                <p>{{ $hospitalAddress }} · {{ $hospitalPhone }}</p>
            </div>
            <div class="rx">INVOICE<br>{{ $invoice->invoice_number }}</div>
        </div>

        <div class="meta">
            <div><p class="label">Patient</p><p class="value">{{ $invoice->patient->full_name }} ({{ $invoice->patient->mr_number }})</p></div>
            <div><p class="label">Invoice Date</p><p class="value">{{ $invoice->invoice_date->format('d-m-Y') }} · {{ $invoice->statusLabel() }}</p></div>
            <div><p class="label">Encounter</p><p class="value">{{ $invoice->encounterLabel() }}</p></div>
            <div><p class="label">Doctor</p><p class="value">{{ $invoice->doctor?->name ?: '—' }}</p></div>
        </div>

        @if($invoice->isVoid())
            <div class="void">VOID — {{ $invoice->void_reason }}</div>
        @endif

        <table>
            <thead><tr><th>Charge</th><th>Source</th><th>Qty</th><th class="num">Rate</th><th class="num">Amount</th></tr></thead>
            <tbody>
                @foreach($invoice->charges as $charge)
                    <tr>
                        <td>{{ $charge->description }}</td>
                        <td>{{ $charge->sourceLabel() }}</td>
                        <td>{{ $charge->quantity }}</td>
                        <td class="num">{{ $charge->unitPriceLabel() }}</td>
                        <td class="num">{{ $charge->amountLabel() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="totals">
            <div class="row"><span>Subtotal</span><span>{{ \App\Support\Money::pkr((int) $invoice->subtotal_paisa) }}</span></div>
            @if($invoice->discount_paisa > 0)<div class="row"><span>Discount</span><span>−{{ \App\Support\Money::pkr((int) $invoice->discount_paisa) }}</span></div>@endif
            @if($invoice->tax_paisa > 0)<div class="row"><span>Tax</span><span>{{ \App\Support\Money::pkr((int) $invoice->tax_paisa) }}</span></div>@endif
            <div class="row grand"><span>Total</span><span>{{ $invoice->totalLabel() }}</span></div>
            <div class="row"><span>Received</span><span>{{ $invoice->receivedLabel() }}</span></div>
            <div class="row {{ $invoice->balancePaisa() > 0 ? 'due' : 'paid' }}"><span>Balance Due</span><span>{{ $invoice->balanceLabel() }}</span></div>
        </div>

        @if($invoice->payments->isNotEmpty())
            <table>
                <thead><tr><th>Receipt</th><th>Method</th><th>Date</th><th class="num">Amount</th></tr></thead>
                <tbody>
                    @foreach($invoice->payments as $payment)
                        <tr><td>{{ $payment->receipt_number }}</td><td>{{ $payment->methodLabel() }}</td><td>{{ $payment->payment_date->format('d-m-Y') }}</td><td class="num">{{ $payment->amountLabel() }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="sign">
            <div class="line">Cashier<span>{{ $hospitalName }}</span></div>
            <div class="line">Hospital Stamp<span>{{ $hospitalName }}</span></div>
        </div>

        <div class="foot">
            <span>{{ $footer }}</span>
            <span>Printed {{ now()->format('d-m-Y') }} · Get well soon</span>
        </div>
    </div>

    <script>
        // Print returns to the invoice page: close this print tab after printing.
        window.addEventListener('afterprint', function () { window.close(); });
    </script>
</body>
</html>
