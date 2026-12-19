<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('notifications.center') }}" class="hover:text-navy-900 dark:hover:text-white">Notification Center</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Templates</span>
        </nav>
        <p class="eyebrow">Phase 6B · Notifications</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Message Templates</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Admin only. Placeholders: <code>{name}</code> <code>{date}</code> <code>{time}</code> <code>{doctor}</code> <code>{amount}</code> <code>{hospital}</code> <code>{test}</code> <code>{invoice}</code> <code>{otp}</code> <code>{ambulance}</code> <code>{claim}</code> <code>{message}</code>. Deleting a template restores the built-in default text.</p>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <div class="card p-5">
        <h2 class="text-base font-extrabold text-navy-900 dark:text-white">Add / Replace Template</h2>
        <form method="POST" action="{{ route('notifications.templates.store') }}" class="mt-3 grid gap-3 sm:grid-cols-2">
            @csrf
            <div>
                <label class="hms-label" for="key">Message Type</label>
                <select id="key" name="key" class="hms-input w-full" required>
                    @foreach(\App\Models\NotificationTemplate::KEYS as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="hms-label" for="channel">Channel</label>
                <select id="channel" name="channel" class="hms-input w-full" required>
                    @foreach(\App\Models\NotificationTemplate::CHANNELS as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="hms-label" for="subject">Email Subject (email only)</label>
                <input id="subject" name="subject" class="hms-input w-full" placeholder="Subject line for email…">
            </div>
            <div class="sm:col-span-2">
                <label class="hms-label" for="body">Message Text</label>
                <textarea id="body" name="body" rows="3" class="hms-input w-full" required placeholder="Assalam-o-Alaikum {name}, your appointment is on {date} at {time} with {doctor}."></textarea>
            </div>
            <div class="sm:col-span-2"><button class="btn-primary"><x-icon name="check" class="h-4 w-4" /> Save Template</button></div>
        </form>
    </div>

    <form method="GET" class="card mt-5 flex items-center gap-3 p-4">
        <x-icon name="search" class="h-5 w-5 shrink-0 text-slate-400" />
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Live search templates…" class="hms-input w-full border-0 !shadow-none focus:!ring-0" @input.debounce.400ms="$el.form.requestSubmit()">
        <span class="shrink-0 text-xs font-bold text-tealmed-600">● Live</span>
    </form>

    <div class="mt-4 space-y-3">
        @forelse($templates as $template)
            <div class="card p-5" x-data="{ editing: false }">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-bold text-slate-800 dark:text-slate-100">{{ $template->keyLabel() }}</span>
                        <span class="block text-xs text-slate-500">{{ $template->key }}@if($template->updatedBy) · edited by {{ $template->updatedBy->name }} {{ $template->updated_at->format('d-m-Y') }}@endif</span>
                    </span>
                    <span class="badge bg-medical-50 text-medical-700 ring-1 ring-medical-100">{{ $template->channelLabel() }}</span>
                    <span class="badge {{ $template->is_active ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100' : 'bg-slate-100 text-slate-500 ring-1 ring-slate-200' }}">{{ $template->is_active ? 'Active' : 'Inactive' }}</span>
                    <button type="button" class="btn-ghost px-3 py-1.5 text-xs" @click="editing = !editing">Edit</button>
                    <form method="POST" action="{{ route('notifications.templates.destroy', $template) }}" onsubmit="return confirm('Delete this template? The built-in default text will be used instead.')">
                        @csrf @method('DELETE')
                        <button class="btn-ghost px-3 py-1.5 text-xs !text-red-600">Delete</button>
                    </form>
                </div>
                <p class="mt-2 text-sm text-slate-600 dark:text-slate-300" x-show="!editing">{{ $template->body }}</p>
                @if($template->subject)<p class="mt-1 text-xs text-slate-400" x-show="!editing">Subject: {{ $template->subject }}</p>@endif

                <form method="POST" action="{{ route('notifications.templates.update', $template) }}" x-show="editing" class="mt-3 space-y-3">
                    @csrf @method('PUT')
                    <div>
                        <label class="hms-label">Email Subject</label>
                        <input name="subject" value="{{ $template->subject }}" class="hms-input w-full">
                    </div>
                    <div>
                        <label class="hms-label">Message Text</label>
                        <textarea name="body" rows="3" class="hms-input w-full" required>{{ $template->body }}</textarea>
                    </div>
                    <label class="flex items-center gap-2 text-sm font-semibold text-slate-700 dark:text-slate-200">
                        <input type="checkbox" name="is_active" value="1" class="h-4 w-4 rounded accent-tealmed-600" @checked($template->is_active)> Active
                    </label>
                    <button class="btn-primary px-4 py-2 text-sm">Save Changes</button>
                </form>
            </div>
        @empty
            <div class="card p-10 text-center"><p class="font-bold text-slate-800 dark:text-slate-100">No templates found</p><p class="mt-1 text-sm text-slate-500">Built-in default texts are used until you save a template.</p></div>
        @endforelse
    </div>
    <div class="mt-4">{{ $templates->links() }}</div>
</x-app-layout>
