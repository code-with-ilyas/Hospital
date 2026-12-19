<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('radiology.index') }}" class="hover:text-navy-900 dark:hover:text-white">Radiology</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $study->study_number }}</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Radiology Study · {{ $study->investigation->modalityLabel() }}</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $study->investigation->name }}</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $study->patient->full_name }} ({{ $study->patient->mr_number }}) · {{ $study->priceLabel() }} · Study UID {{ $study->study_number }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="badge ring-1 {{ $study->statusBadgeClasses() }}">{{ $study->statusLabel() }}</span>
                @if($study->report?->is_critical)<span class="badge bg-red-600 text-white ring-red-600">CRITICAL FINDING</span>@endif
                @if($study->isVerified())
                    <a href="{{ route('radiology.studies.report', $study) }}" target="_blank" class="btn-ghost"><x-icon name="printer" class="h-4 w-4" /> Print Report</a>
                    <a href="{{ route('radiology.studies.report.pdf', $study) }}" class="btn-teal"><x-icon name="download" class="h-4 w-4" /> Report PDF</a>
                @endif
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    @if($study->report?->is_critical)
        <div class="mb-4 flex items-start gap-3 rounded-3xl bg-red-50 px-5 py-4 ring-1 ring-red-200 dark:bg-red-950/40 dark:ring-red-900">
            <x-icon name="siren" class="mt-0.5 h-5 w-5 shrink-0 text-red-600" />
            <p class="text-sm font-semibold text-red-800 dark:text-red-200">CRITICAL FINDING — the ordering doctor has been notified.{{ $study->report->critical_note ? ' '.$study->report->critical_note : '' }}</p>
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            {{-- Study summary --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Study Details</h2><div class="teal-rule !mt-2"></div>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Patient</dt><dd class="mt-0.5 font-medium">{{ $study->patient->full_name }} · {{ $study->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$study->patient->gender] ?? $study->patient->gender }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Referred By</dt><dd class="mt-0.5 font-medium">{{ $study->doctor?->name ?: ($study->orderedBy?->name ?: '—') }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Source</dt><dd class="mt-0.5 font-medium">{{ \App\Models\RadiologyStudy::SOURCES[$study->source] ?? $study->source }}@if($study->admission) · {{ $study->admission->admission_number }} ({{ $study->admission->ward?->name }} Bed {{ $study->admission->bed?->bed_number }})@endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Slot</dt><dd class="mt-0.5 font-medium">{{ $study->scheduled_at ? $study->scheduled_at->format('d-m-Y g:i A').' — '.$study->scheduledEnd()->format('g:i A') : 'Not scheduled yet' }}@if($study->room) · {{ $study->room }}@endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Performed</dt><dd class="mt-0.5 font-medium">{{ $study->performed_at ? $study->performed_at->format('d-m-Y g:i A').' by '.($study->performer?->name ?: '—') : '—' }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">DICOM UID (PACS-ready)</dt><dd class="mt-0.5 break-all font-mono text-xs">{{ $study->dicom_uid }}</dd></div>
                    <div class="sm:col-span-2 lg:col-span-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Clinical Indication</dt><dd class="mt-0.5 font-medium">{{ $study->clinical_indication ?: '—' }}</dd></div>
                    @if($study->investigation->preparation_instructions)
                        <div class="sm:col-span-2 lg:col-span-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Preparation Instructions</dt><dd class="mt-0.5 font-medium">{{ $study->investigation->preparation_instructions }}</dd></div>
                    @endif
                </dl>

                @if($isRadStaff && in_array($study->status, ['requested', 'scheduled'], true))
                    <div class="mt-5 flex flex-wrap gap-2 border-t border-slate-100 pt-5 dark:border-navy-800">
                        @can('radiology.perform')
                            <form method="POST" action="{{ route('radiology.studies.perform', $study) }}">@csrf<button class="btn-teal"><x-icon name="scan" class="h-4 w-4" /> Mark Performed</button></form>
                        @endcan
                        @can('radiology.schedule')
                            <form method="POST" action="{{ route('radiology.studies.cancel', $study) }}" onsubmit="return confirm('Cancel this study?')">@csrf<button class="btn-ghost !text-red-600">Cancel Study</button></form>
                        @endcan
                    </div>
                @endif
            </div>

            {{-- Images --}}
            <div class="card p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-bold text-slate-900 dark:text-white">Scan Images</h2>
                    <span class="text-xs text-slate-400">Private storage — visible only after verification</span>
                </div><div class="teal-rule !mt-2"></div>

                @if($study->images->isNotEmpty())
                    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" x-data="{ open: null }">
                        @foreach($study->images as $image)
                            <div class="overflow-hidden rounded-2xl ring-1 ring-slate-100 dark:ring-navy-800">
                                @if($image->isPreviewable())
                                    <button type="button" @click="open = '{{ route('radiology.studies.images.show', [$study, $image]) }}'" class="block w-full">
                                        <img src="{{ route('radiology.studies.images.show', [$study, $image]) }}" alt="{{ $image->original_name }}" class="h-40 w-full bg-navy-950 object-contain">
                                    </button>
                                @else
                                    <div class="flex h-40 flex-col items-center justify-center gap-2 bg-navy-950 px-4 text-center">
                                        <x-icon name="scan" class="h-8 w-8 text-tealmed-400" />
                                        <p class="text-xs font-bold text-white">DICOM Image</p>
                                        <p class="text-[11px] text-slate-400">Download to view in a DICOM viewer / PACS</p>
                                    </div>
                                @endif
                                <div class="flex items-center gap-2 px-3 py-2.5">
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-xs font-bold">{{ $image->original_name }}</span>
                                        <span class="block text-[11px] text-slate-400">{{ $image->is_dicom ? 'DICOM' : 'Image' }} · {{ $image->humanSize() }} · {{ $image->uploader?->name }}</span>
                                    </span>
                                    <a href="{{ route('radiology.studies.images.show', [$study, $image, 'download' => 1]) }}" class="btn-ghost !px-2.5 !py-1.5 text-xs"><x-icon name="download" class="h-3.5 w-3.5" /></a>
                                    @if($isRadStaff && ! $study->isVerified())
                                        @can('radiology.perform')
                                            <form method="POST" action="{{ route('radiology.studies.images.destroy', [$study, $image]) }}" onsubmit="return confirm('Remove this image?')">@csrf @method('DELETE')<button class="btn-ghost !px-2.5 !py-1.5 text-xs !text-red-600"><x-icon name="trash-2" class="h-3.5 w-3.5" /></button></form>
                                        @endcan
                                    @endif
                                </div>
                            </div>
                        @endforeach

                        {{-- Full-size viewer --}}
                        <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-navy-950/90 p-4" @click="open = null">
                            <img :src="open" class="max-h-[88vh] max-w-full rounded-2xl object-contain" alt="Scan image full view">
                            <button class="absolute right-4 top-4 rounded-full bg-white/10 px-4 py-2 text-sm font-bold text-white">Close</button>
                        </div>
                    </div>
                @else
                    <p class="mt-4 text-sm text-slate-500">No images attached yet. The technician uploads JPG/PNG previews or DICOM (.dcm) files after performing the study.</p>
                @endif

                @if($isRadStaff && ! $study->isVerified())
                    @can('radiology.perform')
                        <form method="POST" action="{{ route('radiology.studies.images.store', $study) }}" enctype="multipart/form-data" class="mt-5 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-5 dark:border-navy-800">
                            @csrf
                            <input type="file" name="image" required accept=".jpg,.jpeg,.png,.dcm" class="hms-input w-auto flex-1 !py-2 text-xs">
                            <button class="btn-teal !py-2 text-xs"><x-icon name="upload" class="h-4 w-4" /> Upload Image</button>
                            <span class="w-full text-[11px] text-slate-400">JPG/PNG (preview) or DICOM .dcm (download) · max 50 MB · stored privately</span>
                        </form>
                    @endcan
                @endif
            </div>

            {{-- Report --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Radiology Report</h2><div class="teal-rule !mt-2"></div>

                @if($study->isVerified())
                    <div class="mt-4 space-y-4 text-sm">
                        <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Findings</p><p class="mt-1 whitespace-pre-line leading-relaxed">{{ $study->report->findings }}</p></div>
                        <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Impression</p><p class="mt-1 whitespace-pre-line font-semibold leading-relaxed">{{ $study->report->impression }}</p></div>
                        <p class="rounded-2xl bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-800 ring-1 ring-emerald-100 dark:bg-emerald-950/30 dark:text-emerald-300">Verified &amp; released by {{ $study->report->verifier?->name }} on {{ $study->report->verified_at->format('d-m-Y g:i A') }}. Reported by {{ $study->report->reporter?->name }}.</p>
                    </div>
                @elseif($isRadStaff)
                    @if($study->report?->sent_back_reason)
                        <p class="mt-4 rounded-2xl bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 ring-1 ring-amber-100 dark:bg-amber-950/30 dark:text-amber-300">Sent back: {{ $study->report->sent_back_reason }}</p>
                    @endif
                    @can('radiology.report')
                        @if(in_array($study->status, ['performed', 'report_writing'], true))
                            <form method="POST" action="{{ route('radiology.studies.report.save', $study) }}" class="mt-4 space-y-4">
                                @csrf
                                <div><label class="hms-label">Findings *</label><textarea name="findings" rows="5" required class="hms-input" placeholder="Detailed findings…">{{ old('findings', $study->report?->findings) }}</textarea></div>
                                <div><label class="hms-label">Impression *</label><textarea name="impression" rows="3" required class="hms-input" placeholder="Radiologist's impression / conclusion…">{{ old('impression', $study->report?->impression) }}</textarea></div>
                                <label class="flex items-start gap-2.5 rounded-2xl bg-red-50 px-4 py-3 ring-1 ring-red-100 dark:bg-red-950/30 dark:ring-red-900">
                                    <input type="checkbox" name="is_critical" value="1" @checked(old('is_critical', $study->report?->is_critical)) class="mt-0.5 h-4 w-4 rounded border-red-300 text-red-600">
                                    <span class="text-sm"><span class="font-bold text-red-700 dark:text-red-300">Critical finding</span><span class="block text-xs text-red-600/80 dark:text-red-300/70">Immediately notifies the ordering doctor (report content still releases only after verification).</span></span>
                                </label>
                                <div><label class="hms-label">Critical note (optional)</label><input name="critical_note" value="{{ old('critical_note', $study->report?->critical_note) }}" class="hms-input" placeholder="e.g. Large pneumothorax — urgent chest drain advised"></div>
                                <button class="btn-ghost"><x-icon name="save" class="h-4 w-4" /> Save Draft Report</button>
                            </form>
                        @else
                            <p class="mt-4 text-sm text-slate-500">Perform the study first — then the report can be written here.</p>
                        @endif
                    @else
                        <p class="mt-4 text-sm text-slate-500">The radiologist writes the report after the study is performed.{{ $study->report ? ' A draft exists — only the radiologist can edit or verify it.' : '' }}</p>
                    @endcan

                    @can('radiology.verify')
                        @if($study->status === 'report_writing')
                            <div class="mt-5 flex flex-wrap gap-2 border-t border-slate-100 pt-5 dark:border-navy-800">
                                <form method="POST" action="{{ route('radiology.studies.verify', $study) }}">@csrf<button class="btn-teal"><x-icon name="shield-check" class="h-4 w-4" /> Verify &amp; Release Report</button></form>
                                <form method="POST" action="{{ route('radiology.studies.sendBack', $study) }}" class="flex flex-wrap gap-2">
                                    @csrf
                                    <input name="reason" required class="hms-input w-auto !py-2 text-xs" placeholder="Reason for correction…">
                                    <button class="btn-ghost !py-2 text-xs">Send Back</button>
                                </form>
                            </div>
                        @endif
                    @endcan
                @endif
            </div>
        </div>

        {{-- Scheduling column --}}
        <div class="space-y-6">
            @if($isRadStaff && in_array($study->status, ['requested', 'scheduled'], true))
                @can('radiology.schedule')
                    <div class="card p-6">
                        <h2 class="font-bold text-slate-900 dark:text-white">{{ $study->status === 'scheduled' ? 'Reschedule Slot' : 'Schedule Slot' }}</h2><div class="teal-rule !mt-2"></div>
                        <form method="POST" action="{{ route('radiology.studies.schedule', $study) }}" class="mt-4 space-y-3">
                            @csrf
                            <div><label class="hms-label">Date &amp; time *</label><input type="datetime-local" name="scheduled_at" required value="{{ old('scheduled_at', $study->scheduled_at?->format('Y-m-d\TH:i')) }}" class="hms-input"></div>
                            <div><label class="hms-label">Room *</label><input name="room" required value="{{ old('room', $study->room ?: $study->investigation->default_room) }}" class="hms-input" placeholder="e.g. US-1, CT Room, X-Ray 2"></div>
                            <div><label class="hms-label">Duration (minutes)</label><input type="number" name="duration_minutes" min="5" max="480" value="{{ old('duration_minutes', $study->duration_minutes) }}" class="hms-input"></div>
                            <button class="btn-teal w-full"><x-icon name="calendar-clock" class="h-4 w-4" /> {{ $study->status === 'scheduled' ? 'Reschedule' : 'Book Slot' }}</button>
                            <p class="text-[11px] text-slate-400">One room, one study at a time — overlapping bookings are rejected by the system.</p>
                        </form>
                    </div>
                @endcan
            @endif

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Workflow</h2><div class="teal-rule !mt-2"></div>
                <ol class="mt-4 space-y-3 text-sm">
                    @foreach(['requested' => 'Requested', 'scheduled' => 'Scheduled', 'performed' => 'Performed', 'report_writing' => 'Report Writing', 'verified' => 'Verified & Released'] as $key => $label)
                        @php $order = ['requested', 'scheduled', 'performed', 'report_writing', 'verified']; $done = array_search($study->status, $order) >= array_search($key, $order) && $study->status !== 'cancelled'; @endphp
                        <li class="flex items-center gap-2.5">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[11px] font-bold {{ $done ? 'bg-tealmed-600 text-white' : 'bg-slate-100 text-slate-400 dark:bg-navy-800' }}">{{ $done ? '✓' : '·' }}</span>
                            <span class="{{ $done ? 'font-semibold text-slate-900 dark:text-white' : 'text-slate-400' }}">{{ $label }}</span>
                        </li>
                    @endforeach
                </ol>
                <a href="{{ route('patients.show', $study->patient) }}" class="btn-ghost mt-5 w-full !py-2 text-xs">Open Patient Record</a>
            </div>
        </div>
    </div>
</x-app-layout>
