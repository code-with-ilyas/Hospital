<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('inventory.index') }}" class="hover:text-navy-900 dark:hover:text-white">Inventory</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Stores</span>
        </nav>
        <p class="eyebrow">Phase 5B · Inventory</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Stores / Locations</h1><div class="teal-rule !mt-3"></div>
    </x-slot>
    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2">
            <div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
                <thead><tr><th>Store</th><th class="hidden sm:table-cell">Location</th><th>Stock Lines</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse($stores as $store)
                        <tr><td class="font-semibold">{{ $store->name }} <span class="text-xs font-normal text-slate-400">{{ $store->code }}</span></td><td class="hidden sm:table-cell">{{ $store->location ?? '—' }}</td><td>{{ $store->balances_count }}</td><td><span class="badge {{ $store->is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-100' : 'bg-slate-100 text-slate-600 ring-slate-200' }}">{{ $store->is_active ? 'Active' : 'Inactive' }}</span></td></tr>
                    @empty<tr><td colspan="4" class="py-10 text-center text-sm text-slate-500">No stores yet.</td></tr>@endforelse
                </tbody>
            </table></div></div>
            <div class="mt-4 flex items-center justify-between"><p class="text-xs text-slate-500">5 per page</p>{{ $stores->links() }}</div>
        </div>
        @can('inventory.create')
            <form method="POST" action="{{ route('inventory.stores.store') }}" class="card h-fit p-6">
                @csrf
                <h2 class="font-bold text-slate-900 dark:text-white">Add Store</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-3">
                    <div><label class="hms-label">Name *</label><input name="name" required class="hms-input"></div>
                    <div><label class="hms-label">Code</label><input name="code" class="hms-input"></div>
                    <div><label class="hms-label">Location</label><input name="location" class="hms-input"></div>
                    <button class="btn-teal w-full justify-center">Add Store</button>
                </div>
            </form>
        @endcan
    </div>
</x-app-layout>
