<div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full table-fixed [&_td]:px-1.5 [&_th]:px-1.5 sm:[&_td]:px-4 sm:[&_th]:px-4">
    <colgroup>
        <col class="w-[26%] sm:w-[18%] md:w-[15%]"><col class="hidden sm:table-column sm:w-[16%] md:w-[15%]"><col class="hidden w-[15%] md:table-column"><col class="hidden sm:table-column sm:w-[13%] md:w-[11%]"><col class="hidden w-[11%] lg:table-column"><col class="w-[27%] sm:w-[15%] md:w-[13%]"><col class="w-[25%] sm:w-[16%] md:w-[12%]"><col class="w-[22%] sm:w-[10%] md:w-[8%]">
    </colgroup>
    <thead><tr><th>Claim</th><th class="hidden sm:table-cell">Patient</th><th class="hidden md:table-cell">Company / Policy</th><th class="hidden sm:table-cell">Claimed</th><th class="hidden lg:table-cell">Approved</th><th>Patient Payable</th><th>Status</th><th class="text-right">Open</th></tr></thead>
    <tbody>
        @forelse($claims as $claim)
            <tr>
                <td class="font-semibold"><span class="block truncate text-[10px] tracking-tight sm:text-sm sm:tracking-normal">{{ $claim->claim_number }}</span><span class="block truncate text-xs font-normal text-slate-500 sm:hidden">{{ $claim->patient?->full_name }}</span><span class="block truncate text-xs font-normal text-slate-400">{{ $claim->invoice?->invoice_number }} · {{ $claim->created_at->format('d-m-Y') }}</span></td>
                <td class="hidden sm:table-cell"><span class="block truncate font-semibold">{{ $claim->patient?->full_name }}</span><span class="block truncate text-xs text-slate-500">{{ $claim->patient?->mr_number }}</span></td>
                <td class="hidden md:table-cell"><span class="block truncate">{{ $claim->policy?->company?->name }}</span><span class="block truncate text-xs text-slate-400">{{ $claim->policy?->policy_number }}</span></td>
                <td class="hidden sm:table-cell"><span class="block truncate">{{ $claim->claimedLabel() }}</span></td>
                <td class="hidden lg:table-cell"><span class="block truncate">{{ $claim->approvedLabel() }}</span></td>
                <td class="font-bold {{ $claim->patientPayablePaisa() > 0 ? 'text-red-600' : 'text-slate-400' }}"><span class="block truncate text-xs sm:text-sm">{{ $claim->patientPayableLabel() }}</span></td>
                <td><span class="badge !px-1.5 sm:!px-2.5 {{ $claim->statusBadgeClasses() }}">{{ $claim->statusShortLabel() }}</span>
                    @if($claim->status === 'submitted')<span class="block text-xs text-slate-400">{{ $claim->agingDays() }} day(s) with company</span>@endif
                </td>
                <td class="text-right"><a href="{{ route('insurance.claims.show', $claim) }}" class="btn-ghost !px-2 !py-1.5 text-xs sm:!px-3">Open</a></td>
            </tr>
        @empty
            <tr><td colspan="8" class="py-10 text-center text-sm text-slate-500">No claims found. Open the first claim on a finalized invoice.</td></tr>
        @endforelse
    </tbody>
</table></div></div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-xs text-slate-500">Showing {{ $claims->firstItem() ?? 0 }}–{{ $claims->lastItem() ?? 0 }} of {{ $claims->total() }} claims · 5 per page</p>
    <div>{{ $claims->links() }}</div>
</div>
