<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Audit Logs</span>
        </nav>
        <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Audit Logs</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Who did what, and when — logins, record views, verifications, billing actions, private-file downloads, backups and security changes are recorded here.</p>
    </x-slot>

    {{-- Live-apply filters: changing any field reloads the list (no Filter/Apply buttons). --}}
    <form method="GET" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <label class="hms-label" for="action">Action</label>
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400"><x-icon name="search" class="h-4 w-4" /></span>
                <input id="action" name="action" list="audit-actions" value="{{ request('action') }}" placeholder="e.g. billing.invoice_voided…" class="hms-input pl-9" oninput="clearTimeout(window._auditT); window._auditT = setTimeout(() => this.form.submit(), 500)">
                <datalist id="audit-actions">
                    @foreach($actions as $actionOption)<option value="{{ $actionOption }}"></option>@endforeach
                </datalist>
            </div>
        </div>
        <div>
            <label class="hms-label" for="user_id">User</label>
            <select id="user_id" name="user_id" class="hms-input" onchange="this.form.submit()">
                <option value="">All Users</option>
                @foreach($users as $filterUser)
                    <option value="{{ $filterUser->id }}" @selected((string) request('user_id') === (string) $filterUser->id)>{{ $filterUser->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="hms-label" for="from">From</label>
            <input type="date" id="from" name="from" value="{{ request('from') }}" class="hms-input" onchange="this.form.submit()">
        </div>
        <div>
            <label class="hms-label" for="to">To</label>
            <input type="date" id="to" name="to" value="{{ request('to') }}" class="hms-input" onchange="this.form.submit()">
        </div>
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
                        <tr><td colspan="5" class="py-10 text-center text-slate-500">No audit entries match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 px-4 py-3 dark:border-navy-800">{{ $logs->links() }}</div>
    </div>
</x-app-layout>
