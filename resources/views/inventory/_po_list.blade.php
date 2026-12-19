<div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
    <thead><tr><th>PO</th><th>Supplier</th><th class="hidden md:table-cell">Created By</th><th>Total</th><th>Status</th><th class="text-right">Open</th></tr></thead>
    <tbody>
        @forelse($orders as $order)
            <tr>
                <td class="font-semibold">{{ $order->po_number }}<span class="block text-xs font-normal text-slate-400">{{ $order->order_date->format('d-m-Y') }}</span></td>
                <td class="max-w-[200px]"><span class="block truncate">{{ $order->supplier->name }}</span></td>
                <td class="hidden md:table-cell">{{ $order->creator?->name ?? '—' }}</td>
                <td class="whitespace-nowrap font-bold">{{ $order->totalLabel() }}</td>
                <td><span class="badge {{ $order->statusBadgeClasses() }}">{{ $order->statusLabel() }}</span></td>
                <td class="text-right"><a href="{{ route('inventory.purchase-orders.show', $order) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Open</a></td>
            </tr>
        @empty<tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">No purchase orders found.</td></tr>@endforelse
    </tbody>
</table></div></div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3"><p class="text-xs text-slate-500">Showing {{ $orders->firstItem() ?? 0 }}–{{ $orders->lastItem() ?? 0 }} of {{ $orders->total() }} · 5 per page</p><div>{{ $orders->links() }}</div></div>
