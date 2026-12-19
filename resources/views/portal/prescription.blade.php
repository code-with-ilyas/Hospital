<x-portal-layout title="My Prescription">
    <a href="{{ route('portal.visits') }}" class="text-xs font-semibold text-medical-600 hover:underline">← Back to visits</a>
    <div class="mt-2 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="eyebrow">Patient Portal</p>
            <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900">Prescription</h1><div class="teal-rule !mt-3"></div>
            <p class="mt-1 text-sm text-slate-500">{{ $prescription->doctor?->name }}@if($prescription->doctor?->department) · {{ $prescription->doctor->department->name }}@endif · {{ $prescription->visit?->visit_date?->format('d-m-Y') }}</p>
        </div>
        <a href="{{ route('portal.prescription.pdf', $prescription) }}" class="btn-primary"><x-icon name="download" class="h-4 w-4" /> Download PDF</a>
    </div>

    <div class="card mt-5 overflow-hidden">
        <div class="divide-y divide-slate-100">
            @forelse($prescription->items as $item)
                <div class="flex flex-wrap items-center gap-3 p-4">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-tealmed-50 text-tealmed-600"><x-icon name="pill" class="h-5 w-5" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-bold text-slate-800">{{ $item->medicine_name }}</span>
                        <span class="block text-xs text-slate-500">{{ collect([$item->dosage, $item->frequency, $item->duration_days ? $item->duration_days.' day(s)' : null])->filter()->implode(' · ') }}</span>
                        @if(!empty($item->instructions))<span class="block text-xs text-slate-400">{{ $item->instructions }}</span>@endif
                    </span>
                </div>
            @empty
                <p class="p-6 text-center text-sm text-slate-500">No medicines on this prescription.</p>
            @endforelse
        </div>
        @if($prescription->notes)
            <div class="border-t border-slate-100 bg-slate-50 px-4 py-3 text-sm text-slate-600"><strong>Doctor's notes:</strong> {{ $prescription->notes }}</div>
        @endif
    </div>
</x-portal-layout>
