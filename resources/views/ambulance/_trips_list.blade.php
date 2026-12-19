<div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full table-fixed [&_td]:px-2 [&_th]:px-2 sm:[&_td]:px-4 sm:[&_th]:px-4">
    <colgroup>
        <col class="w-[26%] md:w-[17%]"><col class="w-[24%] md:w-[20%]"><col class="hidden w-[16%] md:table-column"><col class="hidden w-[13%] lg:table-column"><col class="hidden w-[14%] sm:table-column"><col class="w-[28%] md:w-[12%]"><col class="w-[22%] md:w-[8%]">
    </colgroup>
    <thead><tr><th>Trip</th><th>Patient / Caller</th><th class="hidden md:table-cell">Pickup</th><th class="hidden lg:table-cell">Ambulance</th><th class="hidden sm:table-cell">Times</th><th>Status</th><th class="text-right">Open</th></tr></thead>
    <tbody>
        @forelse($trips as $trip)
            <tr>
                <td class="font-semibold"><span class="block truncate">{{ $trip->trip_number }}</span><span class="block truncate text-xs font-normal text-slate-400">{{ $trip->call_at->format('d-m-Y H:i') }} · {{ $trip->sourceLabel() }}</span></td>
                <td class="max-w-[170px]">
                    @if($trip->patient)
                        <span class="block truncate font-semibold">{{ $trip->patient->full_name }}</span><span class="block text-xs text-slate-500">{{ $trip->patient->mr_number }} · {{ $trip->patient->phone }}</span>
                    @else
                        <span class="block truncate font-semibold">{{ $trip->caller_name ?: 'Unknown caller' }}</span><span class="block text-xs text-slate-500">{{ $trip->caller_phone ?: 'No phone' }} · patient not linked yet</span>
                    @endif
                </td>
                <td class="hidden max-w-[150px] md:table-cell"><span class="block truncate">{{ $trip->pickup_location }}</span><span class="block truncate text-xs text-slate-400">{{ $trip->condition }}</span></td>
                <td class="hidden max-w-[130px] lg:table-cell"><span class="block truncate font-semibold">{{ $trip->ambulance?->code ?? '—' }}</span><span class="block truncate text-xs text-slate-400">{{ $trip->driver?->name ?? '' }}</span></td>
                <td class="hidden text-xs sm:table-cell">
                    Call {{ $trip->call_at->format('H:i') }}
                    @if($trip->pickup_at)<span class="block">Pickup {{ $trip->pickup_at->format('H:i') }}@if($trip->responseMinutes() !== null) · {{ $trip->responseMinutes() }} min response @endif</span>@endif
                    @if($trip->arrival_at)<span class="block">Arrival {{ $trip->arrival_at->format('H:i') }}</span>@endif
                </td>
                <td><span class="badge {{ $trip->statusBadgeClasses() }}">{{ $trip->statusLabel() }}</span>
                    @if($trip->status === 'completed')<span class="block truncate text-xs text-slate-400">{{ $trip->chargeLabel() }} · {{ $trip->chargeStatusLabel() }}</span>@endif
                </td>
                <td class="text-right"><a href="{{ route('ambulance.trips.show', $trip) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Open</a></td>
            </tr>
        @empty
            <tr><td colspan="7" class="py-10 text-center text-sm text-slate-500">No trips found. Record the first trip with the emergency entry form above.</td></tr>
        @endforelse
    </tbody>
</table></div></div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-xs text-slate-500">Showing {{ $trips->firstItem() ?? 0 }}–{{ $trips->lastItem() ?? 0 }} of {{ $trips->total() }} trips · 5 per page</p>
    <div>{{ $trips->links() }}</div>
</div>
