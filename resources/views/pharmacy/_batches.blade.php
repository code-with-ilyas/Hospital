<div class="table-wrap">
    <div class="overflow-x-auto">
        <table class="hms-table w-full">
            <thead>
                <tr>
                    <th>Medicine / Batch</th>
                    <th>Expiry</th>
                    <th>Qty</th>
                    <th class="hidden xl:table-cell">Supplier</th>
                    <th>Status</th>
                    @unless($compact ?? false)<th class="text-right">Action</th>@endunless
                </tr>
            </thead>
            <tbody>
                @forelse($batches as $batch)
                    @php $isFefoFirst = $batch->isDispensable() && $batch->medicine->fefoBatch()?->id === $batch->id; @endphp
                    <tr class="{{ $batch->isExpired() && $batch->status === 'active' ? 'bg-red-50/70 dark:bg-red-950/20' : '' }}">
                        <td class="max-w-[220px]">
                            <span class="block truncate font-semibold {{ $batch->isExpired() && $batch->status === 'active' ? 'text-red-700 dark:text-red-300' : 'text-slate-900 dark:text-white' }}">{{ $batch->medicine->displayName() }}</span>
                            <span class="block truncate text-xs text-slate-500">Batch {{ $batch->batch_number }} · {{ $batch->medicine->form ?: '' }} · Buy {{ $batch->purchasePriceLabel() }}</span>
                        </td>
                        <td class="whitespace-nowrap {{ $batch->isExpired() && $batch->status === 'active' ? 'font-bold text-red-700 dark:text-red-300' : '' }}">
                            {{ $batch->expiry_date->format('d-m-Y') }}
                            @if($batch->isExpired() && $batch->status === 'active')<span class="block text-[11px] font-bold uppercase">Expired</span>@endif
                        </td>
                        <td class="whitespace-nowrap font-semibold">{{ number_format($batch->quantity) }} {{ $batch->medicine->unit }}s</td>
                        <td class="hidden xl:table-cell">{{ $batch->supplier ?: '—' }}<span class="block text-xs text-slate-400">{{ $batch->received_at?->format('d-m-Y') }}</span></td>
                        <td>
                            @if($isFefoFirst)
                                <span class="badge whitespace-nowrap bg-tealmed-50 text-tealmed-700 ring-1 ring-tealmed-100">{{ ($compact ?? false) ? 'FEFO First' : 'FEFO — Dispense First' }}</span>
                            @else
                                <span class="badge whitespace-nowrap ring-1 {{ $batch->statusBadgeClasses() }}">{{ $batch->isExpired() && $batch->status === 'active' ? (($compact ?? false) ? '⛔ BLOCKED' : '⛔ BLOCKED — Cannot Dispense') : $batch->statusLabel() }}</span>
                            @endif
                        </td>
                        @unless($compact ?? false)
                        <td class="text-right">
                            @can('pharmacy.adjust')
                                <details class="inline-block text-left">
                                    <summary class="cursor-pointer rounded-full px-3 py-1.5 text-xs font-semibold text-navy-900 ring-1 ring-navy-200 transition hover:bg-navy-900 hover:text-white dark:text-slate-100 dark:ring-navy-700">Adjust</summary>
                                    <form method="POST" action="{{ route('pharmacy.stock.adjust', $batch) }}" class="mt-2 w-64 space-y-2 rounded-2xl bg-white p-3 ring-1 ring-navy-100 dark:bg-navy-900 dark:ring-navy-700">
                                        @csrf
                                        <select name="type" required class="hms-input !py-2 text-xs">
                                            @foreach(\App\Models\StockAdjustment::TYPES as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                                        </select>
                                        <input name="quantity" type="number" min="0" class="hms-input !py-2 text-xs" placeholder="Qty (not needed for return/destroy)">
                                        <input name="reason" required class="hms-input !py-2 text-xs" placeholder="Reason (required)">
                                        <button class="btn-teal w-full justify-center !py-2 text-xs">Save Adjustment</button>
                                    </form>
                                </details>
                            @else
                                <span class="text-xs text-slate-400">—</span>
                            @endcan
                        </td>
                        @endunless
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-10 text-center">
                            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="package" class="h-7 w-7" /></span>
                            <p class="mt-4 font-bold text-slate-900 dark:text-white">No stock batches yet</p>
                            <p class="mt-1 text-sm text-slate-500">Receive stock to create the first batch.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-xs text-slate-500">Showing {{ $batches->firstItem() ?? 0 }}–{{ $batches->lastItem() ?? 0 }} of {{ $batches->total() }} batches · FEFO order · 5 per page</p>
    <div>{{ $batches->links() }}</div>
</div>
