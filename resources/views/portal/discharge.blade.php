<x-portal-layout title="Discharge Summary">
    <a href="{{ route('portal.discharges') }}" class="text-xs font-semibold text-medical-600 hover:underline">← Back to discharge summaries</a>
    <div class="mt-2 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="eyebrow">Patient Portal</p>
            <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900">Discharge Summary</h1><div class="teal-rule !mt-3"></div>
            <p class="mt-1 text-sm text-slate-500">{{ $admission->admission_number }} · {{ $admission->doctor?->name }}</p>
        </div>
        <a href="{{ route('portal.discharge.pdf', $admission) }}" class="btn-primary"><x-icon name="download" class="h-4 w-4" /> Download PDF</a>
    </div>

    <div class="card mt-5 p-5">
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Admitted</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $admission->admitted_at?->format('d-m-Y h:i A') }}</dd></div>
            <div><dt class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Discharged</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $admission->discharged_at?->format('d-m-Y h:i A') }}</dd></div>
            <div><dt class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Ward / Bed</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $admission->ward?->name ?? '—' }}@if($admission->bed) · Bed {{ $admission->bed->bed_number }}@endif</dd></div>
            <div><dt class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Condition at Discharge</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $admission->discharge_condition ?? '—' }}</dd></div>
            @if($admission->follow_up_date)
                <div><dt class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Follow-up Date</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $admission->follow_up_date->format('d-m-Y') }}</dd></div>
            @endif
        </dl>
        <div class="mt-5 border-t border-slate-100 pt-4">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Summary</p>
            <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-700">{{ $admission->discharge_summary }}</p>
        </div>
    </div>
</x-portal-layout>
