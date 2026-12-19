<div class="table-wrap">
    <div class="overflow-x-hidden">
        <table class="hms-table w-full">
            <thead>
                <tr>
                    <th>Medicine</th>
                    <th class="hidden md:table-cell">Category</th>
                    <th>Sale Price</th>
                    <th>Stock</th>
                    <th>Status</th>
                    <th class="text-right">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($medicines as $medicine)
                    <tr>
                        <td class="max-w-[280px]">
                            <span class="block truncate font-semibold text-slate-900 dark:text-white">{{ $medicine->displayName() }}</span>
                            <span class="block text-xs text-slate-500">{{ $medicine->form ?: '—' }} · per {{ $medicine->unit }}@if($medicine->allergy_group) · Allergy group: {{ ucfirst($medicine->allergy_group) }}@endif</span>
                        </td>
                        <td class="hidden md:table-cell">{{ $medicine->category ?: '—' }}</td>
                        <td class="whitespace-nowrap font-semibold">{{ $medicine->salePriceLabel() }}</td>
                        <td class="whitespace-nowrap">
                            <span class="font-semibold {{ $medicine->isLowStock() ? 'text-red-600' : '' }}">{{ number_format($medicine->stockQuantity()) }} {{ $medicine->unit }}s</span>
                            <span class="block text-xs text-slate-400">Reorder at {{ $medicine->reorder_level }}</span>
                        </td>
                        <td>
                            @if(! $medicine->is_active)
                                <span class="badge bg-slate-100 text-slate-500 ring-1 ring-slate-200">Inactive</span>
                            @elseif($medicine->isLowStock())
                                <span class="badge bg-red-50 text-red-700 ring-1 ring-red-100">Low Stock</span>
                            @else
                                <span class="badge bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100">In Stock</span>
                            @endif
                        </td>
                        <td class="text-right">
                            <div class="flex flex-wrap justify-end gap-1.5">
                                @can('pharmacy.create')
                                    <a href="{{ route('pharmacy.stock', ['medicine_id' => $medicine->id]) }}" class="btn-ghost !px-3 !py-1.5 text-xs">+ Stock</a>
                                @endcan
                                @can('pharmacy.update')
                                    <details class="inline-block text-left">
                                        <summary class="cursor-pointer rounded-full px-3 py-1.5 text-xs font-semibold text-navy-900 ring-1 ring-navy-200 transition hover:bg-navy-900 hover:text-white dark:text-slate-100 dark:ring-navy-700">Edit</summary>
                                        <form method="POST" action="{{ route('pharmacy.medicines.update', $medicine) }}" class="mt-2 w-72 space-y-2 rounded-2xl bg-white p-3 ring-1 ring-navy-100 dark:bg-navy-900 dark:ring-navy-700">
                                            @csrf @method('PUT')
                                            <input name="name" required value="{{ $medicine->name }}" class="hms-input !py-2 text-xs" placeholder="Brand name">
                                            <input name="generic_name" value="{{ $medicine->generic_name }}" class="hms-input !py-2 text-xs" placeholder="Generic name">
                                            <div class="grid grid-cols-2 gap-2">
                                                <input name="strength" value="{{ $medicine->strength }}" class="hms-input !py-2 text-xs" placeholder="Strength">
                                                <select name="form" class="hms-input !py-2 text-xs"><option value="">Form…</option>@foreach(\App\Models\Medicine::FORMS as $f)<option value="{{ $f }}" @selected($medicine->form === $f)>{{ $f }}</option>@endforeach</select>
                                            </div>
                                            <div class="grid grid-cols-2 gap-2">
                                                <select name="unit" class="hms-input !py-2 text-xs">@foreach(\App\Models\Medicine::UNITS as $u)<option value="{{ $u }}" @selected($medicine->unit === $u)>{{ $u }}</option>@endforeach</select>
                                                <input name="sale_price" required type="number" step="0.01" min="0" value="{{ \App\Support\Money::rupees($medicine->sale_price_paisa) }}" class="hms-input !py-2 text-xs" placeholder="Sale price Rs">
                                            </div>
                                            <div class="grid grid-cols-2 gap-2">
                                                <input name="reorder_level" type="number" min="0" value="{{ $medicine->reorder_level }}" class="hms-input !py-2 text-xs" placeholder="Reorder level">
                                                <input name="allergy_group" value="{{ $medicine->allergy_group }}" class="hms-input !py-2 text-xs" placeholder="Allergy group">
                                            </div>
                                            <input name="category" value="{{ $medicine->category }}" class="hms-input !py-2 text-xs" placeholder="Category">
                                            <label class="flex items-center gap-2 text-xs font-medium"><input type="checkbox" name="is_active" value="1" @checked($medicine->is_active) class="h-4 w-4 rounded border-slate-300 text-tealmed-600"> Active</label>
                                            <button class="btn-teal w-full justify-center !py-2 text-xs">Save Medicine</button>
                                        </form>
                                    </details>
                                @endcan
                                @can('pharmacy.delete')
                                    <form method="POST" action="{{ route('pharmacy.medicines.destroy', $medicine) }}" onsubmit="return confirm('Delete {{ $medicine->name }}? Medicines with dispensing history are deactivated instead.')">
                                        @csrf @method('DELETE')
                                        <button class="rounded-full p-2 text-red-600 ring-1 ring-red-100 hover:bg-red-50 dark:ring-red-900" title="Delete"><x-icon name="trash-2" class="h-3.5 w-3.5" /></button>
                                    </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-10 text-center">
                            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="pill" class="h-7 w-7" /></span>
                            <p class="mt-4 font-bold text-slate-900 dark:text-white">No medicines yet</p>
                            <p class="mt-1 text-sm text-slate-500">Add the first medicine with the form above.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-xs text-slate-500">Showing {{ $medicines->firstItem() ?? 0 }}–{{ $medicines->lastItem() ?? 0 }} of {{ $medicines->total() }} medicines · 5 per page</p>
    <div>{{ $medicines->links() }}</div>
</div>
