<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('inventory.index') }}" class="hover:text-navy-900 dark:hover:text-white">Inventory</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $item->name }}</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">{{ $item->code }} · {{ $item->category }}</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $item->name }}</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Total stock <strong>{{ $item->stockLabel() }}</strong> · Weighted avg cost {{ $item->avgCostLabel() }} · Value {{ \App\Support\Money::pkr($item->valuationPaisa()) }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('inventory.update')<a href="{{ route('inventory.items.edit', $item) }}" class="btn-teal"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>@endcan
                @can('inventory.delete')<form method="POST" action="{{ route('inventory.items.destroy', $item) }}" onsubmit="return confirm('Deactivate / delete this item?')">@csrf @method('DELETE')<button class="btn-ghost text-red-600">Deactivate</button></form>@endcan
            </div>
        </div>
    </x-slot>
    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Stock by Store</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    @forelse($item->balances as $balance)
                        <div class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                            <p class="text-sm font-semibold">{{ $balance->store->name }}</p>
                            <p class="text-xs text-slate-500">{{ $balance->quantity }} {{ $item->unit }} · {{ \App\Support\Money::pkr((int) $balance->quantity * (int) $item->avg_cost_paisa) }}</p>
                        </div>
                    @empty<p class="text-sm text-slate-500">No stock yet. Receive through a PO + GRN, or record opening stock.</p>@endforelse
                </div>
            </div>
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Movement History</h2><div class="teal-rule !mt-2"></div>
                <div class="table-wrap mt-4"><div class="overflow-x-hidden"><table class="hms-table w-full">
                    <thead><tr><th>Date</th><th>Type</th><th class="hidden md:table-cell">Store</th><th>Qty</th><th class="hidden sm:table-cell">Balance</th><th class="hidden lg:table-cell">Reference</th></tr></thead>
                    <tbody>
                        @forelse($movements as $movement)
                            <tr>
                                <td class="whitespace-nowrap">{{ $movement->movement_date->format('d-m-Y') }}</td>
                                <td>{{ $movement->typeLabel() }}</td>
                                <td class="hidden md:table-cell">{{ $movement->store->name }}</td>
                                <td class="font-bold {{ $movement->quantity > 0 ? 'text-emerald-600' : 'text-red-600' }}">{{ $movement->quantityLabel() }}</td>
                                <td class="hidden sm:table-cell">{{ $movement->balance_after }}</td>
                                <td class="hidden max-w-[200px] lg:table-cell"><span class="block truncate text-xs text-slate-500">{{ $movement->reference_label ?? $movement->reason ?? $movement->issued_to ?? '—' }} · {{ $movement->mover?->name }}</span></td>
                            </tr>
                        @empty<tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">No movements yet.</td></tr>@endforelse
                    </tbody>
                </table></div></div>
                <div class="mt-4 flex items-center justify-between"><p class="text-xs text-slate-500">5 per page</p>{{ $movements->links() }}</div>
            </div>
        </div>
        <div class="space-y-6">
            @can('inventory.adjust')
                <form method="POST" action="{{ route('inventory.items.opening', $item) }}" class="card p-6">
                    @csrf
                    <h2 class="font-bold text-slate-900 dark:text-white">Opening Stock</h2><div class="teal-rule !mt-2"></div>
                    <div class="mt-4 space-y-3">
                        <div><label class="hms-label">Store</label><select name="store_id" required class="hms-input">@foreach($stores as $store)<option value="{{ $store->id }}">{{ $store->name }}</option>@endforeach</select></div>
                        <div><label class="hms-label">Quantity</label><input name="quantity" type="number" min="1" required class="hms-input"></div>
                        <div><label class="hms-label">Rate (PKR / unit)</label><input name="rate" type="number" step="0.01" min="0" required class="hms-input"></div>
                        <div><label class="hms-label">Reason *</label><input name="reason" required placeholder="Initial stock count…" class="hms-input"></div>
                        <button class="btn-teal w-full justify-center">Record Opening Stock</button>
                    </div>
                </form>
                <form method="POST" action="{{ route('inventory.items.adjust', $item) }}" class="card p-6">
                    @csrf
                    <h2 class="font-bold text-slate-900 dark:text-white">Stock Adjustment</h2><div class="teal-rule !mt-2"></div>
                    <div class="mt-4 space-y-3">
                        <div><label class="hms-label">Store</label><select name="store_id" required class="hms-input">@foreach($stores as $store)<option value="{{ $store->id }}">{{ $store->name }}</option>@endforeach</select></div>
                        <div><label class="hms-label">Quantity (+ add / − remove)</label><input name="quantity" type="number" required placeholder="e.g. -5 for damage" class="hms-input"></div>
                        <div><label class="hms-label">Reason *</label><input name="reason" required placeholder="Damaged, expired, count correction…" class="hms-input"></div>
                        <button class="btn-ghost w-full justify-center">Record Adjustment</button>
                    </div>
                </form>
            @endcan
        </div>
    </div>
</x-app-layout>
