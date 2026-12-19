<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Doctor Performance</span>
        </nav>
        <p class="eyebrow">Phase 5B · HR &amp; Payroll</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Doctor Performance</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Collected revenue is the doctor's proportional share of payments actually received (net of refunds) — unpaid baqaya is excluded.</p>
    </x-slot>
    <form method="GET" action="{{ route('hr.doctor-performance') }}" class="mb-4 flex flex-wrap items-end gap-3">
        <div><label class="hms-label">From</label><input name="from" type="date" value="{{ $from }}" class="hms-input"></div>
        <div><label class="hms-label">To</label><input name="to" type="date" value="{{ $to }}" class="hms-input"></div>
        @can('hr.payroll')<div><label class="hms-label">Doctor</label><select name="doctor_id" class="hms-input"><option value="">All doctors</option>@foreach($doctors as $d)<option value="{{ $d->id }}" @selected(request('doctor_id') == $d->id)>{{ $d->name }}</option>@endforeach</select></div>@endcan
        <button class="btn-teal">View</button>
    </form>
    <div class="table-wrap"><div class="overflow-x-hidden"><table class="hms-table w-full">
        <thead><tr><th>Doctor</th><th>Consultations</th><th class="hidden sm:table-cell">Admissions</th><th class="hidden md:table-cell">Surgeries</th><th>Collected Revenue</th><th>Commission</th></tr></thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td class="max-w-[220px]"><span class="block truncate font-semibold">{{ $row['doctor']->name }}</span><span class="block text-xs text-slate-500">{{ $row['doctor']->specialization }} · {{ rtrim(rtrim(number_format($row['commission_percent'], 2), '0'), '.') }}%</span></td>
                    <td>{{ $row['consultations'] }}</td>
                    <td class="hidden sm:table-cell">{{ $row['admissions'] }}</td>
                    <td class="hidden md:table-cell">{{ $row['surgeries'] }}</td>
                    <td class="whitespace-nowrap font-semibold">{{ \App\Support\Money::pkr($row['collected_base_paisa']) }}</td>
                    <td class="whitespace-nowrap font-bold text-tealmed-700">{{ \App\Support\Money::pkr($row['commission_paisa']) }}</td>
                </tr>
            @empty<tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">No doctors found.</td></tr>@endforelse
        </tbody>
    </table></div></div>
</x-app-layout>
