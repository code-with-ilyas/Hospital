<x-portal-layout title="Book Appointment">
    <p class="eyebrow">Patient Portal</p>
    <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900">Book Appointment</h1><div class="teal-rule !mt-3"></div>
    <p class="mt-1 text-sm text-slate-500">Choose a doctor and date, then pick a free slot. You will get a confirmation message on WhatsApp/SMS.</p>

    <form method="POST" action="{{ route('portal.appointments.store') }}" class="card mt-5 space-y-4 p-5" x-data="portalBooking()" x-init="loadSlots()">
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="hms-label" for="doctor_id">Doctor</label>
                <select id="doctor_id" name="doctor_id" class="hms-input w-full" x-model="doctorId" @change="loadSlots()" required>
                    <option value="">Select a doctor…</option>
                    @foreach($doctors as $doctor)
                        <option value="{{ $doctor->id }}" @selected(old('doctor_id') == $doctor->id)>{{ $doctor->name }}@if($doctor->department) — {{ $doctor->department->name }}@endif</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="hms-label" for="date">Date</label>
                <input id="date" name="date" type="date" min="{{ now()->toDateString() }}" value="{{ old('date', now()->addDay()->toDateString()) }}" class="hms-input w-full" x-model="date" @change="loadSlots()" required>
            </div>
        </div>

        <div>
            <label class="hms-label">Available Slots</label>
            <input type="hidden" name="slot_start" x-model="slotStart">
            <p x-show="loading" class="text-sm text-slate-500">Loading slots…</p>
            <p x-show="!loading && slots.length === 0" class="rounded-xl bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 ring-1 ring-amber-100">No slots on this date (doctor off, on leave, or fully booked). Please try another date or doctor.</p>
            <div class="flex flex-wrap gap-2" x-show="slots.length > 0">
                <template x-for="slot in slots" :key="slot.start">
                    <button type="button" :disabled="!slot.available" @click="slotStart = slot.start"
                        class="rounded-xl px-3 py-2 text-xs font-bold ring-1 transition"
                        :class="slotStart === slot.start ? 'bg-navy-900 text-white ring-navy-900' : (slot.available ? 'bg-white text-slate-700 ring-slate-200 hover:ring-tealmed-500' : 'cursor-not-allowed bg-slate-100 text-slate-400 ring-slate-100 line-through')"
                        x-text="slot.label"></button>
                </template>
            </div>
            @error('slot_start')<p class="mt-2 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="hms-label" for="type">Visit Type</label>
                <select id="type" name="type" class="hms-input w-full">
                    @foreach(\App\Models\Appointment::TYPES as $value => $label)
                        <option value="{{ $value }}" @selected(old('type', 'consultation') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="hms-label" for="notes">Notes (optional)</label>
                <input id="notes" name="notes" value="{{ old('notes') }}" class="hms-input w-full" placeholder="Reason for visit…">
            </div>
        </div>

        <button class="btn-primary w-full py-3" :disabled="!slotStart"><x-icon name="check" class="h-5 w-5" /> Confirm Booking</button>
    </form>

    <script>
        function portalBooking() {
            return {
                doctorId: @js(old('doctor_id', '')),
                date: @js(old('date', now()->addDay()->toDateString())),
                slotStart: @js(old('slot_start', '')),
                slots: [],
                loading: false,
                async loadSlots() {
                    if (!this.doctorId || !this.date) { this.slots = []; return; }
                    this.loading = true;
                    try {
                        const res = await fetch(`{{ route('portal.appointments.slots') }}?doctor_id=${this.doctorId}&date=${this.date}`, { headers: { 'Accept': 'application/json' } });
                        const data = await res.json();
                        this.slots = data.slots || [];
                        if (!this.slots.some(s => s.start === this.slotStart && s.available)) this.slotStart = '';
                    } catch (e) { this.slots = []; }
                    this.loading = false;
                }
            };
        }
    </script>
</x-portal-layout>
