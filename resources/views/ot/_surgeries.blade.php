<div class="table-wrap">
    <div class="overflow-x-hidden">
        <table class="hms-table w-full">
            <thead><tr><th>Patient / Procedure</th><th>Theatre / Time</th><th class="hidden lg:table-cell">Surgeon</th><th class="hidden md:table-cell">Checklist</th><th>Status</th><th class="text-right">Action</th></tr></thead>
            <tbody>
                @forelse($surgeries as $surgery)
                    <tr class="{{ $surgery->type === 'emergency' && $surgery->status === 'scheduled' ? 'bg-red-50/60 dark:bg-red-950/20' : '' }}">
                        <td class="max-w-[260px]">
                            <span class="block truncate font-semibold text-slate-900 dark:text-white">{{ $surgery->procedure_name }}</span>
                            <span class="block truncate text-xs text-slate-500">{{ $surgery->patient->full_name }} ({{ $surgery->patient->mr_number }}) · {{ $surgery->surgery_number }}@if($surgery->type === 'emergency') · <span class="font-bold text-red-600">EMERGENCY</span>@endif</span>
                        </td>
                        <td>
                            <span class="block font-medium">{{ $surgery->theatre->name }}</span>
                            <span class="block text-xs text-slate-400">{{ $surgery->scheduled_at->format('d-m-Y g:i A') }}–{{ $surgery->scheduledEnd()->format('g:i A') }}</span>
                        </td>
                        <td class="hidden lg:table-cell">{{ $surgery->surgeon->name }}</td>
                        <td class="hidden md:table-cell">
                            @if($surgery->checklistComplete())
                                <span class="badge bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100">✓ Complete</span>
                            @else
                                <span class="badge bg-amber-50 text-amber-700 ring-1 ring-amber-100">{{ $surgery->checklistDoneCount() }}/{{ count(\App\Models\Surgery::CHECKLIST) }}</span>
                            @endif
                        </td>
                        <td><span class="badge whitespace-nowrap ring-1 {{ $surgery->statusBadgeClasses() }}">{{ $surgery->statusLabel() }}</span></td>
                        <td class="text-right"><a href="{{ route('ot.surgeries.show', $surgery) }}" class="btn-ghost !px-3 !py-2 text-xs">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center">
                        <p class="font-bold text-slate-900 dark:text-white">No surgeries found</p>
                        <p class="mt-1 text-sm text-slate-500">Scheduled surgeries will appear here with their theatre and time blocks.</p>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $surgeries->links() }}</div>
</div>
