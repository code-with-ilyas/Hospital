<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Lab Report · {{ $order->order_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; color: #0F2A4A; font-size: 12px; margin: 0; }
        .head { background: #0F2A4A; color: #fff; padding: 18px 24px; }
        .head h1 { font-size: 20px; margin: 0; }
        .head p { color: #99f6e4; margin: 3px 0 0; font-size: 11px; }
        .head .tag { float: right; font-size: 12px; font-weight: bold; letter-spacing: 2px; color: #99f6e4; text-align: right; }
        .wrap { padding: 0 24px 24px; }
        .meta { width: 100%; border-collapse: collapse; margin-top: 14px; }
        .meta td { padding: 4px 0; vertical-align: top; }
        .label { font-size: 9px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; color: #64748b; }
        .value { font-size: 13px; font-weight: bold; }
        .rule { border-bottom: 2px solid #0D9488; margin-top: 10px; }
        h2 { font-size: 13px; margin: 18px 0 2px; }
        .sub { font-size: 10px; color: #64748b; margin: 0; }
        table.results { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.results th { text-align: left; font-size: 9px; letter-spacing: 1px; text-transform: uppercase; border-bottom: 2px solid #0D9488; padding: 6px 4px; }
        table.results td { padding: 7px 4px; border-bottom: 1px solid #e8eef4; color: #334155; }
        td.test { font-weight: bold; color: #0F2A4A; }
        td.abnormal { color: #dc2626; font-weight: bold; }
        td.normal { color: #047857; font-weight: bold; }
        .flag-high { color: #b91c1c; font-weight: bold; }
        .flag-critical { color: #fff; background: #dc2626; padding: 2px 6px; font-weight: bold; }
        .flag-normal { color: #047857; font-weight: bold; }
        .sign { margin-top: 50px; text-align: right; }
        .sign .line { display: inline-block; width: 240px; border-top: 1px solid #0F2A4A; padding-top: 5px; text-align: left; font-weight: bold; }
        .sign .line span { display: block; font-weight: normal; color: #64748b; font-size: 10px; }
        .foot { margin-top: 30px; border-top: 1px solid #e8eef4; padding-top: 8px; font-size: 9px; color: #94a3b8; }
    </style>
</head>
<body>
    <div class="head">
        <span class="tag">LABORATORY<br>REPORT</span>
        <h1>{{ $hospitalName }}</h1>
        <p>{{ $hospitalAddress }} · {{ $hospitalPhone }}@if($hospitalEmail) · {{ $hospitalEmail }}@endif</p>
    </div>
    <div class="wrap">
        <table class="meta">
            <tr>
                <td width="55%"><span class="label">Patient</span><br><span class="value">{{ $order->patient->full_name }} ({{ $order->patient->mr_number }})</span></td>
                <td><span class="label">Order</span><br><span class="value">{{ $order->order_number }} · {{ $order->ordered_at->format('d-m-Y g:i A') }}</span></td>
            </tr>
            <tr>
                <td><span class="label">Age / Gender / Blood</span><br><span class="value">{{ $order->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$order->patient->gender] ?? $order->patient->gender }}@if($order->patient->blood_group) · {{ $order->patient->blood_group }}@endif</span></td>
                <td><span class="label">Referred By</span><br><span class="value">{{ $order->doctor?->name ?: '—' }}@if($order->doctor?->department) — {{ $order->doctor->department->name }}@endif</span></td>
            </tr>
        </table>
        <div class="rule"></div>

        @foreach($order->items as $item)
            <h2>{{ $item->test->name }} ({{ $item->test->code }})</h2>
            <p class="sub">Sample {{ $item->sample_id }} · Collected {{ $item->sample_collected_at?->format('d-m-Y g:i A') }} by {{ $item->collector?->name }} · {{ $item->test->sample_type }}</p>
            <table class="results">
                <thead><tr><th>Test</th><th>Result</th><th>Reference Range</th><th>Flag</th></tr></thead>
                <tbody>
                    @foreach($item->results as $result)
                        <tr>
                            <td class="test">{{ $result->parameter_name }}</td>
                            <td class="{{ $result->isAbnormal() ? 'abnormal' : 'normal' }}">{{ $result->value }}{{ $result->unit ? ' '.$result->unit : '' }}</td>
                            <td>{{ $result->referenceLabel() }}</td>
                            <td>
                                @if($result->is_critical)<span class="flag-critical">{{ $result->flagLabel() }}</span>
                                @elseif($result->isAbnormal())<span class="flag-high">{{ $result->flagLabel() }}</span>
                                @elseif($result->flag === 'normal')<span class="flag-normal">Normal</span>
                                @else — @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach

        <div class="sign">
            <span class="line">{{ $order->items->first()?->verifier?->name }}<span>Pathologist / Lab Incharge · Verified {{ $order->items->first()?->verified_at?->format('d-m-Y g:i A') }}</span></span>
        </div>

        <div class="foot">{{ $hospitalName }} · Laboratory Report {{ $order->order_number }} · Generated {{ now()->format('d-m-Y g:i A') }} · This report was verified before release.</div>
    </div>
</body>
</html>
