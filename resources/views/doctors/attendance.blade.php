<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('doctors.index') }}" class="hover:text-navy-900 dark:hover:text-white">Doctors</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Attendance</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Doctor Attendance</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Mark daily attendance. Doctors marked absent or on leave are excluded from today's availability.</p>
            </div>
            <form method="GET" class="flex gap-2">
                <input name="date" type="date" value="{{ $date }}" class="hms-input w-auto">
                <button class="btn-ghost">View Date</button>
            </form>
        </div>
    </x-slot>

    <form method="POST" action="{{ route('doctors.attendance.store') }}">
        @csrf
        <input type="hidden" name="date" value="{{ $date }}">
        <div class="table-wrap">
            <div class="table-scroll">
                <table class="hms-table">
                    <thead>
                        <tr><th>Doctor</th><th class="hidden md:table-cell">Department</th><th>Status</th><th class="hidden sm:table-cell">Check In</th><th class="hidden sm:table-cell">Check Out</th></tr>
                    </thead>
                    <tbody>
                        @forelse($doctors as $doctor)
                            @php $attendance = $attendances[$doctor->id] ?? null; @endphp
                            <tr>
                                <td>
                                    <span class="flex items-center gap-3">
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-medical-600 to-tealmed-600 text-sm font-bold text-white">{{ $doctor->initials() }}</span>
                                        <span class="min-w-0">
                                            <a href="{{ route('doctors.show', $doctor) }}" class="block truncate font-semibold text-slate-900 hover:underline dark:text-white">{{ $doctor->name }}</a>
                                            <span class="block truncate text-xs text-slate-500">{{ $doctor->specialization }}</span>
                                        </span>
                                    </span>
                                </td>
                                <td class="hidden md:table-cell">{{ $doctor->department?->name ?: '—' }}</td>
                                <td>
                                    <select name="attendance[{{ $doctor->id }}][status]" class="hms-input w-auto" @disabled(! $canMark)>
                                        @foreach($statuses as $value => $label)
                                            <option value="{{ $value }}" @selected(($attendance?->status ?? 'present') === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="hidden sm:table-cell"><input name="attendance[{{ $doctor->id }}][check_in]" type="time" value="{{ $attendance?->check_in ? \Illuminate\Support\Carbon::parse($attendance->check_in)->format('H:i') : '' }}" class="hms-input w-auto" @disabled(! $canMark)></td>
                                <td class="hidden sm:table-cell"><input name="attendance[{{ $doctor->id }}][check_out]" type="time" value="{{ $attendance?->check_out ? \Illuminate\Support\Carbon::parse($attendance->check_out)->format('H:i') : '' }}" class="hms-input w-auto" @disabled(! $canMark)></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-10 text-center text-slate-500">No active doctors yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($canMark && $doctors->isNotEmpty())
            <div class="mt-4 flex justify-end">
                <button class="btn-primary"><x-icon name="check" class="h-4 w-4" /> Save Attendance · {{ \Illuminate\Support\Carbon::parse($date)->format('d-m-Y') }}</button>
            </div>
        @endif
    </form>
</x-app-layout>
