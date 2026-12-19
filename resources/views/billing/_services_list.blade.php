<div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
    <thead><tr><th>Service</th><th class="hidden sm:table-cell">Category</th><th>Price</th><th>Status</th>@can('billing.manage')<th class="text-right">Actions</th>@endcan</tr></thead>
    <tbody>
        @forelse($services as $service)
            <tr>
                <td class="max-w-[260px]"><span class="block truncate font-semibold">{{ $service->name }}</span>@if($service->code)<span class="block text-xs text-slate-400">{{ $service->code }}</span>@endif</td>
                <td class="hidden sm:table-cell">{{ $service->category }}</td>
                <td class="whitespace-nowrap font-semibold">{{ $service->priceLabel() }}</td>
                <td><span class="badge {{ $service->is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300' : 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-navy-800 dark:text-slate-400' }}">{{ $service->is_active ? 'Active' : 'Inactive' }}</span></td>
                @can('billing.manage')
                    <td class="text-right">
                        <div x-data="{ open: false }" class="inline-block">
                            <button @click="open = !open" class="btn-ghost !px-3 !py-1.5 text-xs"><x-icon name="pencil" class="h-3.5 w-3.5" /> Edit</button>
                            <div x-show="open" x-cloak class="mt-3 rounded-2xl bg-slate-50 p-4 text-left ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                                <form method="POST" action="{{ route('billing.services.update', $service) }}" class="grid gap-2 sm:grid-cols-2">
                                    @csrf @method('PUT')
                                    <div class="sm:col-span-2"><label class="hms-label">Name</label><input name="name" value="{{ $service->name }}" class="hms-input" required></div>
                                    <div><label class="hms-label">Code</label><input name="code" value="{{ $service->code }}" class="hms-input"></div>
                                    <div><label class="hms-label">Category</label>
                                        <select name="category" class="hms-input">
                                            @foreach(\App\Models\BillingService::CATEGORIES as $category)<option value="{{ $category }}" @selected($service->category === $category)>{{ $category }}</option>@endforeach
                                        </select></div>
                                    <div><label class="hms-label">Price (PKR)</label><input name="price" type="number" step="0.01" min="0" value="{{ \App\Support\Money::rupees((int) $service->price_paisa) }}" class="hms-input" required></div>
                                    <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="is_active" value="1" @checked($service->is_active) class="rounded border-slate-300 text-tealmed-600"> Active</label>
                                    <div class="sm:col-span-2"><button class="btn-teal !px-4 !py-2 text-xs">Save</button></div>
                                </form>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('billing.services.destroy', $service) }}" class="inline-block" onsubmit="return confirm('Delete or deactivate this service?')">
                            @csrf @method('DELETE')
                            <button class="btn-ghost !px-3 !py-1.5 text-xs text-red-600"><x-icon name="trash-2" class="h-3.5 w-3.5" /></button>
                        </form>
                    </td>
                @endcan
            </tr>
        @empty
            <tr><td colspan="5" class="py-10 text-center text-sm text-slate-500">No services yet. Add the first billable service above.</td></tr>
        @endforelse
    </tbody>
</table></div></div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-xs text-slate-500">Showing {{ $services->firstItem() ?? 0 }}–{{ $services->lastItem() ?? 0 }} of {{ $services->total() }} services · 5 per page</p>
    <div>{{ $services->links() }}</div>
</div>
