<div class="table-wrap">
    <div class="overflow-x-hidden">
        <table class="hms-table w-full">
            <thead>
                <tr>
                    <th>Patient</th>
                    <th class="hidden sm:table-cell">Ward / Bed</th>
                    <th class="hidden lg:table-cell">Admitting Doctor</th>
                    <th class="hidden md:table-cell">Admitted On</th>
                    <th class="hidden xl:table-cell">Diagnosis</th>
                    <th>Status</th>
                    <th class="text-right">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($admissions as $admission)
                    <tr>
                        <td class="max-w-[240px]">
                            <div class="flex items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-medical-600 to-tealmed-600 text-sm font-bold text-white">{{ $admission->patient->initials() }}</span>
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold text-slate-900 dark:text-white">{{ $admission->patient->full_name }}</span>
                                    <span class="block truncate text-xs text-slate-500">{{ $admission->patient->mr_number }} · {{ $admission->patient->age_label }} · {{ \App\Models\Patient::GENDERS[$admission->patient->gender] ?? $admission->patient->gender }}</span>
                                    <span class="block truncate text-xs text-slate-400">{{ $admission->patient->phone }} · {{ $admission->admission_number }}</span>
                                    <span class="block text-xs font-medium text-slate-500 sm:hidden">{{ $admission->ward->name }} · Bed {{ $admission->bed?->bed_number }}</span>
                                </span>
                            </div>
                        </td>
                        <td class="hidden sm:table-cell">
                            <span class="block font-semibold text-slate-800 dark:text-slate-100">{{ $admission->ward->name }}</span>
                            <span class="block text-xs text-slate-500">Bed {{ $admission->bed?->bed_number ?? '—' }}</span>
                        </td>
                        <td class="hidden lg:table-cell">
                            <span class="block font-medium">{{ $admission->doctor->name }}</span>
                            <span class="block text-xs text-slate-400">{{ $admission->department?->name ?? $admission->doctor->department?->name }}</span>
                        </td>
                        <td class="hidden whitespace-nowrap md:table-cell">
                            <span class="block font-semibold">{{ $admission->admitted_at->format('d-m-Y') }}</span>
                            <span class="block text-xs text-slate-400">Day {{ $admission->dayOfStay() }}@if($admission->source === 'emergency') · via Emergency @elseif($admission->source === 'opd') · via OPD @endif</span>
                        </td>
                        <td class="hidden max-w-[200px] xl:table-cell"><span class="block truncate" title="{{ $admission->diagnosis }}">{{ $admission->diagnosis ?: '—' }}</span></td>
                        <td><span class="badge whitespace-nowrap ring-1 {{ $admission->statusBadgeClasses() }}">● {{ $admission->statusLabel() }}</span></td>
                        <td class="text-right">
                            <a href="{{ route('admissions.show', $admission) }}" class="inline-flex items-center gap-1 whitespace-nowrap rounded-full px-3 py-1.5 text-xs font-semibold text-navy-900 ring-1 ring-navy-200 transition hover:bg-navy-900 hover:text-white dark:text-slate-100 dark:ring-navy-700 dark:hover:bg-white dark:hover:text-navy-900">View IPD <x-icon name="arrow-right" class="h-3.5 w-3.5" /></a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="py-10 text-center">
                            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="bed-double" class="h-7 w-7" /></span>
                            <p class="mt-4 font-bold text-slate-900 dark:text-white">No admissions found</p>
                            <p class="mt-1 text-sm text-slate-500">Try a different search, or admit a patient with New Admission.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-xs text-slate-500">Showing {{ $admissions->firstItem() ?? 0 }}–{{ $admissions->lastItem() ?? 0 }} of {{ $admissions->total() }} admissions · 5 per page</p>
    <div>{{ $admissions->links() }}</div>
</div>
