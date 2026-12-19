<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('wards.index') }}" class="hover:text-navy-900 dark:hover:text-white">Wards &amp; Beds</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Manage Wards</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Manage Wards</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Capacity is counted automatically from beds. Ward delete is admin-only and blocked while beds exist.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('wards.index') }}" class="btn-ghost"><x-icon name="bed" class="h-4 w-4" /> Bed Board</a>
                @can('wards.create')<a href="{{ route('wards.create') }}" class="btn-teal"><x-icon name="plus" class="h-4 w-4" /> Add Ward</a>@endcan
            </div>
        </div>
    </x-slot>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @forelse($wards as $ward)
            <div class="card p-6">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="truncate font-display text-xl font-semibold text-navy-900 dark:text-white">{{ $ward->name }}</p>
                        <p class="mt-0.5 text-xs text-slate-500">{{ $ward->typeLabel() }}@if($ward->floor) · {{ $ward->floor }}@endif</p>
                    </div>
                    <span class="badge ring-1 {{ $ward->is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900' : 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-navy-800 dark:text-slate-400 dark:ring-navy-700' }}">{{ $ward->is_active ? 'Active' : 'Inactive' }}</span>
                </div>
                <dl class="mt-4 grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-2xl bg-navy-50 px-2 py-3 dark:bg-navy-800/60"><p class="text-lg font-extrabold text-navy-900 dark:text-white">{{ $ward->beds_count }}</p><p class="text-[10px] font-bold uppercase tracking-wide text-slate-400">Beds</p></div>
                    <div class="rounded-2xl bg-navy-50 px-2 py-3 dark:bg-navy-800/60"><p class="text-lg font-extrabold text-navy-900 dark:text-white">{{ $ward->occupiedCount() }}</p><p class="text-[10px] font-bold uppercase tracking-wide text-slate-400">Occupied</p></div>
                    <div class="rounded-2xl bg-navy-50 px-2 py-3 dark:bg-navy-800/60"><p class="text-lg font-extrabold text-navy-900 dark:text-white">{{ $ward->availableCount() }}</p><p class="text-[10px] font-bold uppercase tracking-wide text-slate-400">Available</p></div>
                </dl>
                <p class="mt-3 text-sm text-slate-500">Daily charge: <span class="font-semibold text-slate-800 dark:text-slate-100">PKR {{ number_format($ward->daily_charge) }}</span></p>
                @if($ward->description)<p class="mt-1 truncate text-xs text-slate-400" title="{{ $ward->description }}">{{ $ward->description }}</p>@endif
                <div class="mt-4 flex flex-wrap gap-2">
                    <a href="{{ route('wards.index', ['ward' => $ward->id]) }}" class="btn-ghost !px-3 !py-2 text-xs">Bed Board</a>
                    @can('wards.update')<a href="{{ route('wards.edit', $ward) }}" class="btn-ghost !px-3 !py-2 text-xs"><x-icon name="pencil" class="h-3.5 w-3.5" /> Edit</a>@endcan
                    @can('wards.delete')
                        <form method="POST" action="{{ route('wards.destroy', $ward) }}" onsubmit="return confirm('Delete ward {{ $ward->name }}? This works only when the ward has no beds.')">
                            @csrf @method('DELETE')
                            <button class="rounded-full px-3 py-2 text-xs font-semibold text-red-600 ring-1 ring-red-200 transition hover:bg-red-50 dark:ring-red-900 dark:hover:bg-red-950/40">Delete</button>
                        </form>
                    @endcan
                </div>
            </div>
        @empty
            <div class="card p-10 text-center sm:col-span-2 xl:col-span-3">
                <p class="font-bold text-slate-900 dark:text-white">No wards yet</p>
                <p class="mt-1 text-sm text-slate-500">Add your first ward to get started.</p>
            </div>
        @endforelse
    </div>
</x-app-layout>
