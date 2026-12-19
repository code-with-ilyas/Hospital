<div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
    <thead><tr><th>Issue</th><th>Issued To</th><th class="hidden md:table-cell">Store</th><th>Status</th><th class="text-right">Open</th></tr></thead>
    <tbody>
        @forelse($issues as $issue)
            <tr>
                <td class="font-semibold">{{ $issue->issue_number }}<span class="block text-xs font-normal text-slate-400">{{ $issue->issue_date->format('d-m-Y') }} · {{ $issue->issuer?->name }}</span></td>
                <td class="max-w-[200px]"><span class="block truncate">{{ $issue->toLabel() }}</span></td>
                <td class="hidden md:table-cell">{{ $issue->store->name }}</td>
                <td><span class="badge bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200">{{ ucwords(str_replace('_', ' ', $issue->status)) }}</span></td>
                <td class="text-right"><a href="{{ route('inventory.issues.show', $issue) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Open</a></td>
            </tr>
        @empty<tr><td colspan="5" class="py-10 text-center text-sm text-slate-500">No stock issues yet.</td></tr>@endforelse
    </tbody>
</table></div></div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3"><p class="text-xs text-slate-500">Showing {{ $issues->firstItem() ?? 0 }}–{{ $issues->lastItem() ?? 0 }} of {{ $issues->total() }} · 5 per page</p><div>{{ $issues->links() }}</div></div>
