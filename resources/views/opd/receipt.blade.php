<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>OPD Receipt · {{ $visit->patient->mr_number }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #eef2f7; color: #0F2A4A; padding: 32px 16px; }
        .actions { max-width: 560px; margin: 0 auto 16px; display: flex; gap: 8px; justify-content: flex-end; flex-wrap: wrap; }
        .actions a, .actions button { border: 0; cursor: pointer; border-radius: 999px; padding: 10px 18px; font-size: 14px; font-weight: 600; text-decoration: none; }
        .btn-print { background: #0F2A4A; color: #fff; }
        .btn-back { background: #fff; color: #0F2A4A; border: 1px solid #cbd5e1 !important; }
        .sheet { max-width: 560px; margin: 0 auto; background: #fff; border-radius: 20px; overflow: hidden; box-shadow: 0 24px 48px -20px rgba(15,42,74,.35); border: 1px solid #dbe4ef; }
        .head { background: linear-gradient(120deg, #0F2A4A, #123a63 55%, #0D9488); color: #fff; padding: 20px 24px; text-align: center; }
        .head h1 { font-size: 20px; font-weight: 700; }
        .head p { font-size: 11px; color: #99f6e4; margin-top: 3px; }
        .head .tag { display: inline-block; margin-top: 10px; background: rgba(255,255,255,.16); border-radius: 999px; padding: 4px 14px; font-size: 11px; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; }
        .meta { padding: 18px 24px; border-bottom: 1px dashed #cbd5e1; font-size: 13px; }
        .meta .row { display: flex; justify-content: space-between; gap: 12px; padding: 3px 0; }
        .meta .row span:first-child { color: #64748b; }
        .meta .row span:last-child { font-weight: 700; text-align: right; }
        table { width: calc(100% - 48px); margin: 16px 24px 0; border-collapse: collapse; font-size: 14px; }
        td { padding: 7px 0; color: #334155; }
        td.amt { text-align: right; font-weight: 700; color: #0F2A4A; }
        tr.total td { border-top: 2px solid #0D9488; font-size: 16px; font-weight: 800; color: #0F2A4A; padding-top: 10px; }
        .paid { margin: 16px 24px 0; border-radius: 12px; padding: 10px 14px; font-size: 13px; font-weight: 800; text-align: center; }
        .paid.ok { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .paid.due { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        .foot { padding: 18px 24px 22px; text-align: center; font-size: 12px; color: #64748b; }
        .foot strong { color: #0F2A4A; }
        @media print { body { background: #fff; padding: 0; } .actions { display: none; } .sheet { box-shadow: none; } }
    </style>
</head>
<body>
    <div class="actions">
        <a class="btn-back" href="{{ route('opd.index') }}">← Back to OPD</a>
        <button class="btn-print" onclick="window.print()">Print Receipt</button>
    </div>

    <div class="sheet">
        <div class="head">
            <h1>{{ $hospitalName }}</h1>
            <p>{{ $hospitalAddress }} · {{ $hospitalPhone }}</p>
            <span class="tag">OPD Receipt</span>
        </div>

        <div class="meta">
            <div class="row"><span>Receipt No.</span><span>OPD-{{ str_pad((string) $visit->bill->id, 5, '0', STR_PAD_LEFT) }}</span></div>
            <div class="row"><span>Date</span><span>{{ $visit->visit_date->format('d-m-Y') }} · Token {{ $visit->token }}</span></div>
            <div class="row"><span>Patient</span><span>{{ $visit->patient->full_name }} ({{ $visit->patient->mr_number }})</span></div>
            <div class="row"><span>Doctor</span><span>{{ $visit->doctor->name }} · {{ $visit->doctor->department?->name }}</span></div>
            @if($visit->bill->collector)<div class="row"><span>Received by</span><span>{{ $visit->bill->collector->name }}</span></div>@endif
            @if($visit->bill->payment_method)<div class="row"><span>Payment method</span><span>{{ \App\Models\OpdBill::METHODS[$visit->bill->payment_method] ?? $visit->bill->payment_method }}</span></div>@endif
        </div>

        <table>
            <tr><td>Consultation Fee</td><td class="amt">Rs {{ number_format($visit->bill->consultation_fee, 2) }}</td></tr>
            @if($visit->bill->services_total > 0)<tr><td>Services</td><td class="amt">Rs {{ number_format($visit->bill->services_total, 2) }}</td></tr>@endif
            @if($visit->bill->discount > 0)<tr><td>Discount</td><td class="amt">− Rs {{ number_format($visit->bill->discount, 2) }}</td></tr>@endif
            <tr class="total"><td>Total</td><td class="amt">Rs {{ number_format($visit->bill->total, 2) }}</td></tr>
            <tr><td>Paid</td><td class="amt">Rs {{ number_format($visit->bill->paid, 2) }}</td></tr>
            <tr><td>Balance Due</td><td class="amt">Rs {{ number_format($visit->bill->balance(), 2) }}</td></tr>
        </table>

        <div class="paid {{ $visit->bill->status === 'paid' ? 'ok' : 'due' }}">
            {{ $visit->bill->status === 'paid' ? 'PAID IN FULL — Thank you' : strtoupper($visit->bill->status).' — Balance Rs '.number_format($visit->bill->balance()).' due' }}
        </div>

        <div class="foot">
            <strong>{{ $receiptFooter }}</strong><br>
            Get well soon — please bring this receipt on your next visit.
        </div>
    </div>
</body>
</html>
