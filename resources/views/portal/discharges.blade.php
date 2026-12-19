<x-portal-layout title="My Discharge Summaries">
    <p class="eyebrow">Patient Portal</p>
    <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900">Discharge Summaries</h1><div class="teal-rule !mt-3"></div>

    <div class="mt-5 space-y-3">
        @forelse($admissions as $admission)
            <div class="card flex flex-wrap items-center gap-3 p-4">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-medical-50 text-medical-600"><x-icon name="file-text" class="h-5 w-5" /></span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-bold text-slate-800">{{ $admission->admission_number }} — {{ $admission->ward?->name ?? 'IPD Stay' }}@if($admission->bed) · Bed {{ $admission->bed->bed_number }}@endif</span>
                    <span class="block text-xs text-slate-500">Admitted {{ $admission->admitted_at?->format('d-m-Y') }} · Discharged {{ $admission->discharged_at?->format('d-m-Y') }} · {{ $admission->doctor?->name }}</span>
                </span>
                <a href="{{ route('portal.discharge', $admission) }}" class="btn-ghost px-3 py-1.5 text-xs">View</a>
                <a href="{{ route('portal.discharge.pdf', $admission) }}" class="btn-primary px-3 py-1.5 text-xs"><x-icon name="download" class="h-3.5 w-3.5" /> PDF</a>
            </div>
        @empty
            <div class="card p-10 text-center">
                <p class="font-bold text-slate-800">No discharge summaries yet</p>
                <p class="mt-1 text-sm text-slate-500">After an inpatient stay, your discharge summary will appear here.</p>
            </div>
        @endforelse
    </div>
    <div class="mt-4">{{ $admissions->links() }}</div>
</x-portal-layout>
