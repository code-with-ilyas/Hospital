@props(['kpi'])
@php
    $tones = [
        'blue' => 'bg-medical-50 text-medical-600 ring-medical-100 dark:bg-medical-950/50 dark:ring-medical-900',
        'teal' => 'bg-tealmed-50 text-tealmed-600 ring-tealmed-100 dark:bg-tealmed-950/50 dark:ring-tealmed-900',
        'amber' => 'bg-amber-50 text-amber-600 ring-amber-100 dark:bg-amber-950/50 dark:ring-amber-900',
        'red' => 'bg-red-50 text-red-600 ring-red-100 dark:bg-red-950/50 dark:ring-red-900',
    ];
@endphp
<div class="card p-5">
    <div class="flex items-start justify-between gap-3">
        <span class="flex h-11 w-11 items-center justify-center rounded-xl ring-1 {{ $tones[$kpi['tone']] ?? $tones['blue'] }}">
            <x-icon :name="$kpi['icon']" class="h-5 w-5" />
        </span>
        @if(($kpi['phase'] ?? 1) > 1)
            <span class="badge bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400">Phase {{ $kpi['phase'] }}</span>
        @endif
    </div>
    <p class="mt-4 text-2xl font-extrabold text-slate-900 dark:text-white">
        @if(!empty($kpi['money'])) Rs {{ number_format($kpi['value']) }} @else {{ number_format($kpi['value']) }} @endif
    </p>
    <p class="mt-0.5 text-sm font-medium text-slate-500 dark:text-slate-400">{{ $kpi['label'] }}</p>
</div>
