<div class="table-wrap">
    <div class="overflow-x-hidden">
        <table class="hms-table w-full">
            <thead>
                <tr>
                    <th>Patient / Source</th>
                    <th>Prescription</th>
                    <th class="hidden lg:table-cell">Doctor</th>
                    <th class="hidden md:table-cell">Batch (FEFO)</th>
                    <th>Status</th>
                    <th class="text-right">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($queue as $row)
                    @php $fefo = $row['medicine']?->fefoBatch(); @endphp
                    <tr class="{{ $row['allergy'] ? 'bg-red-50/60 dark:bg-red-950/20' : '' }}">
                        <td class="max-w-[240px]">
                            <div class="flex items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-medical-600 to-tealmed-600 text-sm font-bold text-white">{{ $row['patient']->initials() }}</span>
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold text-slate-900 dark:text-white">{{ $row['patient']->full_name }}
                                        @if($row['allergy'])<span class="badge ml-1 bg-red-600 text-white ring-red-600">⚠ {{ $row['patient']->allergies }} Allergy</span>@endif
                                    </span>
                                    <span class="block truncate text-xs text-slate-500">{{ $row['patient']->mr_number }} · {{ $row['source_label'] }}</span>
                                    <span class="block text-xs text-slate-400 md:hidden">@if($fefo)Batch {{ $fefo->batch_number }} · Exp {{ $fefo->expiry_date->format('d-m-Y') }}@endif</span>
                                </span>
                            </div>
                        </td>
                        <td class="max-w-[260px]">
                            <span class="block truncate font-semibold text-slate-800 dark:text-slate-100">{{ $row['medicine_name'] }} × {{ $row['pending'] }}</span>
                            <span class="block truncate text-xs text-slate-500">{{ $row['dose_label'] ?: '—' }}@if($row['medicine']) · {{ $row['medicine']->salePriceLabel() }}/{{ $row['medicine']->unit }}@endif</span>
                            @if($row['dispensed'] > 0)<span class="block text-xs font-semibold text-amber-600">Partial: {{ $row['dispensed'] }} of {{ $row['prescribed'] }} dispensed · {{ $row['pending'] }} pending</span>@endif
                        </td>
                        <td class="hidden lg:table-cell">
                            <span class="block font-medium">{{ $row['doctor']?->name ?: '—' }}</span>
                            <span class="block text-xs text-slate-400">{{ $row['created_at']->format('d-m-Y g:i A') }}</span>
                        </td>
                        <td class="hidden md:table-cell">
                            @if($fefo)
                                <span class="block font-semibold">{{ $fefo->batch_number }} <span class="badge bg-tealmed-50 text-tealmed-700 ring-1 ring-tealmed-100">FEFO First</span></span>
                                <span class="block text-xs {{ $fefo->isExpiringSoon() ? 'font-semibold text-amber-600' : 'text-slate-400' }}">Exp {{ $fefo->expiry_date->format('d-m-Y') }} · {{ $fefo->quantity }} {{ $row['medicine']->unit }}s</span>
                            @elseif($row['medicine'])
                                <span class="badge bg-red-50 text-red-700 ring-1 ring-red-100">Out of Stock</span>
                                <span class="block text-xs text-slate-400">Receive stock to dispense</span>
                            @else
                                <span class="badge bg-slate-100 text-slate-500 ring-1 ring-slate-200">Not in Catalog</span>
                                <span class="block text-xs text-slate-400">Pick a medicine on the dispense screen</span>
                            @endif
                        </td>
                        <td>
                            @if($row['status'] === 'partial')
                                <span class="badge whitespace-nowrap bg-amber-50 text-amber-700 ring-1 ring-amber-100">● Partially Dispensed</span>
                            @elseif($fefo && $fefo->isExpiringSoon())
                                <span class="badge whitespace-nowrap bg-amber-50 text-amber-700 ring-1 ring-amber-100">● Expiry Soon</span>
                            @elseif($row['medicine'] && $row['medicine']->isLowStock())
                                <span class="badge whitespace-nowrap bg-amber-50 text-amber-700 ring-1 ring-amber-100">● Low Stock</span>
                            @else
                                <span class="badge whitespace-nowrap bg-amber-50 text-amber-700 ring-1 ring-amber-100">● Ready to Dispense</span>
                            @endif
                        </td>
                        <td class="text-right">
                            @can('pharmacy.dispense')
                                <a href="{{ $row['dispense_url'] }}" class="inline-flex items-center gap-1 whitespace-nowrap rounded-full bg-tealmed-600 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-tealmed-500">Dispense <x-icon name="arrow-right" class="h-3.5 w-3.5" /></a>
                            @else
                                <span class="text-xs text-slate-400">View only</span>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-10 text-center">
                            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="pill" class="h-7 w-7" /></span>
                            <p class="mt-4 font-bold text-slate-900 dark:text-white">Queue is clear</p>
                            <p class="mt-1 text-sm text-slate-500">OPD prescriptions and IPD doctor orders waiting for dispensing will appear here.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-xs text-slate-500">Showing {{ $queue->firstItem() ?? 0 }}–{{ $queue->lastItem() ?? 0 }} of {{ $queue->total() }} waiting · 5 per page</p>
    <div>{{ $queue->links() }}</div>
</div>
