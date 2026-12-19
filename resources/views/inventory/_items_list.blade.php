<div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
    <thead><tr><th>Item</th><th class="hidden md:table-cell">Category</th><th>Stock</th><th class="hidden sm:table-cell">Reorder At</th><th>Status</th><th class="text-right">Open</th></tr></thead>
    <tbody>
        @forelse($items as $item)
            <tr>
                <td class="max-w-[240px]"><span class="block truncate font-semibold">{{ $item->name }}</span><span class="block text-xs text-slate-500">{{ $item->code }} · Avg {{ $item->avgCostLabel() }}</span></td>
                <td class="hidden md:table-cell">{{ $item->category }}</td>
                <td class="whitespace-nowrap font-bold {{ $item->isLowStock() ? 'text-red-600' : '' }}">{{ $item->stockLabel() }}</td>
                <td class="hidden sm:table-cell">{{ $item->reorder_level }}</td>
                <td>@if(! $item->is_active)<span class="badge bg-slate-100 text-slate-600 ring-slate-200">Inactive</span>@elseif($item->isLowStock())<span class="badge bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300">LOW — Order Now</span>@else<span class="badge bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300">OK</span>@endif</td>
                <td class="text-right"><a href="{{ route('inventory.items.show', $item) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Open</a></td>
            </tr>
        @empty<tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">No items found.</td></tr>@endforelse
    </tbody>
</table></div></div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-xs text-slate-500">Showing {{ $items->firstItem() ?? 0 }}–{{ $items->lastItem() ?? 0 }} of {{ $items->total() }} items · 5 per page</p>
    <div>{{ $items->links() }}</div>
</div>
