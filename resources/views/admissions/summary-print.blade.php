<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Discharge Summary · {{ $admission->admission_number }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #eef2f7; color: #0F2A4A; padding: 32px 16px; }
        .actions { max-width: 760px; margin: 0 auto 16px; display: flex; gap: 8px; justify-content: flex-end; flex-wrap: wrap; }
        .actions a, .actions button { border: 0; cursor: pointer; border-radius: 999px; padding: 10px 18px; font-size: 14px; font-weight: 600; text-decoration: none; }
        .btn-print { background: #0F2A4A; color: #fff; }
        .btn-pdf { background: #0D9488; color: #fff; }
        .btn-back { background: #fff; color: #0F2A4A; border: 1px solid #cbd5e1 !important; }
        .sheet { max-width: 760px; margin: 0 auto; background: #fff; border-radius: 20px; overflow: hidden; box-shadow: 0 24px 48px -20px rgba(15,42,74,.35); border: 1px solid #dbe4ef; }
        .head { background: linear-gradient(120deg, #0F2A4A, #123a63 55%, #0D9488); color: #fff; padding: 22px 28px; display: flex; align-items: center; gap: 14px; }
        .head .cross { width: 48px; height: 48px; border-radius: 50%; background: rgba(255,255,255,.16); display: flex; align-items: center; justify-content: center; font-size: 28px; font-weight: 800; flex-shrink: 0; }
        .head h1 { font-size: 22px; font-weight: 700; }
        .head p { font-size: 12px; color: #99f6e4; margin-top: 2px; }
        .head .rx { margin-left: auto; font-size: 15px; font-weight: 800; color: #99f6e4; text-align: right; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 24px; padding: 20px 28px; border-bottom: 2px solid #0D9488; }
        .meta .label { font-size: 10px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #64748b; }
        .meta .value { font-size: 15px; font-weight: 700; margin-top: 2px; }
        .alert { margin: 16px 28px 0; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 12px; padding: 10px 14px; font-size: 13px; font-weight: 700; }
        .section { padding: 18px 28px 0; }
        .section h2 { font-size: 13px; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; color: #0D9488; }
        .section p { font-size: 14px; color: #334155; margin-top: 6px; line-height: 1.6; white-space: pre-line; }
        table { width: calc(100% - 56px); margin: 14px 28px 0; border-collapse: collapse; font-size: 14px; }
        th { text-align: left; font-size: 11px; letter-spacing: .1em; text-transform: uppercase; color: #0F2A4A; border-bottom: 2px solid #0D9488; padding: 8px 6px; }
        td { padding: 9px 6px; border-bottom: 1px solid #e8eef4; color: #334155; vertical-align: top; }
        .sign { padding: 36px 28px 26px; display: flex; justify-content: space-between; align-items: flex-end; }
        .sign .line { width: 220px; border-top: 1px solid #0F2A4A; padding-top: 6px; font-size: 13px; font-weight: 700; }
        .sign .line span { display: block; font-weight: 500; color: #64748b; font-size: 12px; }
        .foot { border-top: 1px solid #e8eef4; padding: 12px 28px; font-size: 11px; color: #94a3b8; display: flex; justify-content: space-between; }
        @media print { body { background: #fff; padding: 0; } .actions { display: none; } .sheet { box-shadow: none; border-radius: 0; } }
        @media (max-width: 560px) { .meta { grid-template-columns: 1fr; } table { width: calc(100% - 24px); margin: 14px 12px 0; font-size: 12px; } .section, .meta { padding-left: 16px; padding-right: 16px; } }
    </style>
</head>
<body>
    <div class="actions">
        <a class="btn-back" href="{{ route('admissions.show', $admission) }}">← Back to IPD Detail</a>
        <a class="btn-pdf" href="{{ route('admissions.summary.pdf', $admission) }}">Download PDF</a>
        <button class="btn-print" onclick="window.print()">Print Summary</button>
    </div>

    <div class="sheet">
        <div class="head">
            <div class="cross">✚</div>
            <div>
                <h1>{{ $hospitalName }}</h1>
                <p>{{ $hospitalAddress }} · {{ $hospitalPhone }}</p>
            </div>
            <div class="rx">{{ $admission->isActive() ? 'Admission Summary' : 'Discharge Summary' }}<br>{{ $admission->admission_number }}</div>
        </div>

        <div class="meta">
            <div><p class="label">Patient</p><p class="value">{{ $admission->patient->full_name }} ({{ $admission->patient->mr_number }})</p></div>
            <div><p class="label">Admission</p><p class="value">{{ $admission->admitted_at->format('d-m-Y') }} · {{ $admission->admitted_at->format('g:i A') }}</p></div>
            <div><p class="label">Age / Gender / Blood</p><p class="value">{{ $admission->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$admission->patient->gender] ?? $admission->patient->gender }}@if($admission->patient->blood_group) · {{ $admission->patient->blood_group }}@endif</p></div>
            <div><p class="label">Doctor</p><p class="value">{{ $admission->doctor->name }} — {{ $admission->department?->name ?? $admission->doctor->department?->name }}</p></div>
            <div><p class="label">Ward / Bed</p><p class="value">{{ $admission->ward->name }} · Bed {{ $admission->bed?->bed_number }}</p></div>
            <div><p class="label">{{ $admission->isActive() ? 'Status' : 'Discharge' }}</p><p class="value">{{ $admission->statusLabel() }}@if($admission->discharged_at) · {{ $admission->discharged_at->format('d-m-Y') }} ({{ $admission->dayOfStay() }} day stay)@endif</p></div>
        </div>

        @if($admission->patient->allergies)
            <div class="alert">⚠ Allergy Alert: {{ $admission->patient->allergies }}</div>
        @endif

        @if($admission->diagnosis)
            <div class="section"><h2>Diagnosis</h2><p>{{ $admission->diagnosis }}</p></div>
        @endif

        @if($admission->discharge_summary)
            <div class="section"><h2>Discharge Summary</h2><p>{{ $admission->discharge_summary }}</p></div>
        @endif

        @if($admission->discharge_condition || $admission->follow_up_date)
            <div class="section"><h2>Condition &amp; Follow-up</h2>
                <p>
                    @if($admission->discharge_condition)Condition at discharge: {{ \App\Models\Admission::DISCHARGE_CONDITIONS[$admission->discharge_condition] ?? $admission->discharge_condition }}. @endif
                    @if($admission->follow_up_date)Please return for follow-up on {{ $admission->follow_up_date->format('d-m-Y') }}.@endif
                </p>
            </div>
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

        <div class="section"><h2>Bed History</h2></div>
        <table>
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
            <div class="line">{{ $admission->doctor->name }}<span>Admitting Doctor</span></div>
            <div class="line">Hospital Stamp<span>{{ $hospitalName }}</span></div>
        </div>

        <div class="foot">
            <span>{{ $hospitalName }} · {{ $hospitalEmail }}</span>
            <span>Printed {{ now()->format('d-m-Y') }} · Get well soon</span>
        </div>
    </div>

    <script>
        // Print returns to the same IPD page: close this print tab after printing.
        window.addEventListener('afterprint', function () { window.close(); });
    </script>
</body>
</html>
