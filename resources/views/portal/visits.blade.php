<x-portal-layout title="My Visits & Prescriptions">
    <p class="eyebrow">Patient Portal</p>
    <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900">Visits &amp; Prescriptions</h1><div class="teal-rule !mt-3"></div>

    <form method="GET" class="card mt-5 flex items-center gap-3 p-4">
        <x-icon name="search" class="h-5 w-5 shrink-0 text-slate-400" />
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Search by doctor name…" class="hms-input w-full border-0 !shadow-none focus:!ring-0" @input.debounce.400ms="$el.form.requestSubmit()">
        <span class="shrink-0 text-xs font-bold text-tealmed-600">● Live</span>
    </form>

    <div class="mt-4 space-y-3">
        @forelse($visits as $visit)
            <div class="card p-4">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-tealmed-50 text-tealmed-600"><x-icon name="clipboard-list" class="h-5 w-5" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-bold text-slate-800">OPD Visit — {{ $visit->doctor?->name }}</span>
                        <span class="block text-xs text-slate-500">{{ $visit->visit_date->format('d-m-Y') }} · Token {{ $visit->token }}@if($visit->diagnosis) · {{ $visit->diagnosis }}@endif</span>
                    </span>
                    <span class="badge bg-slate-100 text-slate-600 ring-1 ring-slate-200">{{ $visit->statusLabel() }}</span>
                    @if($visit->prescription)
                        <a href="{{ route('portal.prescription', $visit->prescription) }}" class="btn-ghost px-3 py-1.5 text-xs"><x-icon name="pill" class="h-3.5 w-3.5" /> Prescription ({{ $visit->prescription->items->count() }})</a>
                    @endif
                </div>
                @if($visit->follow_up_date)
                    <p class="mt-2 text-xs text-slate-500">Follow-up advised: <strong>{{ $visit->follow_up_date->format('d-m-Y') }}</strong></p>
                @endif
            </div>
        @empty
            <div class="card p-10 text-center">
                <p class="font-bold text-slate-800">No visits yet</p>
                <p class="mt-1 text-sm text-slate-500">Your OPD visits and prescriptions will appear here after your consultation.</p>
            </div>
        @endforelse
    </div>
    <div class="mt-4">{{ $visits->links() }}</div>
</x-portal-layout>
