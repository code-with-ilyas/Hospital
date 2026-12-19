@props(['kpi'])
@php
    $tones = [
        'blue' => 'bg-navy-900 text-white ring-navy-900 dark:bg-white dark:text-navy-900 dark:ring-white',
        'teal' => 'bg-tealmed-50 text-tealmed-600 ring-tealmed-100 dark:bg-tealmed-950/50 dark:ring-tealmed-900',
        'amber' => 'bg-amber-50 text-amber-600 ring-amber-100 dark:bg-amber-950/50 dark:ring-amber-900',
        'red' => 'bg-red-50 text-red-600 ring-red-100 dark:bg-red-950/50 dark:ring-red-900',
    ];
@endphp
<div class="card p-5 transition duration-300 hover:-translate-y-0.5 hover:border-tealmed-600/50 hover:shadow-lift">
    <div class="flex items-start justify-between gap-3">
        <span class="flex h-11 w-11 items-center justify-center rounded-full ring-1 {{ $tones[$kpi['tone']] ?? $tones['blue'] }}">
            <x-icon :name="$kpi['icon']" class="h-5 w-5" />
        </span>
        @if(($kpi['phase'] ?? 1) > 1)
            <span class="badge bg-slate-100 text-slate-500 dark:bg-navy-800 dark:text-slate-400">Phase {{ $kpi['phase'] }}</span>
        @endif
    </div>
    <p class="kpi-value mt-4">
        @if(!empty($kpi['money'])) Rs {{ number_format($kpi['value']) }} @elseif(is_numeric($kpi['value'])) {{ number_format($kpi['value']) }} @else {{ $kpi['value'] }} @endif
    </p>
    <p class="mt-1.5 text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ $kpi['label'] }}</p>
    <div class="teal-rule !mt-3 !w-8"></div>
</div>
