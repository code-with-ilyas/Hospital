<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('ot.index') }}" class="hover:text-navy-900 dark:hover:text-white">Operation Theatre</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $surgery->surgery_number }}</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">{{ $surgery->theatre->name }} · {{ \App\Models\Surgery::TYPES[$surgery->type] }}</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $surgery->procedure_name }}</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $surgery->patient->full_name }} ({{ $surgery->patient->mr_number }}) · {{ $surgery->scheduled_at->format('d-m-Y g:i A') }}–{{ $surgery->scheduledEnd()->format('g:i A') }} ({{ $surgery->expected_minutes }} min)</p>
            </div>
            <span class="badge ring-1 {{ $surgery->statusBadgeClasses() }}">{{ $surgery->statusLabel() }}</span>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    @if(in_array($surgery->status, ['cancelled', 'postponed'], true))
        <div class="mb-4 rounded-3xl bg-amber-50 px-5 py-4 text-sm font-medium text-amber-800 ring-1 ring-amber-100 dark:bg-amber-950/30 dark:text-amber-300">
            This surgery was {{ $surgery->status }}: {{ $surgery->cancel_reason }} — the {{ $surgery->theatre->name }} slot is free again.
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            {{-- Team & patient --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Surgery Team &amp; Patient</h2><div class="teal-rule !mt-2"></div>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Patient</dt><dd class="mt-0.5 font-medium">{{ $surgery->patient->full_name }} · {{ $surgery->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$surgery->patient->gender] ?? $surgery->patient->gender }}@if($surgery->patient->blood_group) · {{ $surgery->patient->blood_group }}@endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Surgeon</dt><dd class="mt-0.5 font-medium">{{ $surgery->surgeon->name }}@if($surgery->surgeon->department) — {{ $surgery->surgeon->department->name }}@endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Anaesthetist</dt><dd class="mt-0.5 font-medium">{{ $surgery->anaesthetist?->name ?: '—' }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Assistant</dt><dd class="mt-0.5 font-medium">{{ $surgery->assistant?->name ?: '—' }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Scrub Nurse</dt><dd class="mt-0.5 font-medium">{{ $surgery->scrubNurse?->name ?: '—' }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Admission</dt><dd class="mt-0.5 font-medium">{{ $surgery->admission ? $surgery->admission->admission_number.' · '.($surgery->admission->ward?->name).' Bed '.($surgery->admission->bed?->bed_number) : 'Direct (not admitted)' }}</dd></div>
                    @if($surgery->patient->allergies)
                        <div class="sm:col-span-2 lg:col-span-3"><dt class="text-xs font-semibold uppercase tracking-wide text-red-500">Allergies</dt><dd class="mt-0.5 font-bold text-red-600">{{ $surgery->patient->allergies }}</dd></div>
                    @endif
                    @if($surgery->notes)
                        <div class="sm:col-span-2 lg:col-span-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Notes</dt><dd class="mt-0.5 font-medium">{{ $surgery->notes }}</dd></div>
                    @endif
                    @if($surgery->started_at)
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Actual Start</dt><dd class="mt-0.5 font-medium">{{ $surgery->started_at->format('d-m-Y g:i A') }}</dd></div>
                    @endif
                    @if($surgery->ended_at)
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Actual End</dt><dd class="mt-0.5 font-medium">{{ $surgery->ended_at->format('d-m-Y g:i A') }} ({{ $surgery->started_at->diffInMinutes($surgery->ended_at) }} min)</dd></div>
                    @endif
                    @if($surgery->postOpAdmission)
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Post-Op Bed</dt><dd class="mt-0.5 font-medium">{{ $surgery->postOpAdmission->ward?->name }} Bed {{ $surgery->postOpBed?->bed_number }} · {{ $surgery->postOpAdmission->admission_number }}</dd></div>
                    @endif
                </dl>
            </div>

            {{-- Surgery record --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Surgery Record</h2><div class="teal-rule !mt-2"></div>

                @if($surgery->status === 'completed')
                    <div class="mt-4 space-y-4 text-sm">
                        <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Findings</p><p class="mt-1 whitespace-pre-line leading-relaxed">{{ $surgery->findings ?: '—' }}</p></div>
                        <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Complications</p><p class="mt-1 whitespace-pre-line leading-relaxed">{{ $surgery->complications ?: 'None recorded' }}</p></div>
                        <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Post-Op Instructions</p><p class="mt-1 whitespace-pre-line leading-relaxed">{{ $surgery->post_op_instructions ?: '—' }}</p></div>
                        @if($surgery->postOpAdmission)
                            <a href="{{ route('admissions.show', $surgery->postOpAdmission) }}" class="btn-teal !py-2 text-xs">Open Post-Op Admission (IPD)</a>
                        @else
                            <p class="rounded-2xl bg-amber-50 px-4 py-3 text-xs font-medium text-amber-800 ring-1 ring-amber-100 dark:bg-amber-950/30 dark:text-amber-300">Post-op bed not assigned yet — admit the patient from Admissions (IPD).</p>
                        @endif
                    </div>
                @elseif($surgery->status === 'in_progress')
                    @can('ot.record')
                        <form method="POST" action="{{ route('ot.surgeries.complete', $surgery) }}" class="mt-4 space-y-4">
                            @csrf
                            <div><label class="hms-label">Findings</label><textarea name="findings" rows="4" class="hms-input" placeholder="Operative findings…">{{ old('findings') }}</textarea></div>
                            <div><label class="hms-label">Complications</label><textarea name="complications" rows="2" class="hms-input" placeholder="Any complications (leave blank if none)…">{{ old('complications') }}</textarea></div>
                            <div><label class="hms-label">Post-Op Instructions</label><textarea name="post_op_instructions" rows="3" class="hms-input" placeholder="Recovery, medicines, monitoring, diet…">{{ old('post_op_instructions') }}</textarea></div>
                            <div>
                                <label class="hms-label">Post-Op Bed (recovery → ward)</label>
                                <select name="post_op_bed_id" class="hms-input">
                                    <option value="">— Keep current bed / assign later —</option>
                                    @foreach($availableBeds as $bed)<option value="{{ $bed->id }}">{{ $bed->ward->name }} — Bed {{ $bed->bed_number }}</option>@endforeach
                                </select>
                                <p class="mt-1 text-[11px] text-slate-400">Choosing a bed creates/transfers the post-op IPD admission with full bed safety (no double-allocation).</p>
                            </div>
                            <button class="btn-teal"><x-icon name="check" class="h-4 w-4" /> Complete Surgery</button>
                        </form>
                    @else
                        <p class="mt-4 text-sm text-slate-500">Surgery in progress since {{ $surgery->started_at->format('g:i A') }}. The surgeon records findings and post-op instructions on completion.</p>
                    @endcan
                @elseif($surgery->status === 'scheduled')
                    @if($surgery->checklistComplete())
                        <p class="mt-4 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800 ring-1 ring-emerald-100 dark:bg-emerald-950/30 dark:text-emerald-300">Pre-op checklist complete — ready for OT.</p>
                        @canany(['ot.record', 'ot.schedule'])
                            <form method="POST" action="{{ route('ot.surgeries.start', $surgery) }}" class="mt-4">@csrf<button class="btn-teal"><x-icon name="scissors" class="h-4 w-4" /> Start Surgery</button></form>
                        @endcanany
                    @else
                        <p class="mt-4 rounded-2xl bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 ring-1 ring-amber-100 dark:bg-amber-950/30 dark:text-amber-300">Checklist {{ $surgery->checklistDoneCount() }}/{{ count(\App\Models\Surgery::CHECKLIST) }} — the surgery cannot start until every item is ticked.</p>
                        @canany(['ot.record', 'ot.schedule'])
                            <form method="POST" action="{{ route('ot.surgeries.start', $surgery) }}" class="mt-4">@csrf<button class="btn-ghost !text-red-600">Try Start (blocked until checklist complete)</button></form>
                        @endcanany
                    @endif
                @endif
            </div>
        </div>

        <div class="space-y-6">
            {{-- Pre-op checklist --}}
            <div class="card p-6">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-bold text-slate-900 dark:text-white">Pre-Op Checklist</h2>
                    <span class="badge ring-1 {{ $surgery->checklistComplete() ? 'bg-emerald-50 text-emerald-700 ring-emerald-100' : 'bg-amber-50 text-amber-700 ring-amber-100' }}">{{ $surgery->checklistDoneCount() }}/{{ count(\App\Models\Surgery::CHECKLIST) }}</span>
                </div><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-2.5">
                    @foreach($surgery->checklistItems as $item)
                        <form method="POST" action="{{ route('ot.surgeries.checklist', $surgery) }}" class="flex items-start gap-3 rounded-2xl px-4 py-3 ring-1 {{ $item->is_done ? 'bg-emerald-50 ring-emerald-100 dark:bg-emerald-950/20 dark:ring-emerald-900' : 'bg-amber-50/60 ring-amber-100 dark:bg-amber-950/20 dark:ring-amber-900' }}">
                            @csrf
                            <input type="hidden" name="item_key" value="{{ $item->item_key }}">
                            <input type="hidden" name="done" value="{{ $item->is_done ? 0 : 1 }}">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[11px] font-bold {{ $item->is_done ? 'bg-emerald-600 text-white' : 'bg-amber-500 text-white' }}">{{ $item->is_done ? '✓' : '!' }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold">{{ $item->label }}</span>
                                @if($item->is_done)<span class="block text-[11px] text-slate-500">{{ $item->doneBy?->name }} · {{ $item->done_at?->format('d-m-Y g:i A') }}</span>@endif
                            </span>
                            @if(in_array($surgery->status, ['scheduled', 'postponed'], true))
                                @canany(['ot.checklist', 'ot.schedule'])
                                    <button class="btn-ghost !px-3 !py-1.5 text-xs">{{ $item->is_done ? 'Untick' : 'Tick' }}</button>
                                @endcanany
                            @endif
                        </form>
                    @endforeach
                </div>
            </div>

            {{-- Schedule actions --}}
            @can('ot.schedule')
                @if(in_array($surgery->status, ['scheduled', 'postponed'], true))
                    <div class="card p-6">
                        <h2 class="font-bold text-slate-900 dark:text-white">Reschedule</h2><div class="teal-rule !mt-2"></div>
                        <form method="POST" action="{{ route('ot.surgeries.reschedule', $surgery) }}" class="mt-4 space-y-3">
                            @csrf
                            <div><label class="hms-label">New date &amp; time *</label><input type="datetime-local" name="scheduled_at" required value="{{ $surgery->scheduled_at->format('Y-m-d\TH:i') }}" class="hms-input"></div>
                            <div><label class="hms-label">Theatre</label>
                                <select name="operation_theatre_id" class="hms-input">@foreach($theatres as $t)<option value="{{ $t->id }}" @selected($t->id === $surgery->operation_theatre_id)>{{ $t->name }}</option>@endforeach</select>
                            </div>
                            <div><label class="hms-label">Expected duration (min) *</label><input type="number" name="expected_minutes" required min="10" max="1440" value="{{ $surgery->expected_minutes }}" class="hms-input"></div>
                            <button class="btn-ghost w-full">Reschedule (overlap-checked)</button>
                        </form>

                        <h2 class="mt-6 font-bold text-slate-900 dark:text-white">Cancel / Postpone</h2><div class="teal-rule !mt-2"></div>
                        <form method="POST" action="{{ route('ot.surgeries.cancel', $surgery) }}" class="mt-4 space-y-3">
                            @csrf
                            <div><label class="hms-label">Reason *</label><input name="reason" required class="hms-input" placeholder="e.g. Patient unfit — fever"></div>
                            <div class="flex gap-2">
                                <button class="btn-ghost flex-1 !text-red-600">Cancel Surgery</button>
                                <button name="postpone" value="1" class="btn-ghost flex-1">Postpone</button>
                            </div>
                        </form>
                    </div>
                @endif
            @endcan

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Quick Links</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-2">
                    <a href="{{ route('patients.show', $surgery->patient) }}" class="btn-ghost w-full !py-2 text-xs">Patient Record</a>
                    @if($surgery->admission)<a href="{{ route('admissions.show', $surgery->admission) }}" class="btn-ghost w-full !py-2 text-xs">Admission (IPD)</a>@endif
                    <a href="{{ route('ot.index', ['date' => $surgery->scheduled_at->toDateString()]) }}" class="btn-ghost w-full !py-2 text-xs">OT Board — {{ $surgery->scheduled_at->format('d-m-Y') }}</a>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
