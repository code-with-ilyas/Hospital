<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Appointments</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 2B · Scheduling</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Appointments</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Today: {{ ($todayCounts['scheduled'] ?? 0) + ($todayCounts['confirmed'] ?? 0) }} upcoming · {{ $todayCounts['checked_in'] ?? 0 }} checked in · {{ $todayCounts['completed'] ?? 0 }} completed. Double-booking is blocked at the database level.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('appointments.calendar') }}" class="btn-ghost"><x-icon name="calendar-days" class="h-4 w-4" /> Calendar</a>
                @can('appointments.create')
                    <a href="{{ route('appointments.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Book Appointment</a>
                @endcan
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    {{-- Filters: live date/doctor/status --}}
    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input type="date" name="date" value="{{ $date }}" class="hms-input w-auto" onchange="this.form.submit()">
        <select name="doctor_id" class="hms-input w-auto" onchange="this.form.submit()">
            <option value="">All Doctors</option>
            @foreach($doctors as $doctor)
                <option value="{{ $doctor->id }}" @selected(request('doctor_id') == $doctor->id)>{{ $doctor->name }}@if($doctor->department) · {{ $doctor->department->name }}@endif</option>
            @endforeach
        </select>
        <select name="status" class="hms-input w-auto" onchange="this.form.submit()">
            <option value="">All Statuses</option>
            @foreach(\App\Models\Appointment::STATUSES as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <input name="search" value="{{ request('search') }}" placeholder="Search patient MR / name / phone…" class="hms-input w-full max-w-xs">
        <button class="btn-ghost">Search</button>
        <a href="{{ route('appointments.index', ['date' => now()->toDateString()]) }}" class="btn-ghost">Today</a>
    </form>

    <div class="grid gap-6 2xl:grid-cols-4">
        <div class="min-w-0 2xl:col-span-3">
            <div class="table-wrap"><div class="table-scroll"><table class="hms-table">
                <thead><tr><th>Time</th><th>Patient</th><th>Doctor</th><th>Fee</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
                <tbody>
                    @forelse($appointments as $appointment)
                        <tr>
                            <td class="whitespace-nowrap font-semibold text-navy-900 dark:text-white">{{ $appointment->slotLabel() }}<span class="block text-xs font-normal text-slate-400">{{ \App\Models\Appointment::TYPES[$appointment->type] ?? $appointment->type }}</span></td>
                            <td class="whitespace-nowrap">
                                <a href="{{ route('patients.show', $appointment->patient) }}" class="font-semibold text-navy-900 hover:underline dark:text-white">{{ $appointment->patient->full_name }}</a>
                                <span class="block text-xs text-slate-400">{{ $appointment->patient->mr_number }} · {{ $appointment->patient->phone }}</span>
                                @if($appointment->opdVisit)<span class="mt-1 inline-flex badge bg-tealmed-50 text-tealmed-700 ring-1 ring-tealmed-100">Token {{ $appointment->opdVisit->token }}</span>@endif
                            </td>
                            <td class="whitespace-nowrap">{{ $appointment->doctor->name }}<span class="block text-xs text-slate-400">{{ $appointment->department?->name }}</span></td>
                            <td class="whitespace-nowrap">Rs {{ number_format($appointment->fee) }}</td>
                            <td>
                                @php $tone = ['scheduled'=>'bg-navy-50 text-navy-700 ring-navy-100','confirmed'=>'bg-tealmed-50 text-tealmed-700 ring-tealmed-100','checked_in'=>'bg-amber-50 text-amber-700 ring-amber-100','completed'=>'bg-emerald-50 text-emerald-700 ring-emerald-100','cancelled'=>'bg-red-50 text-red-700 ring-red-100','no_show'=>'bg-slate-100 text-slate-500 ring-slate-200'][$appointment->status] ?? 'bg-slate-100 text-slate-500'; @endphp
                                <span class="badge ring-1 {{ $tone }}">{{ $appointment->statusLabel() }}</span>
                                @if($appointment->cancelled_reason)<span class="mt-1 block max-w-[180px] truncate text-xs text-slate-400" title="{{ $appointment->cancelled_reason }}">{{ $appointment->cancelled_reason }}</span>@endif
                            </td>
                            <td class="w-[230px]">
                                <div class="flex flex-wrap justify-end gap-1.5">
                                    @can('appointments.update')
                                        @if($appointment->status === 'scheduled')
                                            <form method="POST" action="{{ route('appointments.confirm', $appointment) }}">@csrf<button class="rounded-full bg-tealmed-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-tealmed-500">Confirm</button></form>
                                        @endif
                                        @if(in_array($appointment->status, ['scheduled','confirmed']))
                                            <form method="POST" action="{{ route('appointments.checkIn', $appointment) }}">@csrf<button class="rounded-full bg-navy-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-navy-800 dark:bg-white dark:text-navy-900">Check In</button></form>
                                            <a href="{{ route('appointments.reschedule.form', $appointment) }}" class="rounded-full border border-slate-300 px-3 py-1.5 text-xs font-semibold text-navy-900 hover:bg-navy-50 dark:border-navy-700 dark:text-slate-100 dark:hover:bg-navy-800">Reschedule</a>
                                            <form method="POST" action="{{ route('appointments.noShow', $appointment) }}" onsubmit="return confirm('Mark as no-show? The slot will be freed.')">@csrf<button class="rounded-full border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50 dark:border-navy-700 dark:text-slate-300">No Show</button></form>
                                            <form method="POST" action="{{ route('appointments.cancel', $appointment) }}" onsubmit="return confirm('Cancel this appointment? The slot will be freed.')">@csrf<button class="rounded-full bg-red-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-red-500">Cancel</button></form>
                                        @endif
                                    @endcan
                                    @if($appointment->opdVisit)
                                        <a href="{{ route('opd.consultation', $appointment->opdVisit) }}" class="rounded-full bg-tealmed-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-tealmed-500">Open Visit</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-slate-500">No appointments for {{ \Illuminate\Support\Carbon::parse($date)->format('d-m-Y') }}. <a href="{{ route('appointments.create') }}" class="font-semibold text-tealmed-600 hover:underline">Book the first one</a>.</td></tr>
                    @endforelse
                </tbody>
            </table></div></div>
            <div class="mt-4">{{ $appointments->links() }}</div>
        </div>

        {{-- Waiting list for the selected date --}}
        <div class="grid content-start gap-6 md:grid-cols-2 2xl:grid-cols-1">
            <div class="card p-6">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-bold text-slate-900 dark:text-white">Waiting List</h2>
                    <span class="badge bg-amber-50 text-amber-700 ring-1 ring-amber-100">{{ $waitlist->count() }} waiting</span>
                </div>
                <div class="teal-rule !mt-2"></div>
                <p class="mt-2 text-xs text-slate-500">Patients waiting for {{ \Illuminate\Support\Carbon::parse($date)->format('d-m-Y') }}. When a slot frees up, book them in with one tap.</p>
                <div class="mt-4 space-y-2">
                    @forelse($waitlist as $entry)
                        <div class="rounded-2xl bg-amber-50/70 px-4 py-3 ring-1 ring-amber-100 dark:bg-navy-800/60 dark:ring-navy-800">
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $entry->patient->full_name }} <span class="text-xs font-normal text-slate-400">{{ $entry->patient->mr_number }}</span></p>
                            <p class="text-xs text-slate-500">{{ $entry->doctor->name }}@if($entry->preferred_slot_start) · prefers {{ \Illuminate\Support\Carbon::parse($entry->preferred_slot_start)->format('g:i A') }}@endif · {{ $entry->patient->phone }}</p>
                            @if($entry->note)<p class="mt-1 text-xs text-slate-500">{{ $entry->note }}</p>@endif
                            @can('appointments.update')
                                <div class="mt-2 flex flex-wrap gap-1.5">
                                    <form method="POST" action="{{ route('appointments.waitlist.book', $entry) }}">@csrf<button class="rounded-full bg-tealmed-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-tealmed-500">Book into free slot</button></form>
                                    <form method="POST" action="{{ route('appointments.waitlist.destroy', $entry) }}">@csrf @method('DELETE')<button class="rounded-full border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-600 dark:border-navy-700 dark:text-slate-300">Remove</button></form>
                                </div>
                            @endcan
                        </div>
                    @empty
                        <p class="rounded-2xl border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500 dark:border-navy-700">Nobody is waiting for this date.</p>
                    @endforelse
                </div>
            </div>

            @can('appointments.create')
                <div class="card p-6" x-data="waitlistForm()">
                    <h2 class="font-bold text-slate-900 dark:text-white">Add to Waiting List</h2><div class="teal-rule !mt-2"></div>
                    <form method="POST" action="{{ route('appointments.waitlist.store') }}" class="mt-4 space-y-3">
                        @csrf
                        <div class="relative">
                            <label class="hms-label">Patient</label>
                            <input x-model="q" @input.debounce.300ms="search()" placeholder="Search MR / name / phone…" class="hms-input" autocomplete="off">
                            <input type="hidden" name="patient_id" x-model="patientId">
                            <div x-show="results.length" x-cloak class="absolute inset-x-0 top-full z-20 mt-1 overflow-hidden rounded-2xl border border-navy-200/80 bg-white shadow-lift dark:border-navy-800 dark:bg-navy-900">
                                <template x-for="r in results" :key="r.id">
                                    <button type="button" @click="pick(r)" class="block w-full px-4 py-2.5 text-left text-sm hover:bg-navy-50 dark:hover:bg-navy-800"><span class="font-semibold" x-text="r.full_name"></span> <span class="text-xs text-slate-400" x-text="r.mr_number + ' · ' + r.phone"></span></button>
                                </template>
                            </div>
                            <p x-show="patientName" x-cloak class="mt-1 text-xs font-semibold text-tealmed-600" x-text="'Selected: ' + patientName"></p>
                        </div>
                        <div><label class="hms-label">Doctor</label>
                            <select name="doctor_id" required class="hms-input"><option value="">Select doctor</option>@foreach($doctors as $doctor)<option value="{{ $doctor->id }}">{{ $doctor->name }}</option>@endforeach</select>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="hms-label">Preferred date</label><input type="date" name="preferred_date" value="{{ $date }}" min="{{ now()->toDateString() }}" required class="hms-input"></div>
                            <div><label class="hms-label">Preferred time</label><input type="time" name="preferred_slot_start" class="hms-input"></div>
                        </div>
                        <div><label class="hms-label">Note</label><input name="note" class="hms-input" placeholder="e.g. urgent follow-up"></div>
                        <button class="btn-teal w-full">Add to Waiting List</button>
                    </form>
                </div>
            @endcan
        </div>
    </div>

    <script>
        function waitlistForm() {
            return {
                q: '', results: [], patientId: '', patientName: '',
                async search() {
                    if (this.q.length < 2) { this.results = []; return; }
                    const res = await fetch('{{ route('patients.search') }}?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();
                    this.results = data.results || [];
                },
                pick(r) { this.patientId = r.id; this.patientName = r.full_name + ' · ' + r.mr_number; this.q = r.full_name; this.results = []; }
            }
        }
    </script>
</x-app-layout>
