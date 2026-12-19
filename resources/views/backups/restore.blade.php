<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('backups.index') }}" class="hover:text-navy-900 dark:hover:text-white">Backups</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Restore</span>
        </nav>
        <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Restore Backup</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">This replaces the current database and uploaded files with the contents of this backup.</p>
    </x-slot>

    <div class="mx-auto max-w-2xl">
        <div class="card p-6">
            <h2 class="flex items-center gap-2 font-bold text-slate-900 dark:text-white"><x-icon name="database" class="h-5 w-5 text-medical-600" /> Backup to Restore</h2>
            <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="hms-label">File</dt><dd class="font-mono text-xs">{{ $backup->filename }}</dd></div>
                <div><dt class="hms-label">Created</dt><dd>{{ $backup->created_at->format('d-m-Y h:i A') }} ({{ $backup->typeLabel() }})</dd></div>
                <div><dt class="hms-label">Size</dt><dd>{{ $backup->sizeLabel() }} · {{ $backup->file_count }} uploaded file(s)</dd></div>
                <div><dt class="hms-label">Database</dt><dd>{{ strtoupper((string) $backup->db_driver) }}</dd></div>
            </dl>
        </div>

        <div class="mt-5 flex items-start gap-3 rounded-3xl bg-red-50 px-5 py-4 ring-1 ring-red-200 dark:bg-red-950/30 dark:ring-red-900">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-red-500 text-white"><x-icon name="shield-alert" class="h-5 w-5" /></span>
            <div class="text-sm text-red-900 dark:text-red-200">
                <p><strong>Please read before restoring:</strong></p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    <li>All hospital data returns to how it was when this backup was created. Records added after that time will be gone.</li>
                    <li>A pre-restore safety backup of the current state is saved automatically before anything is replaced.</li>
                    <li>Do this when the hospital is quiet — staff should sign out first, and everyone will need to sign in again afterwards.</li>
                    <li>This action is recorded in the Audit Log.</li>
                </ul>
            </div>
        </div>

        <form method="POST" action="{{ route('backups.restore', $backup) }}" class="card mt-5 p-6">
            @csrf
            <label class="hms-label" for="confirm_text">Type RESTORE to confirm</label>
            <input id="confirm_text" name="confirm_text" value="{{ old('confirm_text') }}" class="hms-input" placeholder="RESTORE" autocomplete="off" required>
            <x-input-error :messages="$errors->get('confirm_text')" class="mt-1.5" />
            <div class="mt-5 flex flex-wrap gap-2">
                <button class="btn-primary !bg-red-600 hover:!bg-red-700"><x-icon name="rotate-ccw" class="h-4 w-4" /> Restore This Backup</button>
                <a href="{{ route('backups.index') }}" class="btn-ghost">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
