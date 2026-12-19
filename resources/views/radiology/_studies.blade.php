<div class="table-wrap">
    <div class="overflow-x-hidden">
        <table class="hms-table w-full">
            <thead>
                <tr>
                    <th>Patient / Source</th>
                    <th>Investigation</th>
                    <th class="hidden lg:table-cell">Requested By</th>
                    <th class="hidden md:table-cell">Slot</th>
                    <th>Status</th>
                    <th class="text-right">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($studies as $study)
                    <tr class="{{ $study->priority === 'urgent' && ! $study->isVerified() ? 'bg-red-50/60 dark:bg-red-950/20' : '' }}">
                        <td class="max-w-[240px]">
                            <div class="flex items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-medical-600 to-tealmed-600 text-sm font-bold text-white">{{ $study->patient->initials() }}</span>
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold text-slate-900 dark:text-white">{{ $study->patient->full_name }}</span>
                                    <span class="block truncate text-xs text-slate-500">{{ $study->patient->mr_number }} · {{ \App\Models\RadiologyStudy::SOURCES[$study->source] ?? $study->source }} · {{ $study->study_number }}</span>
                                </span>
                            </div>
                        </td>
                        <td class="max-w-[260px]">
                            <span class="block truncate font-semibold text-slate-800 dark:text-slate-100">{{ $study->investigation->name }}</span>
                            <span class="block text-xs text-slate-500">{{ $study->investigation->modalityLabel() }} · {{ $study->priceLabel() }}@if($study->priority === 'urgent') · <span class="font-bold text-red-600">URGENT — Immediate</span>@endif</span>
                        </td>
                        <td class="hidden lg:table-cell">
                            <span class="block font-medium">{{ $study->doctor?->name ?: ($study->orderedBy?->name ?: '—') }}</span>
                            <span class="block text-xs text-slate-400">{{ $study->created_at->format('d-m-Y g:i A') }}</span>
                        </td>
                        <td class="hidden md:table-cell">
                            @if($study->scheduled_at)
                                <span class="block font-medium">{{ $study->scheduled_at->format('d-m-Y g:i A') }}</span>
                                <span class="block text-xs text-slate-400">{{ $study->room ?: '—' }}</span>
                            @else
                                <span class="badge bg-amber-50 text-amber-700 ring-1 ring-amber-100">● Slot Pending</span>
                            @endif
                        </td>
                        <td>
                            @if($study->report?->is_critical && ! $study->isVerified())
                                <span class="badge whitespace-nowrap bg-red-600 text-white ring-red-600">● CRITICAL — Verify</span>
                            @elseif($study->isVerified())
                                <span class="badge whitespace-nowrap bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100">✓ Verified</span>
                            @else
                                <span class="badge whitespace-nowrap ring-1 {{ $study->statusBadgeClasses() }}">{{ $study->statusLabel() }}</span>
                            @endif
                        </td>
                        <td class="text-right">
                            <a href="{{ route('radiology.studies.show', $study) }}" class="btn-ghost !px-3 !py-2 text-xs">Open</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center">
                        <p class="font-bold text-slate-900 dark:text-white">No radiology studies found</p>
                        <p class="mt-1 text-sm text-slate-500">Studies requested from OPD, IPD or directly will appear here.</p>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $studies->links() }}</div>
</div>
