<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">My Schedule</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">My Schedule</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $doctor->name }} · {{ $doctor->specialization }}@if($doctor->department) · {{ $doctor->department->name }}@endif</p>
            </div>
            <span class="badge {{ $availableToday ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }} px-3 py-1.5">{{ $availableToday ? 'Available Today' : 'Not Available Today' }}</span>
        </div>
    </x-slot>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card p-6 lg:col-span-2">
            <h2 class="font-bold text-slate-900 dark:text-white">My Weekly Timings</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                @foreach(\App\Models\DoctorSchedule::DAYS as $dayNumber => $dayName)
                    @php $daySchedules = $doctor->schedules->where('day_of_week', $dayNumber); @endphp
                    <div class="rounded-2xl border border-navy-200/80 p-4 dark:border-navy-700 {{ $dayNumber === now()->dayOfWeek ? 'bg-tealmed-50/60 ring-1 ring-tealmed-200 dark:bg-navy-800' : '' }}">
                        <p class="flex items-center justify-between font-bold text-navy-900 dark:text-white">{{ $dayName }} @if($dayNumber === now()->dayOfWeek)<span class="badge bg-tealmed-600 text-white">Today</span>@endif</p>
                        @forelse($daySchedules as $schedule)
                            <p class="mt-2 rounded-xl bg-white px-3 py-2 text-sm ring-1 ring-slate-100 dark:bg-navy-900 dark:ring-navy-700"><strong>{{ $schedule->timeRange() }}</strong> <span class="text-slate-400">· {{ $schedule->slot_duration_minutes }} min slots</span></p>
                        @empty
                            <p class="mt-2 text-sm text-slate-400">Off day.</p>
                        @endforelse
                    </div>
                @endforeach
            </div>
            <p class="mt-4 text-xs text-slate-400">Timings are set by the hospital administration. Contact admin to change your schedule.</p>
        </div>

        <div class="space-y-6">
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Request Leave</h2><div class="teal-rule !mt-2"></div>
                <form method="POST" action="{{ route('my-leaves.store') }}" class="mt-4 space-y-3">
                    @csrf
                    <div><label class="hms-label">From</label><input name="from_date" type="date" required class="hms-input"></div>
                    <div><label class="hms-label">To</label><input name="to_date" type="date" required class="hms-input"></div>
                    <div><label class="hms-label">Reason</label><input name="reason" class="hms-input" placeholder="Annual leave…"></div>
                    <button class="btn-teal w-full">Submit Request</button>
                </form>
                <div class="mt-4 space-y-2">
                    @forelse($doctor->leaves as $leave)
                        <div class="flex items-center justify-between gap-2 rounded-xl bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                            <span>{{ $leave->from_date->format('d-m-Y') }} → {{ $leave->to_date->format('d-m-Y') }}</span>
                            <span class="badge {{ $leave->status === 'approved' ? 'bg-emerald-50 text-emerald-700' : ($leave->status === 'rejected' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700') }}">{{ ucfirst($leave->status) }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No leave requests yet.</p>
                    @endforelse
                </div>
            </div>

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">My Recent Attendance</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-2">
                    @forelse($doctor->attendances as $attendance)
                        <div class="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                            <span>{{ $attendance->date->format('d-m-Y') }}</span>
                            <span class="badge {{ $attendance->status === 'present' ? 'bg-emerald-50 text-emerald-700' : ($attendance->status === 'absent' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700') }}">{{ \App\Models\DoctorAttendance::STATUSES[$attendance->status] ?? $attendance->status }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No attendance marked yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
