<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('admissions.index') }}" class="hover:text-navy-900 dark:hover:text-white">Admissions (IPD)</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('admissions.show', $admission) }}" class="hover:text-navy-900 dark:hover:text-white">{{ $admission->admission_number }}</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Transfer Bed</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 3A · Bed Transfer</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Transfer Bed</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $admission->patient->full_name }} ({{ $admission->patient->mr_number }}) is currently at {{ $admission->ward->name }} Bed {{ $admission->bed->bed_number }}.</p>
            </div>
            <a href="{{ route('admissions.show', $admission) }}" class="btn-ghost"><x-icon name="arrow-left" class="h-4 w-4" /> Back to IPD Detail</a>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('admissions.transfer', $admission) }}" x-data="transferForm()">
        @csrf
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="card p-6 lg:col-span-2">
                <h2 class="font-bold text-slate-900 dark:text-white">Move To</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="hms-label">Ward *</label>
                        <select x-model="wardId" @change="loadBeds()" class="hms-input" required>
                            <option value="">Select ward…</option>
                            @foreach($wards as $ward)<option value="{{ $ward->id }}">{{ $ward->name }} ({{ $ward->beds->count() }} free)</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="hms-label">Available bed *</label>
                        <select name="bed_id" x-model="bedId" class="hms-input" required>
                            <option value="" x-text="wardId ? (beds.length ? 'Select bed…' : 'No free beds in this ward') : 'Select a ward first'"></option>
                            <template x-for="b in beds" :key="b.id">
                                <option :value="b.id" x-text="'Bed ' + b.bed_number + ' · ' + b.bed_type + ' · PKR ' + Number(b.daily_charge).toLocaleString() + '/day'"></option>
                            </template>
                        </select>
                        @error('bed_id')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label class="hms-label">Reason for transfer</label>
                        <textarea name="reason" rows="3" class="hms-input" placeholder="e.g. Needs closer monitoring, family requested private room…">{{ old('reason') }}</textarea>
                    </div>
                </div>
                <div class="mt-5 rounded-2xl bg-tealmed-50 px-4 py-3 text-sm text-tealmed-800 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:text-tealmed-300 dark:ring-tealmed-900">
                    Transfer history is saved permanently: old bed, new bed, time and who moved the patient. The old bed moves to <strong>Cleaning</strong> — staff mark it Available after housekeeping.
                </div>
            </div>

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Transfer Summary</h2><div class="teal-rule !mt-2"></div>
                <dl class="mt-4 space-y-2.5 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Patient</dt><dd class="text-right font-semibold">{{ $admission->patient->full_name }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">From</dt><dd class="text-right font-semibold">{{ $admission->ward->name }} · Bed {{ $admission->bed->bed_number }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">To</dt><dd class="text-right font-semibold" x-text="bedLabel || '—'"></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Doctor</dt><dd class="text-right font-semibold">{{ $admission->doctor->name }}</dd></div>
                </dl>
                <button class="btn-teal mt-5 w-full"><x-icon name="arrow-right-left" class="h-4 w-4" /> Transfer Patient</button>
            </div>
        </div>
    </form>

    <script>
        function transferForm() {
            return {
                wardId: '', bedId: '', beds: [],
                get selectedBed() { return this.beds.find(b => b.id == this.bedId); },
                get bedLabel() { const s = document.querySelector('select[x-model="wardId"]'); const w = s ? s.options[s.selectedIndex]?.text : ''; return this.selectedBed ? (w.split(' (')[0] + ' · Bed ' + this.selectedBed.bed_number) : ''; },
                async loadBeds() {
                    this.bedId = ''; this.beds = [];
                    if (!this.wardId) return;
                    const res = await fetch('{{ route('admissions.availableBeds') }}?ward_id=' + this.wardId, { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();
                    this.beds = data.beds || [];
                }
            }
        }
    </script>
</x-app-layout>
