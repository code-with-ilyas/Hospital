<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('appointments.index') }}" class="hover:text-navy-900 dark:hover:text-white">Appointments</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Book</span>
        </nav>
        <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Book Appointment</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Pick a patient, department, doctor and date — only free slots are selectable.</p>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <div x-data="bookingForm()" class="grid gap-6 lg:grid-cols-3">
        <form method="POST" action="{{ route('appointments.store') }}" class="card p-6 lg:col-span-2">
            @csrf
            <input type="hidden" name="patient_id" x-model="patientId">
            <input type="hidden" name="slot_start" x-model="selectedSlot">

            <h2 class="font-bold text-slate-900 dark:text-white">1 · Patient</h2><div class="teal-rule !mt-2"></div>
            <div class="relative mt-4">
                <input x-model="q" @input.debounce.300ms="searchPatients()" placeholder="Live search: MR number, name, phone, CNIC…" class="hms-input" autocomplete="off">
                <div x-show="results.length" x-cloak class="absolute inset-x-0 top-full z-20 mt-1 overflow-hidden rounded-2xl border border-navy-200/80 bg-white shadow-lift dark:border-navy-800 dark:bg-navy-900">
                    <template x-for="r in results" :key="r.id">
                        <button type="button" @click="pickPatient(r)" class="flex w-full items-center gap-3 px-4 py-2.5 text-left text-sm hover:bg-navy-50 dark:hover:bg-navy-800">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-tealmed-50 text-xs font-bold text-tealmed-700 dark:bg-navy-800" x-text="r.mr_number.replace('MR-','')"></span>
                            <span class="min-w-0"><span class="block truncate font-semibold" x-text="r.full_name + ' · ' + r.mr_number"></span><span class="block truncate text-xs text-slate-400" x-text="r.phone + ' · ' + r.age_label"></span></span>
                        </button>
                    </template>
                </div>
                <div x-show="patientId" x-cloak class="mt-3 flex items-center gap-3 rounded-2xl bg-tealmed-50 px-4 py-3 ring-1 ring-tealmed-100 dark:bg-navy-800/60 dark:ring-navy-800">
                    <x-icon name="user-check" class="h-5 w-5 shrink-0 text-tealmed-600" />
                    <p class="text-sm"><span class="font-bold text-navy-900 dark:text-white" x-text="patientName"></span> <span class="text-slate-500" x-text="patientMeta"></span></p>
                </div>
                <p class="mt-2 text-xs text-slate-400">New patient? <a href="{{ route('patients.create') }}" class="font-semibold text-tealmed-600 hover:underline">Register first</a>, then book.</p>
            </div>

            <h2 class="mt-8 font-bold text-slate-900 dark:text-white">2 · Department &amp; Doctor</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="hms-label">Department</label>
                    <select x-model="departmentId" @change="filterDoctors()" class="hms-input">
                        <option value="">All departments</option>
                        @foreach($departments as $department)
                            <option value="{{ $department->id }}">{{ $department->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="hms-label">Doctor</label>
                    <select name="doctor_id" x-model="doctorId" @change="loadSlots()" required class="hms-input">
                        <option value="">Select doctor</option>
                        <template x-for="d in visibleDoctors" :key="d.id">
                            <option :value="d.id" x-text="d.name + ' · Rs ' + Number(d.fee).toLocaleString()"></option>
                        </template>
                    </select>
                </div>
                <div>
                    <label class="hms-label">Date</label>
                    <input type="date" name="date" x-model="date" min="{{ now()->toDateString() }}" @change="loadSlots()" required class="hms-input">
                </div>
                <div>
                    <label class="hms-label">Type</label>
                    <select name="type" class="hms-input">
                        @foreach(\App\Models\Appointment::TYPES as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <h2 class="mt-8 font-bold text-slate-900 dark:text-white">3 · Available Slots</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4">
                <p x-show="!doctorId" class="rounded-2xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-navy-700">Select a doctor and date to see free slots.</p>
                <p x-show="loading" x-cloak class="p-4 text-center text-sm text-slate-500">Loading slots…</p>
                <p x-show="doctorId && !loading && onLeave" x-cloak class="rounded-2xl bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 ring-1 ring-amber-100">This doctor is on approved leave on the selected date. Pick another date or add the patient to the waiting list.</p>
                <p x-show="doctorId && !loading && !onLeave && slots.length === 0" x-cloak class="rounded-2xl bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 ring-1 ring-amber-100">No clinic hours on this date for the selected doctor.</p>
                <div x-show="slots.length" x-cloak class="grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-5">
                    <template x-for="slot in slots" :key="slot.start">
                        <button type="button" :disabled="!slot.available" @click="selectedSlot = slot.start"
                                :class="selectedSlot === slot.start ? 'bg-navy-900 text-white ring-navy-900 dark:bg-white dark:text-navy-900' : (slot.available ? 'bg-white text-navy-900 ring-navy-200 hover:bg-tealmed-50 hover:ring-tealmed-300 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700' : 'cursor-not-allowed bg-slate-50 text-slate-300 line-through ring-slate-100 dark:bg-navy-800/50 dark:text-slate-600 dark:ring-navy-800')"
                                class="rounded-xl px-2 py-2.5 text-sm font-semibold ring-1 transition" x-text="slot.label"></button>
                    </template>
                </div>
                <p x-show="slots.length" x-cloak class="mt-3 text-xs text-slate-400">Crossed slots are already booked or in the past. Booking is protected against double-booking at the database level.</p>
            </div>

            <div class="mt-6">
                <label class="hms-label">Notes / chief complaint</label>
                <textarea name="notes" rows="2" class="hms-input" placeholder="e.g. Chest pain since 2 days, follow-up for reports…"></textarea>
            </div>

            <div class="mt-6 flex flex-wrap gap-2">
                <button :disabled="!patientId || !doctorId || !selectedSlot" class="btn-primary disabled:cursor-not-allowed disabled:opacity-50"><x-icon name="calendar-check" class="h-4 w-4" /> Confirm Booking</button>
                <a href="{{ route('appointments.index') }}" class="btn-ghost">Cancel</a>
            </div>
        </form>

        {{-- Summary + waitlist fallback --}}
        <div class="space-y-6">
            <div class="card overflow-hidden">
                <div class="bg-gradient-to-r from-navy-900 via-navy-800 to-tealmed-700 px-6 py-5 text-white">
                    <p class="text-[11px] font-bold uppercase tracking-eyebrow text-tealmed-300">Booking Summary</p>
                    <p class="mt-1 font-display text-xl font-semibold" x-text="selectedSlot ? (doctorName + ' · ' + slotLabel) : 'Select a slot'"></p>
                </div>
                <div class="space-y-3 p-6 text-sm">
                    <div class="flex justify-between"><span class="text-slate-500">Patient</span><span class="font-semibold text-navy-900 dark:text-white" x-text="patientName || '—'"></span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Doctor</span><span class="font-semibold text-navy-900 dark:text-white" x-text="doctorName || '—'"></span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Date</span><span class="font-semibold text-navy-900 dark:text-white" x-text="dateLabel"></span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Slot</span><span class="font-semibold text-navy-900 dark:text-white" x-text="slotLabel || '—'"></span></div>
                    <div class="border-t border-slate-200 pt-3 dark:border-navy-800"><div class="flex justify-between"><span class="text-slate-500">Consultation fee</span><span class="text-lg font-extrabold text-tealmed-600" x-text="fee ? 'Rs ' + Number(fee).toLocaleString() : '—'"></span></div></div>
                    <p class="text-xs text-slate-400">Fee is taken from the doctor's consultation fee and saved with the appointment.</p>
                </div>
            </div>

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Slot full?</h2><div class="teal-rule !mt-2"></div>
                <p class="mt-2 text-sm text-slate-500">Add the patient to the waiting list — reception is notified automatically when a slot frees up.</p>
                <form method="POST" action="{{ route('appointments.waitlist.store') }}" class="mt-4 space-y-3">
                    @csrf
                    <input type="hidden" name="patient_id" x-model="patientId">
                    <input type="hidden" name="doctor_id" x-model="doctorId">
                    <input type="hidden" name="preferred_date" x-model="date">
                    <div><label class="hms-label">Preferred time (optional)</label><input type="time" name="preferred_slot_start" class="hms-input"></div>
                    <div><label class="hms-label">Note</label><input name="note" class="hms-input" placeholder="e.g. needs morning slot"></div>
                    <button :disabled="!patientId || !doctorId" class="btn-teal w-full disabled:cursor-not-allowed disabled:opacity-50">Add to Waiting List</button>
                </form>
            </div>
        </div>
    </div>

    @php $doctorsJson = $doctors->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'department_id' => $d->department_id, 'fee' => (float) $d->consultation_fee])->values(); @endphp
    <script>
        function bookingForm() {
            const allDoctors = @json($doctorsJson);
            return {
                q: '', results: [], patientId: @json($preselectedPatient?->id ?? ''), patientName: @json($preselectedPatient?->full_name ?? ''), patientMeta: @json($preselectedPatient ? $preselectedPatient->mr_number.' · '.$preselectedPatient->phone : ''),
                departmentId: '', doctorId: @json($preselectedDoctor?->id ?? ''), date: '{{ now()->toDateString() }}',
                slots: [], selectedSlot: '', loading: false, onLeave: false, fee: 0,
                visibleDoctors: allDoctors,
                get doctorName() { const d = allDoctors.find(d => d.id == this.doctorId); return d ? d.name : ''; },
                get slotLabel() { const s = this.slots.find(s => s.start === this.selectedSlot); return s ? s.label : ''; },
                get dateLabel() { return this.date ? new Date(this.date + 'T00:00:00').toLocaleDateString('en-GB') : '—'; },
                filterDoctors() {
                    this.visibleDoctors = this.departmentId ? allDoctors.filter(d => d.department_id == this.departmentId) : allDoctors;
                    if (this.doctorId && !this.visibleDoctors.find(d => d.id == this.doctorId)) { this.doctorId = ''; this.slots = []; this.selectedSlot = ''; }
                },
                async searchPatients() {
                    if (this.q.length < 2) { this.results = []; return; }
                    const res = await fetch('{{ route('patients.search') }}?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();
                    this.results = data.results || [];
                },
                pickPatient(r) { this.patientId = r.id; this.patientName = r.full_name; this.patientMeta = r.mr_number + ' · ' + r.phone; this.q = r.full_name; this.results = []; },
                async loadSlots() {
                    this.selectedSlot = '';
                    if (!this.doctorId || !this.date) { this.slots = []; return; }
                    this.loading = true;
                    const res = await fetch('{{ route('appointments.slots') }}?doctor_id=' + this.doctorId + '&date=' + this.date, { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();
                    this.slots = data.slots || [];
                    this.onLeave = data.doctor?.on_leave || false;
                    this.fee = data.doctor?.fee || 0;
                    this.loading = false;
                },
                init() { if (this.doctorId) this.loadSlots(); }
            }
        }
    </script>
</x-app-layout>
