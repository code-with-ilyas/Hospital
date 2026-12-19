<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('inventory.purchase-orders.index') }}" class="hover:text-navy-900 dark:hover:text-white">Purchase Orders</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $order->po_number }}</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">{{ $order->supplier->name }} · {{ $order->order_date->format('d-m-Y') }}</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $order->po_number }} <span class="badge {{ $order->statusBadgeClasses() }} align-middle">{{ $order->statusLabel() }}</span></h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Created by {{ $order->creator?->name ?? '—' }}@if($order->approver) · Approved by {{ $order->approver->name }} {{ $order->approved_at?->format('d-m-Y') }}@endif · Total <strong>{{ $order->totalLabel() }}</strong></p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('inventory.purchase-orders.print', $order) }}" target="_blank" class="btn-ghost">Print</a>
                <a href="{{ route('inventory.purchase-orders.pdf', $order) }}" class="btn-ghost">PDF</a>
                @if($order->status === 'draft')
                    @can('inventory.update')<a href="{{ route('inventory.purchase-orders.edit', $order) }}" class="btn-ghost">Edit</a>
                    <form method="POST" action="{{ route('inventory.purchase-orders.submit', $order) }}">@csrf<button class="btn-teal">Submit for Approval</button></form>@endcan
                @elseif($order->status === 'pending')
                    @can('inventory.approve')<form method="POST" action="{{ route('inventory.purchase-orders.approve', $order) }}" onsubmit="return confirm('Approve this purchase order?')">@csrf<button class="btn-teal"><x-icon name="check" class="h-4 w-4" /> Approve PO</button></form>@endcan
                @endif
            </div>
        </div>
    </x-slot>
    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Order Lines</h2><div class="teal-rule !mt-2"></div>
                <div class="table-wrap mt-4"><div class="overflow-x-hidden"><table class="hms-table w-full">
                    <thead><tr><th>Item</th><th>Qty</th><th class="hidden sm:table-cell">Rate</th><th>Amount</th><th>Received</th></tr></thead>
                    <tbody>
                        @foreach($order->items as $line)
                            <tr>
                                <td class="max-w-[220px]"><span class="block truncate font-semibold">{{ $line->item->name }}</span><span class="block text-xs text-slate-500">{{ $line->item->code }}</span></td>
                                <td>{{ $line->quantity }} {{ $line->item->unit }}</td>
                                <td class="hidden sm:table-cell">{{ \App\Support\Money::pkr((int) $line->rate_paisa) }}</td>
                                <td class="whitespace-nowrap font-semibold">{{ $line->amountLabel() }}</td>
                                <td>@if($line->remainingQuantity() === 0)<span class="badge bg-emerald-50 text-emerald-700 ring-emerald-100">{{ $line->received_quantity }} / {{ $line->quantity }} ✓</span>@else<span class="badge bg-amber-50 text-amber-700 ring-amber-100">{{ $line->received_quantity }} / {{ $line->quantity }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div></div>
                <p class="mt-3 text-right text-sm font-bold">Total {{ $order->totalLabel() }}</p>
            </div>

            @if($order->receipts->isNotEmpty())
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Goods Receipts (GRN)</h2><div class="teal-rule !mt-2"></div>
                    <div class="mt-4 space-y-3">
                        @foreach($order->receipts as $grn)
                            <div class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-semibold">{{ $grn->grn_number }}</span>
                                    <span class="text-xs text-slate-500">{{ $grn->received_date->format('d-m-Y') }} · {{ $grn->store->name }} · received by {{ $grn->receiver?->name }}</span>
                                </div>
                                <p class="mt-1 text-xs text-slate-500">
                                    @foreach($grn->items as $gi){{ $gi->quantity }} × {{ $gi->item->name }}@if(! $loop->last), @endif @endforeach
                                    · Vendor bill {{ $grn->billLabel() }}@if($grn->expense) (Accounts {{ $grn->expense->expense_number }})@endif
                                </p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="space-y-6">
            @if($order->isReceivable())
                @can('inventory.receive')
                    <form method="POST" action="{{ route('inventory.purchase-orders.receive', $order) }}" class="card p-6">
                        @csrf
                        <h2 class="font-bold text-slate-900 dark:text-white">Receive Stock (GRN)</h2><div class="teal-rule !mt-2"></div>
                        <div class="mt-4 space-y-3">
                            <div><label class="hms-label">Receive Into Store *</label><select name="store_id" required class="hms-input">@foreach($stores as $store)<option value="{{ $store->id }}">{{ $store->name }}</option>@endforeach</select></div>
                            <div><label class="hms-label">Received Date</label><input name="received_date" type="date" value="{{ now()->toDateString() }}" class="hms-input"></div>
                            <div>
                                <label class="hms-label">Quantities Received (partial allowed)</label>
                                <div class="space-y-2 rounded-2xl bg-slate-50 p-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                                    @foreach($order->items as $line)
                                        <div class="flex items-center gap-2">
                                            <span class="min-w-0 flex-1 truncate text-sm">{{ $line->item->name }} <span class="text-xs text-slate-400">(remaining {{ $line->remainingQuantity() }})</span></span>
                                            <input name="lines[{{ $line->id }}]" type="number" min="0" max="{{ $line->remainingQuantity() }}" value="{{ $line->remainingQuantity() }}" class="hms-input !w-20 !py-1.5 text-sm">
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                            <div><label class="hms-label">Vendor Bill Number</label><input name="vendor_bill_number" class="hms-input"></div>
                            <div><label class="hms-label">Vendor Bill Amount (PKR, blank = received value)</label><input name="vendor_bill_amount" type="number" step="0.01" min="0" class="hms-input"></div>
                            <div><label class="hms-label">Payment Method</label><select name="method" class="hms-input">@foreach(\App\Models\BillingExpense::METHODS as $k => $label)<option value="{{ $k }}" @selected($k === 'bank')>{{ $label }}</option>@endforeach</select></div>
                            <button class="btn-teal w-full justify-center">Receive Goods</button>
                            <p class="text-xs text-slate-500">Receiving updates stock and records one vendor-bill expense in Accounts.</p>
                        </div>
                    </form>
                @endcan
            @elseif($order->status === 'pending')
                <div class="card p-6"><h2 class="font-bold text-slate-900 dark:text-white">Awaiting Approval</h2><div class="teal-rule !mt-2"></div><p class="mt-3 text-sm text-slate-500">Goods can be received only after this PO is approved. The creator cannot approve their own PO.</p></div>
            @endif
            @if(in_array($order->status, ['draft', 'pending', 'approved'], true))
                @can('inventory.approve')
                    <form method="POST" action="{{ route('inventory.purchase-orders.cancel', $order) }}" class="card p-6" onsubmit="return confirm('Cancel this purchase order?')">
                        @csrf
                        <h2 class="font-bold text-red-700 dark:text-red-300">Cancel PO</h2><div class="teal-rule !mt-2"></div>
                        <div class="mt-3 space-y-3"><input name="cancel_reason" required placeholder="Reason…" class="hms-input"><button class="btn-ghost w-full justify-center text-red-600">Cancel Purchase Order</button></div>
                    </form>
                @endcan
            @endif
        </div>
    </div>
</x-app-layout>
