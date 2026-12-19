<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('admissions.index') }}" class="hover:text-navy-900 dark:hover:text-white">Admissions (IPD)</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('admissions.show', $admission) }}" class="hover:text-navy-900 dark:hover:text-white">{{ $admission->admission_number }}</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Discharge</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 3A · Discharge</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Discharge Patient</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $admission->patient->full_name }} ({{ $admission->patient->mr_number }}) · {{ $admission->ward->name }} Bed {{ $admission->bed->bed_number }} · Day {{ $admission->dayOfStay() }} · {{ $admission->doctor->name }}</p>
            </div>
            <a href="{{ route('admissions.show', $admission) }}" class="btn-ghost"><x-icon name="arrow-left" class="h-4 w-4" /> Back to IPD Detail</a>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('admissions.discharge', $admission) }}">
        @csrf
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="card p-6 lg:col-span-2">
                <h2 class="font-bold text-slate-900 dark:text-white">Discharge Summary</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="hms-label">Outcome *</label>
                        <select name="outcome" class="hms-input" required>
                            @foreach(\App\Models\Admission::OUTCOMES as $value)<option value="{{ $value }}" @selected(old('outcome', 'discharged') === $value)>{{ \App\Models\Admission::STATUSES[$value] }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="hms-label">Condition at discharge</label>
                        <select name="discharge_condition" class="hms-input">
                            <option value="">—</option>
                            @foreach(\App\Models\Admission::DISCHARGE_CONDITIONS as $value => $label)<option value="{{ $value }}" @selected(old('discharge_condition', 'stable') === $value)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="hms-label">Discharge date &amp; time</label>
                        <input name="discharged_at" type="datetime-local" value="{{ old('discharged_at', now()->format('Y-m-d\TH:i')) }}" class="hms-input">
                    </div>
                    <div>
                        <label class="hms-label">Follow-up date</label>
                        <input name="follow_up_date" type="date" value="{{ old('follow_up_date') }}" class="hms-input">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="hms-label">Discharge summary *</label>
                        <textarea name="discharge_summary" rows="7" class="hms-input" placeholder="Treatment given, condition on discharge, medicines and advice for home, warning signs to return for…" required>{{ old('discharge_summary') }}</textarea>
                        @error('discharge_summary')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="mt-5 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-100 dark:bg-amber-950/30 dark:text-amber-300 dark:ring-amber-900">
                    Saving closes this admission and moves <strong>Bed {{ $admission->bed->bed_number }}</strong> to <strong>Cleaning</strong>. The discharge summary can be printed or downloaded as PDF right after — print returns to the patient's IPD page.
                </div>
            </div>

            <div class="space-y-6">
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Stay Summary</h2><div class="teal-rule !mt-2"></div>
                    <dl class="mt-4 space-y-2.5 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Admitted</dt><dd class="text-right font-semibold">{{ $admission->admitted_at->format('d-m-Y') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Length of stay</dt><dd class="text-right font-semibold">{{ $admission->dayOfStay() }} day(s)</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Diagnosis</dt><dd class="max-w-[180px] truncate text-right font-semibold" title="{{ $admission->diagnosis }}">{{ $admission->diagnosis ?: '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Deposit recorded</dt><dd class="text-right font-semibold">PKR {{ number_format($admission->deposit_amount) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Bed charge</dt><dd class="text-right font-semibold">PKR {{ number_format($admission->bed->effectiveDailyCharge()) }}/day</dd></div>
                    </dl>
                    <button class="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-full bg-red-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-red-500"><x-icon name="log-out" class="h-4 w-4" /> Discharge &amp; Free Bed</button>
                    @if(($billingDuePaisa ?? 0) > 0)
                        <div class="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-100 dark:bg-red-950/30 dark:text-red-300">
                            <strong>Balance due (Baqaya): {{ \App\Support\Money::pkr($billingDuePaisa) }}</strong>@if($billingInvoice ?? null) on {{ $billingInvoice->invoice_number }}@endif.
                            Discharge is <strong>not blocked</strong> by baqaya — the balance stays on the patient ledger for follow-up.
                            @if($billingInvoice ?? null)<a href="{{ route('billing.show', $billingInvoice) }}" class="mt-1 block font-semibold underline">Open invoice</a>@endif
                        </div>
                    @elseif($billingInvoice ?? null)
                        <p class="mt-3 text-center text-xs font-semibold text-emerald-600">Billing settled — {{ $billingInvoice->invoice_number }} paid.</p>
                    @else
                        <p class="mt-2 text-center text-[11px] text-slate-400">No invoice yet — create it from Billing after discharge; discharge is never blocked by billing.</p>
                    @endif
                </div>
                @if($admission->patient->allergies)
                    <div class="flex items-start gap-3 rounded-2xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">
                        <x-icon name="siren" class="mt-0.5 h-5 w-5 shrink-0" />
                        <span>Allergy alert: {{ $admission->patient->allergies }} — mention it in the discharge medicines advice.</span>
                    </div>
                @endif
            </div>
        </div>
    </form>
</x-app-layout>
