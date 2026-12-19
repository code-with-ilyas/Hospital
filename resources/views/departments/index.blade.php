<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Departments</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Departments</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Hospital departments shown on the home page and used across clinical modules.</p>
            </div>
            @can('departments.create')
                <button @click="$dispatch('open-department-modal')" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add Department</button>
            @endcan
        </div>
    </x-slot>

    <div x-data="{ modal: false, editing: null, form: { name: '', icon: 'stethoscope', description: '', is_active: true } }"
         @open-department-modal.window="modal = true; editing = null; form = { name: '', icon: 'stethoscope', description: '', is_active: true }">

        <form method="GET" class="mb-4 flex gap-2">
            <div class="relative w-full max-w-sm">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400"><x-icon name="search" class="h-4 w-4" /></span>
                <input name="search" value="{{ request('search') }}" placeholder="Search departments…" class="hms-input pl-9">
            </div>
            <button class="btn-ghost">Search</button>
        </form>

        <div class="table-wrap">
            <div class="overflow-x-auto">
                <table class="hms-table">
                    <thead><tr><th>Department</th><th class="hidden md:table-cell">Description</th><th>Doctors</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
                    <tbody>
                        @forelse($departments as $department)
                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon :name="$department->icon" class="h-5 w-5" /></span>
                                        <span class="font-semibold text-slate-800 dark:text-slate-100">{{ $department->name }}</span>
                                    </div>
                                </td>
                                <td class="hidden max-w-md md:table-cell"><span class="line-clamp-2">{{ $department->description }}</span></td>
                                <td><span class="badge bg-tealmed-50 text-tealmed-700 dark:bg-tealmed-950/50">{{ $department->doctors_count }}</span></td>
                                <td><span class="badge {{ $department->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $department->is_active ? 'Active' : 'Inactive' }}</span></td>
                                <td class="text-right">
                                    <div class="inline-flex gap-1">
                                        @can('departments.update')
                                            <button @click="modal = true; editing = {{ $department->id }}; form = { name: @js($department->name), icon: @js($department->icon), description: @js($department->description), is_active: {{ $department->is_active ? 'true' : 'false' }} }"
                                                    class="rounded-lg p-2 text-medical-600 hover:bg-medical-50 dark:hover:bg-navy-800" title="Edit"><x-icon name="pencil" class="h-4 w-4" /></button>
                                        @endcan
                                        @can('departments.delete')
                                            <form method="POST" action="{{ route('departments.destroy', $department) }}" onsubmit="return confirm('Delete this department?')">
                                                @csrf @method('DELETE')
                                                <button class="rounded-lg p-2 text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40" title="Delete"><x-icon name="trash-2" class="h-4 w-4" /></button>
                                            </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-10 text-center text-slate-500">No departments found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-200 px-4 py-3 dark:border-navy-800">{{ $departments->links() }}</div>
        </div>

        {{-- Modal --}}
        <div x-show="modal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-slate-950/50" @click="modal = false"></div>
            <div class="card relative w-full max-w-lg p-6">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white" x-text="editing ? 'Edit Department' : 'Add Department'"></h2>
                    <button @click="modal = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-navy-800"><x-icon name="x" class="h-5 w-5" /></button>
                </div>
                <form method="POST" :action="editing ? `/departments/${editing}` : '{{ route('departments.store') }}'" class="mt-5 space-y-4">
                    @csrf
                    <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>
                    <div>
                        <label class="hms-label">Name *</label>
                        <input name="name" x-model="form.name" required class="hms-input" placeholder="e.g. Cardiology">
                    </div>
                    <div>
                        <label class="hms-label">Icon (Lucide name)</label>
                        <input name="icon" x-model="form.icon" class="hms-input" placeholder="stethoscope">
                    </div>
                    <div>
                        <label class="hms-label">Description</label>
                        <textarea name="description" x-model="form.description" rows="3" class="hms-input"></textarea>
                    </div>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700 dark:text-slate-300">
                        <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="rounded border-slate-300 text-medical-600 focus:ring-medical-500"> Active (visible on home page)
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="modal = false" class="btn-ghost">Cancel</button>
                        <button type="submit" class="btn-primary">Save Department</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
