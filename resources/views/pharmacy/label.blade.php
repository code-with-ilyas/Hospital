<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Medicine Label · {{ $bill->bill_number }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #eef2f7; color: #0F2A4A; padding: 32px 16px; }
        .actions { max-width: 560px; margin: 0 auto 16px; display: flex; gap: 8px; justify-content: flex-end; flex-wrap: wrap; }
        .actions a, .actions button { border: 0; cursor: pointer; border-radius: 999px; padding: 10px 18px; font-size: 14px; font-weight: 600; text-decoration: none; }
        .btn-print { background: #0F2A4A; color: #fff; }
        .btn-back { background: #fff; color: #0F2A4A; border: 1px solid #cbd5e1 !important; }
        .label { max-width: 560px; margin: 0 auto 16px; background: #fff; border: 2px solid #0F2A4A; border-radius: 14px; padding: 18px 20px; }
        .label .hosp { font-size: 12px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #0D9488; }
        .label h1 { font-size: 20px; margin: 4px 0 2px; }
        .label .meta { font-size: 13px; color: #334155; margin-top: 6px; line-height: 1.55; }
        .label .meta strong { color: #0F2A4A; }
        .label .foot { margin-top: 10px; border-top: 1px dashed #cbd5e1; padding-top: 8px; font-size: 11px; color: #64748b; display: flex; justify-content: space-between; }
        @media print { body { background: #fff; padding: 0; } .actions { display: none; } .label { break-inside: avoid; } }
    </style>
</head>
<body>
    <div class="actions">
        <a class="btn-back" href="{{ route('pharmacy.bills.show', $bill) }}">← Back to Bill</a>
        <button class="btn-print" onclick="window.print()">Print Label</button>
    </div>

    @foreach($bill->dispensations as $d)
        <div class="label">
            <p class="hosp">{{ $hospitalName }} · Pharmacy</p>
            <h1>{{ $d->medicine->displayName() }}</h1>
            <p class="meta">
                <strong>Patient:</strong> {{ $bill->customerLabel() }}@if($bill->patient) ({{ $bill->patient->mr_number }})@endif<br>
                <strong>Quantity:</strong> {{ $d->quantity }} {{ $d->medicine->unit }}(s) · <strong>Batch:</strong> {{ $d->batch->batch_number }} · <strong>Expiry:</strong> {{ $d->batch->expiry_date->format('d-m-Y') }}<br>
                @if($d->prescriptionItem)<strong>Use:</strong> {{ $d->prescriptionItem->dosage }} {{ $d->prescriptionItem->frequency }}@if($d->prescriptionItem->instructions) · {{ $d->prescriptionItem->instructions }}@endif<br>@endif
                @if($d->doctorOrder)<strong>Use:</strong> {{ $d->doctorOrder->dose }} · {{ $d->doctorOrder->frequencyLabel() }}@if($d->doctorOrder->instructions) · {{ $d->doctorOrder->instructions }}@endif<br>@endif
                Keep out of reach of children. Do not use after expiry.
            </p>
            <div class="foot"><span>{{ $bill->bill_number }}</span><span>Dispensed {{ $d->dispensed_at->format('d-m-Y g:i A') }}</span></div>
        </div>
    @endforeach
</body>
</html>
