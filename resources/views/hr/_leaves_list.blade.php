<div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
    <thead><tr><th>Employee</th><th class="hidden sm:table-cell">Type</th><th>Dates</th><th>Status</th><th class="text-right">Action</th></tr></thead>
    <tbody>
        @forelse($leaves as $leave)
            <tr>
                <td class="max-w-[200px]"><span class="block truncate font-semibold">{{ $leave->employee->name }}</span><span class="block truncate text-xs text-slate-500">{{ $leave->reason }}</span></td>
                <td class="hidden sm:table-cell">{{ $leave->typeLabel() }}</td>
                <td class="whitespace-nowrap text-sm">{{ $leave->datesLabel() }}</td>
                <td><span class="badge {{ $leave->statusBadgeClasses() }}">{{ $leave->statusLabel() }}</span></td>
                <td class="text-right">
                    <div class="flex flex-wrap justify-end gap-1.5">
                        @if($leave->status === 'pending')
                            @can('hr.leave_approve')
                                <form method="POST" action="{{ route('hr.leaves.approve', $leave) }}">@csrf<button class="btn-teal !px-3 !py-1.5 text-xs">Approve</button></form>
                                <form method="POST" action="{{ route('hr.leaves.reject', $leave) }}">@csrf<button class="btn-ghost !px-3 !py-1.5 text-xs">Reject</button></form>
                            @endcan
                        @elseif($leave->status === 'approved')
                            @can('hr.leave_approve')<form method="POST" action="{{ route('hr.leaves.cancel', $leave) }}" onsubmit="return confirm('Cancel this approved leave? Balance will be restored.')">@csrf<button class="btn-ghost !px-3 !py-1.5 text-xs text-red-600">Cancel</button></form>@endcan
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="py-10 text-center text-sm text-slate-500">No leave requests found.</td></tr>
        @endforelse
    </tbody>
</table></div></div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-xs text-slate-500">Showing {{ $leaves->firstItem() ?? 0 }}–{{ $leaves->lastItem() ?? 0 }} of {{ $leaves->total() }} · 5 per page</p>
    <div>{{ $leaves->links() }}</div>
</div>
