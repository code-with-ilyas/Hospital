<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Patient Card · {{ $patient->mr_number }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #eef2f7; color: #0F2A4A; padding: 32px 16px; }
        .actions { max-width: 560px; margin: 0 auto 16px; display: flex; gap: 8px; justify-content: flex-end; }
        .actions a, .actions button { border: 0; cursor: pointer; border-radius: 999px; padding: 10px 18px; font-size: 14px; font-weight: 600; text-decoration: none; }
        .btn-print { background: #0F2A4A; color: #fff; }
        .btn-pdf { background: #0D9488; color: #fff; }
        .btn-back { background: #fff; color: #0F2A4A; border: 1px solid #cbd5e1 !important; }
        .card { max-width: 560px; margin: 0 auto; background: #fff; border-radius: 20px; overflow: hidden; box-shadow: 0 24px 48px -20px rgba(15,42,74,.35); border: 1px solid #dbe4ef; }
        .head { background: linear-gradient(120deg, #0F2A4A, #123a63 55%, #0D9488); color: #fff; padding: 18px 22px; display: flex; align-items: center; gap: 14px; }
        .head .cross { width: 44px; height: 44px; border-radius: 50%; background: rgba(255,255,255,.16); display: flex; align-items: center; justify-content: center; font-size: 26px; font-weight: 800; }
        .head h1 { font-size: 20px; font-weight: 700; }
        .head p { font-size: 11px; letter-spacing: .18em; text-transform: uppercase; color: #99f6e4; margin-top: 2px; }
        .body { display: flex; gap: 18px; padding: 20px 22px; }
        .photo { width: 104px; height: 124px; border-radius: 14px; object-fit: cover; background: linear-gradient(135deg, #2563EB, #0D9488); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 34px; font-weight: 800; flex-shrink: 0; overflow: hidden; }
        .photo img { width: 100%; height: 100%; object-fit: cover; }
        .info { flex: 1; min-width: 0; }
        .info .label { font-size: 10px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #64748b; }
        .info .name { font-size: 22px; font-weight: 800; margin: 2px 0 10px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 16px; }
        .grid .value { font-size: 15px; font-weight: 700; margin-top: 2px; }
        .mr { color: #0D9488; }
        .blood { color: #dc2626; }
        .qr { text-align: center; flex-shrink: 0; }
        .qr img { width: 104px; height: 104px; border: 1px solid #e2e8f0; border-radius: 10px; padding: 4px; background: #fff; }
        .qr p { font-size: 10px; color: #64748b; margin-top: 4px; font-weight: 600; }
        .foot { border-top: 2px solid #0D9488; padding: 12px 22px; display: flex; justify-content: space-between; font-size: 12px; color: #475569; }
        .foot strong { color: #0F2A4A; }
        @media print {
            body { background: #fff; padding: 0; }
            .actions { display: none; }
            .card { box-shadow: none; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <a class="btn-back" href="{{ route('patients.show', $patient) }}">← Back to Profile</a>
        <a class="btn-pdf" href="{{ route('patients.card.pdf', $patient) }}">Download PDF</a>
        <button class="btn-print" onclick="window.print()">Print Card</button>
    </div>

    <div class="card">
        <div class="head">
            <span class="cross">+</span>
            <div>
                <h1>{{ $hospitalName }}</h1>
                <p>Patient Registration Card</p>
            </div>
        </div>
        <div class="body">
            <div class="photo">
                @if($patient->photoUrl())
                    <img src="{{ $patient->photoUrl() }}" alt="">
                @else
                    {{ $patient->initials() }}
                @endif
            </div>
            <div class="info">
                <p class="label">Patient Name</p>
                <p class="name">{{ $patient->full_name }}</p>
                <div class="grid">
                    <div><p class="label">MR Number</p><p class="value mr">{{ $patient->mr_number }}</p></div>
                    <div><p class="label">Blood Group</p><p class="value blood">{{ $patient->blood_group ?: '—' }}</p></div>
                    <div><p class="label">Age / Gender</p><p class="value">{{ $patient->age_label }} · {{ \App\Models\Patient::GENDERS[$patient->gender] ?? $patient->gender }}</p></div>
                    <div><p class="label">Phone</p><p class="value">{{ $patient->phone }}</p></div>
                </div>
            </div>
            <div class="qr">
                <img src="{{ $qr }}" alt="QR {{ $patient->mr_number }}">
                <p>{{ $patient->mr_number }}</p>
            </div>
        </div>
        <div class="foot">
            <span>Registered: <strong>{{ $patient->created_at->format('d-m-Y') }}</strong></span>
            <span>{{ $hospitalName }} · <strong>{{ $hospitalPhone }}</strong></span>
        </div>
    </div>
</body>
</html>
