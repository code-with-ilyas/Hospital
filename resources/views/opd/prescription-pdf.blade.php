<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Prescription · {{ $visit->patient->mr_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; color: #0F2A4A; font-size: 12px; margin: 0; }
        .head { background: #0F2A4A; color: #fff; padding: 18px 24px; }
        .head h1 { font-size: 20px; margin: 0; }
        .head p { color: #99f6e4; margin: 3px 0 0; font-size: 11px; }
        .head .rx { float: right; font-size: 30px; font-weight: bold; color: #99f6e4; }
        .meta { width: 100%; border-collapse: collapse; margin-top: 14px; }
        .meta td { padding: 4px 0; vertical-align: top; }
        .label { font-size: 9px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; color: #64748b; }
        .value { font-size: 13px; font-weight: bold; }
        .alert { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 6px; padding: 8px 12px; font-weight: bold; margin-top: 12px; }
        h2 { font-size: 11px; letter-spacing: 1px; text-transform: uppercase; color: #0D9488; margin: 18px 0 6px; }
        .rule { border-bottom: 2px solid #0D9488; margin-top: 10px; }
        table.meds { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.meds th { text-align: left; font-size: 9px; letter-spacing: 1px; text-transform: uppercase; border-bottom: 2px solid #0D9488; padding: 6px 4px; }
        table.meds td { padding: 7px 4px; border-bottom: 1px solid #e8eef4; color: #334155; }
        td.med { font-weight: bold; color: #0F2A4A; }
        .sign { margin-top: 60px; text-align: right; }
        .sign .line { display: inline-block; width: 220px; border-top: 1px solid #0F2A4A; padding-top: 5px; text-align: left; font-weight: bold; }
        .sign .line span { display: block; font-weight: normal; color: #64748b; font-size: 10px; }
        .foot { margin-top: 30px; border-top: 1px solid #e8eef4; padding-top: 8px; font-size: 9px; color: #94a3b8; }
        .wrap { padding: 0 24px 24px; }
    </style>
</head>
<body>
    <div class="head">
        <span class="rx">Rx</span>
        <h1>{{ $hospitalName }}</h1>
        <p>{{ $hospitalAddress }} · {{ $hospitalPhone }}</p>
    </div>
    <div class="wrap">
        <table class="meta">
            <tr>
                <td width="55%"><span class="label">Patient</span><br><span class="value">{{ $visit->patient->full_name }} ({{ $visit->patient->mr_number }})</span></td>
                <td><span class="label">Date</span><br><span class="value">{{ $visit->visit_date->format('d-m-Y') }} · Token {{ $visit->token }}</span></td>
            </tr>
            <tr>
                <td><span class="label">Age / Gender / Blood</span><br><span class="value">{{ $visit->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$visit->patient->gender] ?? $visit->patient->gender }}@if($visit->patient->blood_group) · {{ $visit->patient->blood_group }}@endif</span></td>
                <td><span class="label">Doctor</span><br><span class="value">{{ $visit->doctor->name }} — {{ $visit->doctor->department?->name }}</span></td>
            </tr>
        </table>
        <div class="rule"></div>

        @if($visit->patient->allergies)
            <div class="alert">Allergy Alert: {{ $visit->patient->allergies }}</div>
        @endif

        @if($visit->diagnosis)
            <h2>Diagnosis</h2>
            <p>{{ $visit->diagnosis }}</p>
        @endif

        <h2>Medicines</h2>
        <table class="meds">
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
            <h2>Advice</h2>
            <p>{{ $visit->clinical_notes }}</p>
        @endif

        @if($visit->follow_up_date)
            <h2>Follow-up</h2>
            <p>Please revisit on {{ $visit->follow_up_date->format('d-m-Y') }}.</p>
        @endif

        <div class="sign">
            <span class="line">{{ $visit->doctor->name }}<span>{{ $visit->doctor->qualifications }} · {{ $visit->doctor->specialization }}</span></span>
        </div>

        <div class="foot">{{ $hospitalName }} · OPD Prescription · Generated {{ now()->format('d-m-Y g:i A') }}</div>
    </div>
</body>
</html>
