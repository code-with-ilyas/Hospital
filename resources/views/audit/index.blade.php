<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Audit Logs</span>
        </nav>
        <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Audit Logs</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Who did what, and when — logins, settings changes and record updates are recorded here.</p>
    </x-slot>

    <form method="GET" class="mb-4 flex gap-2">
        <div class="relative w-full max-w-sm">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400"><x-icon name="search" class="h-4 w-4" /></span>
            <input name="action" value="{{ request('action') }}" placeholder="Filter by action (e.g. auth.login)…" class="hms-input pl-9">
        </div>
        <button class="btn-ghost">Filter</button>
    </form>

    <div class="table-wrap">
        <div class="overflow-x-auto">
            <table class="hms-table">
                <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Description</th><th class="hidden lg:table-cell">IP</th></tr></thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td class="whitespace-nowrap">{{ $log->created_at->format('d-m-Y h:i A') }}</td>
                            <td>{{ $log->user?->name ?? 'System' }}</td>
                            <td><span class="badge bg-medical-50 font-mono text-[11px] text-medical-700 dark:bg-medical-950/50">{{ $log->action }}</span></td>
                            <td>{{ $log->description ?? '—' }}</td>
                            <td class="hidden lg:table-cell">{{ $log->ip_address ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-10 text-center text-slate-500">No audit entries yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 px-4 py-3 dark:border-navy-800">{{ $logs->links() }}</div>
    </div>
</x-app-layout>
