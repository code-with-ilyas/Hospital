<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Radiology Report · {{ $study->study_number }}</title>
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
        .section h2 { font-size: 12px; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; color: #0D9488; }
        .section p { font-size: 14px; line-height: 1.65; color: #1e293b; margin-top: 6px; white-space: pre-line; }
        .section p.strong { font-weight: 700; color: #0F2A4A; }
        .critical { margin: 20px 28px 0; background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; border-radius: 12px; padding: 12px 16px; font-size: 13px; font-weight: 700; }
        .images { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 12px; padding: 16px 28px 0; }
        .images figure { border: 1px solid #e8eef4; border-radius: 12px; overflow: hidden; }
        .images img { width: 100%; height: 160px; object-fit: contain; background: #0F2A4A; display: block; }
        .images figcaption { font-size: 11px; color: #64748b; padding: 6px 10px; word-break: break-all; }
        .sign { padding: 36px 28px 26px; display: flex; justify-content: space-between; align-items: flex-end; gap: 20px; flex-wrap: wrap; }
        .sign .line { width: 240px; border-top: 1px solid #0F2A4A; padding-top: 6px; font-size: 13px; font-weight: 700; }
        .sign .line span { display: block; font-weight: 500; color: #64748b; font-size: 12px; }
        .foot { border-top: 1px solid #e8eef4; padding: 12px 28px; font-size: 11px; color: #94a3b8; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 6px; }
        @media print { body { background: #fff; padding: 0; } .actions { display: none; } .sheet { box-shadow: none; border-radius: 0; } }
        @media (max-width: 560px) { .meta { grid-template-columns: 1fr; } .section, .meta { padding-left: 16px; padding-right: 16px; } .images { padding-left: 16px; padding-right: 16px; } }
    </style>
</head>
<body>
    <div class="actions">
        <a class="btn-back" href="{{ route('radiology.studies.show', $study) }}">← Back to Study</a>
        <a class="btn-pdf" href="{{ route('radiology.studies.report.pdf', $study) }}">Download PDF</a>
        <button class="btn-print" onclick="window.print()">Print Report</button>
    </div>

    <div class="sheet">
        <div class="head">
            @if($logoUrl)<img src="{{ $logoUrl }}" alt="logo">@else<span class="cross">+</span>@endif
            <div>
                <h1>{{ $hospitalName }}</h1>
                <p>{{ $hospitalAddress }} · {{ $hospitalPhone }}@if($hospitalEmail) · {{ $hospitalEmail }}@endif</p>
            </div>
            <span class="tag">RADIOLOGY<br>REPORT</span>
        </div>

        <div class="meta">
            <div><span class="label">Patient</span><div class="value">{{ $study->patient->full_name }} ({{ $study->patient->mr_number }})</div></div>
            <div><span class="label">Study</span><div class="value">{{ $study->study_number }} · {{ $study->investigation->name }}</div></div>
            <div><span class="label">Age / Gender / Blood</span><div class="value">{{ $study->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$study->patient->gender] ?? $study->patient->gender }}@if($study->patient->blood_group) · {{ $study->patient->blood_group }}@endif</div></div>
            <div><span class="label">Referred By</span><div class="value">{{ $study->doctor?->name ?: '—' }}@if($study->doctor?->department) — {{ $study->doctor->department->name }}@endif</div></div>
            <div><span class="label">Performed</span><div class="value">{{ $study->performed_at?->format('d-m-Y g:i A') }}@if($study->room) · {{ $study->room }}@endif</div></div>
            <div><span class="label">Verified</span><div class="value">{{ $study->report->verified_at->format('d-m-Y g:i A') }} · {{ $study->report->verifier?->name }}</div></div>
        </div>

        @if($study->report->is_critical)
            <div class="critical">CRITICAL FINDING — ordering doctor notified.{{ $study->report->critical_note ? ' '.$study->report->critical_note : '' }}</div>
        @endif

        <div class="section">
            <h2>Clinical Indication</h2>
            <p>{{ $study->clinical_indication ?: '—' }}</p>
        </div>
        <div class="section">
            <h2>Findings</h2>
            <p>{{ $study->report->findings }}</p>
        </div>
        <div class="section">
            <h2>Impression</h2>
            <p class="strong">{{ $study->report->impression }}</p>
        </div>

        @if($study->images->isNotEmpty())
            <div class="section"><h2>Images ({{ $study->images->count() }})</h2></div>
            <div class="images">
                @foreach($study->images as $image)
                    <figure>
                        @if($image->isPreviewable())
                            <img src="{{ route('radiology.studies.images.show', [$study, $image]) }}" alt="{{ $image->original_name }}">
                        @endif
                        <figcaption>{{ $image->original_name }}@if($image->is_dicom) — DICOM (available for download)@endif</figcaption>
                    </figure>
                @endforeach
            </div>
        @endif

        <div class="sign">
            <div class="line">{{ $study->report->reporter?->name }}<span>Reported by · Radiologist</span></div>
            <div class="line">{{ $study->report->verifier?->name }}<span>Verified &amp; released · {{ $study->report->verified_at->format('d-m-Y g:i A') }}</span></div>
        </div>

        <div class="foot">
            <span>Study UID {{ $study->study_number }} · DICOM UID {{ $study->dicom_uid }}</span>
            <span>This is a computer-generated verified report.</span>
        </div>
    </div>

    <script>window.addEventListener('afterprint', () => window.close());</script>
</body>
</html>
