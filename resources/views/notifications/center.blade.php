<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Notification Center</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 6B · Notifications</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Notification Center</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Appointment reminders, report-ready alerts and bill reminders — every message with its true status: sent, queued or failed.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('notifications.templates')
                    <a href="{{ route('notifications.templates') }}" class="btn-ghost"><x-icon name="file-text" class="h-4 w-4" /> Templates</a>
                @endcan
                <a href="{{ route('notifications.index') }}" class="btn-ghost"><x-icon name="bell" class="h-4 w-4" /> My Alerts</a>
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card border-t-4 !border-t-emerald-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Sent Today</p>
            <p class="kpi-value mt-2">{{ $kpis['sent_today'] }}</p>
            <p class="mt-1 text-xs text-slate-500">WhatsApp {{ $kpis['sent_whatsapp'] }} · SMS {{ $kpis['sent_sms'] }} · Email {{ $kpis['sent_email'] }}</p>
        </div>
        <div class="card border-t-4 !border-t-amber-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Queued</p>
            <p class="kpi-value mt-2">{{ $kpis['queued'] }}</p>
            <p class="mt-1 text-xs text-slate-500">WhatsApp waiting for staff dispatch — queued stays queued until sent</p>
        </div>
        <div class="card border-t-4 !border-t-red-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Failed — Retry Needed</p>
            <p class="kpi-value mt-2">{{ $kpis['failed'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Gateway error or unreachable number — reason shown in the log</p>
        </div>
        <div class="card border-t-4 !border-t-navy-900 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Reminders Tomorrow</p>
            <p class="kpi-value mt-2">{{ $kpis['reminders_tomorrow'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Appointments {{ now()->addDay()->format('d-m-Y') }} · auto-sent daily 08:00</p>
        </div>
    </div>

    <div class="mt-5 flex items-start gap-3 rounded-3xl bg-tealmed-50 px-5 py-4 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:ring-tealmed-900">
        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-tealmed-600 text-white"><x-icon name="shield-check" class="h-5 w-5" /></span>
        <p class="text-sm text-tealmed-900 dark:text-tealmed-200"><strong>Honest status rule:</strong> a message shows <strong>Sent</strong> only after real delivery — gateway accepted it, mail was handed over, or staff confirmed the WhatsApp send. Queued and failed always show the truth with the reason, and every retry is logged. One event never messages twice.</p>
    </div>

    <div class="mt-6 grid items-start gap-5 xl:grid-cols-[1fr_360px]">
        {{-- Message log --}}
        <div class="card min-w-0 p-6">
            <h2 class="text-base font-extrabold text-navy-900 dark:text-white">Message Log — Honest Status</h2>

            <form method="GET" class="mt-4 flex flex-wrap items-center gap-2">
                <span class="relative min-w-0 flex-1">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Live search — patient, MR, phone, message…" class="hms-input w-full pl-9" @input.debounce.400ms="$el.form.requestSubmit()">
                </span>
                <select name="status" class="hms-input w-auto" @change="$el.form.requestSubmit()">
                    <option value="">All statuses</option>
                    @foreach(\App\Models\NotificationMessage::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="channel" class="hms-input w-auto" @change="$el.form.requestSubmit()">
                    <option value="">All channels</option>
                    @foreach(\App\Models\NotificationTemplate::CHANNELS as $value => $label)
                        <option value="{{ $value }}" @selected(request('channel') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <span class="text-xs font-bold text-tealmed-600">● Live</span>
            </form>

            <div class="mt-4 divide-y divide-slate-100 dark:divide-navy-800">
                @forelse($messages as $message)
                    <div class="py-3.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-bold text-slate-800 dark:text-slate-100">{{ $message->templateLabel() }}@if($message->patient) · {{ $message->patient->full_name }}@endif</span>
                                <span class="block truncate text-xs text-slate-500">{{ $message->patient?->mr_number }} {{ $message->recipient }} · {{ $message->created_at->format('d-m-Y h:i A') }} · attempt {{ $message->attempts }}</span>
                            </span>
                            <span class="badge {{ $message->channelBadgeClasses() }} ring-1">{{ $message->channelLabel() }}</span>
                            <span class="badge {{ $message->statusBadgeClasses() }} ring-1">{{ $message->statusLabel() }}@if($message->sent_at) · {{ $message->sent_at->format('h:i A') }}@endif</span>
                        </div>
                        <p class="mt-1.5 text-sm text-slate-600 dark:text-slate-300">{{ $message->displayBody() }}</p>
                        @if($message->failure_reason)
                            <p class="mt-1 text-xs font-medium text-red-600 dark:text-red-400">{{ $message->failure_reason }}</p>
                        @endif
                        @if($message->sentBy)
                            <p class="mt-1 text-xs text-slate-400">WhatsApp sent confirmed by {{ $message->sentBy->name }}</p>
                        @endif
                        <div class="mt-2 flex flex-wrap gap-2">
                            @if($message->channel === 'whatsapp' && $message->status === 'queued' && $message->wa_url)
                                @can('notifications.send')
                                    <a href="{{ $message->wa_url }}" target="_blank" rel="noopener" class="btn-primary px-3 py-1.5 text-xs"><x-icon name="message-circle" class="h-3.5 w-3.5" /> Open WhatsApp</a>
                                    <form method="POST" action="{{ route('notifications.whatsappSent', $message) }}">
                                        @csrf
                                        <button class="btn-ghost px-3 py-1.5 text-xs"><x-icon name="check" class="h-3.5 w-3.5" /> Mark Sent</button>
                                    </form>
                                @endcan
                            @endif
                            @if(in_array($message->status, ['failed', 'skipped'], true))
                                @can('notifications.retry')
                                    <form method="POST" action="{{ route('notifications.retry', $message) }}">
                                        @csrf
                                        <button class="btn-ghost px-3 py-1.5 text-xs"><x-icon name="refresh-cw" class="h-3.5 w-3.5" /> Retry</button>
                                    </form>
                                @endcan
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="py-8 text-center text-sm text-slate-500">No messages yet. Bookings, verified reports and bill reminders will appear here.</p>
                @endforelse
            </div>
            <div class="mt-3">{{ $messages->links() }}</div>
        </div>

        {{-- Side column: manual send + preferences + triggers --}}
        <div class="space-y-5">
            @can('notifications.send')
                <div class="card p-5">
                    <h2 class="text-base font-extrabold text-navy-900 dark:text-white">Send Message</h2>
                    <form method="POST" action="{{ route('notifications.send') }}" class="mt-3 space-y-3">
                        @csrf
                        <div>
                            <label class="hms-label" for="patient_id">Patient</label>
                            <select id="patient_id" name="patient_id" class="hms-input w-full" required>
                                <option value="">Select patient…</option>
                                @foreach($patients as $p)
                                    <option value="{{ $p->id }}">{{ $p->full_name }} · {{ $p->mr_number }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="hms-label" for="template_key">Template</label>
                                <select id="template_key" name="template_key" class="hms-input w-full" required>
                                    @foreach(\App\Models\NotificationTemplate::KEYS as $key => $label)
                                        <option value="{{ $key }}" @selected($key === 'manual')>{{ $label }}</option>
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
                        </div>
                        <div>
                            <label class="hms-label" for="message">Message (for Manual template)</label>
                            <textarea id="message" name="message" rows="2" class="hms-input w-full" placeholder="Your message to the patient…"></textarea>
                        </div>
                        <button class="btn-primary w-full"><x-icon name="send" class="h-4 w-4" /> Send Message</button>
                        <p class="text-xs text-slate-400">WhatsApp messages queue with a ready link — open WhatsApp, send, then Mark Sent. Opted-out channels are skipped honestly.</p>
                    </form>
                </div>

                <div class="card p-5" x-data="{ patientId: '' }">
                    <h2 class="text-base font-extrabold text-navy-900 dark:text-white">Patient Preferences</h2>
                    <p class="mt-1 text-xs text-slate-500">Turn channels off for a patient who does not want messages. Skipped messages show the opt-out reason in the log.</p>
                    <div class="mt-3">
                        <label class="hms-label" for="pref_patient">Patient</label>
                        <select id="pref_patient" class="hms-input w-full" x-model="patientId">
                            <option value="">Select patient…</option>
                            @foreach($patients as $p)
                                <option value="{{ $p->id }}">{{ $p->full_name }} · {{ $p->mr_number }}</option>
                            @endforeach
                        </select>
                    </div>
                    @foreach($patients as $p)
                        @php $pref = $p->notificationPreference; @endphp
                        <form method="POST" action="{{ route('notifications.preference', $p) }}" x-show="patientId == '{{ $p->id }}'" class="mt-3 space-y-2">
                            @csrf
                            @foreach(['whatsapp' => 'WhatsApp', 'sms' => 'SMS', 'email' => 'Email', 'in_app' => 'In-App (Portal)'] as $ch => $label)
                                <label class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 px-3 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:text-slate-200 dark:ring-navy-800">
                                    {{ $label }}
                                    <input type="checkbox" name="{{ $ch }}_opt_in" value="1" class="h-4 w-4 rounded accent-tealmed-600" @checked($pref ? $pref->{$ch.'_opt_in'} : true)>
                                </label>
                            @endforeach
                            <button class="btn-ghost w-full">Save Preferences</button>
                        </form>
                    @endforeach
                </div>
            @endcan

            <div class="card p-5">
                <h2 class="text-base font-extrabold text-navy-900 dark:text-white">Auto Triggers</h2>
                <ul class="mt-3 space-y-2.5 text-sm text-slate-600 dark:text-slate-300">
                    <li class="flex justify-between gap-3"><span>Appointment booked / day-before reminder</span><strong class="shrink-0 text-slate-800 dark:text-slate-100">WhatsApp + SMS</strong></li>
                    <li class="flex justify-between gap-3"><span>Lab / radiology report verified</span><strong class="shrink-0 text-slate-800 dark:text-slate-100">WhatsApp</strong></li>
                    <li class="flex justify-between gap-3"><span>Bill due (baqaya 3+ days)</span><strong class="shrink-0 text-slate-800 dark:text-slate-100">WhatsApp + SMS</strong></li>
                    <li class="flex justify-between gap-3"><span>Ambulance dispatched</span><strong class="shrink-0 text-slate-800 dark:text-slate-100">SMS to caller</strong></li>
                    <li class="flex justify-between gap-3"><span>Insurance claim approved / rejected / paid</span><strong class="shrink-0 text-slate-800 dark:text-slate-100">WhatsApp</strong></li>
                    <li class="flex justify-between gap-3"><span>Discharge summary ready</span><strong class="shrink-0 text-slate-800 dark:text-slate-100">WhatsApp + Email</strong></li>
                    <li class="flex justify-between gap-3"><span>Portal login OTP</span><strong class="shrink-0 text-slate-800 dark:text-slate-100">SMS + WhatsApp</strong></li>
                </ul>
                <p class="mt-3 text-xs text-slate-400">Reminders run daily at 08:00 (Asia/Karachi) via <code>notifications:send-reminders</code>. SMS needs a gateway in Settings — without one, SMS shows Skipped, never Sent.</p>
            </div>
        </div>
    </div>
</x-app-layout>
