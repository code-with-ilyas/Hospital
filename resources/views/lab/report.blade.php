<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lab Report · {{ $order->order_number }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #eef2f7; color: #0F2A4A; padding: 32px 16px; }
        .actions { max-width: 800px; margin: 0 auto 16px; display: flex; gap: 8px; justify-content: flex-end; flex-wrap: wrap; }
        .actions a, .actions button { border: 0; cursor: pointer; border-radius: 999px; padding: 10px 18px; font-size: 14px; font-weight: 600; text-decoration: none; }
        .btn-print { background: #0F2A4A; color: #fff; }
        .btn-pdf { background: #0D9488; color: #fff; }
        .btn-back { background: #fff; color: #0F2A4A; border: 1px solid #cbd5e1 !important; }
        .sheet { max-width: 800px; margin: 0 auto; background: #fff; border-radius: 20px; overflow: hidden; box-shadow: 0 24px 48px -20px rgba(15,42,74,.35); border: 1px solid #dbe4ef; }
        .head { background: linear-gradient(120deg, #0F2A4A, #123a63 55%, #0D9488); color: #fff; padding: 22px 28px; display: flex; align-items: center; gap: 14px; }
        .head img { width: 52px; height: 52px; border-radius: 12px; object-fit: cover; background: #fff; }
        .head .cross { width: 48px; height: 48px; border-radius: 50%; background: rgba(255,255,255,.16); display: flex; align-items: center; justify-content: center; font-size: 28px; font-weight: 800; flex-shrink: 0; }
        .head h1 { font-size: 22px; font-weight: 700; }
        .head p { font-size: 12px; color: #99f6e4; margin-top: 2px; }
        .head .tag { margin-left: auto; font-size: 13px; font-weight: 800; letter-spacing: .12em; color: #99f6e4; text-align: right; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 24px; padding: 20px 28px; border-bottom: 2px solid #0D9488; }
        .meta .label { font-size: 10px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #64748b; }
        .meta .value { font-size: 15px; font-weight: 700; margin-top: 2px; }
        .section { padding: 20px 28px 0; }
        .section h2 { font-size: 15px; font-weight: 800; color: #0F2A4A; }
        .section .sub { font-size: 12px; color: #64748b; margin-top: 2px; }
        table { width: calc(100% - 56px); margin: 12px 28px 0; border-collapse: collapse; font-size: 14px; }
        th { text-align: left; font-size: 11px; letter-spacing: .1em; text-transform: uppercase; color: #0F2A4A; border-bottom: 2px solid #0D9488; padding: 8px 6px; }
        td { padding: 9px 6px; border-bottom: 1px solid #e8eef4; color: #334155; vertical-align: top; }
        td.test { font-weight: 700; color: #0F2A4A; }
        td.abnormal { color: #dc2626; font-weight: 800; }
        td.normal { color: #047857; font-weight: 700; }
        .flag { display: inline-block; border-radius: 999px; padding: 2px 9px; font-size: 11px; font-weight: 800; }
        .flag-high, .flag-low, .flag-abnormal { background: #fef2f2; color: #b91c1c; }
        .flag-critical { background: #dc2626; color: #fff; }
        .flag-normal { background: #ecfdf5; color: #047857; }
        .sign { padding: 36px 28px 26px; display: flex; justify-content: space-between; align-items: flex-end; gap: 20px; flex-wrap: wrap; }
        .sign .line { width: 240px; border-top: 1px solid #0F2A4A; padding-top: 6px; font-size: 13px; font-weight: 700; }
        .sign .line span { display: block; font-weight: 500; color: #64748b; font-size: 12px; }
        .foot { border-top: 1px solid #e8eef4; padding: 12px 28px; font-size: 11px; color: #94a3b8; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 6px; }
        @media print { body { background: #fff; padding: 0; } .actions { display: none; } .sheet { box-shadow: none; border-radius: 0; } }
        @media (max-width: 560px) { .meta { grid-template-columns: 1fr; } table { width: calc(100% - 24px); margin: 12px 12px 0; font-size: 12px; } .section, .meta { padding-left: 16px; padding-right: 16px; } }
    </style>
</head>
<body>
    <div class="actions">
        <a class="btn-back" href="{{ route('lab.orders.show', $order) }}">← Back to Order</a>
        <a class="btn-pdf" href="{{ route('lab.orders.report.pdf', $order) }}">Download PDF</a>
        <button class="btn-print" onclick="window.print()">Print Report</button>
    </div>

    <div class="sheet">
        <div class="head">
            @if($logoUrl)<img src="{{ $logoUrl }}" alt="Logo">@else<div class="cross">✚</div>@endif
            <div>
                <h1>{{ $hospitalName }}</h1>
                <p>{{ $hospitalAddress }} · {{ $hospitalPhone }}@if($hospitalEmail) · {{ $hospitalEmail }}@endif</p>
            </div>
            <div class="tag">LABORATORY<br>REPORT</div>
        </div>

        <div class="meta">
            <div><p class="label">Patient</p><p class="value">{{ $order->patient->full_name }} ({{ $order->patient->mr_number }})</p></div>
            <div><p class="label">Order</p><p class="value">{{ $order->order_number }} · {{ $order->ordered_at->format('d-m-Y g:i A') }}</p></div>
            <div><p class="label">Age / Gender / Blood</p><p class="value">{{ $order->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$order->patient->gender] ?? $order->patient->gender }}@if($order->patient->blood_group) · {{ $order->patient->blood_group }}@endif</p></div>
            <div><p class="label">Referred By</p><p class="value">{{ $order->doctor?->name ?: '—' }}@if($order->doctor?->department) — {{ $order->doctor->department->name }}@endif</p></div>
        </div>

        @foreach($order->items as $item)
            <div class="section">
                <h2>{{ $item->test->name }} ({{ $item->test->code }})</h2>
                <p class="sub">Sample {{ $item->sample_id }} · Collected {{ $item->sample_collected_at?->format('d-m-Y g:i A') }} by {{ $item->collector?->name }} · {{ $item->test->sample_type }}</p>
            </div>
            <table>
                <thead><tr><th>Test</th><th>Result</th><th>Reference Range</th><th>Flag</th></tr></thead>
                <tbody>
                    @foreach($item->results as $result)
                        <tr>
                            <td class="test">{{ $result->parameter_name }}</td>
                            <td class="{{ $result->isAbnormal() ? 'abnormal' : 'normal' }}">{{ $result->value }}{{ $result->unit ? ' '.$result->unit : '' }}</td>
                            <td>{{ $result->referenceLabel() }}</td>
                            <td>
                                @if($result->is_critical)<span class="flag flag-critical">{{ $result->flagLabel() }}</span>
                                @elseif($result->isAbnormal())<span class="flag flag-high">{{ $result->flag === 'high' ? '▲ ' : ($result->flag === 'low' ? '▼ ' : '') }}{{ $result->flagLabel() }}</span>
                                @elseif($result->flag === 'normal')<span class="flag flag-normal">Normal</span>
                                @else — @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach

        <div class="sign">
            <div style="font-size:12px;color:#94a3b8;">This report was verified before release.<br>Please consult your doctor for interpretation.</div>
            <div class="line">{{ $order->items->first()?->verifier?->name }}<span>Pathologist / Lab Incharge · Verified {{ $order->items->first()?->verified_at?->format('d-m-Y g:i A') }}</span></div>
        </div>

        <div class="foot"><span>{{ $hospitalName }} · Laboratory Report {{ $order->order_number }}</span><span>Generated {{ now()->format('d-m-Y g:i A') }}</span></div>
    </div>
</body>
</html>
