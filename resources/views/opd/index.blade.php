<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">OPD</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 2B · Outpatient</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">OPD Queue</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ \Illuminate\Support\Carbon::parse($date)->format('l, d-m-Y') }} · {{ $counts['waiting'] }} waiting · {{ $counts['in_consultation'] }} in consultation · {{ $counts['completed'] }} completed.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <span class="badge bg-amber-50 px-3 py-2 text-amber-700 ring-1 ring-amber-100">Waiting: {{ $counts['waiting'] }}</span>
                <span class="badge bg-tealmed-50 px-3 py-2 text-tealmed-700 ring-1 ring-tealmed-100">In Consultation: {{ $counts['in_consultation'] }}</span>
                <span class="badge bg-emerald-50 px-3 py-2 text-emerald-700 ring-1 ring-emerald-100">Completed: {{ $counts['completed'] }}</span>
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input type="date" name="date" value="{{ $date }}" class="hms-input w-auto" onchange="this.form.submit()">
        <select name="doctor_id" class="hms-input w-auto" onchange="this.form.submit()">
            <option value="">All Doctors</option>
            @foreach($doctors as $doctor)
                <option value="{{ $doctor->id }}" @selected($doctorId == $doctor->id)>{{ $doctor->name }}@if($doctor->department) · {{ $doctor->department->name }}@endif</option>
            @endforeach
        </select>
        <select name="status" class="hms-input w-auto" onchange="this.form.submit()">
            <option value="">All Statuses</option>
            @foreach(\App\Models\OpdVisit::STATUSES as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @if($myDoctorId)<span class="badge bg-navy-50 px-3 py-2 text-navy-700 ring-1 ring-navy-100 dark:bg-navy-800 dark:text-slate-200">Your queue is selected</span>@endif
    </form>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2">
            <div class="table-wrap"><div class="table-scroll"><table class="hms-table">
                <thead><tr><th>Token</th><th>Patient</th><th>Doctor</th><th>Status</th><th>Bill</th><th class="text-right">Actions</th></tr></thead>
                <tbody>
                    @forelse($visits as $visit)
                        <tr class="{{ $visit->status === 'in_consultation' ? 'bg-tealmed-50/60 dark:bg-tealmed-950/20' : '' }}">
                            <td>
                                <span class="flex h-11 w-11 items-center justify-center rounded-2xl text-sm font-extrabold {{ $visit->status === 'in_consultation' ? 'bg-tealmed-600 text-white' : ($visit->status === 'waiting' ? 'bg-navy-900 text-white dark:bg-white dark:text-navy-900' : 'bg-slate-100 text-slate-500 dark:bg-navy-800') }}">{{ $visit->token }}</span>
                                <span class="mt-1 block text-[11px] text-slate-400">{{ $visit->checked_in_at?->format('g:i A') }}</span>
                            </td>
                            <td>
                                <a href="{{ route('patients.show', $visit->patient) }}" class="font-semibold text-navy-900 hover:underline dark:text-white">{{ $visit->patient->full_name }}</a>
                                <span class="block text-xs text-slate-400">{{ $visit->patient->mr_number }} · {{ $visit->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$visit->patient->gender] ?? $visit->patient->gender }}</span>
                                @if($visit->patient->allergies)<span class="mt-1 inline-flex badge bg-red-50 text-red-700 ring-1 ring-red-100">Allergy: {{ $visit->patient->allergies }}</span>@endif
                                @if($visit->chief_complaint)<span class="block max-w-[220px] truncate text-xs text-slate-500" title="{{ $visit->chief_complaint }}">{{ $visit->chief_complaint }}</span>@endif
                            </td>
                            <td>{{ $visit->doctor->name }}<span class="block text-xs text-slate-400">{{ \App\Models\OpdVisit::SOURCES[$visit->source] ?? $visit->source }}</span></td>
                            <td>
                                @php $tone = ['waiting'=>'bg-amber-50 text-amber-700 ring-amber-100','in_consultation'=>'bg-tealmed-50 text-tealmed-700 ring-tealmed-100','completed'=>'bg-emerald-50 text-emerald-700 ring-emerald-100','cancelled'=>'bg-red-50 text-red-700 ring-red-100'][$visit->status] ?? 'bg-slate-100 text-slate-500'; @endphp
                                <span class="badge ring-1 {{ $tone }}">{{ $visit->statusLabel() }}</span>
                                @if($visit->bpLabel())<span class="mt-1 block text-xs text-slate-400">BP {{ $visit->bpLabel() }}@if($visit->pulse) · Pulse {{ $visit->pulse }}@endif</span>@endif
                            </td>
                            <td>
                                @if($visit->bill)
                                    <span class="font-semibold">Rs {{ number_format($visit->bill->total) }}</span>
                                    <span class="badge ring-1 {{ $visit->bill->status === 'paid' ? 'bg-emerald-50 text-emerald-700 ring-emerald-100' : ($visit->bill->status === 'partial' ? 'bg-amber-50 text-amber-700 ring-amber-100' : 'bg-red-50 text-red-700 ring-red-100') }}">{{ ucfirst($visit->bill->status) }}</span>
                                    @if($visit->bill->balance() > 0)<span class="block text-xs text-slate-400">Balance Rs {{ number_format($visit->bill->balance()) }}</span>@endif
                                @else
                                    <span class="text-xs text-slate-400">Bill on completion</span>
                                @endif
                            </td>
                            <td>
                                <div class="flex flex-wrap justify-end gap-1.5">
                                    @if($visit->status === 'waiting')
                                        @can('opd.update')
                                            <form method="POST" action="{{ route('opd.callNext', $visit) }}">@csrf<button class="rounded-full bg-tealmed-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-tealmed-500">Call In</button></form>
                                        @endcan
                                        <a href="{{ route('opd.consultation', $visit) }}" class="rounded-full border border-slate-300 px-3 py-1.5 text-xs font-semibold text-navy-900 hover:bg-navy-50 dark:border-navy-700 dark:text-slate-100 dark:hover:bg-navy-800">Vitals / Open</a>
                                    @elseif($visit->status === 'in_consultation')
                                        <a href="{{ route('opd.consultation', $visit) }}" class="rounded-full bg-navy-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-navy-800 dark:bg-white dark:text-navy-900">Consult</a>
                                    @elseif($visit->status === 'completed')
                                        <a href="{{ route('opd.consultation', $visit) }}" class="rounded-full border border-slate-300 px-3 py-1.5 text-xs font-semibold text-navy-900 hover:bg-navy-50 dark:border-navy-700 dark:text-slate-100 dark:hover:bg-navy-800">View Visit</a>
                                        @if($visit->prescription)<a href="{{ route('opd.prescription.print', $visit) }}" target="_blank" class="rounded-full bg-tealmed-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-tealmed-500">Prescription</a>@endif
                                        @if($visit->bill)<a href="{{ route('opd.receipt', $visit) }}" target="_blank" class="rounded-full border border-slate-300 px-3 py-1.5 text-xs font-semibold text-navy-900 hover:bg-navy-50 dark:border-navy-700 dark:text-slate-100 dark:hover:bg-navy-800">Receipt</a>@endif
                                    @endif
                                </div>
                                @if($visit->bill && $visit->bill->balance() > 0 && $visit->status === 'completed')
                                    @canany(['opd.update', 'billing.update'])
                                        <form method="POST" action="{{ route('opd.payment', $visit) }}" class="mt-2 flex flex-wrap justify-end gap-1.5">
                                            @csrf
                                            <input name="amount" type="number" step="0.01" min="0.01" value="{{ $visit->bill->balance() }}" required class="hms-input !w-24 !px-2 !py-1.5 text-xs" title="Amount">
                                            <select name="payment_method" class="hms-input !w-auto !px-2 !py-1.5 text-xs"><option value="cash">Cash</option><option value="card">Card</option><option value="bank">Bank</option></select>
                                            <button class="rounded-full bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500">Collect</button>
                                        </form>
                                    @endcanany
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-slate-500">No OPD visits for this date. Check in an appointment or register a walk-in to start the queue.</td></tr>
                    @endforelse
                </tbody>
            </table></div></div>
        </div>

        {{-- Walk-in registration --}}
        <div class="space-y-6">
            @can('opd.create')
                <div class="card p-6" x-data="walkInForm()">
                    <h2 class="font-bold text-slate-900 dark:text-white">Walk-in Registration</h2><div class="teal-rule !mt-2"></div>
                    <p class="mt-2 text-xs text-slate-500">Search an existing patient, or quick-register with just name + phone. A token is issued instantly.</p>
                    <form method="POST" action="{{ route('opd.walkIn') }}" class="mt-4 space-y-3">
                        @csrf
                        <input type="hidden" name="patient_id" x-model="patientId">
                        <div class="relative">
                            <label class="hms-label">Existing patient</label>
                            <input x-model="q" @input.debounce.300ms="search()" placeholder="Search MR / name / phone…" class="hms-input" autocomplete="off">
                            <div x-show="results.length" x-cloak class="absolute inset-x-0 top-full z-20 mt-1 overflow-hidden rounded-2xl border border-navy-200/80 bg-white shadow-lift dark:border-navy-800 dark:bg-navy-900">
                                <template x-for="r in results" :key="r.id">
                                    <button type="button" @click="pick(r)" class="block w-full px-4 py-2.5 text-left text-sm hover:bg-navy-50 dark:hover:bg-navy-800"><span class="font-semibold" x-text="r.full_name"></span> <span class="text-xs text-slate-400" x-text="r.mr_number + ' · ' + r.phone"></span></button>
                                </template>
                            </div>
                            <p x-show="patientName" x-cloak class="mt-1 text-xs font-semibold text-tealmed-600" x-text="'Selected: ' + patientName"></p>
                        </div>
                        <div class="rounded-2xl bg-slate-50 p-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                            <p class="text-xs font-bold uppercase tracking-wide text-slate-400">Or quick-register (new patient)</p>
                            <div class="mt-2 grid gap-2">
                                <input name="quick_name" class="hms-input" placeholder="Full name">
                                <div class="grid grid-cols-2 gap-2">
                                    <input name="quick_phone" class="hms-input" placeholder="Phone">
                                    <select name="quick_gender" class="hms-input"><option value="male">Male</option><option value="female">Female</option><option value="other">Other</option></select>
                                </div>
                            </div>
                        </div>
                        <div><label class="hms-label">Doctor</label>
                            <select name="doctor_id" required class="hms-input"><option value="">Select doctor</option>@foreach($doctors as $doctor)<option value="{{ $doctor->id }}" @selected($doctorId == $doctor->id)>{{ $doctor->name }} · Rs {{ number_format($doctor->consultation_fee) }}</option>@endforeach</select>
                        </div>
                        <div><label class="hms-label">Chief complaint</label><input name="chief_complaint" class="hms-input" placeholder="e.g. Fever, headache…"></div>
                        <button class="btn-primary w-full"><x-icon name="plus" class="h-4 w-4" /> Register &amp; Issue Token</button>
                    </form>
                </div>
            @endcan

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">How OPD Works</h2><div class="teal-rule !mt-2"></div>
                <ol class="mt-3 list-decimal space-y-2 pl-5 text-sm text-slate-600 dark:text-slate-300">
                    <li>Reception checks in an appointment or registers a walk-in — a token is issued.</li>
                    <li>Nurse records vitals from the visit screen.</li>
                    <li>Doctor calls the patient in, consults, writes the prescription.</li>
                    <li>Completing the visit creates the OPD bill; cashier/reception collects payment.</li>
                </ol>
                <a href="{{ route('appointments.index') }}" class="btn-ghost mt-4 w-full"><x-icon name="calendar-days" class="h-4 w-4" /> Today's Appointments</a>
            </div>
        </div>
    </div>

    <script>
        function walkInForm() {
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
