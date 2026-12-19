<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('lab.index') }}" class="hover:text-navy-900 dark:hover:text-white">Laboratory</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Test Catalog</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 4A · Laboratory</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Lab Test Catalog</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Tests with parameters and reference ranges. Abnormal results flag automatically against the range for the patient's age and gender.</p>
            </div>
            @can('lab.create')<a href="{{ route('lab.orders.create') }}" class="btn-teal"><x-icon name="plus" class="h-4 w-4" /> New Test Order</a>@endcan
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    @can('lab.create')
        <div class="card mb-6 p-6" x-data="{ params: [{ name: '', unit: '', min_value: '', max_value: '', gender: 'any', critical_low: '', critical_high: '' }] }">
            <h2 class="font-bold text-slate-900 dark:text-white">Add Lab Test</h2><div class="teal-rule !mt-2"></div>
            <form method="POST" action="{{ route('lab.tests.store') }}" class="mt-5">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div><label class="hms-label">Test Name *</label><input name="name" required value="{{ old('name') }}" class="hms-input" placeholder="e.g. Complete Blood Count"></div>
                    <div><label class="hms-label">Code *</label><input name="code" required value="{{ old('code') }}" class="hms-input" placeholder="e.g. CBC"></div>
                    <div><label class="hms-label">Category</label><select name="category" class="hms-input"><option value="">Select…</option>@foreach(\App\Models\LabTest::CATEGORIES as $c)<option value="{{ $c }}" @selected(old('category') === $c)>{{ $c }}</option>@endforeach</select></div>
                    <div><label class="hms-label">Sample Type</label><select name="sample_type" class="hms-input"><option value="">Select…</option>@foreach(\App\Models\LabTest::SAMPLE_TYPES as $s)<option value="{{ $s }}" @selected(old('sample_type') === $s)>{{ $s }}</option>@endforeach</select></div>
                    <div><label class="hms-label">Price (Rs) *</label><input name="price" required type="number" step="0.01" min="0" value="{{ old('price') }}" class="hms-input" placeholder="e.g. 800"></div>
                    <div><label class="hms-label">Turnaround (hours)</label><input name="turnaround_hours" type="number" min="1" value="{{ old('turnaround_hours') }}" class="hms-input" placeholder="e.g. 4"></div>
                    <div class="flex items-end gap-3">
                        <label class="flex items-center gap-2 pb-2 text-sm font-medium"><input type="checkbox" name="is_active" value="1" checked class="h-4 w-4 rounded border-slate-300 text-tealmed-600"> Active</label>
                    </div>
                </div>

                <h3 class="mt-6 text-sm font-bold text-slate-800 dark:text-slate-100">Parameters &amp; Reference Ranges</h3>
                <p class="mt-1 text-xs text-slate-500">Each parameter gets a result field. Values outside the range flag HIGH/LOW in red; critical values alert the ordering doctor. Add more gender/age ranges later from Edit.</p>
                <div class="mt-3 space-y-2">
                    <template x-for="(row, i) in params" :key="i">
                        <div class="grid gap-2 rounded-2xl bg-slate-50 p-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800 sm:grid-cols-2 lg:grid-cols-7">
                            <div class="lg:col-span-2"><label class="hms-label">Parameter</label><input :name="`parameters[${i}][name]`" x-model="row.name" class="hms-input !py-2" placeholder="e.g. Haemoglobin (Hb)"></div>
                            <div><label class="hms-label">Unit</label><input :name="`parameters[${i}][unit]`" x-model="row.unit" class="hms-input !py-2" placeholder="g/dL"></div>
                            <div><label class="hms-label">Ref Min</label><input :name="`parameters[${i}][min_value]`" x-model="row.min_value" type="number" step="0.001" class="hms-input !py-2" placeholder="12.0"></div>
                            <div><label class="hms-label">Ref Max</label><input :name="`parameters[${i}][max_value]`" x-model="row.max_value" type="number" step="0.001" class="hms-input !py-2" placeholder="15.5"></div>
                            <div><label class="hms-label">Critical Low</label><input :name="`parameters[${i}][critical_low]`" x-model="row.critical_low" type="number" step="0.001" class="hms-input !py-2" placeholder="7"></div>
                            <div class="flex items-end gap-2"><div class="flex-1"><label class="hms-label">Critical High</label><input :name="`parameters[${i}][critical_high]`" x-model="row.critical_high" type="number" step="0.001" class="hms-input !py-2" placeholder="20"></div>
                            <button type="button" @click="params.splice(i, 1)" class="shrink-0 rounded-xl px-2.5 py-2 text-red-600 ring-1 ring-red-100 hover:bg-red-50 dark:ring-red-900" title="Remove"><x-icon name="trash-2" class="h-4 w-4" /></button></div>
                            <input type="hidden" :name="`parameters[${i}][gender]`" value="any">
                        </div>
                    </template>
                </div>
                <button type="button" @click="params.push({ name: '', unit: '', min_value: '', max_value: '', gender: 'any', critical_low: '', critical_high: '' })" class="btn-ghost mt-3 w-full"><x-icon name="plus" class="h-4 w-4" /> Add Parameter</button>

                <button class="btn-teal mt-5"><x-icon name="check" class="h-4 w-4" /> Save Lab Test</button>
            </form>
        </div>
    @endcan

    <div x-data="testSearch()">
        <div class="relative mb-4 w-full max-w-md">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
            <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off" placeholder="Live search — test name, code, category…" class="hms-input pl-9">
        </div>
        <div id="tests-list" @click="interceptPagination($event)">
            @include('lab._tests')
        </div>
    </div>

    <script>
        function testSearch() {
            return {
                q: '',
                async fetchResults(url = null) {
                    const target = url || ('{{ route('lab.tests') }}?partial=1&q=' + encodeURIComponent(this.q));
                    try {
                        const res = await fetch(target, { headers: { 'Accept': 'text/html' } });
                        document.getElementById('tests-list').innerHTML = await res.text();
                    } catch (e) {}
                },
                interceptPagination(event) {
                    const link = event.target.closest('a[href*="page="]');
                    if (!link) return;
                    event.preventDefault();
                    const url = new URL(link.href);
                    url.searchParams.set('partial', '1');
                    url.searchParams.set('q', this.q);
                    this.fetchResults(url.toString());
                }
            };
        }
    </script>
</x-app-layout>
