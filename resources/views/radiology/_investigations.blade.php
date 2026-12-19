<div class="table-wrap">
    <div class="overflow-x-hidden">
        <table class="hms-table w-full">
            <thead><tr><th>Investigation</th><th>Modality</th><th class="hidden md:table-cell">Price</th><th class="hidden lg:table-cell">Room / Duration</th><th class="hidden md:table-cell">Studies</th><th>Status</th><th class="text-right">Action</th></tr></thead>
            <tbody>
                @forelse($investigations as $inv)
                    <tr>
                        <td class="max-w-[260px]">
                            <span class="block truncate font-semibold text-slate-900 dark:text-white">{{ $inv->name }}</span>
                            <span class="block truncate text-xs text-slate-500">{{ $inv->code }}@if($inv->preparation_instructions) · {{ \Illuminate\Support\Str::limit($inv->preparation_instructions, 60) }}@endif</span>
                        </td>
                        <td><span class="badge bg-navy-50 text-navy-700 ring-1 ring-navy-100 dark:bg-navy-800 dark:text-slate-200">{{ $inv->modalityLabel() }}</span></td>
                        <td class="hidden font-semibold md:table-cell">{{ $inv->priceLabel() }}</td>
                        <td class="hidden text-sm lg:table-cell">{{ $inv->default_room ?: '—' }} · {{ $inv->duration_minutes }} min</td>
                        <td class="hidden md:table-cell">{{ $inv->studies_count }}</td>
                        <td><span class="badge ring-1 {{ $inv->is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-100' : 'bg-slate-100 text-slate-500 ring-slate-200' }}">{{ $inv->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td class="text-right">
                            <span class="inline-flex gap-1.5">
                                @can('radiology.update')<a href="{{ route('radiology.investigations.edit', $inv) }}" class="btn-ghost !px-3 !py-2 text-xs">Edit</a>@endcan
                                @can('radiology.delete')
                                    <form method="POST" action="{{ route('radiology.investigations.destroy', $inv) }}" onsubmit="return confirm('Remove this investigation?')">@csrf @method('DELETE')<button class="btn-ghost !px-3 !py-2 text-xs !text-red-600">Delete</button></form>
                                @endcan
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center">
                        <p class="font-bold text-slate-900 dark:text-white">No investigations in the catalog yet</p>
                        <p class="mt-1 text-sm text-slate-500">Add X-Ray, Ultrasound, CT, MRI and ECG investigations with prices and preparation instructions.</p>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $investigations->links() }}</div>
</div>
