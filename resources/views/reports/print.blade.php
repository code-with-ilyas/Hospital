<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $report['definition']['title'] }} · {{ $hospitalName }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #eef2f7; color: #0F2A4A; padding: 32px 16px; }
        .actions { max-width: 960px; margin: 0 auto 16px; display: flex; gap: 8px; justify-content: flex-end; flex-wrap: wrap; }
        .actions a, .actions button { border: 0; cursor: pointer; border-radius: 999px; padding: 10px 18px; font-size: 14px; font-weight: 600; text-decoration: none; }
        .btn-print { background: #0F2A4A; color: #fff; }
        .btn-back { background: #fff; color: #0F2A4A; border: 1px solid #cbd5e1 !important; }
        .sheet { max-width: 960px; margin: 0 auto; background: #fff; border-radius: 20px; overflow: hidden; box-shadow: 0 24px 48px -20px rgba(15,42,74,.35); border: 1px solid #dbe4ef; }
        .head { background: linear-gradient(120deg, #0F2A4A, #123a63 55%, #0D9488); color: #fff; padding: 22px 28px; display: flex; align-items: center; gap: 14px; }
        .head img { width: 48px; height: 48px; border-radius: 50%; object-fit: cover; background: #fff; flex-shrink: 0; }
        .head .cross { width: 48px; height: 48px; border-radius: 50%; background: rgba(255,255,255,.16); display: flex; align-items: center; justify-content: center; font-size: 28px; font-weight: 800; flex-shrink: 0; }
        .head h1 { font-size: 22px; font-weight: 700; }
        .head p { font-size: 12px; color: #99f6e4; margin-top: 2px; }
        .head .rx { margin-left: auto; font-size: 13px; font-weight: 800; color: #99f6e4; text-align: right; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 24px; padding: 18px 28px; border-bottom: 2px solid #0D9488; }
        .meta .label { font-size: 10px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #64748b; }
        .meta .value { font-size: 14px; font-weight: 700; margin-top: 2px; }
        .table-scroll { overflow-x: auto; padding: 6px 12px 0; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { text-align: left; font-size: 11px; letter-spacing: .08em; text-transform: uppercase; color: #0F2A4A; border-bottom: 2px solid #0D9488; padding: 8px 6px; white-space: nowrap; }
        td { padding: 8px 6px; border-bottom: 1px solid #e8eef4; color: #334155; vertical-align: top; }
        tfoot td { background: #f0f6fb; font-weight: 800; color: #0F2A4A; border-top: 2px solid #0D9488; }
        .empty { padding: 28px; text-align: center; color: #64748b; font-size: 14px; }
        .foot { border-top: 1px solid #e8eef4; padding: 12px 28px; font-size: 11px; color: #94a3b8; display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        @media print { body { background: #fff; padding: 0; } .actions { display: none; } .sheet { box-shadow: none; border-radius: 0; } .table-scroll { overflow: visible; } }
        @media (max-width: 560px) { .meta { grid-template-columns: 1fr; padding-left: 16px; padding-right: 16px; } table { font-size: 12px; } }
    </style>
</head>
<body>
    <div class="actions">
        <a class="btn-back" href="{{ route('reports.show', array_merge(['report' => $report['definition']['key']], $report['filters'])) }}">← Back to Report</a>
        <button class="btn-print" onclick="window.print()">Print Report</button>
    </div>

    <div class="sheet">
        <div class="head">
            @if($logoUrl)<img src="{{ $logoUrl }}" alt="Hospital logo">@else<span class="cross">+</span>@endif
            <div>
                <h1>{{ $hospitalName }}</h1>
                <p>{{ $tagline }}</p>
            </div>
            <div class="rx">{{ $report['definition']['group'] }} Report</div>
        </div>

        <div class="meta">
            <div><p class="label">Report</p><p class="value">{{ $report['definition']['title'] }}</p></div>
            <div><p class="label">Generated</p><p class="value">{{ $report['generated_at']->format('d-m-Y h:i A') }} by {{ $generatedBy }}</p></div>
            <div><p class="label">Filters</p><p class="value">{{ $report['filter_summary'] }}</p></div>
            <div><p class="label">Hospital</p><p class="value">{{ $address }} · {{ $phone }}</p></div>
        </div>

        @if(count($report['rows']) > 0)
            <div class="table-scroll">
                <table>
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
            </div>
        @else
            <p class="empty">No data for this period.</p>
        @endif

        <div class="foot">
            <span>{{ $hospitalName }} · {{ $report['definition']['title'] }}</span>
            <span>{{ count($report['rows']) }} row(s) · {{ $report['filter_summary'] }}</span>
        </div>
    </div>

    <script>
        // Print, then return to the report page (same pattern as billing print).
        window.addEventListener('afterprint', function () {
            @php($reportBackUrl = route('reports.show', array_merge(['report' => $report['definition']['key']], $report['filters'])))
            window.location.href = @json($reportBackUrl);
        });
    </script>
</body>
</html>
