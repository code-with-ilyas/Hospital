<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('appointments.index') }}" class="hover:text-navy-900 dark:hover:text-white">Appointments</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Reschedule</span>
        </nav>
        <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Reschedule Appointment</h1><div class="teal-rule !mt-3"></div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3" x-data="rescheduleForm()">
        <div class="card overflow-hidden lg:col-span-1">
            <div class="bg-gradient-to-r from-navy-900 via-navy-800 to-tealmed-700 px-6 py-5 text-white">
                <p class="text-[11px] font-bold uppercase tracking-eyebrow text-tealmed-300">Current Booking</p>
                <p class="mt-1 font-display text-xl font-semibold">{{ $appointment->patient->full_name }}</p>
                <p class="text-sm text-tealmed-200">{{ $appointment->patient->mr_number }} · {{ $appointment->doctor->name }}</p>
            </div>
            <div class="space-y-3 p-6 text-sm">
                <div class="flex justify-between"><span class="text-slate-500">Current date</span><span class="font-semibold">{{ $appointment->date->format('d-m-Y') }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Current slot</span><span class="font-semibold">{{ $appointment->slotLabel() }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Fee</span><span class="font-semibold text-tealmed-600">Rs {{ number_format($appointment->fee) }}</span></div>
                <p class="rounded-xl bg-navy-50 px-3 py-2 text-xs text-navy-700 dark:bg-navy-800 dark:text-slate-300">Rescheduling frees the old slot immediately and links the new booking to this one.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('appointments.reschedule', $appointment) }}" class="card p-6 lg:col-span-2">
            @csrf
            <input type="hidden" name="slot_start" x-model="selectedSlot">
            <div class="max-w-xs">
                <label class="hms-label">New date</label>
                <input type="date" name="date" x-model="date" min="{{ now()->toDateString() }}" @change="loadSlots()" required class="hms-input">
            </div>
            <h2 class="mt-6 font-bold text-slate-900 dark:text-white">Free slots</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4">
                <p x-show="loading" class="p-4 text-center text-sm text-slate-500">Loading slots…</p>
                <p x-show="!loading && slots.length === 0" x-cloak class="rounded-2xl bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 ring-1 ring-amber-100">No free clinic slots on this date.</p>
                <div x-show="slots.length" x-cloak class="grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-5">
                    <template x-for="slot in slots" :key="slot.start">
                        <button type="button" :disabled="!slot.available" @click="selectedSlot = slot.start"
                                :class="selectedSlot === slot.start ? 'bg-navy-900 text-white ring-navy-900 dark:bg-white dark:text-navy-900' : (slot.available ? 'bg-white text-navy-900 ring-navy-200 hover:bg-tealmed-50 dark:bg-navy-900 dark:text-slate-100 dark:ring-navy-700' : 'cursor-not-allowed bg-slate-50 text-slate-300 line-through ring-slate-100 dark:bg-navy-800/50 dark:text-slate-600 dark:ring-navy-800')"
                                class="rounded-xl px-2 py-2.5 text-sm font-semibold ring-1 transition" x-text="slot.label"></button>
                    </template>
                </div>
            </div>
            <div class="mt-6 flex flex-wrap gap-2">
                <button :disabled="!selectedSlot" class="btn-primary disabled:cursor-not-allowed disabled:opacity-50"><x-icon name="calendar-check" class="h-4 w-4" /> Reschedule</button>
                <a href="{{ route('appointments.index', ['date' => $appointment->date->toDateString()]) }}" class="btn-ghost">Back</a>
            </div>
        </form>
    </div>

    <script>
        function rescheduleForm() {
            return {
                date: '{{ now()->toDateString() }}', slots: [], selectedSlot: '', loading: false,
                async loadSlots() {
                    this.selectedSlot = ''; this.loading = true;
                    const res = await fetch('{{ route('appointments.slots') }}?doctor_id={{ $appointment->doctor_id }}&date=' + this.date, { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();
                    this.slots = data.slots || [];
                    this.loading = false;
                },
                init() { this.loadSlots(); }
            }
        }
    </script>
</x-app-layout>
