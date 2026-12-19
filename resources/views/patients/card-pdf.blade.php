<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: DejaVu Sans, sans-serif; color: #0F2A4A; }
        .head { background: #0F2A4A; color: #fff; padding: 10px 14px; }
        .head h1 { font-size: 15px; }
        .head p { font-size: 8px; letter-spacing: 2px; text-transform: uppercase; color: #5eead4; margin-top: 2px; }
        table.body { width: 100%; border-collapse: collapse; }
        table.body td { vertical-align: top; padding: 12px 8px; }
        .photo { width: 74px; height: 88px; border-radius: 8px; background: #0D9488; color: #fff; text-align: center; font-size: 26px; font-weight: bold; line-height: 88px; overflow: hidden; }
        .photo img { width: 74px; height: 88px; }
        .label { font-size: 7px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; color: #64748b; }
        .name { font-size: 16px; font-weight: bold; margin: 2px 0 8px; }
        .value { font-size: 11px; font-weight: bold; }
        .mr { color: #0D9488; } .blood { color: #dc2626; }
        .qr img { width: 78px; height: 78px; }
        .qr p { font-size: 8px; color: #64748b; text-align: center; font-weight: bold; }
        .foot { border-top: 2px solid #0D9488; padding: 6px 14px; font-size: 8px; color: #475569; }
    </style>
</head>
<body>
    <div class="head">
        <h1>{{ $hospitalName }}</h1>
        <p>Patient Registration Card</p>
    </div>
    <table class="body">
        <tr>
            <td style="width:84px; padding-left:14px;">
                <div class="photo">
                    @if($photoData)
                        <img src="{{ $photoData }}" alt="">
                    @else
                        {{ $patient->initials() }}
                    @endif
                </div>
            </td>
            <td>
                <p class="label">Patient Name</p>
                <p class="name">{{ $patient->full_name }}</p>
                <table style="width:100%; border-collapse:collapse;">
                    <tr>
                        <td style="padding:0 8px 6px 0;"><p class="label">MR Number</p><p class="value mr">{{ $patient->mr_number }}</p></td>
                        <td style="padding:0 0 6px 0;"><p class="label">Blood Group</p><p class="value blood">{{ $patient->blood_group ?: '—' }}</p></td>
                    </tr>
                    <tr>
                        <td style="padding:0 8px 0 0;"><p class="label">Age / Gender</p><p class="value">{{ $patient->age_label }} · {{ \App\Models\Patient::GENDERS[$patient->gender] ?? $patient->gender }}</p></td>
                        <td style="padding:0;"><p class="label">Phone</p><p class="value">{{ $patient->phone }}</p></td>
                    </tr>
                </table>
            </td>
            <td class="qr" style="width:88px; padding-right:14px;">
                <img src="{{ $qr }}" alt="QR">
                <p>{{ $patient->mr_number }}</p>
            </td>
        </tr>
    </table>
    <div class="foot">
        Registered: {{ $patient->created_at->format('d-m-Y') }} &nbsp;·&nbsp; {{ $hospitalName }} · {{ $hospitalPhone }}@if($hospitalAddress) · {{ $hospitalAddress }}@endif
    </div>
</body>
</html>
