<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Roles & Permissions</span>
        </nav>
        <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Roles & Permissions</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">19 hospital roles with backend-enforced permissions (Spatie). Permissions are enforced on routes and controllers — never by hiding buttons alone.</p>
    </x-slot>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach($roles as $role)
            <div class="card p-5" x-data="{ open: false }">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="key-round" class="h-5 w-5" /></span>
                        <div>
                            <p class="font-bold text-slate-900 dark:text-white">{{ $role->name }}</p>
                            <p class="text-xs text-slate-500">{{ $role->users_count }} user{{ $role->users_count === 1 ? '' : 's' }} · {{ $role->permissions->count() }} permissions</p>
                        </div>
                    </div>
                    <button @click="open = !open" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-navy-800">
                        <span :class="open ? 'rotate-180 inline-block transition' : 'inline-block transition'"><x-icon name="chevron-down" class="h-5 w-5" /></span>
                    </button>
                </div>
                <div x-show="open" x-cloak class="mt-4 flex flex-wrap gap-1.5 border-t border-slate-100 pt-4 dark:border-navy-800">
                    @foreach($role->permissions->sortBy('name') as $permission)
                        <span class="badge bg-slate-100 font-mono text-[11px] text-slate-600 dark:bg-navy-800 dark:text-slate-300">{{ $permission->name }}</span>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</x-app-layout>
