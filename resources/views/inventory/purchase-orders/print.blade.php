<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $order->po_number }}</title>
<style>body{margin:24px;background:#fff;} @media print{.no-print{display:none;}}</style></head>
<body>
<div class="no-print" style="max-width:760px;margin:0 auto 16px;display:flex;gap:8px;">
    <button onclick="window.print()" style="background:#0D9488;color:#fff;border:0;padding:10px 18px;border-radius:999px;font-weight:bold;cursor:pointer;">Print PO</button>
    <a href="{{ route('inventory.purchase-orders.pdf', $order) }}" style="background:#0F2A4A;color:#fff;padding:10px 18px;border-radius:999px;font-weight:bold;text-decoration:none;">Download PDF</a>
</div>

<div style="max-width:760px;margin:0 auto;font-family:Arial,Helvetica,sans-serif;color:#0F2A4A;">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;border-bottom:3px solid #0D9488;padding-bottom:12px;">
        <div>
            <div style="font-size:22px;font-weight:bold;">{{ \App\Models\Setting::get('hospital_name', 'City Care Hospital') }}</div>
            <div style="font-size:12px;color:#64748b;">{{ \App\Models\Setting::get('address') }} · {{ \App\Models\Setting::get('phone') }}</div>
        </div>
        <div style="text-align:right;">
            <div style="font-size:16px;font-weight:bold;">PURCHASE ORDER</div>
            <div style="font-size:12px;color:#64748b;">{{ $order->po_number }} · {{ $order->order_date->format('d-m-Y') }} · {{ $order->statusLabel() }}</div>
        </div>
    </div>
    <table style="width:100%;margin-top:16px;font-size:13px;border-collapse:collapse;">
        <tr><td style="padding:4px 0;color:#64748b;">Supplier</td><td style="font-weight:bold;">{{ $order->supplier->name }}</td><td style="color:#64748b;">Expected</td><td>{{ $order->expected_date?->format('d-m-Y') ?? '—' }}</td></tr>
        <tr><td style="padding:4px 0;color:#64748b;">Contact</td><td>{{ $order->supplier->contact_person ?? '—' }} · {{ $order->supplier->phone ?? '—' }}</td><td style="color:#64748b;">Approved By</td><td>{{ $order->approver?->name ?? 'Pending' }}</td></tr>
    </table>
    <table style="width:100%;margin-top:20px;font-size:13px;border-collapse:collapse;">
        <tr style="background:#0F2A4A;color:#fff;"><th style="text-align:left;padding:8px;">Item</th><th style="text-align:right;padding:8px;">Qty</th><th style="text-align:right;padding:8px;">Rate</th><th style="text-align:right;padding:8px;">Amount</th></tr>
        @foreach($order->items as $line)
            <tr><td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;">{{ $line->item->name }} ({{ $line->item->code }})</td><td style="text-align:right;padding:6px 8px;border-bottom:1px solid #e2e8f0;">{{ $line->quantity }} {{ $line->item->unit }}</td><td style="text-align:right;padding:6px 8px;border-bottom:1px solid #e2e8f0;">{{ \App\Support\Money::pkr((int) $line->rate_paisa) }}</td><td style="text-align:right;padding:6px 8px;border-bottom:1px solid #e2e8f0;">{{ $line->amountLabel() }}</td></tr>
        @endforeach
        <tr><td colspan="3" style="padding:8px;font-weight:bold;">TOTAL</td><td style="text-align:right;padding:8px;font-weight:bold;color:#0D9488;">{{ $order->totalLabel() }}</td></tr>
    </table>
    @if($order->notes)<p style="margin-top:12px;font-size:12px;color:#64748b;">Notes: {{ $order->notes }}</p>@endif
    <p style="margin-top:20px;font-size:11px;color:#64748b;">Please supply the items above against this purchase order. Goods are received through GRN on delivery.</p>
</div>

</body></html>
