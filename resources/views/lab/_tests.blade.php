<div class="table-wrap">
    <div class="overflow-x-hidden">
        <table class="hms-table w-full">
            <thead>
                <tr>
                    <th>Test</th>
                    <th class="hidden md:table-cell">Category</th>
                    <th class="hidden sm:table-cell">Sample</th>
                    <th>Price</th>
                    <th class="hidden lg:table-cell">Turnaround</th>
                    <th>Status</th>
                    <th class="text-right">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($tests as $test)
                    <tr>
                        <td class="max-w-[280px]">
                            <span class="block truncate font-semibold text-slate-900 dark:text-white">{{ $test->name }} <span class="text-xs font-semibold text-slate-400">({{ $test->code }})</span></span>
                            <span class="block text-xs text-slate-500">{{ $test->parameters->count() }} parameter(s) · {{ $test->parameters->sum(fn ($p) => $p->ranges->count()) }} reference range(s)</span>
                        </td>
                        <td class="hidden md:table-cell">{{ $test->category ?: '—' }}</td>
                        <td class="hidden sm:table-cell">{{ $test->sample_type ?: '—' }}</td>
                        <td class="whitespace-nowrap font-semibold">{{ $test->priceLabel() }}</td>
                        <td class="hidden lg:table-cell">{{ $test->turnaroundLabel() }}</td>
                        <td><span class="badge ring-1 {{ $test->is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-100' : 'bg-slate-100 text-slate-500 ring-slate-200' }}">{{ $test->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td class="text-right">
                            <div class="flex flex-wrap justify-end gap-1.5">
                                @can('lab.update')<a href="{{ route('lab.tests.edit', $test) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Edit + Ranges</a>@endcan
                                @can('lab.delete')
                                    <form method="POST" action="{{ route('lab.tests.destroy', $test) }}" onsubmit="return confirm('Delete {{ $test->name }}? Tests with orders are deactivated instead.')">
                                        @csrf @method('DELETE')
                                        <button class="rounded-full p-2 text-red-600 ring-1 ring-red-100 hover:bg-red-50 dark:ring-red-900" title="Delete"><x-icon name="trash-2" class="h-3.5 w-3.5" /></button>
                                    </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="py-10 text-center">
                            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="flask-conical" class="h-7 w-7" /></span>
                            <p class="mt-4 font-bold text-slate-900 dark:text-white">No lab tests yet</p>
                            <p class="mt-1 text-sm text-slate-500">Add the first test with the form above.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-xs text-slate-500">Showing {{ $tests->firstItem() ?? 0 }}–{{ $tests->lastItem() ?? 0 }} of {{ $tests->total() }} tests · 5 per page</p>
    <div>{{ $tests->links() }}</div>
</div>
