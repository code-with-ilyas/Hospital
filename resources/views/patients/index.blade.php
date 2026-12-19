<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Patients</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Patients</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ number_format($totalPatients) }} registered patients · search by MR number, name, phone or CNIC.</p>
            </div>
            @can('patients.create')
                <a href="{{ route('patients.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Register Patient</a>
            @endcan
        </div>
    </x-slot>

    {{-- Live search (AJAX, debounced) + filters --}}
    <div x-data="patientSearch()" class="mb-4">
        <form method="GET" class="flex flex-wrap gap-2">
            <div class="relative w-full max-w-md">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400"><x-icon name="search" class="h-4 w-4" /></span>
                <input name="search" x-model="q" @input.debounce.300ms="fetchResults()" @focus="open = results.length > 0"
                       value="{{ request('search') }}" autocomplete="off"
                       placeholder="Live search: MR-000001, name, phone, CNIC…" class="hms-input pl-9">
                <div x-show="open" x-cloak @click.outside="open = false"
                     class="absolute inset-x-0 top-full z-30 mt-2 overflow-hidden rounded-2xl border border-navy-200/80 bg-white shadow-lift dark:border-navy-800 dark:bg-navy-900">
                    <template x-if="loading"><p class="px-4 py-3 text-sm text-slate-500">Searching…</p></template>
                    <template x-if="!loading && results.length === 0"><p class="px-4 py-3 text-sm text-slate-500">No patients found.</p></template>
                    <template x-for="r in results" :key="r.id">
                        <a :href="r.url" class="flex items-center gap-3 px-4 py-2.5 text-sm hover:bg-navy-50 dark:hover:bg-navy-800">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-tealmed-50 text-xs font-bold text-tealmed-700 dark:bg-navy-800" x-text="r.mr_number.replace('MR-','')"></span>
                            <span class="min-w-0">
                                <span class="block truncate font-semibold text-slate-800 dark:text-slate-100" x-text="r.full_name + ' · ' + r.mr_number"></span>
                                <span class="block truncate text-xs text-slate-500" x-text="r.phone + (r.cnic ? ' · ' + r.cnic : '') + ' · ' + r.age_label"></span>
                            </span>
                        </a>
                    </template>
                </div>
            </div>
            <select name="gender" class="hms-input w-auto">
                <option value="">All Genders</option>
                @foreach(\App\Models\Patient::GENDERS as $value => $label)
                    <option value="{{ $value }}" @selected(request('gender') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="blood_group" class="hms-input w-auto">
                <option value="">All Blood Groups</option>
                @foreach(\App\Models\Patient::BLOOD_GROUPS as $group)
                    <option value="{{ $group }}" @selected(request('blood_group') === $group)>{{ $group }}</option>
                @endforeach
            </select>
            <select name="status" class="hms-input w-auto">
                <option value="">All Statuses</option>
                @foreach(\App\Models\Patient::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="btn-ghost">Apply</button>
            @if(request()->hasAny(['search','gender','blood_group','status']))
                <a href="{{ route('patients.index') }}" class="btn-ghost">Clear</a>
            @endif
        </form>
    </div>

    <div class="table-wrap">
        <div class="table-scroll">
            <table class="hms-table">
                <thead>
                    <tr>
                        <th>Patient</th>
                        <th>MR Number</th>
                        <th class="hidden md:table-cell">Age / Gender</th>
                        <th class="hidden sm:table-cell">Blood</th>
                        <th>Phone</th>
                        <th class="hidden lg:table-cell">CNIC</th>
                        <th class="hidden md:table-cell">Registered</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($patients as $patient)
                        <tr>
                            <td>
                                <a href="{{ route('patients.show', $patient) }}" class="flex items-center gap-3">
                                    @if($patient->photoUrl())
                                        <img src="{{ $patient->photoUrl() }}" class="h-10 w-10 shrink-0 rounded-full object-cover" alt="">
                                    @else
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-medical-600 to-tealmed-600 text-sm font-bold text-white">{{ $patient->initials() }}</span>
                                    @endif
                                    <span class="min-w-0">
                                        <span class="block truncate font-semibold text-slate-900 dark:text-white">{{ $patient->full_name }}</span>
                                        <span class="block truncate text-xs text-slate-500">{{ $patient->email ?: 'No email' }}</span>
                                    </span>
                                </a>
                            </td>
                            <td class="whitespace-nowrap"><span class="badge whitespace-nowrap bg-navy-50 font-bold text-navy-700 ring-1 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700">{{ $patient->mr_number }}</span></td>
                            <td class="hidden whitespace-nowrap md:table-cell">{{ $patient->age_label }} · {{ \App\Models\Patient::GENDERS[$patient->gender] ?? $patient->gender }}</td>
                            <td class="hidden sm:table-cell">
                                @if($patient->blood_group)<span class="badge bg-red-50 font-bold text-red-700 dark:bg-red-950/40 dark:text-red-300">{{ $patient->blood_group }}</span>@else — @endif
                            </td>
                            <td class="whitespace-nowrap">{{ $patient->phone }}</td>
                            <td class="hidden whitespace-nowrap lg:table-cell">{{ $patient->cnic ?: '—' }}</td>
                            <td class="hidden whitespace-nowrap md:table-cell">{{ $patient->created_at->format('d-m-Y') }}</td>
                            <td>
                                <span class="flex justify-end gap-1">
                                    <a href="{{ route('patients.show', $patient) }}" title="View profile" class="rounded-lg p-2 text-medical-600 hover:bg-medical-50 dark:hover:bg-navy-800"><x-icon name="eye" class="h-4 w-4" /></a>
                                    <a href="{{ route('patients.card', $patient) }}" target="_blank" title="Print registration card" class="rounded-lg p-2 text-tealmed-600 hover:bg-tealmed-50 dark:hover:bg-navy-800"><x-icon name="id-card" class="h-4 w-4" /></a>
                                    @can('patients.update')
                                        <a href="{{ route('patients.edit', $patient) }}" title="Edit" class="rounded-lg p-2 text-medical-600 hover:bg-medical-50 dark:hover:bg-navy-800"><x-icon name="pencil" class="h-4 w-4" /></a>
                                    @endcan
                                    @can('delete', $patient)
                                        <form method="POST" action="{{ route('patients.destroy', $patient) }}" onsubmit="return confirm('Delete this patient record?')">
                                            @csrf @method('DELETE')
                                            <button title="Delete" class="rounded-lg p-2 text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40"><x-icon name="trash-2" class="h-4 w-4" /></button>
                                        </form>
                                    @endcan
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-12 text-center">
                                <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="users" class="h-7 w-7" /></span>
                                <p class="mt-4 font-bold text-slate-900 dark:text-white">No patients found</p>
                                <p class="mt-1 text-sm text-slate-500">Register the first patient to generate their MR number and card.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $patients->links() }}</div>

    <script>
        function patientSearch() {
            return {
                q: @js(request('search', '')), results: [], open: false, loading: false,
                async fetchResults() {
                    if (this.q.trim().length < 2) { this.results = []; this.open = false; return; }
                    this.loading = true; this.open = true;
                    try {
                        const res = await fetch(`{{ route('patients.search') }}?q=${encodeURIComponent(this.q)}`, { headers: { 'Accept': 'application/json' } });
                        const data = await res.json();
                        this.results = data.results || [];
                    } catch (e) { this.results = []; }
                    this.loading = false;
                }
            };
        }
    </script>
</x-app-layout>
