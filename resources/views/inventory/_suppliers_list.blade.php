<div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
    <thead><tr><th>Supplier</th><th class="hidden md:table-cell">Contact</th><th class="hidden sm:table-cell">Phone</th><th>Status</th><th class="text-right">Action</th></tr></thead>
    <tbody>
        @forelse($suppliers as $supplier)
            <tr>
                <td class="max-w-[240px]"><span class="block truncate font-semibold">{{ $supplier->name }}</span><span class="block truncate text-xs text-slate-500">{{ $supplier->address }}</span></td>
                <td class="hidden md:table-cell">{{ $supplier->contact_person ?? '—' }}</td>
                <td class="hidden sm:table-cell">{{ $supplier->phone ?? '—' }}</td>
                <td><span class="badge {{ $supplier->is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-100' : 'bg-slate-100 text-slate-600 ring-slate-200' }}">{{ $supplier->is_active ? 'Active' : 'Inactive' }}</span></td>
                <td class="text-right">@can('inventory.delete')<form method="POST" action="{{ route('inventory.suppliers.destroy', $supplier) }}" onsubmit="return confirm('Deactivate / delete this supplier?')">@csrf @method('DELETE')<button class="btn-ghost !px-3 !py-1.5 text-xs text-red-600">Deactivate</button></form>@endcan</td>
            </tr>
        @empty<tr><td colspan="5" class="py-10 text-center text-sm text-slate-500">No suppliers found.</td></tr>@endforelse
    </tbody>
</table></div></div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3"><p class="text-xs text-slate-500">Showing {{ $suppliers->firstItem() ?? 0 }}–{{ $suppliers->lastItem() ?? 0 }} of {{ $suppliers->total() }} · 5 per page</p><div>{{ $suppliers->links() }}</div></div>
