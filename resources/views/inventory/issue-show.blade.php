<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('inventory.issues') }}" class="hover:text-navy-900 dark:hover:text-white">Stock Issues</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $issue->issue_number }}</span>
        </nav>
        <p class="eyebrow">{{ $issue->issue_date->format('d-m-Y') }} · {{ $issue->store->name }}</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $issue->issue_number }} — {{ $issue->toLabel() }}</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Issued by {{ $issue->issuer?->name }} · Status {{ ucwords(str_replace('_', ' ', $issue->status)) }}</p>
    </x-slot>
    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif
    <div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
        <thead><tr><th>Item</th><th>Issued</th><th class="hidden sm:table-cell">Returned</th><th>Outstanding</th><th class="text-right">Return</th></tr></thead>
        <tbody>
            @foreach($issue->items as $line)
                <tr>
                    <td class="max-w-[240px]"><span class="block truncate font-semibold">{{ $line->item->name }}</span><span class="block text-xs text-slate-500">{{ $line->item->code }} · {{ \App\Support\Money::pkr((int) $line->unit_cost_paisa) }} avg</span></td>
                    <td>{{ $line->quantity }} {{ $line->item->unit }}</td>
                    <td class="hidden sm:table-cell">{{ $line->returned_quantity }}</td>
                    <td class="font-bold">{{ $line->outstandingQuantity() }}</td>
                    <td class="text-right">
                        @if($line->outstandingQuantity() > 0)
                            @can('inventory.issue')
                                <form method="POST" action="{{ route('inventory.issues.return', $line) }}" class="flex flex-wrap justify-end gap-1.5">@csrf
                                    <input name="quantity" type="number" min="1" max="{{ $line->outstandingQuantity() }}" required class="hms-input !w-20 !py-1.5 text-sm">
                                    <button class="btn-teal !px-3 !py-1.5 text-xs">Return</button>
                                </form>
                            @endcan
                        @else<span class="badge bg-emerald-50 text-emerald-700 ring-emerald-100">Fully returned</span>@endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table></div></div>
</x-app-layout>
