<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('inventory.index') }}" class="hover:text-navy-900 dark:hover:text-white">Inventory</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Stock Report</span>
        </nav>
        <p class="eyebrow">Phase 5B · Inventory</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Store-wise Stock &amp; Valuation</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Valuation uses weighted-average cost (recomputed on every GRN). Total value: <strong>{{ \App\Support\Money::pkr($report['grand_total_paisa']) }}</strong></p>
    </x-slot>
    @foreach($report['stores'] as $row)
        <div class="card mb-6 p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-bold text-slate-900 dark:text-white">{{ $row['store']->name }}</h2>
                <span class="badge bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200">{{ $row['items'] }} items · {{ \App\Support\Money::pkr($row['value_paisa']) }}</span>
            </div><div class="teal-rule !mt-2"></div>
            <div class="table-wrap mt-4"><div class="overflow-x-hidden"><table class="hms-table w-full">
                <thead><tr><th>Item</th><th>Qty</th><th class="hidden sm:table-cell">Avg Cost</th><th>Value</th></tr></thead>
                <tbody>
                    @forelse($row['balances'] as $balance)
                        <tr><td class="max-w-[260px]"><span class="block truncate font-semibold">{{ $balance->item->name }}</span><span class="block text-xs text-slate-500">{{ $balance->item->code }}</span></td><td>{{ $balance->quantity }} {{ $balance->item->unit }}</td><td class="hidden sm:table-cell">{{ $balance->item->avgCostLabel() }}</td><td class="whitespace-nowrap font-semibold">{{ \App\Support\Money::pkr((int) $balance->quantity * (int) $balance->item->avg_cost_paisa) }}</td></tr>
                    @empty<tr><td colspan="4" class="py-8 text-center text-sm text-slate-500">No stock in this store.</td></tr>@endforelse
                </tbody>
            </table></div></div>
        </div>
    @endforeach
    @if($lowStock->isNotEmpty())
        <div class="card p-6">
            <h2 class="font-bold text-red-700 dark:text-red-300">Low Stock Alerts</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4 space-y-2">
                @foreach($lowStock as $item)
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-red-50 px-4 py-3 ring-1 ring-red-100 dark:bg-red-950/30 dark:ring-red-900">
                        <span class="text-sm font-medium">{{ $item->name }}</span>
                        <span class="text-xs text-red-700 dark:text-red-300">{{ $item->stockLabel() }} left · reorder {{ $item->reorder_level }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</x-app-layout>
