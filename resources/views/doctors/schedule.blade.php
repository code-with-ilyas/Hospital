<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('doctors.index') }}" class="hover:text-navy-900 dark:hover:text-white">Doctors</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('doctors.show', $doctor) }}" class="hover:text-navy-900 dark:hover:text-white">{{ $doctor->name }}</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Schedule</span>
        </nav>
        <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Weekly Schedule</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $doctor->name }} · {{ $doctor->specialization }}@if($doctor->department) · {{ $doctor->department->name }}@endif</p>
    </x-slot>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card p-6 lg:col-span-2">
            <h2 class="font-bold text-slate-900 dark:text-white">Current Timings</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                @foreach($days as $dayNumber => $dayName)
                    @php $daySchedules = $doctor->schedules->where('day_of_week', $dayNumber); @endphp
                    <div class="rounded-2xl border border-navy-200/80 p-4 dark:border-navy-700 {{ $dayNumber === now()->dayOfWeek ? 'bg-tealmed-50/60 ring-1 ring-tealmed-200 dark:bg-navy-800' : '' }}">
                        <p class="flex items-center justify-between font-bold text-navy-900 dark:text-white">
                            {{ $dayName }}
                            @if($dayNumber === now()->dayOfWeek)<span class="badge bg-tealmed-600 text-white">Today</span>@endif
                        </p>
                        @forelse($daySchedules as $schedule)
                            <div class="mt-2 flex items-center justify-between gap-2 rounded-xl bg-white px-3 py-2 text-sm ring-1 ring-slate-100 dark:bg-navy-900 dark:ring-navy-700">
                                <span><strong>{{ $schedule->timeRange() }}</strong> <span class="text-slate-400">· {{ $schedule->slot_duration_minutes }} min slots</span></span>
                                @if($canManage)
                                    <form method="POST" action="{{ route('doctors.schedule.destroy', [$doctor, $schedule]) }}" onsubmit="return confirm('Remove this timing?')">
                                        @csrf @method('DELETE')
                                        <button class="rounded-lg p-1.5 text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40"><x-icon name="trash-2" class="h-4 w-4" /></button>
                                    </form>
                                @endif
                            </div>
                        @empty
                            <p class="mt-2 text-sm text-slate-400">Off day — no OPD timing.</p>
                        @endforelse
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Add Timing</h2><div class="teal-rule !mt-2"></div>
            @if($canManage)
                <form method="POST" action="{{ route('doctors.schedule.store', $doctor) }}" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <label class="hms-label">Day of Week *</label>
                        <select name="day_of_week" required class="hms-input">
                            @foreach($days as $dayNumber => $dayName)
                                <option value="{{ $dayNumber }}" @selected(old('day_of_week') == $dayNumber)>{{ $dayName }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="hms-label">Start *</label>
                            <input name="start_time" type="time" required value="{{ old('start_time', '09:00') }}" class="hms-input">
                        </div>
                        <div>
                            <label class="hms-label">End *</label>
                            <input name="end_time" type="time" required value="{{ old('end_time', '13:00') }}" class="hms-input">
                        </div>
                    </div>
                    @error('start_time')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                    @error('end_time')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                    <div>
                        <label class="hms-label">Slot Duration (minutes)</label>
                        <select name="slot_duration_minutes" class="hms-input">
                            @foreach([10, 15, 20, 30, 45, 60] as $minutes)
                                <option value="{{ $minutes }}" @selected(old('slot_duration_minutes', 15) == $minutes)>{{ $minutes }} minutes</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-400">Appointments in Phase 2B will use these slots. Overlapping timings on the same day are rejected.</p>
                    </div>
                    <button class="btn-primary w-full"><x-icon name="plus" class="h-4 w-4" /> Add Timing</button>
                </form>
            @else
                <p class="mt-4 text-sm text-slate-500">You can view this schedule. Only administrators can change doctor timings.</p>
            @endif
            <a href="{{ route('doctors.show', $doctor) }}" class="btn-ghost mt-4 w-full"><x-icon name="arrow-left" class="h-4 w-4" /> Back to Doctor Profile</a>
        </div>
    </div>
</x-app-layout>
