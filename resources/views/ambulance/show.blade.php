<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('ambulance.index') }}" class="hover:text-navy-900 dark:hover:text-white">Ambulance</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $trip->trip_number }}</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 6A · Ambulance Trip</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $trip->trip_number }}</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $trip->sourceLabel() }} · Pickup: {{ $trip->pickup_location }}@if($trip->condition) · {{ $trip->condition }}@endif</p>
            </div>
            <span class="badge {{ $trip->statusBadgeClasses() }} !px-4 !py-2 text-sm">{{ $trip->statusLabel() }}</span>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    {{-- Lifecycle timeline --}}
    <div class="card p-6">
        <h2 class="font-bold text-slate-900 dark:text-white">Trip Timeline</h2><div class="teal-rule !mt-2"></div>
        <div class="mt-4 grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
            @foreach([
                ['Call', $trip->call_at],
                ['Dispatched', $trip->dispatched_at],
                ['En Route', $trip->en_route_at],
                ['Picked Up', $trip->pickup_at],
                ['Hospital Arrival', $trip->arrival_at],
                ['Completed', $trip->completed_at],
            ] as [$label, $time])
                <div class="rounded-2xl px-3 py-3 text-center ring-1 {{ $time ? 'bg-tealmed-50 ring-tealmed-100 dark:bg-tealmed-950/30 dark:ring-tealmed-900' : 'bg-slate-50 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700' }}">
                    <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">{{ $label }}</p>
                    <p class="mt-1 text-sm font-semibold {{ $time ? 'text-tealmed-700 dark:text-tealmed-300' : 'text-slate-400' }}">{{ $time ? $time->format('d-m-Y H:i') : '—' }}</p>
                </div>
            @endforeach
        </div>
        @if($trip->responseMinutes() !== null)
            <p class="mt-3 text-sm text-slate-500">Response time (call → pickup): <strong class="text-navy-900 dark:text-white">{{ $trip->responseMinutes() }} minutes</strong></p>
        @endif
        @if($trip->status === 'cancelled')
            <p class="mt-3 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">Cancelled {{ $trip->cancelled_at?->format('d-m-Y H:i') }} — {{ $trip->cancel_reason }}</p>
        @endif

        {{-- Actions --}}
        <div class="mt-5 flex flex-wrap gap-3">
            @if($trip->status === 'requested')
                @can('ambulance.dispatch')
                <form method="POST" action="{{ route('ambulance.trips.dispatch', $trip) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <select name="ambulance_id" required class="hms-input"><option value="">Select ambulance</option>@foreach($fleet as $a)<option value="{{ $a->id }}" @disabled(! $a->isDispatchable())>{{ $a->code }} · {{ $a->plate_number }} — {{ $a->statusLabel() }}</option>@endforeach</select>
                    <select name="driver_employee_id" class="hms-input"><option value="">Usual driver</option>@foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}</option>@endforeach</select>
                    <button class="btn-teal">Dispatch Now</button>
                </form>
                @endcan
            @elseif(! $trip->isFinal())
                @can('ambulance.trip.update')
                <form method="POST" action="{{ route('ambulance.trips.progress', $trip) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <input type="hidden" name="to" value="{{ $trip->nextStatus() }}">
                    @if($trip->nextStatus() === 'completed')
                        <div><label class="mb-1 block text-xs font-bold text-slate-500">Distance (km)</label><input type="number" step="0.01" min="0" name="distance_km" value="{{ $trip->distance_km }}" class="hms-input w-32"></div>
                    @endif
                    <div><label class="mb-1 block text-xs font-bold text-slate-500">Time (leave empty = now)</label><input type="datetime-local" name="at" class="hms-input"></div>
                    <button class="btn-teal">Mark {{ \App\Models\AmbulanceTrip::STATUSES[$trip->nextStatus()] }}</button>
                </form>
                @endcan
            @endif

            @if(! $trip->isFinal())
                @canany(['ambulance.dispatch', 'ambulance.trip.update'])
                <details>
                    <summary class="btn-ghost cursor-pointer list-none">Cancel Trip</summary>
                    <form method="POST" action="{{ route('ambulance.trips.cancel', $trip) }}" class="mt-2 flex flex-wrap gap-2">
                        @csrf
                        <input name="cancel_reason" required placeholder="Reason (required) — e.g. Caller cancelled" class="hms-input min-w-[260px]">
                        <button class="btn-ghost !text-red-600">Confirm Cancel</button>
                    </form>
                </details>
                @endcanany
            @endif
        </div>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Trip Details</h2><div class="teal-rule !mt-2"></div>
            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Ambulance</dt><dd class="font-semibold">{{ $trip->ambulance ? $trip->ambulance->code.' · '.$trip->ambulance->plate_number.' ('.$trip->ambulance->typeLabel().')' : 'Not dispatched yet' }}</dd></div>
                <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Driver</dt><dd class="font-semibold">{{ $trip->driver?->name ?? '—' }}</dd></div>
                <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Paramedic</dt><dd class="font-semibold">{{ $trip->paramedic?->name ?? '—' }}</dd></div>
                <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Caller</dt><dd class="font-semibold">{{ $trip->caller_name ?: '—' }} {{ $trip->caller_phone ? '· '.$trip->caller_phone : '' }}</dd></div>
                <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Pickup</dt><dd class="font-semibold">{{ $trip->pickup_location }}</dd></div>
                <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Destination</dt><dd class="font-semibold">{{ $trip->destination ?: 'Hospital' }}</dd></div>
                <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Condition</dt><dd class="font-semibold">{{ $trip->condition ?: '—' }}</dd></div>
                <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Recorded by</dt><dd class="font-semibold">{{ $trip->creator?->name ?? '—' }}</dd></div>
            </dl>

            <div class="mt-5 rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                <p class="text-xs font-bold uppercase tracking-widest text-slate-500">Patient</p>
                @if($trip->patient)
                    <p class="mt-1 font-semibold text-navy-900 dark:text-white">{{ $trip->patient->full_name }} <span class="text-sm font-normal text-slate-500">{{ $trip->patient->mr_number }} · {{ $trip->patient->phone }}</span></p>
                    <a href="{{ route('ambulance.index', ['patient_id' => $trip->patient_id]) }}" class="mt-1 inline-block text-sm font-semibold text-tealmed-600">View this patient's trip history</a>
                @else
                    <p class="mt-1 text-sm text-slate-500">No patient linked yet — the charge stays pending until the patient is registered and linked.</p>
                    @canany(['ambulance.dispatch', 'ambulance.trip.update'])
                    <form method="POST" action="{{ route('ambulance.trips.attachPatient', $trip) }}" class="mt-3 flex flex-wrap gap-2">
                        @csrf
                        <select name="patient_id" required class="hms-input min-w-[240px] flex-1"><option value="">Select patient</option>@foreach($patients as $p)<option value="{{ $p->id }}">{{ $p->full_name }} · {{ $p->mr_number }} · {{ $p->phone }}</option>@endforeach</select>
                        <button class="btn-teal">Link Patient</button>
                    </form>
                    @endcanany
                @endif
            </div>
        </div>

        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Ambulance Charge → Phase 5 Bill</h2><div class="teal-rule !mt-2"></div>
            @if($trip->status === 'completed')
                <dl class="mt-4 space-y-2 text-sm">
                    <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Base charge</dt><dd class="font-semibold">{{ \App\Support\Money::pkr((int) $trip->charge_base_paisa) }}</dd></div>
                    <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Distance</dt><dd class="font-semibold">{{ rtrim(rtrim(number_format((float) $trip->distance_km, 2), '0'), '.') }} km × {{ \App\Support\Money::pkr((int) $trip->charge_per_km_paisa) }}</dd></div>
                    <div class="flex flex-wrap justify-between gap-2 border-t border-slate-100 pt-2 dark:border-navy-700"><dt class="font-bold text-navy-900 dark:text-white">Total charge</dt><dd class="font-display text-lg font-semibold text-navy-900 dark:text-white">{{ $trip->chargeLabel() }}</dd></div>
                    <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Status</dt><dd><span class="badge {{ $trip->charge_status === 'posted' ? 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900' : ($trip->charge_status === 'waived' ? 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-navy-800 dark:text-slate-400 dark:ring-navy-700' : 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900') }}">{{ $trip->chargeStatusLabel() }}</span></dd></div>
                </dl>
                @if($trip->charge_status === 'posted' && $trip->invoice)
                    <p class="mt-3 text-sm text-slate-500">Posted to invoice <a href="{{ route('billing.show', $trip->invoice) }}" class="font-semibold text-tealmed-600">{{ $trip->invoice->invoice_number }}</a> — balance due {{ $trip->invoice->balanceLabel() }}.</p>
                    @canany(['billing.collect', 'billing.manage'])
                    <details class="mt-4">
                        <summary class="btn-ghost cursor-pointer list-none">Waive This Charge (Welfare)</summary>
                        <form method="POST" action="{{ route('ambulance.trips.waiveCharge', $trip) }}" class="mt-2 flex flex-wrap gap-2">
                            @csrf
                            <input name="waive_reason" required placeholder="Reason (required) — e.g. Welfare case approved" class="hms-input min-w-[260px]">
                            <button class="btn-ghost !text-red-600">Waive Charge</button>
                        </form>
                    </details>
                    @endcanany
                @elseif($trip->charge_status === 'pending')
                    <p class="mt-3 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200 dark:bg-amber-950/30 dark:text-amber-200">Charge is pending — link the patient on the left and it will post to their bill automatically.</p>
                @elseif($trip->charge_status === 'waived')
                    <p class="mt-3 text-sm text-slate-500">Waived — {{ $trip->waive_reason }}</p>
                @else
                    <p class="mt-3 text-sm text-slate-500">Free trip — the hospital's ambulance rate is zero, so nothing was billed.</p>
                @endif
            @else
                <p class="mt-4 text-sm text-slate-500">The charge is calculated when the trip completes: base {{ \App\Support\Money::pkr($baseChargePaisa) }} + {{ \App\Support\Money::pkr($perKmPaisa) }} per km, then posted to the patient's Phase 5 bill automatically. Emergency care never waits for billing.</p>
            @endif
        </div>
    </div>
</x-app-layout>
