<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sample Label · {{ $item->sample_id }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #eef2f7; color: #0F2A4A; padding: 32px 16px; }
        .actions { max-width: 420px; margin: 0 auto 16px; display: flex; gap: 8px; justify-content: flex-end; flex-wrap: wrap; }
        .actions a, .actions button { border: 0; cursor: pointer; border-radius: 999px; padding: 10px 18px; font-size: 14px; font-weight: 600; text-decoration: none; }
        .btn-print { background: #0F2A4A; color: #fff; }
        .btn-back { background: #fff; color: #0F2A4A; border: 1px solid #cbd5e1 !important; }
        .label { max-width: 420px; margin: 0 auto; background: #fff; border: 2px solid #0F2A4A; border-radius: 14px; padding: 16px 18px; text-align: center; }
        .label .hosp { font-size: 11px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #0D9488; }
        .label .sample { font-size: 26px; font-weight: 800; letter-spacing: .04em; margin: 6px 0 2px; }
        .label img { width: 130px; height: 130px; margin: 8px auto; display: block; }
        .label .meta { font-size: 13px; color: #334155; line-height: 1.55; text-align: left; }
        .label .meta strong { color: #0F2A4A; }
        .label .foot { margin-top: 10px; border-top: 1px dashed #cbd5e1; padding-top: 8px; font-size: 11px; color: #64748b; }
        @media print { body { background: #fff; padding: 0; } .actions { display: none; } }
    </style>
</head>
<body>
    <div class="actions">
        <a class="btn-back" href="{{ route('lab.orders.show', $item->order) }}">← Back to Order</a>
        <button class="btn-print" onclick="window.print()">Print Label</button>
    </div>

    <div class="label">
        <p class="hosp">{{ $hospitalName }} · Laboratory</p>
        <p class="sample">{{ $item->sample_id }}</p>
        <img src="{{ $qr }}" alt="Sample QR">
        <p class="meta">
            <strong>Patient:</strong> {{ $item->order->patient->full_name }} ({{ $item->order->patient->mr_number }})<br>
            <strong>Test:</strong> {{ $item->test->name }} ({{ $item->test->code }}) · {{ $item->test->sample_type }}<br>
            <strong>Collected:</strong> {{ $item->sample_collected_at?->format('d-m-Y g:i A') }} by {{ $item->collector?->name }}<br>
            <strong>Order:</strong> {{ $item->order->order_number }}@if($item->order->priority === 'urgent') · <strong style="color:#dc2626;">URGENT</strong>@endif
        </p>
        <div class="foot">Stick this label on the sample tube. Scan the QR or match the Sample ID at result entry.</div>
    </div>
</body>
</html>
