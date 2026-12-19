<x-portal-layout title="My Reports">
    <p class="eyebrow">Patient Portal</p>
    <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900">My Reports</h1><div class="teal-rule !mt-3"></div>
    <p class="mt-1 text-sm text-slate-500">Verified lab and radiology reports can be downloaded. Reports still under review show as <strong>Not Yet Visible</strong> — results appear only after doctor/lab verification.</p>

    <form method="GET" class="card mt-5 flex items-center gap-3 p-4">
        <x-icon name="search" class="h-5 w-5 shrink-0 text-slate-400" />
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Search my reports by test name…" class="hms-input w-full border-0 !shadow-none focus:!ring-0" @input.debounce.400ms="$el.form.requestSubmit()">
        <span class="shrink-0 text-xs font-bold text-tealmed-600">● Live</span>
    </form>

    <div class="mt-4 space-y-3">
        @forelse($reports as $row)
            <div class="card flex flex-wrap items-center gap-3 p-4 {{ $row['verified'] ? '' : 'bg-amber-50/60' }}">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl {{ $row['kind'] === 'lab' ? 'bg-medical-50 text-medical-600' : 'bg-violet-50 text-violet-600' }}">
                    <x-icon :name="$row['kind'] === 'lab' ? 'flask-conical' : 'scan'" class="h-5 w-5" />
                </span>
                <span class="min-w-0 grow basis-[calc(100%-3.75rem)] sm:basis-auto">
                    <span class="block text-sm font-bold text-slate-800">{{ $row['name'] }} — {{ $row['kind'] === 'lab' ? 'Lab Report' : 'Radiology Report' }}</span>
                    <span class="block text-xs text-slate-500">{{ $row['number'] }} · {{ \Illuminate\Support\Carbon::parse($row['date'])->format('d-m-Y') }}@if(!$row['verified']) · Report under review — verification pending @endif</span>
                </span>
                @if($row['verified'])
                    <span class="badge bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100">Verified ✓</span>
                    <a href="{{ $row['kind'] === 'lab' ? route('portal.reports.lab.pdf', $row['id']) : route('portal.reports.radiology.pdf', $row['id']) }}" class="btn-primary px-3 py-1.5 text-xs"><x-icon name="download" class="h-3.5 w-3.5" /> Download</a>
                @else
                    <span class="badge bg-amber-50 text-amber-700 ring-1 ring-amber-100">Not Yet Visible</span>
                @endif
            </div>
        @empty
            <div class="card p-10 text-center">
                <p class="font-bold text-slate-800">No reports yet</p>
                <p class="mt-1 text-sm text-slate-500">When your lab or radiology report is verified, it will appear here for download.</p>
            </div>
        @endforelse
    </div>
    <div class="mt-4">{{ $reports->links() }}</div>
</x-portal-layout>
