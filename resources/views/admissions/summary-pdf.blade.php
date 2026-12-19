<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Discharge Summary · {{ $admission->admission_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; color: #0F2A4A; font-size: 12px; margin: 0; }
        .head { background: #0F2A4A; color: #fff; padding: 18px 24px; }
        .head h1 { font-size: 20px; margin: 0; }
        .head p { color: #99f6e4; margin: 3px 0 0; font-size: 11px; }
        .head .rx { float: right; font-size: 13px; font-weight: bold; color: #99f6e4; text-align: right; }
        .meta { width: 100%; border-collapse: collapse; margin-top: 14px; }
        .meta td { padding: 4px 0; vertical-align: top; }
        .label { font-size: 9px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; color: #64748b; }
        .value { font-size: 13px; font-weight: bold; }
        .alert { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 6px; padding: 8px 12px; font-weight: bold; margin-top: 12px; }
        h2 { font-size: 11px; letter-spacing: 1px; text-transform: uppercase; color: #0D9488; margin: 18px 0 6px; }
        .rule { border-bottom: 2px solid #0D9488; margin-top: 10px; }
        table.history { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.history th { text-align: left; font-size: 9px; letter-spacing: 1px; text-transform: uppercase; border-bottom: 2px solid #0D9488; padding: 6px 4px; }
        table.history td { padding: 7px 4px; border-bottom: 1px solid #e8eef4; color: #334155; }
        .sign { margin-top: 60px; text-align: right; }
        .sign .line { display: inline-block; width: 220px; border-top: 1px solid #0F2A4A; padding-top: 5px; text-align: left; font-weight: bold; }
        .sign .line span { display: block; font-weight: normal; color: #64748b; font-size: 10px; }
        .foot { margin-top: 30px; border-top: 1px solid #e8eef4; padding-top: 8px; font-size: 9px; color: #94a3b8; }
        .wrap { padding: 0 24px 24px; }
    </style>
</head>
<body>
    <div class="head">
        <span class="rx">{{ $admission->isActive() ? 'Admission Summary' : 'Discharge Summary' }}<br>{{ $admission->admission_number }}</span>
        <h1>{{ $hospitalName }}</h1>
        <p>{{ $hospitalAddress }} · {{ $hospitalPhone }}</p>
    </div>
    <div class="wrap">
        <table class="meta">
            <tr>
                <td width="55%"><span class="label">Patient</span><br><span class="value">{{ $admission->patient->full_name }} ({{ $admission->patient->mr_number }})</span></td>
                <td><span class="label">Admission</span><br><span class="value">{{ $admission->admitted_at->format('d-m-Y') }} · {{ $admission->admitted_at->format('g:i A') }}</span></td>
            </tr>
            <tr>
                <td><span class="label">Age / Gender / Blood</span><br><span class="value">{{ $admission->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$admission->patient->gender] ?? $admission->patient->gender }}@if($admission->patient->blood_group) · {{ $admission->patient->blood_group }}@endif</span></td>
                <td><span class="label">Doctor</span><br><span class="value">{{ $admission->doctor->name }} — {{ $admission->department?->name ?? $admission->doctor->department?->name }}</span></td>
            </tr>
            <tr>
                <td><span class="label">Ward / Bed</span><br><span class="value">{{ $admission->ward->name }} · Bed {{ $admission->bed?->bed_number }}</span></td>
                <td><span class="label">{{ $admission->isActive() ? 'Status' : 'Discharge' }}</span><br><span class="value">{{ $admission->statusLabel() }}@if($admission->discharged_at) · {{ $admission->discharged_at->format('d-m-Y') }} ({{ $admission->dayOfStay() }} day stay)@endif</span></td>
            </tr>
        </table>
        <div class="rule"></div>

        @if($admission->patient->allergies)
            <div class="alert">Allergy Alert: {{ $admission->patient->allergies }}</div>
        @endif

        @if($admission->diagnosis)
            <h2>Diagnosis</h2>
            <p>{{ $admission->diagnosis }}</p>
        @endif

        @if($admission->discharge_summary)
            <h2>Discharge Summary</h2>
            <p style="white-space: pre-line;">{{ $admission->discharge_summary }}</p>
        @endif

        @if($admission->discharge_condition || $admission->follow_up_date)
            <h2>Condition &amp; Follow-up</h2>
            <p>
                @if($admission->discharge_condition)Condition at discharge: {{ \App\Models\Admission::DISCHARGE_CONDITIONS[$admission->discharge_condition] ?? $admission->discharge_condition }}. @endif
                @if($admission->follow_up_date)Please return for follow-up on {{ $admission->follow_up_date->format('d-m-Y') }}.@endif
            </p>
        @endif

        
        @if(($billingInvoices ?? collect())->isNotEmpty())
            <div class="section"><h2>Billing</h2>
                <p>
                    @foreach($billingInvoices as $inv)
                        Invoice {{ $inv->invoice_number }}: Total {{ $inv->totalLabel() }}, Received {{ $inv->receivedLabel() }}, <strong>Balance Due {{ $inv->balanceLabel() }}</strong> ({{ $inv->statusLabel() }}).<br>
                    @endforeach
                    @if(($billingDuePaisa ?? 0) > 0)<strong>Please clear the balance due of {{ \App\Support\Money::pkr($billingDuePaisa) }} at the billing counter.</strong>@endif
                </p>
            </div>
        @endif

<h2>Bed History</h2>
        <table class="history">
            <thead><tr><th>Date &amp; Time</th><th>From</th><th>To</th><th>By</th></tr></thead>
            <tbody>
                @foreach($admission->bedTransfers as $transfer)
                    <tr>
                        <td>{{ $transfer->transferred_at->format('d-m-Y') }} · {{ $transfer->transferred_at->format('g:i A') }}</td>
                        <td>{{ $transfer->fromLabel() }}</td>
                        <td>{{ $transfer->toLabel() }}</td>
                        <td>{{ $transfer->transferredBy?->name ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="sign">
            <span class="line">{{ $admission->doctor->name }}<span>Admitting Doctor</span></span>
        </div>

        <div class="foot">{{ $hospitalName }} · {{ $hospitalEmail }} · Printed {{ now()->format('d-m-Y') }} · Get well soon</div>
    </div>
</body>
</html>
