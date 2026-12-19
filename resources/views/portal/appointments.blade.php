<x-portal-layout title="My Appointments">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="eyebrow">Patient Portal</p>
            <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900">My Appointments</h1><div class="teal-rule !mt-3"></div>
        </div>
        <a href="{{ route('portal.appointments.book') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Book Appointment</a>
    </div>

    <form method="GET" class="card mt-5 flex items-center gap-3 p-4">
        <x-icon name="search" class="h-5 w-5 shrink-0 text-slate-400" />
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Search by doctor name…" class="hms-input w-full border-0 !shadow-none focus:!ring-0" @input.debounce.400ms="$el.form.requestSubmit()">
        <span class="shrink-0 text-xs font-bold text-tealmed-600">● Live</span>
    </form>

    <div class="mt-4 space-y-3">
        @forelse($appointments as $appointment)
            <div class="card flex flex-wrap items-center gap-3 p-4">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-medical-50 text-medical-600"><x-icon name="calendar-days" class="h-5 w-5" /></span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-bold text-slate-800">{{ $appointment->doctor?->name }}@if($appointment->doctor?->department) · {{ $appointment->doctor->department->name }}@endif</span>
                    <span class="block text-xs text-slate-500">{{ $appointment->date->format('d-m-Y') }} · {{ $appointment->slotLabel() }} · {{ \App\Models\Appointment::TYPES[$appointment->type] ?? $appointment->type }}</span>
                </span>
                <span class="badge {{ $appointment->status === 'cancelled' ? 'bg-red-50 text-red-700 ring-1 ring-red-100' : ($appointment->status === 'completed' ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100' : 'bg-tealmed-50 text-tealmed-700 ring-1 ring-tealmed-100') }}">{{ $appointment->statusLabel() }}</span>
                @if($appointment->isActive() && $appointment->date->gte(now()->startOfDay()))
                    <form method="POST" action="{{ route('portal.appointments.cancel', $appointment) }}" onsubmit="return confirm('Cancel this appointment? The slot will become free.')">
                        @csrf
                        <button class="btn-ghost px-3 py-1.5 text-xs !text-red-600">Cancel</button>
                    </form>
                @endif
            </div>
        @empty
            <div class="card p-10 text-center">
                <p class="font-bold text-slate-800">No appointments found</p>
                <p class="mt-1 text-sm text-slate-500">Book your first appointment with one of our doctors.</p>
                <a href="{{ route('portal.appointments.book') }}" class="btn-primary mt-4">Book Appointment</a>
            </div>
        @endforelse
    </div>
    <div class="mt-4">{{ $appointments->links() }}</div>
</x-portal-layout>
