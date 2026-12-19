<div class="table-wrap">
    <div class="overflow-x-hidden">
        <table class="hms-table w-full">
            <thead>
                <tr>
                    <th>Patient / Source</th>
                    <th>Test</th>
                    <th class="hidden lg:table-cell">Ordered By</th>
                    <th class="hidden md:table-cell">Sample</th>
                    <th>Status</th>
                    <th class="text-right">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($orders as $order)
                    @php
                        $firstItem = $order->items->first();
                        $awaitingSample = $order->items->contains(fn ($i) => $i->status === 'ordered');
                        $awaitingVerify = $order->items->contains(fn ($i) => $i->status === 'result_entered');
                        $allVerified = $order->items->every(fn ($i) => $i->isVerified());
                        $collected = $order->items->firstWhere(fn ($i) => $i->sample_collected_at);
                    @endphp
                    <tr class="{{ $order->priority === 'urgent' && $awaitingSample ? 'bg-red-50/60 dark:bg-red-950/20' : '' }}">
                        <td class="max-w-[240px]">
                            <div class="flex items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-medical-600 to-tealmed-600 text-sm font-bold text-white">{{ $order->patient->initials() }}</span>
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold text-slate-900 dark:text-white">{{ $order->patient->full_name }}</span>
                                    <span class="block truncate text-xs text-slate-500">{{ $order->patient->mr_number }} · {{ \App\Models\LabOrder::SOURCES[$order->source] ?? $order->source }} · {{ $order->order_number }}</span>
                                </span>
                            </div>
                        </td>
                        <td class="max-w-[260px]">
                            <span class="block truncate font-semibold text-slate-800 dark:text-slate-100">{{ $order->items->map(fn ($i) => $i->test->name)->implode(', ') }}</span>
                            <span class="block text-xs text-slate-500">{{ $order->totalLabel() }}@if($order->priority === 'urgent') · <span class="font-bold text-red-600">URGENT</span>@endif</span>
                        </td>
                        <td class="hidden lg:table-cell">
                            <span class="block font-medium">{{ $order->doctor?->name ?: ($order->orderedBy?->name ?: '—') }}</span>
                            <span class="block text-xs text-slate-400">{{ $order->ordered_at->format('d-m-Y g:i A') }}</span>
                        </td>
                        <td class="hidden md:table-cell">
                            @if($awaitingSample)
                                <span class="badge bg-amber-50 text-amber-700 ring-1 ring-amber-100">● Sample Pending</span>
                            @elseif($collected)
                                <span class="badge bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100">✓ Collected {{ $collected->sample_collected_at->format('g:i A') }}</span>
                                <span class="block text-xs text-slate-400">{{ $collected->sample_id }}</span>
                            @else
                                <span class="text-xs text-slate-400">—</span>
                            @endif
                        </td>
                        <td>
                            @if($order->hasCritical() && ! $allVerified)
                                <span class="badge whitespace-nowrap bg-red-600 text-white ring-red-600">● CRITICAL — Verify</span>
                            @elseif($allVerified)
                                <span class="badge whitespace-nowrap bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100">✓ Verified</span>
                            @elseif($awaitingVerify)
                                <span class="badge whitespace-nowrap bg-amber-50 text-amber-700 ring-1 ring-amber-100">● Result Entered — Verify</span>
                            @elseif($awaitingSample && $order->priority === 'urgent')
                                <span class="badge whitespace-nowrap bg-red-50 text-red-700 ring-1 ring-red-100">● Urgent — Collect Now</span>
                            @else
                                <span class="badge whitespace-nowrap ring-1 {{ $order->statusBadgeClasses() }}">● {{ $order->statusLabel() }}</span>
                            @endif
                        </td>
                        <td class="text-right">
                            @if($allVerified)
                                <a href="{{ route('lab.orders.report', $order) }}" target="_blank" class="btn-ghost !px-3 !py-1.5 text-xs"><x-icon name="printer" class="h-3.5 w-3.5" /> Print Report</a>
                            @elseif($awaitingVerify && auth()->user()->can('lab.verify'))
                                <a href="{{ route('lab.orders.show', $order) }}" class="inline-flex items-center gap-1 whitespace-nowrap rounded-full bg-tealmed-600 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-tealmed-500">Verify <x-icon name="arrow-right" class="h-3.5 w-3.5" /></a>
                            @elseif($awaitingSample && auth()->user()->can('lab.collect'))
                                <a href="{{ route('lab.orders.show', $order) }}" class="inline-flex items-center gap-1 whitespace-nowrap rounded-full bg-navy-900 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-navy-800 dark:bg-white dark:text-navy-900">Collect Sample</a>
                            @else
                                <a href="{{ route('lab.orders.show', $order) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Open</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-10 text-center">
                            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="flask-conical" class="h-7 w-7" /></span>
                            <p class="mt-4 font-bold text-slate-900 dark:text-white">No lab orders found</p>
                            <p class="mt-1 text-sm text-slate-500">Doctor test orders from OPD and IPD will appear here. Unverified results stay hidden from doctors until the Pathologist verifies them.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-xs text-slate-500">Showing {{ $orders->firstItem() ?? 0 }}–{{ $orders->lastItem() ?? 0 }} of {{ $orders->total() }} orders · 5 per page</p>
    <div>{{ $orders->links() }}</div>
</div>
