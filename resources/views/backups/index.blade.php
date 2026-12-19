<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Backups</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 7 · Backups</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Hospital Backups</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Database + uploaded files in one private zip. A backup also runs automatically every day at 02:00 (Asia/Karachi) when the server scheduler is on.</p>
            </div>
            @can('backups.create')
                <form method="POST" action="{{ route('backups.store') }}">@csrf
                    <button class="btn-teal"><x-icon name="hard-drive-download" class="h-4 w-4" /> Create Backup Now</button>
                </form>
            @endcan
        </div>
    </x-slot>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card border-t-4 !border-t-tealmed-600 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Last Backup</p>
            <p class="mt-2 whitespace-nowrap text-xl font-bold text-navy-900 dark:text-white">{{ $status['last'] ? $status['last']->created_at->format('d-m-Y h:i A') : 'Never' }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $status['last'] ? $status['last']->typeLabel().' · '.$status['last']->sizeLabel() : 'Create the first backup now.' }}</p>
        </div>
        <div class="card border-t-4 !border-t-navy-900 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Backups Stored</p>
            <p class="kpi-value mt-2">{{ $status['count'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Keeping the newest {{ $status['retention'] }} (Settings → Security &amp; Backups)</p>
        </div>
        <div class="card border-t-4 !border-t-amber-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Total Size</p>
            <p class="kpi-value mt-2">{{ $status['last'] ? \App\Models\Backup::make(['size_bytes' => $status['total_bytes']])->sizeLabel() : '0 B' }}</p>
            <p class="mt-1 text-xs text-slate-500">Private storage — never web-accessible</p>
        </div>
        <div class="card border-t-4 !border-t-medical-600 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Automatic Schedule</p>
            <p class="kpi-value mt-2">Daily 02:00</p>
            <p class="mt-1 text-xs text-slate-500">Asia/Karachi · server scheduler (cron) required</p>
        </div>
    </div>

    <div class="table-wrap mt-6">
        <div class="overflow-x-auto">
            <table class="hms-table">
                <thead><tr><th>Date</th><th>Backup File</th><th>Type</th><th>Size</th><th>Files</th><th>Created By</th><th class="text-right">Actions</th></tr></thead>
                <tbody>
                    @forelse($backups as $backup)
                        <tr>
                            <td class="whitespace-nowrap">{{ $backup->created_at->format('d-m-Y h:i A') }}</td>
                            <td class="font-mono text-xs">{{ $backup->filename }}</td>
                            <td><span class="badge {{ $backup->typeBadgeClasses() }}">{{ $backup->typeLabel() }}</span></td>
                            <td>{{ $backup->sizeLabel() }}</td>
                            <td>{{ $backup->file_count }}</td>
                            <td>{{ $backup->creator?->name ?? 'Scheduler' }}</td>
                            <td class="text-right">
                                <div class="flex flex-wrap justify-end gap-2">
                                    <a href="{{ route('backups.download', $backup) }}" class="btn-ghost !px-3 !py-1.5 text-xs"><x-icon name="download" class="h-3.5 w-3.5" /> Download</a>
                                    @can('backups.restore')
                                        <a href="{{ route('backups.restore.form', $backup) }}" class="btn-ghost !px-3 !py-1.5 text-xs !text-red-600"><x-icon name="rotate-ccw" class="h-3.5 w-3.5" /> Restore</a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-10 text-center text-slate-500">No backups yet. Use “Create Backup Now” to make the first one.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-5 flex items-start gap-3 rounded-3xl bg-amber-50 px-5 py-4 ring-1 ring-amber-200 dark:bg-amber-950/30 dark:ring-amber-900">
        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-amber-500 text-white"><x-icon name="shield-alert" class="h-5 w-5" /></span>
        <p class="text-sm text-amber-900 dark:text-amber-200"><strong>Restore safety:</strong> restoring replaces the current database and uploaded files with the backup’s contents. The system always saves a pre-restore safety backup of the current state first, and every create, download and restore is written to the Audit Log. Keep a downloaded copy of important backups outside this server too.</p>
    </div>
</x-app-layout>
