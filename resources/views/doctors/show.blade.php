<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('doctors.index') }}" class="hover:text-navy-900 dark:hover:text-white">Doctors</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $doctor->name }}</span>
        </nav>
    </x-slot>

    <div class="card overflow-hidden">
        <div class="bg-gradient-to-r from-navy-900 via-navy-800 to-tealmed-700 px-6 py-6 text-white">
            <div class="flex flex-wrap items-center gap-5">
                @if($doctor->photoUrl())
                    <img src="{{ $doctor->photoUrl() }}" class="h-24 w-24 rounded-3xl object-cover ring-4 ring-white/25" alt="">
                @else
                    <span class="flex h-24 w-24 items-center justify-center rounded-3xl bg-white/15 text-3xl font-extrabold ring-4 ring-white/20">{{ $doctor->initials() }}</span>
                @endif
                <div class="min-w-0 flex-1">
                    <p class="text-[11px] font-bold uppercase tracking-eyebrow text-tealmed-300">{{ $doctor->department?->name ?: 'Doctor' }}</p>
                    <h1 class="mt-1 font-display text-3xl font-semibold text-white">{{ $doctor->name }}</h1>
                    <p class="mt-1 text-sm font-semibold text-tealmed-200">{{ $doctor->specialization }} · {{ $doctor->qualifications }}</p>
                    <div class="mt-3 flex flex-wrap gap-2 text-xs font-semibold">
                        <span class="rounded-full {{ $availableToday ? 'bg-emerald-500/90' : 'bg-amber-500/90' }} px-3 py-1">{{ $availableToday ? 'Available Today' : 'Not Available Today' }}</span>
                        <span class="rounded-full bg-white/15 px-3 py-1">Fee Rs {{ number_format($doctor->consultation_fee) }}</span>
                        <span class="rounded-full bg-white/15 px-3 py-1">{{ $doctor->experience_years }} years experience</span>
                        @if($doctor->user)<span class="rounded-full bg-white/15 px-3 py-1">Account: {{ $doctor->user->email }}</span>@endif
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('doctors.schedule.index', $doctor) }}" class="inline-flex items-center gap-2 rounded-full bg-white px-4 py-2.5 text-sm font-semibold text-navy-900 transition hover:bg-navy-50"><x-icon name="calendar-clock" class="h-4 w-4" /> Schedule</a>
                    <a href="{{ route('doctors.attendance.index') }}" class="inline-flex items-center gap-2 rounded-full border border-white/40 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-white/10"><x-icon name="clipboard-list" class="h-4 w-4" /> Attendance</a>
                </div>
            </div>
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Weekly schedule --}}
            <div class="card p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-bold text-slate-900 dark:text-white">Weekly Schedule</h2>
                    @can('doctors.update')<a href="{{ route('doctors.schedule.index', $doctor) }}" class="text-xs font-semibold text-medical-600 hover:underline">Manage schedule</a>@endcan
                </div>
                <div class="teal-rule !mt-2"></div>
                <div class="mt-4 overflow-x-auto">
                    <table class="hms-table">
                        <thead><tr><th>Day</th><th>Time</th><th>Slot</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse($doctor->schedules as $schedule)
                                <tr>
                                    <td class="font-semibold">{{ $schedule->dayName() }}</td>
                                    <td>{{ $schedule->timeRange() }}</td>
                                    <td>{{ $schedule->slot_duration_minutes }} min</td>
                                    <td><span class="badge {{ $schedule->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $schedule->is_active ? 'Active' : 'Off' }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-6 text-center text-slate-500">No schedule set yet. Add weekly timings from the Schedule page.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Leave --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Leave</h2><div class="teal-rule !mt-2"></div>
                @if(auth()->user()->can('doctors.update') || auth()->user()->doctorProfile?->id === $doctor->id)
                    <form method="POST" action="{{ route('doctors.leaves.store', $doctor) }}" class="mt-4 grid gap-3 sm:grid-cols-4">
                        @csrf
                        <div><label class="hms-label">From</label><input name="from_date" type="date" required class="hms-input"></div>
                        <div><label class="hms-label">To</label><input name="to_date" type="date" required class="hms-input"></div>
                        <div class="sm:col-span-2"><label class="hms-label">Reason</label><input name="reason" class="hms-input" placeholder="Annual leave, conference…"></div>
                        <div class="sm:col-span-4"><button class="btn-teal">Request Leave</button></div>
                    </form>
                @endif
                <div class="mt-4 space-y-2">
                    @forelse($doctor->leaves as $leave)
                        <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $leave->from_date->format('d-m-Y') }} → {{ $leave->to_date->format('d-m-Y') }}</p>
                                <p class="truncate text-xs text-slate-500">{{ $leave->reason ?: 'No reason given' }}@if($leave->approver) · decided by {{ $leave->approver->name }}@endif</p>
                            </div>
                            <span class="badge {{ $leave->status === 'approved' ? 'bg-emerald-50 text-emerald-700' : ($leave->status === 'rejected' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700') }}">{{ ucfirst($leave->status) }}</span>
                            @if($canApproveLeave && $leave->status === 'pending')
                                <form method="POST" action="{{ route('doctors.leaves.approve', [$doctor, $leave]) }}">@csrf<button class="rounded-full bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500">Approve</button></form>
                                <form method="POST" action="{{ route('doctors.leaves.reject', [$doctor, $leave]) }}">@csrf<button class="rounded-full bg-red-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-red-500">Reject</button></form>
                            @endif
                        </div>
                    @empty
                        <p class="rounded-2xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-navy-700">No leave requests yet.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="space-y-6">
            {{-- Performance basics --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Performance</h2><div class="teal-rule !mt-2"></div>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-center justify-between"><dt class="text-slate-500">Total Appointments</dt><dd class="font-bold text-navy-900 dark:text-white">{{ $totalAppointments }}</dd></div>
                    <div class="flex items-center justify-between"><dt class="text-slate-500">Scheduled Days / Week</dt><dd class="font-bold text-navy-900 dark:text-white">{{ $doctor->schedules->where('is_active', true)->pluck('day_of_week')->unique()->count() }}</dd></div>
                    <div class="flex items-center justify-between"><dt class="text-slate-500">Available Today</dt><dd class="font-bold {{ $availableToday ? 'text-emerald-600' : 'text-amber-600' }}">{{ $availableToday ? 'Yes' : 'No' }}</dd></div>
                </dl>
                <a href="{{ route('appointments.create', ['doctor_id' => $doctor->id]) }}" class="btn-teal mt-4 w-full !py-2 text-xs"><x-icon name="plus" class="h-4 w-4" /> Book Appointment</a>
                <a href="{{ route('opd.index', ['doctor_id' => $doctor->id]) }}" class="btn-ghost mt-2 w-full !py-2 text-xs"><x-icon name="clipboard-list" class="h-4 w-4" /> Today's OPD Queue</a>
            </div>

            {{-- Upcoming appointments --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Upcoming Appointments</h2><div class="teal-rule !mt-2"></div>
                @if($hasAppointmentsTable && $upcomingAppointments->isNotEmpty())
                    <div class="mt-4 space-y-2">
                        @foreach($upcomingAppointments as $appointment)
                            <a href="{{ route('appointments.index', ['date' => $appointment->date->toDateString(), 'doctor_id' => $doctor->id]) }}" class="block rounded-xl bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-100 transition hover:bg-navy-50 dark:bg-navy-800/60 dark:ring-navy-800 dark:hover:bg-navy-800">
                                <span class="font-semibold">{{ $appointment->patient->full_name }}</span>
                                <span class="block text-xs text-slate-500">{{ $appointment->date->format('d-m-Y') }} · {{ $appointment->slotLabel() }} · {{ $appointment->statusLabel() }}</span>
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="mt-4 rounded-2xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-navy-700">No upcoming appointments for this doctor.</p>
                @endif
            </div>

            {{-- Recent attendance --}}
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Recent Attendance</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-2">
                    @forelse($doctor->attendances as $attendance)
                        <div class="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                            <span class="font-medium">{{ $attendance->date->format('d-m-Y') }}</span>
                            <span class="badge {{ $attendance->status === 'present' ? 'bg-emerald-50 text-emerald-700' : ($attendance->status === 'absent' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700') }}">{{ \App\Models\DoctorAttendance::STATUSES[$attendance->status] ?? $attendance->status }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No attendance marked yet.</p>
                    @endforelse
                </div>
            </div>

            @if($doctor->bio)
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">About</h2><div class="teal-rule !mt-2"></div>
                    <p class="mt-3 text-sm text-slate-600 dark:text-slate-300">{{ $doctor->bio }}</p>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
