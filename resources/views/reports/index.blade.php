<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Reports &amp; Analytics</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 7 · Reports</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Reports Center</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Department-wise reports with date filters — every report exports to branded PDF, Excel and print from the same numbers you see on screen.</p>
            </div>
            <a href="{{ route('reports.analytics') }}" class="btn-teal"><x-icon name="bar-chart-3" class="h-4 w-4" /> Analytics Dashboard</a>
        </div>
    </x-slot>

    @forelse($groups as $group => $reports)
        <h2 class="mt-8 font-bold text-slate-900 first:mt-0 dark:text-white">{{ $group }}</h2><div class="teal-rule !mt-2"></div>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach($reports as $report)
                <a href="{{ route('reports.show', $report['key']) }}" class="card group p-5 transition duration-300 hover:-translate-y-0.5 hover:border-tealmed-600/50 hover:shadow-lift">
                    <div class="flex items-start justify-between gap-3">
                        <span class="flex h-11 w-11 items-center justify-center rounded-full bg-tealmed-50 text-tealmed-600 ring-1 ring-tealmed-100 dark:bg-tealmed-950/50 dark:ring-tealmed-900">
                            <x-icon :name="$report['icon']" class="h-5 w-5" />
                        </span>
                        @if($report['financial'])
                            <span class="badge bg-amber-50 text-amber-700 ring-1 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300">Financial</span>
                        @endif
                    </div>
                    <p class="mt-4 font-bold text-navy-900 group-hover:underline dark:text-white">{{ $report['title'] }}</p>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $report['description'] }}</p>
                    <p class="mt-3 flex items-center gap-1 text-xs font-semibold text-tealmed-600">Open report <x-icon name="arrow-right" class="h-3.5 w-3.5" /></p>
                </a>
            @endforeach
        </div>
    @empty
        <div class="card p-10 text-center">
            <x-icon name="bar-chart-3" class="mx-auto h-10 w-10 text-slate-300" />
            <p class="mt-3 font-semibold text-slate-700 dark:text-slate-200">No reports available for your role yet.</p>
            <p class="mt-1 text-sm text-slate-500">Ask the Hospital Administrator to grant the relevant module permissions.</p>
        </div>
    @endforelse
</x-app-layout>
