{{-- Phase 3B nursing care sections on the IPD Detail page --}}
<div class="flex flex-wrap gap-2">
    <a href="#vitals" class="btn-ghost !px-3 !py-1.5 text-xs">Vitals</a>
    <a href="#nursing-notes" class="btn-ghost !px-3 !py-1.5 text-xs">Nursing Notes</a>
    <a href="#orders" class="btn-ghost !px-3 !py-1.5 text-xs">Orders</a>
    <a href="#mar" class="btn-ghost !px-3 !py-1.5 text-xs">MAR</a>
    <a href="#intake-output" class="btn-ghost !px-3 !py-1.5 text-xs">Intake / Output</a>
    <a href="#rounds" class="btn-ghost !px-3 !py-1.5 text-xs">Doctor Rounds</a>
    <a href="#handover" class="btn-ghost !px-3 !py-1.5 text-xs">Handover</a>
    @if($vitalsOverdue)<span class="badge bg-amber-500 text-white ring-amber-500">Vitals overdue — record now</span>@endif
</div>

{{-- Vitals --}}
<div class="card p-6" id="vitals">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-bold text-slate-900 dark:text-white">Nursing Vitals</h2>
        @if($vitalsOverdue)<span class="badge bg-amber-500 text-white ring-amber-500">No vitals in last 4 hours</span>@endif
    </div>
    <div class="teal-rule !mt-2"></div>

    @if($admission->vitals->isNotEmpty())
        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[640px] text-left text-sm">
                <thead><tr class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-400 dark:border-navy-700">
                    <th class="py-2 pr-3">Date / Time</th><th class="py-2 pr-3">BP</th><th class="py-2 pr-3">Temp °F</th><th class="py-2 pr-3">Pulse</th><th class="py-2 pr-3">SpO₂</th><th class="py-2 pr-3">Resp.</th><th class="py-2 pr-3">Sugar</th><th class="py-2 pr-3">Pain</th><th class="py-2">Recorded By</th>
                </tr></thead>
                <tbody>
                    @foreach($admission->vitals->reverse() as $v)
                        <tr class="border-b border-slate-100 dark:border-navy-800">
                            <td class="py-2 pr-3 whitespace-nowrap">{{ $v->recorded_at->format('d-m-Y') }}<span class="block text-xs text-slate-400">{{ $v->recorded_at->format('g:i A') }}</span></td>
                            <td class="py-2 pr-3 font-semibold {{ $v->isAbnormal('bp_systolic') || $v->isAbnormal('bp_diastolic') ? 'text-orange-600' : 'text-emerald-600' }}">{{ $v->bpLabel() ?: '—' }}</td>
                            <td class="py-2 pr-3 font-semibold {{ $v->isAbnormal('temperature_f') ? 'text-orange-600' : 'text-emerald-600' }}">{{ $v->temperature_f ?: '—' }}</td>
                            <td class="py-2 pr-3 font-semibold {{ $v->isAbnormal('pulse') ? 'text-orange-600' : 'text-emerald-600' }}">{{ $v->pulse ?: '—' }}</td>
                            <td class="py-2 pr-3 font-semibold {{ $v->isAbnormal('spo2') ? 'text-orange-600' : 'text-emerald-600' }}">{{ $v->spo2 ? $v->spo2.'%' : '—' }}</td>
                            <td class="py-2 pr-3 font-semibold {{ $v->isAbnormal('respiratory_rate') ? 'text-orange-600' : 'text-emerald-600' }}">{{ $v->respiratory_rate ?: '—' }}</td>
                            <td class="py-2 pr-3 font-semibold {{ $v->isAbnormal('blood_sugar') ? 'text-orange-600' : 'text-emerald-600' }}">{{ $v->blood_sugar ?: '—' }}</td>
                            <td class="py-2 pr-3 font-semibold {{ $v->isAbnormal('pain_score') ? 'text-orange-600' : 'text-emerald-600' }}">{{ $v->pain_score !== null ? $v->pain_score.'/10' : '—' }}</td>
                            <td class="py-2 text-slate-500">{{ $v->recorder?->name ?: '—' }}@if($v->notes)<span class="block text-xs text-slate-400">{{ $v->notes }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-2 text-xs text-slate-400">Orange = outside normal range. Readings cannot be edited — a correction is saved as a new reading.</p>

        <div class="mt-5">
            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">Temperature &amp; Pulse Trend</h3>
            <div class="relative mt-2 h-56"><canvas data-chart-config='{!! $vitalsChart !!}'></canvas></div>
        </div>
    @else
        <p class="mt-4 text-sm text-slate-500">No vitals recorded yet for this admission.</p>
    @endif

    @if($admission->isActive())
        @can('nursing.record')
        <form method="POST" action="{{ route('nursing.vitals.store', $admission) }}" class="mt-6 border-t border-slate-100 pt-5 dark:border-navy-800">
            @csrf
            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">Record Vitals</h3>
            <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div><label class="hms-label">BP Systolic</label><input name="bp_systolic" type="number" class="hms-input" placeholder="120"></div>
                <div><label class="hms-label">BP Diastolic</label><input name="bp_diastolic" type="number" class="hms-input" placeholder="80"></div>
                <div><label class="hms-label">Temp °F</label><input name="temperature_f" type="number" step="0.1" class="hms-input" placeholder="98.6"></div>
                <div><label class="hms-label">Pulse /min</label><input name="pulse" type="number" class="hms-input" placeholder="72"></div>
                <div><label class="hms-label">SpO₂ %</label><input name="spo2" type="number" class="hms-input" placeholder="98"></div>
                <div><label class="hms-label">Resp. Rate</label><input name="respiratory_rate" type="number" class="hms-input" placeholder="16"></div>
                <div><label class="hms-label">Weight kg</label><input name="weight_kg" type="number" step="0.1" class="hms-input" placeholder="70"></div>
                <div><label class="hms-label">Pain 0–10</label><input name="pain_score" type="number" min="0" max="10" class="hms-input" placeholder="0"></div>
                <div><label class="hms-label">Blood Sugar (optional)</label><input name="blood_sugar" type="number" class="hms-input" placeholder="mg/dL"></div>
                <div><label class="hms-label">Time (optional)</label><input name="recorded_at" type="datetime-local" class="hms-input"></div>
                <div class="col-span-2"><label class="hms-label">Note (optional)</label><input name="notes" class="hms-input" placeholder="e.g. after medicine"></div>
            </div>
            <button class="btn-teal mt-4"><x-icon name="heart-pulse" class="h-4 w-4" /> Save Vitals</button>
        </form>
        @endcan
    @endif
</div>

{{-- Nursing notes --}}
<div class="card p-6" id="nursing-notes">
    <h2 class="font-bold text-slate-900 dark:text-white">Nursing Notes</h2><div class="teal-rule !mt-2"></div>
    <div class="mt-5 space-y-4">
        @forelse($admission->nursingNotes as $note)
            <div class="flex gap-3">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-tealmed-50 text-xs font-extrabold text-tealmed-700 ring-1 ring-tealmed-100 dark:bg-tealmed-950/40 dark:text-tealmed-300 dark:ring-tealmed-900">{{ $note->recorder ? collect(explode(' ', $note->recorder->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('') : '—' }}</span>
                <div class="min-w-0 flex-1 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                    <p class="flex flex-wrap items-center gap-2 text-xs"><span class="font-bold text-slate-800 dark:text-slate-100">{{ $note->recorder?->name ?: '—' }}</span><span class="badge bg-tealmed-50 text-tealmed-700 ring-tealmed-100 dark:bg-tealmed-950/40 dark:text-tealmed-300 dark:ring-tealmed-900">{{ \App\Models\NursingNote::SHIFTS[$note->shift] ?? $note->shift }}</span><span class="text-slate-400">{{ $note->recorded_at->format('d-m-Y') }} · {{ $note->recorded_at->format('g:i A') }}</span></p>
                    <p class="mt-1 whitespace-pre-line text-sm text-slate-700 dark:text-slate-200">{{ $note->note }}</p>
                </div>
            </div>
        @empty
            <p class="text-sm text-slate-500">No nursing notes yet.</p>
        @endforelse
    </div>
    @if($admission->isActive())
        @can('nursing.record')
        <form method="POST" action="{{ route('nursing.notes.store', $admission) }}" class="mt-5 border-t border-slate-100 pt-5 dark:border-navy-800">
            @csrf
            <div class="grid gap-3 sm:grid-cols-4">
                <div><label class="hms-label">Shift</label><select name="shift" class="hms-input">@foreach(\App\Models\NursingNote::SHIFTS as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                <div class="sm:col-span-3"><label class="hms-label">Note</label><textarea name="note" rows="2" required class="hms-input" placeholder="e.g. Patient slept well, dressing changed, IV fluids running…"></textarea></div>
            </div>
            <button class="btn-teal mt-3">Add Nursing Note</button>
        </form>
        @endcan
    @endif
</div>

{{-- Doctor orders --}}
<div class="card p-6" id="orders">
    <h2 class="font-bold text-slate-900 dark:text-white">Doctor Orders</h2><div class="teal-rule !mt-2"></div>
    <p class="mt-2 text-xs text-slate-400">Each order creates scheduled MAR doses below and joins the pharmacy dispensing queue. Pharmacy dispenses FEFO stock to the ward.</p>
    <div class="mt-4 space-y-3">
        @forelse($admission->orders as $order)
            <div class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="font-bold text-slate-900 dark:text-white">{{ $order->medicine }} <span class="font-semibold text-slate-600 dark:text-slate-300">{{ $order->dose }}</span></p>
                    <span class="badge bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700">{{ $order->frequencyLabel() }}</span>
                    <span class="badge {{ $order->status === 'active' ? 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900' : 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-navy-800 dark:text-slate-400 dark:ring-navy-700' }}">{{ $order->statusLabel() }}</span>
                    <span class="badge ring-1 {{ ($order->dispense_status ?? 'pending') === 'dispensed' ? 'bg-emerald-50 text-emerald-700 ring-emerald-100' : (($order->dispense_status ?? 'pending') === 'partial' ? 'bg-amber-50 text-amber-700 ring-amber-100' : 'bg-slate-100 text-slate-500 ring-slate-200') }}">Pharmacy: {{ ucfirst($order->dispense_status ?? 'pending') }}@if(($order->dispense_status ?? 'pending') === 'partial') ({{ $order->dispensed_quantity }}/{{ $order->prescribedQuantity() }})@endif</span>
                    @if($order->status === 'active' && $admission->isActive())
                        @can('orders.update')
                            <form method="POST" action="{{ route('orders.stop', $order) }}" class="ml-auto" onsubmit="return confirm('Stop this order? Future scheduled doses will be removed.')">@csrf<button class="text-xs font-semibold text-red-600 hover:underline">Stop order</button></form>
                        @endcan
                    @endif
                </div>
                <p class="mt-1 text-xs text-slate-500">Ordered by {{ $order->doctor?->name ?: ($order->orderedBy?->name ?: '—') }} · {{ $order->start_at->format('d-m-Y') }} {{ $order->start_at->format('g:i A') }}@if($order->instructions) · {{ $order->instructions }}@endif</p>
            </div>
        @empty
            <p class="text-sm text-slate-500">No medication orders yet.</p>
        @endforelse
    </div>
    @if($admission->isActive())
        @can('orders.create')
        <form method="POST" action="{{ route('orders.store', $admission) }}" class="mt-5 border-t border-slate-100 pt-5 dark:border-navy-800">
            @csrf
            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">New Order</h3>
            @if($admission->patient->allergies)<p class="mt-2 rounded-2xl bg-red-50 px-4 py-2.5 text-sm font-semibold text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">ALLERGY: {{ $admission->patient->allergies }} — do not order this medicine.</p>@endif
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <div><label class="hms-label">Medicine *</label><input name="medicine" required list="ipd-medicine-names" class="hms-input" placeholder="e.g. Paracetamol"></div>
                <div><label class="hms-label">Dose *</label><input name="dose" required class="hms-input" placeholder="e.g. 500mg, 1 tab"></div>
                <div><label class="hms-label">Frequency *</label><select name="frequency" required class="hms-input">@foreach(\App\Models\DoctorOrder::FREQUENCIES as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                <div><label class="hms-label">Qty for pharmacy (blank = per dose)</label><input name="quantity" type="number" min="1" class="hms-input" placeholder="Auto"></div>
                <div class="sm:col-span-2"><label class="hms-label">Instructions</label><input name="instructions" class="hms-input" placeholder="e.g. after food"></div>
            </div>
            <datalist id="ipd-medicine-names">@foreach($medicineNames ?? [] as $name)<option value="{{ $name }}">@endforeach</datalist>
            <button class="btn-teal mt-4">Save Order + Schedule Doses</button>
        </form>
        @endcan
    @endif
</div>

{{-- MAR --}}
<div class="card p-6" id="mar">
    <h2 class="font-bold text-slate-900 dark:text-white">Medication Administration Record (MAR)</h2><div class="teal-rule !mt-2"></div>
    @if($admission->administrations->isNotEmpty())
        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[640px] text-left text-sm">
                <thead><tr class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-400 dark:border-navy-700">
                    <th class="py-2 pr-3">Scheduled</th><th class="py-2 pr-3">Medicine</th><th class="py-2 pr-3">Status</th><th class="py-2 pr-3">Given At / By</th><th class="py-2">Action</th>
                </tr></thead>
                <tbody>
                    @foreach($admission->administrations as $dose)
                        <tr class="border-b border-slate-100 dark:border-navy-800">
                            <td class="py-2 pr-3 whitespace-nowrap">{{ $dose->scheduled_at->format('d-m-Y') }}<span class="block text-xs text-slate-400">{{ $dose->scheduled_at->format('g:i A') }}</span></td>
                            <td class="py-2 pr-3"><span class="font-semibold text-slate-800 dark:text-slate-100">{{ $dose->order->medicine }} {{ $dose->order->dose }}</span><span class="block text-xs text-slate-400">{{ $dose->order->frequencyLabel() }}@if($dose->order->instructions) · {{ $dose->order->instructions }}@endif</span></td>
                            <td class="py-2 pr-3"><span class="badge {{ $dose->statusBadgeClasses() }}">{{ $dose->statusLabel() }}</span></td>
                            <td class="py-2 pr-3 text-slate-500">@if($dose->given_at){{ $dose->given_at->format('g:i A') }} · {{ $dose->administeredBy?->name }}@elseif($dose->status === 'missed'){{ $dose->administeredBy?->name }}@if($dose->notes)<span class="block text-xs">{{ $dose->notes }}</span>@endif @else — @endif</td>
                            <td class="py-2">
                                @if($dose->status === 'scheduled' && $admission->isActive())
                                    @can('nursing.record')
                                    <div class="flex flex-wrap gap-1.5">
                                        <form method="POST" action="{{ route('nursing.mar.mark', $dose) }}">@csrf<input type="hidden" name="status" value="given"><button class="rounded-full bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-emerald-500">Given</button></form>
                                        <form method="POST" action="{{ route('nursing.mar.mark', $dose) }}">@csrf<input type="hidden" name="status" value="missed"><button class="rounded-full bg-white px-3 py-1.5 text-xs font-bold text-red-600 ring-1 ring-red-200 transition hover:bg-red-50 dark:bg-navy-900 dark:ring-red-900">Missed</button></form>
                                    </div>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-2 text-xs text-slate-400">Every Given / Missed mark is written to the Audit Log with the nurse and time.</p>
    @else
        <p class="mt-4 text-sm text-slate-500">No scheduled doses yet — doses appear here when a doctor order is saved.</p>
    @endif
</div>

{{-- Intake / Output --}}
<div class="card p-6" id="intake-output">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-bold text-slate-900 dark:text-white">Intake / Output Chart</h2>
        <span class="text-xs font-semibold text-slate-500">Today: Intake {{ number_format($ioTotals['intake']) }} ml · Output {{ number_format($ioTotals['output']) }} ml · Balance {{ number_format($ioTotals['intake'] - $ioTotals['output']) }} ml</span>
    </div>
    <div class="teal-rule !mt-2"></div>
    @if($admission->intakeOutputs->isNotEmpty())
        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[560px] text-left text-sm">
                <thead><tr class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-400 dark:border-navy-700"><th class="py-2 pr-3">Date / Time</th><th class="py-2 pr-3">Type</th><th class="py-2 pr-3">Item</th><th class="py-2 pr-3">Volume</th><th class="py-2">By</th></tr></thead>
                <tbody>
                    @foreach($admission->intakeOutputs as $io)
                        <tr class="border-b border-slate-100 dark:border-navy-800">
                            <td class="py-2 pr-3 whitespace-nowrap">{{ $io->recorded_at->format('d-m-Y') }}<span class="block text-xs text-slate-400">{{ $io->recorded_at->format('g:i A') }}</span></td>
                            <td class="py-2 pr-3"><span class="badge {{ $io->type === 'intake' ? 'bg-tealmed-50 text-tealmed-700 ring-tealmed-100 dark:bg-tealmed-950/40 dark:text-tealmed-300 dark:ring-tealmed-900' : 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900' }}">{{ ucfirst($io->type) }}</span></td>
                            <td class="py-2 pr-3 font-medium">{{ $io->item }}</td>
                            <td class="py-2 pr-3 font-semibold">{{ number_format($io->volume_ml) }} ml</td>
                            <td class="py-2 text-slate-500">{{ $io->recorder?->name ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="mt-4 text-sm text-slate-500">No intake/output entries yet.</p>
    @endif
    @if($admission->isActive())
        @can('nursing.record')
        <form method="POST" action="{{ route('nursing.intakeOutput.store', $admission) }}" class="mt-5 border-t border-slate-100 pt-5 dark:border-navy-800">
            @csrf
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div><label class="hms-label">Type</label><select name="type" class="hms-input"><option value="intake">Intake</option><option value="output">Output</option></select></div>
                <div><label class="hms-label">Item</label><input name="item" required class="hms-input" placeholder="e.g. IV fluids, Urine"></div>
                <div><label class="hms-label">Volume (ml)</label><input name="volume_ml" type="number" min="1" required class="hms-input" placeholder="500"></div>
                <div><label class="hms-label">Time (optional)</label><input name="recorded_at" type="datetime-local" class="hms-input"></div>
            </div>
            <button class="btn-teal mt-4">Add Entry</button>
        </form>
        @endcan
    @endif
</div>

{{-- Doctor rounds --}}
<div class="card p-6" id="rounds">
    <h2 class="font-bold text-slate-900 dark:text-white">Doctor Rounds Notes</h2><div class="teal-rule !mt-2"></div>
    <div class="mt-5 space-y-4">
        @forelse($admission->progressNotes as $note)
            <div class="flex gap-3">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-navy-900 text-xs font-extrabold text-white ring-1 ring-navy-900 dark:bg-white dark:text-navy-900">{{ $note->recorder ? collect(explode(' ', $note->recorder->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('') : 'Dr' }}</span>
                <div class="min-w-0 flex-1 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                    <p class="flex flex-wrap items-center gap-2 text-xs"><span class="font-bold text-slate-800 dark:text-slate-100">{{ $note->doctor?->name ?: ($note->recorder?->name ?: '—') }}</span><span class="text-slate-400">{{ $note->recorded_at->format('d-m-Y') }} · {{ $note->recorded_at->format('g:i A') }}</span></p>
                    <p class="mt-1 whitespace-pre-line text-sm text-slate-700 dark:text-slate-200">{{ $note->note }}</p>
                </div>
            </div>
        @empty
            <p class="text-sm text-slate-500">No rounds notes yet.</p>
        @endforelse
    </div>
    @if($admission->isActive())
        @can('orders.create')
        <form method="POST" action="{{ route('orders.progressNotes.store', $admission) }}" class="mt-5 border-t border-slate-100 pt-5 dark:border-navy-800">
            @csrf
            <label class="hms-label">Add rounds note</label>
            <textarea name="note" rows="3" required class="hms-input" placeholder="e.g. Seen on morning round — breathing improved, continue antibiotics, repeat CBC tomorrow…"></textarea>
            <button class="btn-teal mt-3">Save Rounds Note</button>
        </form>
        @endcan
    @endif
</div>

{{-- Shift handover --}}
<div class="card p-6" id="handover">
    <h2 class="font-bold text-slate-900 dark:text-white">Shift Handover Notes</h2><div class="teal-rule !mt-2"></div>
    <div class="mt-4 space-y-3">
        @forelse($admission->handovers as $h)
            <div class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                <p class="text-xs"><span class="font-bold text-slate-800 dark:text-slate-100">{{ $h->recorder?->name ?: '—' }}</span> <span class="badge bg-navy-50 text-navy-600 ring-navy-100 dark:bg-navy-800 dark:text-slate-300 dark:ring-navy-700">{{ \App\Models\NursingNote::SHIFTS[$h->shift] ?? $h->shift }}</span> <span class="text-slate-400">{{ $h->recorded_at->format('d-m-Y') }} {{ $h->recorded_at->format('g:i A') }}</span></p>
                <p class="mt-1 whitespace-pre-line text-sm text-slate-700 dark:text-slate-200">{{ $h->note }}</p>
            </div>
        @empty
            <p class="text-sm text-slate-500">No handover notes for this patient yet.</p>
        @endforelse
    </div>
    @if($admission->isActive())
        @can('nursing.record')
        <form method="POST" action="{{ route('nursing.admissionHandover.store', $admission) }}" class="mt-5 border-t border-slate-100 pt-5 dark:border-navy-800">
            @csrf
            <div class="grid gap-3 sm:grid-cols-4">
                <div><label class="hms-label">Shift</label><select name="shift" class="hms-input">@foreach(\App\Models\NursingNote::SHIFTS as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                <div class="sm:col-span-3"><label class="hms-label">Handover note</label><textarea name="note" rows="2" required class="hms-input" placeholder="e.g. Night shift: check temperature at 2 AM, IV finishes ~4 AM…"></textarea></div>
            </div>
            <button class="btn-teal mt-3">Save Handover</button>
        </form>
        @endcan
    @endif
</div>
