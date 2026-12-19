<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report['definition']['title'] }} · {{ $hospitalName }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; color: #0F2A4A; font-size: 11px; margin: 0; }
        .head { background: #0F2A4A; color: #fff; padding: 16px 20px; }
        .head h1 { font-size: 18px; margin: 0; }
        .head p { font-size: 10px; color: #99f6e4; margin: 3px 0 0; }
        .head .group { float: right; font-size: 11px; font-weight: bold; color: #99f6e4; }
        .meta { width: 100%; border-collapse: collapse; margin: 12px 0 4px; }
        .meta td { padding: 3px 0; vertical-align: top; }
        .meta .label { font-size: 8px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; color: #64748b; }
        .meta .value { font-size: 11px; font-weight: bold; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table.data th { text-align: left; font-size: 9px; letter-spacing: .5px; text-transform: uppercase; color: #0F2A4A; border-bottom: 2px solid #0D9488; padding: 6px 5px; }
        table.data td { padding: 5px; border-bottom: 1px solid #e8eef4; color: #334155; }
        table.data tfoot td { background: #f0f6fb; font-weight: bold; color: #0F2A4A; border-top: 2px solid #0D9488; }
        .empty { padding: 24px; text-align: center; color: #64748b; }
        .foot { margin-top: 14px; border-top: 1px solid #e8eef4; padding-top: 8px; font-size: 9px; color: #94a3b8; }
    </style>
</head>
<body>
    <div class="head">
        <span class="group">{{ $report['definition']['group'] }} Report</span>
        <h1>{{ $hospitalName }}</h1>
        <p>{{ $tagline }} · {{ $address }} · {{ $phone }}</p>
    </div>

    <table class="meta">
        <tr>
            <td style="width:50%"><span class="label">Report</span><br><span class="value">{{ $report['definition']['title'] }}</span></td>
            <td><span class="label">Generated</span><br><span class="value">{{ $report['generated_at']->format('d-m-Y h:i A') }} by {{ $generatedBy }}</span></td>
        </tr>
        <tr>
            <td colspan="2"><span class="label">Filters</span><br><span class="value">{{ $report['filter_summary'] }}</span></td>
        </tr>
    </table>

    @if(count($report['rows']) > 0)
        <table class="data">
            <thead><tr>@foreach($report['columns'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach($report['rows'] as $row)
                    <tr>@foreach($report['columns'] as $key => $label)<td>{{ $row[$key] ?? '—' }}</td>@endforeach</tr>
                @endforeach
            </tbody>
            @if($report['totals'] !== [])
                <tfoot><tr>@foreach($report['columns'] as $key => $label)<td>{{ $loop->first ? 'Total' : ($report['totals'][$key] ?? '') }}</td>@endforeach</tr></tfoot>
            @endif
        </table>
    @else
        <p class="empty">No data for this period.</p>
    @endif

    <div class="foot">{{ $hospitalName }} · {{ $report['definition']['title'] }} · {{ count($report['rows']) }} row(s) · {{ $report['filter_summary'] }}</div>
</body>
</html>
