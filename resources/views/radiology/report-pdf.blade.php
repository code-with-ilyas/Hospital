<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Radiology Report · {{ $study->study_number }}</title>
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
        h2 { font-size: 11px; letter-spacing: 1px; text-transform: uppercase; color: #0D9488; margin: 18px 0 4px; }
        .body-text { font-size: 12px; line-height: 1.6; color: #1e293b; white-space: pre-line; }
        .strong { font-weight: bold; color: #0F2A4A; }
        .critical { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; padding: 10px 14px; font-weight: bold; margin-top: 14px; }
        .images { margin-top: 8px; }
        .images img { max-width: 320px; max-height: 260px; border: 1px solid #e8eef4; }
        .images .cap { font-size: 9px; color: #64748b; margin: 3px 0 12px; }
        .sign { margin-top: 50px; }
        .sign table { width: 100%; border-collapse: collapse; }
        .sign .line { display: inline-block; width: 230px; border-top: 1px solid #0F2A4A; padding-top: 5px; font-weight: bold; }
        .sign .line span { display: block; font-weight: normal; color: #64748b; font-size: 10px; }
        .foot { margin-top: 30px; border-top: 1px solid #e8eef4; padding-top: 8px; font-size: 9px; color: #94a3b8; }
    </style>
</head>
<body>
    <div class="head">
        <span class="tag">RADIOLOGY<br>REPORT</span>
        <h1>{{ $hospitalName }}</h1>
        <p>{{ $hospitalAddress }} · {{ $hospitalPhone }}@if($hospitalEmail) · {{ $hospitalEmail }}@endif</p>
    </div>
    <div class="wrap">
        <table class="meta">
            <tr>
                <td width="55%"><span class="label">Patient</span><br><span class="value">{{ $study->patient->full_name }} ({{ $study->patient->mr_number }})</span></td>
                <td><span class="label">Study</span><br><span class="value">{{ $study->study_number }} · {{ $study->investigation->name }}</span></td>
            </tr>
            <tr>
                <td><span class="label">Age / Gender / Blood</span><br><span class="value">{{ $study->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$study->patient->gender] ?? $study->patient->gender }}@if($study->patient->blood_group) · {{ $study->patient->blood_group }}@endif</span></td>
                <td><span class="label">Referred By</span><br><span class="value">{{ $study->doctor?->name ?: '—' }}@if($study->doctor?->department) — {{ $study->doctor->department->name }}@endif</span></td>
            </tr>
            <tr>
                <td><span class="label">Performed</span><br><span class="value">{{ $study->performed_at?->format('d-m-Y g:i A') }}@if($study->room) · {{ $study->room }}@endif</span></td>
                <td><span class="label">Verified</span><br><span class="value">{{ $study->report->verified_at->format('d-m-Y g:i A') }} · {{ $study->report->verifier?->name }}</span></td>
            </tr>
        </table>
        <div class="rule"></div>

        @if($study->report->is_critical)
            <div class="critical">CRITICAL FINDING — ordering doctor notified.{{ $study->report->critical_note ? ' '.$study->report->critical_note : '' }}</div>
        @endif

        <h2>Clinical Indication</h2>
        <div class="body-text">{{ $study->clinical_indication ?: '—' }}</div>

        <h2>Findings</h2>
        <div class="body-text">{{ $study->report->findings }}</div>

        <h2>Impression</h2>
        <div class="body-text strong">{{ $study->report->impression }}</div>

        @php $previewImages = $study->images->filter(fn ($i) => $i->isPreviewable()); @endphp
        @if($previewImages->isNotEmpty())
            <h2>Images</h2>
            <div class="images">
                @foreach($previewImages as $image)
                    @php $path = \Illuminate\Support\Facades\Storage::disk('private')->path($image->file_path); @endphp
                    @if(file_exists($path))
                        <img src="{{ $path }}" alt="{{ $image->original_name }}">
                        <div class="cap">{{ $image->original_name }}</div>
                    @endif
                @endforeach
            </div>
        @endif
        @if($study->images->contains(fn ($i) => $i->is_dicom))
            <div class="cap">DICOM images are attached to the study record ({{ $study->study_number }}) and available for download / PACS import.</div>
        @endif

        <div class="sign">
            <table><tr>
                <td><span class="line">{{ $study->report->reporter?->name }}<span>Reported by · Radiologist</span></span></td>
                <td align="right"><span class="line">{{ $study->report->verifier?->name }}<span>Verified &amp; released · {{ $study->report->verified_at->format('d-m-Y g:i A') }}</span></span></td>
            </tr></table>
        </div>

        <div class="foot">Study UID {{ $study->study_number }} · DICOM UID {{ $study->dicom_uid }} · This is a computer-generated verified report.</div>
    </div>
</body>
</html>
