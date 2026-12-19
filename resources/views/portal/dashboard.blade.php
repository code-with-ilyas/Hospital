<x-portal-layout title="My Health Records">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="eyebrow">Patient Portal</p>
            <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900">My Health Records</h1><div class="teal-rule !mt-3"></div>
            <p class="mt-1 text-sm text-slate-500">Welcome, {{ $patient->full_name }} — your appointments, reports, prescriptions and bills in one place.</p>
        </div>
        <a href="{{ route('portal.appointments.book') }}" class="btn-primary"><x-icon name="calendar-days" class="h-4 w-4" /> Book Appointment</a>
    </div>

    <div class="mt-5 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <div class="card border-t-4 !border-t-tealmed-600 p-4">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Next Appointment</p>
            @if($nextAppointment)
                <p class="mt-1.5 text-lg font-extrabold leading-snug text-navy-900">{{ $nextAppointment->date->format('d-m-Y') }} · {{ $nextAppointment->slotLabel() }}</p>
                <p class="mt-0.5 text-xs text-slate-500">{{ $nextAppointment->doctor?->name }}@if($nextAppointment->doctor?->department) — {{ $nextAppointment->doctor->department->name }}@endif</p>
            @else
                <p class="mt-1.5 text-lg font-extrabold text-navy-900">None booked</p>
                <a href="{{ route('portal.appointments.book') }}" class="mt-0.5 inline-block text-xs font-semibold text-medical-600 hover:underline">Book one now →</a>
            @endif
        </div>
        <div class="card border-t-4 !border-t-emerald-500 p-4">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Reports Ready</p>
            <p class="mt-1.5 text-2xl font-extrabold text-navy-900">{{ $labReady + $radReady }}</p>
            <p class="mt-0.5 text-xs text-slate-500">{{ $labReady }} lab · {{ $radReady }} radiology (all verified)</p>
        </div>
        <div class="card border-t-4 !border-t-red-500 p-4">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Balance Due</p>
            <p class="mt-1.5 text-2xl font-extrabold {{ $balanceDue > 0 ? 'text-red-600' : 'text-navy-900' }}">{{ \App\Support\Money::pkr($balanceDue) }}</p>
            <a href="{{ route('portal.bills') }}" class="mt-0.5 inline-block text-xs font-semibold text-medical-600 hover:underline">View my bills →</a>
        </div>
        <div class="card border-t-4 !border-t-navy-900 p-4">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Latest Prescription</p>
            @if($activePrescription)
                <p class="mt-1.5 text-lg font-extrabold text-navy-900">{{ $activePrescription->items->count() }} medicine(s)</p>
                <p class="mt-0.5 text-xs text-slate-500">{{ $activePrescription->doctor?->name }} · {{ $activePrescription->visit?->visit_date?->format('d-m-Y') }}</p>
            @else
                <p class="mt-1.5 text-lg font-extrabold text-navy-900">None yet</p>
                <p class="mt-0.5 text-xs text-slate-500">Prescriptions appear after your OPD visit</p>
            @endif
        </div>
    </div>

    <div class="card mt-5 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-base font-extrabold text-navy-900">My Reports &amp; Visits</h2>
            <a href="{{ route('portal.reports') }}" class="text-xs font-semibold text-medical-600 hover:underline">View all reports →</a>
        </div>
        <div class="mt-3 divide-y divide-slate-100">
            @forelse($recentReports as $row)
                <div class="flex flex-wrap items-center gap-3 py-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ $row['kind'] === 'lab' ? 'bg-medical-50 text-medical-600' : 'bg-violet-50 text-violet-600' }}">
                        <x-icon :name="$row['kind'] === 'lab' ? 'flask-conical' : 'scan'" class="h-5 w-5" />
                    </span>
                    <span class="min-w-0 grow basis-[calc(100%-3.75rem)] sm:basis-auto">
                        <span class="block text-sm font-bold text-slate-800">{{ $row['name'] }} — {{ $row['kind'] === 'lab' ? 'Lab Report' : 'Radiology Report' }}</span>
                        <span class="block text-xs text-slate-500">{{ $row['number'] }} · {{ \Illuminate\Support\Carbon::parse($row['date'])->format('d-m-Y') }}</span>
                    </span>
                    @if($row['verified'])
                        <span class="badge bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100">Verified ✓</span>
                        <a href="{{ $row['kind'] === 'lab' ? route('portal.reports.lab.pdf', $row['id']) : route('portal.reports.radiology.pdf', $row['id']) }}" class="btn-ghost px-3 py-1.5 text-xs"><x-icon name="download" class="h-3.5 w-3.5" /> Download</a>
                    @else
                        <span class="badge bg-amber-50 text-amber-700 ring-1 ring-amber-100">Not Yet Visible</span>
                        <span class="text-xs text-slate-400">Under review</span>
                    @endif
                </div>
            @empty
                <p class="py-6 text-center text-sm text-slate-500">No reports yet. Verified lab and radiology reports will appear here.</p>
            @endforelse
        </div>
    </div>

    <div class="mt-5 flex items-start gap-3 rounded-3xl bg-tealmed-50 px-5 py-4 ring-1 ring-tealmed-100">
        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-tealmed-600 text-white"><x-icon name="shield-check" class="h-5 w-5" /></span>
        <p class="text-sm text-tealmed-900"><strong>Privacy rule:</strong> you can only ever see your own records — the server checks ownership on every request. Reports appear here only after doctor/lab verification; until then they show as <strong>Not Yet Visible</strong>.</p>
    </div>
</x-portal-layout>
