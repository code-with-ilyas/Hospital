<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('lab.index') }}" class="hover:text-navy-900 dark:hover:text-white">Laboratory</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $order->order_number }}</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 4A · Laboratory</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Lab Order {{ $order->order_number }}</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ \App\Models\LabOrder::SOURCES[$order->source] ?? $order->source }} · Ordered {{ $order->ordered_at->format('d-m-Y g:i A') }}@if($order->priority === 'urgent') · <span class="font-bold text-red-600">URGENT</span>@endif · {{ $order->totalLabel() }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if($hasVerified)
                    <a href="{{ route('lab.orders.report', $order) }}" target="_blank" class="btn-teal"><x-icon name="printer" class="h-4 w-4" /> Print Verified Report</a>
                    <a href="{{ route('lab.orders.report.pdf', $order) }}" class="btn-ghost"><x-icon name="download" class="h-4 w-4" /> Report PDF</a>
                @endif
                <a href="{{ route('lab.index') }}" class="btn-ghost">Back to Lab</a>
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Patient / order summary --}}
        <div class="space-y-6">
            <div class="card overflow-hidden">
                <div class="bg-gradient-to-r from-navy-900 via-navy-800 to-tealmed-700 px-5 py-5 text-white">
                    <div class="flex items-center gap-3">
                        <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-white/15 text-lg font-extrabold ring-4 ring-white/20">{{ $order->patient->initials() }}</span>
                        <div class="min-w-0">
                            <p class="text-[11px] font-bold uppercase tracking-eyebrow text-tealmed-300">{{ $order->patient->mr_number }}</p>
                            <h2 class="truncate font-display text-xl font-semibold">{{ $order->patient->full_name }}</h2>
                            <p class="text-xs text-white/80">{{ $order->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$order->patient->gender] ?? $order->patient->gender }}@if($order->patient->blood_group) · Blood {{ $order->patient->blood_group }}@endif</p>
                        </div>
                    </div>
                </div>
                <div class="p-5">
                    @if($order->patient->allergies)
                        <p class="rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-800 ring-1 ring-red-200 dark:bg-red-950/30 dark:ring-red-900">ALLERGY: {{ $order->patient->allergies }}</p>
                    @endif
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Ordering Doctor</dt><dd class="text-right font-semibold">{{ $order->doctor?->name ?: '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Source</dt><dd class="font-semibold">{{ \App\Models\LabOrder::SOURCES[$order->source] ?? $order->source }}@if($order->admission) · {{ $order->admission->ward?->name }} Bed {{ $order->admission->bed?->bed_number }}@endif @if($order->opdVisit) · Token {{ $order->opdVisit->token }}@endif</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Order Status</dt><dd><span class="badge ring-1 {{ $order->statusBadgeClasses() }}">{{ $order->statusLabel() }}</span></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Total</dt><dd class="font-extrabold">{{ $order->totalLabel() }}</dd></div>
                        @if($order->notes)<div><dt class="text-slate-500">Notes</dt><dd class="mt-1 text-slate-600 dark:text-slate-300">{{ $order->notes }}</dd></div>@endif
                    </dl>
                    <a href="{{ route('patients.show', $order->patient) }}" class="btn-ghost mt-4 w-full justify-center">Patient Record</a>
                </div>
            </div>

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Verified-Only Rule</h2><div class="teal-rule !mt-2"></div>
                <p class="mt-3 text-sm text-slate-600 dark:text-slate-300">The technician enters results, but the report reaches the doctor and patient only after the <strong>Pathologist</strong> verifies it. Unverified values are hidden at query level — not just by hiding buttons.</p>
                @unless($isLabStaff)
                    <p class="mt-3 rounded-2xl bg-tealmed-50 px-4 py-3 text-sm font-medium text-tealmed-800 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:text-tealmed-300">You are seeing verified results only. Tests still in the lab will appear here after verification.</p>
                @endunless
            </div>
        </div>

        {{-- Items workflow --}}
        <div class="space-y-6 lg:col-span-2">
            @if(! $isLabStaff && $items->isEmpty())
                <div class="card p-10 text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="flask-conical" class="h-7 w-7" /></span>
                    <p class="mt-4 font-bold text-slate-900 dark:text-white">Report pending verification</p>
                    <p class="mt-1 text-sm text-slate-500">This order is with the laboratory. Results will appear here as soon as the Pathologist verifies them.</p>
                </div>
            @endif

            @foreach($items as $item)
                <div class="card p-6">
                    <div class="flex flex-wrap items-start gap-3">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="flask-conical" class="h-5 w-5" /></span>
                        <div class="min-w-0 flex-1">
                            <h2 class="font-bold text-slate-900 dark:text-white">{{ $item->test->name }} <span class="text-xs font-semibold text-slate-400">({{ $item->test->code }})</span></h2>
                            <p class="text-xs text-slate-500">{{ $item->test->sample_type ?: 'Sample' }} · {{ $item->priceLabel() }} · Turnaround {{ $item->test->turnaroundLabel() }}</p>
                        </div>
                        <span class="badge whitespace-nowrap ring-1 {{ $item->statusBadgeClasses() }}">{{ $item->statusLabel() }}</span>
                        @if($item->has_critical)<span class="badge bg-red-600 text-white ring-red-600">CRITICAL VALUE</span>@endif
                    </div>
                    <div class="teal-rule !mt-3"></div>

                    {{-- Workflow steps --}}
                    <div class="mt-4 grid gap-2 text-xs sm:grid-cols-4">
                        @foreach(['ordered' => 'Ordered', 'sample_collected' => 'Sample Collected', 'result_entered' => 'Result Entered', 'verified' => 'Verified'] as $step => $label)
                            @php
                                $orderOf = ['ordered' => 0, 'sample_collected' => 1, 'processing' => 1, 'result_entered' => 2, 'sent_back' => 2, 'verified' => 3];
                                $done = ($orderOf[$item->status] ?? 0) >= ($orderOf[$step] ?? 0);
                            @endphp
                            <div class="rounded-xl px-3 py-2 text-center font-semibold ring-1 {{ $done ? 'bg-tealmed-50 text-tealmed-700 ring-tealmed-100 dark:bg-tealmed-950/40 dark:text-tealmed-300 dark:ring-tealmed-900' : 'bg-slate-50 text-slate-400 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800' }}">{{ $done ? '✓ ' : '' }}{{ $label }}</div>
                        @endforeach
                    </div>

                    <dl class="mt-4 grid gap-2 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Sample ID</dt><dd class="font-semibold">{{ $item->sample_id ?: 'Not collected yet' }}</dd></div>
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Collected</dt><dd class="font-semibold">{{ $item->sample_collected_at ? $item->sample_collected_at->format('d-m-Y g:i A').' · '.$item->collector?->name : '—' }}</dd></div>
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Result Entered</dt><dd class="font-semibold">{{ $item->result_entered_at ? $item->result_entered_at->format('d-m-Y g:i A').' · '.$item->enteredBy?->name : '—' }}</dd></div>
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Verified</dt><dd class="font-semibold">{{ $item->verified_at ? $item->verified_at->format('d-m-Y g:i A').' · '.$item->verifier?->name : '—' }}</dd></div>
                    </dl>

                    @if($item->status === 'sent_back')
                        <p class="mt-3 rounded-2xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-800 ring-1 ring-red-100 dark:bg-red-950/30 dark:text-red-300">Sent back for correction: {{ $item->sent_back_reason }}</p>
                    @endif

                    {{-- Results (lab staff always; doctors only when verified — $items already filtered) --}}
                    @if($item->results->isNotEmpty() && ($isLabStaff || $item->isVerified()))
                        <div class="mt-5 overflow-x-auto">
                            <table class="hms-table">
                                <thead><tr><th>Test</th><th>Result</th><th>Reference Range</th><th>Flag</th></tr></thead>
                                <tbody>
                                    @foreach($item->results as $result)
                                        <tr>
                                            <td class="font-semibold">{{ $result->parameter_name }}</td>
                                            <td class="whitespace-nowrap font-bold {{ $result->isAbnormal() ? 'text-red-600' : 'text-emerald-700 dark:text-emerald-400' }}">{{ $result->value }}{{ $result->unit ? ' '.$result->unit : '' }}</td>
                                            <td>{{ $result->referenceLabel() }}</td>
                                            <td><span class="badge ring-1 {{ $result->flagBadgeClasses() }}">{{ $result->flag === 'high' ? '▲ ' : ($result->flag === 'low' ? '▼ ' : '') }}{{ $result->flagLabel() }}</span></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="mt-2 text-xs text-slate-400">Abnormal values are highlighted automatically against the reference range for this patient's age and gender.</p>
                    @endif

                    {{-- Actions --}}
                    @if($isLabStaff)
                        <div class="mt-5 flex flex-wrap gap-2">
                            @if($item->status === 'ordered')
                                @can('lab.collect')
                                    <form method="POST" action="{{ route('lab.items.collect', [$order, $item]) }}">@csrf<button class="btn-primary"><x-icon name="droplet" class="h-4 w-4" /> Collect Sample</button></form>
                                @endcan
                            @endif
                            @if($item->sample_id)
                                @can('lab.collect')<a href="{{ route('lab.items.label', $item) }}" target="_blank" class="btn-ghost"><x-icon name="printer" class="h-4 w-4" /> Sample Label</a>@endcan
                            @endif
                            @if($item->status === 'sample_collected')
                                @can('lab.collect')
                                    <form method="POST" action="{{ route('lab.items.process', [$order, $item]) }}">@csrf<button class="btn-ghost">Start Processing</button></form>
                                @endcan
                            @endif
                            @if($item->isVerified())
                                <a href="{{ route('lab.orders.report', $order) }}" target="_blank" class="btn-teal"><x-icon name="printer" class="h-4 w-4" /> Print Report</a>
                                <span class="badge self-center bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100">Verified results are locked</span>
                            @endif
                        </div>

                        {{-- Result entry --}}
                        @if(in_array($item->status, ['sample_collected', 'processing', 'result_entered', 'sent_back'], true))
                            @can('lab.results')
                                <form method="POST" action="{{ route('lab.items.results', [$order, $item]) }}" class="mt-5 border-t border-slate-100 pt-5 dark:border-navy-800">
                                    @csrf
                                    <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">Result Entry — {{ $item->test->name }}</h3>
                                    <p class="mt-1 text-xs text-slate-500">Sample {{ $item->sample_id }} · collected {{ $item->sample_collected_at?->format('d-m-Y g:i A') }} · entered by {{ auth()->user()->name }}</p>
                                    <div class="mt-3 space-y-2">
                                        @forelse($item->test->parameters as $parameter)
                                            @php
                                                $range = $parameter->referenceRangeFor($order->patient);
                                                $existing = $item->results->firstWhere('lab_test_parameter_id', $parameter->id);
                                            @endphp
                                            <div class="grid items-center gap-2 rounded-2xl bg-slate-50 px-3.5 py-2.5 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800 sm:grid-cols-4">
                                                <label class="text-sm font-semibold">{{ $parameter->name }}</label>
                                                <input name="results[{{ $parameter->id }}]" value="{{ old('results.'.$parameter->id, $existing?->value) }}" class="hms-input !py-2" placeholder="{{ $parameter->is_numeric ? 'Value' : 'Result text' }}">
                                                <span class="text-xs text-slate-500">{{ $parameter->unit }} · Ref: {{ $range?->rangeLabel() ?? '—' }}</span>
                                                <span>@if($existing)<span class="badge ring-1 {{ $existing->flagBadgeClasses() }}">{{ $existing->flagLabel() }}</span>@endif</span>
                                            </div>
                                        @empty
                                            <input name="results[result]" value="{{ old('results.result', $item->results->first()?->value) }}" class="hms-input" placeholder="Result (this test has no parameters)">
                                        @endforelse
                                    </div>
                                    <button class="btn-teal mt-4"><x-icon name="check" class="h-4 w-4" /> Save Results — Send for Verification</button>
                                </form>
                            @endcan
                        @endif

                        {{-- Verification (Pathologist only) --}}
                        @if($item->status === 'result_entered')
                            <div class="mt-5 rounded-3xl bg-navy-50 p-5 ring-1 ring-navy-100 dark:bg-navy-800/60 dark:ring-navy-700">
                                <h3 class="font-bold text-slate-900 dark:text-white">Verification — Verified-Only Rule</h3>
                                <p class="mt-1 text-sm text-slate-500">The technician entered these results. They reach the doctor and patient only after verification.</p>
                                <dl class="mt-3 space-y-1.5 text-sm">
                                    <div class="flex justify-between"><dt class="text-slate-500">Result entered by</dt><dd class="font-semibold">{{ $item->enteredBy?->name }} · {{ $item->result_entered_at?->format('g:i A') }}</dd></div>
                                    <div class="flex justify-between"><dt class="text-slate-500">Visible to doctor</dt><dd class="font-semibold text-amber-600">After verification</dd></div>
                                </dl>
                                @can('lab.verify')
                                    <div class="mt-4 space-y-2">
                                        <form method="POST" action="{{ route('lab.items.verify', [$order, $item]) }}">@csrf<button class="btn-teal w-full justify-center"><x-icon name="check" class="h-4 w-4" /> Verify &amp; Release Report</button></form>
                                        <form method="POST" action="{{ route('lab.items.sendBack', [$order, $item]) }}" class="flex flex-wrap gap-2">
                                            @csrf
                                            <input name="reason" required class="hms-input min-w-[200px] flex-1" placeholder="Correction reason (required)">
                                            <button class="btn-ghost">↩ Send Back for Correction</button>
                                        </form>
                                    </div>
                                @else
                                    <p class="mt-3 rounded-2xl bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-800 ring-1 ring-amber-100 dark:bg-amber-950/30 dark:text-amber-300">Awaiting Pathologist verification. Technicians cannot verify their own results.</p>
                                @endcan
                            </div>
                        @endif
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
