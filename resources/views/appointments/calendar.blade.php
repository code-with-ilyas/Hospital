<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('appointments.index') }}" class="hover:text-navy-900 dark:hover:text-white">Appointments</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Calendar</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Appointment Calendar</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $view === 'week' ? 'Week of '.$anchor->copy()->startOfWeek(\Illuminate\Support\Carbon::MONDAY)->format('d-m-Y') : $anchor->format('F Y') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('appointments.calendar', ['view' => 'week', 'date' => $anchor->toDateString(), 'doctor_id' => $doctorId]) }}" class="btn-ghost {{ $view === 'week' ? '!bg-navy-900 !text-white dark:!bg-white dark:!text-navy-900' : '' }}">Week</a>
                <a href="{{ route('appointments.calendar', ['view' => 'month', 'date' => $anchor->toDateString(), 'doctor_id' => $doctorId]) }}" class="btn-ghost {{ $view === 'month' ? '!bg-navy-900 !text-white dark:!bg-white dark:!text-navy-900' : '' }}">Month</a>
                <a href="{{ route('appointments.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Book</a>
            </div>
        </div>
    </x-slot>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input type="hidden" name="view" value="{{ $view }}">
        <input type="date" name="date" value="{{ $anchor->toDateString() }}" class="hms-input w-auto" onchange="this.form.submit()">
        <select name="doctor_id" class="hms-input w-auto" onchange="this.form.submit()">
            <option value="">All Doctors</option>
            @foreach($doctors as $doctor)
                <option value="{{ $doctor->id }}" @selected($doctorId == $doctor->id)>{{ $doctor->name }}</option>
            @endforeach
        </select>
        @php
            $prev = $view === 'week' ? $anchor->copy()->subWeek() : $anchor->copy()->subMonth();
            $next = $view === 'week' ? $anchor->copy()->addWeek() : $anchor->copy()->addMonth();
        @endphp
        <a href="{{ route('appointments.calendar', ['view' => $view, 'date' => $prev->toDateString(), 'doctor_id' => $doctorId]) }}" class="btn-ghost"><x-icon name="arrow-left" class="h-4 w-4" /> Previous</a>
        <a href="{{ route('appointments.calendar', ['view' => $view, 'date' => now()->toDateString(), 'doctor_id' => $doctorId]) }}" class="btn-ghost">Today</a>
        <a href="{{ route('appointments.calendar', ['view' => $view, 'date' => $next->toDateString(), 'doctor_id' => $doctorId]) }}" class="btn-ghost">Next <x-icon name="arrow-right" class="h-4 w-4" /></a>
    </form>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-7">
        @foreach($days as $day)
            @php $items = $byDate[$day->toDateString()] ?? collect(); @endphp
            <div class="card flex min-h-[140px] flex-col p-3 {{ $day->isToday() ? 'ring-2 ring-tealmed-500' : '' }} {{ $view === 'month' && $day->month !== $anchor->month ? 'opacity-50' : '' }}">
                <div class="flex items-center justify-between gap-1">
                    <p class="text-xs font-bold uppercase tracking-wide {{ $day->isToday() ? 'text-tealmed-600' : 'text-navy-900 dark:text-slate-200' }}">{{ $day->format('D') }} {{ $day->format('d') }}</p>
                    @if($items->isNotEmpty())<span class="badge bg-tealmed-50 text-tealmed-700 ring-1 ring-tealmed-100">{{ $items->count() }}</span>@endif
                </div>
                <div class="mt-2 flex-1 space-y-1.5">
                    @forelse($items->take(4) as $appointment)
                        <a href="{{ route('appointments.index', ['date' => $day->toDateString(), 'doctor_id' => $appointment->doctor_id]) }}" class="block rounded-lg px-2 py-1.5 text-[11px] leading-tight ring-1 {{ $appointment->status === 'completed' ? 'bg-emerald-50 text-emerald-800 ring-emerald-100' : ($appointment->status === 'checked_in' ? 'bg-amber-50 text-amber-800 ring-amber-100' : 'bg-navy-50 text-navy-800 ring-navy-100 dark:bg-navy-800 dark:text-slate-100 dark:ring-navy-700') }}">
                            <span class="font-bold">{{ \Illuminate\Support\Carbon::parse($appointment->slot_start)->format('g:i A') }}</span>
                            <span class="block truncate font-semibold">{{ $appointment->patient->full_name }}</span>
                            <span class="block truncate opacity-70">{{ $appointment->doctor->name }}</span>
                        </a>
                    @empty
                        <p class="text-[11px] text-slate-400">No appointments</p>
                    @endforelse
                    @if($items->count() > 4)<p class="text-[11px] font-semibold text-tealmed-600">+{{ $items->count() - 4 }} more</p>@endif
                </div>
            </div>
        @endforeach
    </div>
</x-app-layout>
