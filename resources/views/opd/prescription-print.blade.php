<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Prescription · {{ $visit->patient->mr_number }}</title>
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
        .head .rx { margin-left: auto; font-size: 34px; font-weight: 800; color: #99f6e4; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 24px; padding: 20px 28px; border-bottom: 2px solid #0D9488; }
        .meta .label { font-size: 10px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #64748b; }
        .meta .value { font-size: 15px; font-weight: 700; margin-top: 2px; }
        .alert { margin: 16px 28px 0; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 12px; padding: 10px 14px; font-size: 13px; font-weight: 700; }
        .section { padding: 18px 28px 0; }
        .section h2 { font-size: 13px; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; color: #0D9488; }
        .section p { font-size: 14px; color: #334155; margin-top: 6px; line-height: 1.5; }
        table { width: calc(100% - 56px); margin: 14px 28px 0; border-collapse: collapse; font-size: 14px; }
        th { text-align: left; font-size: 11px; letter-spacing: .1em; text-transform: uppercase; color: #0F2A4A; border-bottom: 2px solid #0D9488; padding: 8px 6px; }
        td { padding: 9px 6px; border-bottom: 1px solid #e8eef4; color: #334155; vertical-align: top; }
        td.med { font-weight: 700; color: #0F2A4A; }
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
        <a class="btn-back" href="{{ route('opd.consultation', $visit) }}">← Back to Visit</a>
        <a class="btn-pdf" href="{{ route('opd.prescription.pdf', $visit) }}">Download PDF</a>
        <button class="btn-print" onclick="window.print()">Print Prescription</button>
    </div>

    <div class="sheet">
        <div class="head">
            <div class="cross">✚</div>
            <div>
                <h1>{{ $hospitalName }}</h1>
                <p>{{ $hospitalAddress }} · {{ $hospitalPhone }}</p>
            </div>
            <div class="rx">Rx</div>
        </div>

        <div class="meta">
            <div><p class="label">Patient</p><p class="value">{{ $visit->patient->full_name }} ({{ $visit->patient->mr_number }})</p></div>
            <div><p class="label">Date</p><p class="value">{{ $visit->visit_date->format('d-m-Y') }} · Token {{ $visit->token }}</p></div>
            <div><p class="label">Age / Gender / Blood</p><p class="value">{{ $visit->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$visit->patient->gender] ?? $visit->patient->gender }}@if($visit->patient->blood_group) · {{ $visit->patient->blood_group }}@endif</p></div>
            <div><p class="label">Doctor</p><p class="value">{{ $visit->doctor->name }} — {{ $visit->doctor->department?->name }}</p></div>
        </div>

        @if($visit->patient->allergies)
            <div class="alert">⚠ Allergy Alert: {{ $visit->patient->allergies }}</div>
        @endif

        @if($visit->diagnosis)
            <div class="section"><h2>Diagnosis</h2><p>{{ $visit->diagnosis }}</p></div>
        @endif

        <div class="section"><h2>Medicines</h2></div>
        <table>
            <thead><tr><th>#</th><th>Medicine</th><th>Dosage</th><th>Frequency</th><th>Days</th><th>Instructions</th></tr></thead>
            <tbody>
                @foreach($visit->prescription->items as $i => $item)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td class="med">{{ $item->medicine_name }}</td>
                        <td>{{ $item->dosage ?: '—' }}</td>
                        <td>{{ $item->frequency ?: '—' }}</td>
                        <td>{{ $item->duration_days ?: '—' }}</td>
                        <td>{{ $item->instructions ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if($visit->clinical_notes)
            <div class="section"><h2>Advice</h2><p>{{ $visit->clinical_notes }}</p></div>
        @endif

        @if($visit->follow_up_date)
            <div class="section"><h2>Follow-up</h2><p>Please revisit on {{ $visit->follow_up_date->format('d-m-Y') }}.</p></div>
        @endif

        <div class="sign">
            <div style="font-size:12px;color:#94a3b8;">Get well soon.<br>Please bring this prescription on your next visit.</div>
            <div class="line">{{ $visit->doctor->name }}<span>{{ $visit->doctor->qualifications }} · {{ $visit->doctor->specialization }}</span></div>
        </div>

        <div class="foot"><span>{{ $hospitalName }} · OPD Prescription</span><span>Generated {{ now()->format('d-m-Y g:i A') }}</span></div>
    </div>
</body>
</html>
