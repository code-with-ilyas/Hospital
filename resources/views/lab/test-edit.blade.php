<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('lab.index') }}" class="hover:text-navy-900 dark:hover:text-white">Laboratory</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('lab.tests') }}" class="hover:text-navy-900 dark:hover:text-white">Test Catalog</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $test->code }}</span>
        </nav>
        <p class="eyebrow">Phase 4A · Laboratory</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $test->name }}</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Edit the test, its parameters and gender/age reference ranges. Ranges decide the HIGH/LOW flags on results.</p>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-5">
        <div class="lg:col-span-2">
            <form method="POST" action="{{ route('lab.tests.update', $test) }}" class="card p-6">
                @csrf @method('PUT')
                <h2 class="font-bold text-slate-900 dark:text-white">Test Details</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-5 space-y-3">
                    <div><label class="hms-label">Test Name *</label><input name="name" required value="{{ old('name', $test->name) }}" class="hms-input"></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="hms-label">Code *</label><input name="code" required value="{{ old('code', $test->code) }}" class="hms-input"></div>
                        <div><label class="hms-label">Price (Rs) *</label><input name="price" required type="number" step="0.01" min="0" value="{{ old('price', \App\Support\Money::rupees($test->price_paisa)) }}" class="hms-input"></div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="hms-label">Category</label><select name="category" class="hms-input"><option value="">Select…</option>@foreach(\App\Models\LabTest::CATEGORIES as $c)<option value="{{ $c }}" @selected(old('category', $test->category) === $c)>{{ $c }}</option>@endforeach</select></div>
                        <div><label class="hms-label">Sample Type</label><select name="sample_type" class="hms-input"><option value="">Select…</option>@foreach(\App\Models\LabTest::SAMPLE_TYPES as $s)<option value="{{ $s }}" @selected(old('sample_type', $test->sample_type) === $s)>{{ $s }}</option>@endforeach</select></div>
                    </div>
                    <div><label class="hms-label">Turnaround (hours)</label><input name="turnaround_hours" type="number" min="1" value="{{ old('turnaround_hours', $test->turnaround_hours) }}" class="hms-input"></div>
                    <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $test->is_active)) class="h-4 w-4 rounded border-slate-300 text-tealmed-600"> Active (available for ordering)</label>
                    <button class="btn-teal w-full justify-center"><x-icon name="check" class="h-4 w-4" /> Save Test</button>
                </div>
            </form>

            <form method="POST" action="{{ route('lab.tests.parameters.store', $test) }}" class="card mt-6 p-6">
                @csrf
                <h2 class="font-bold text-slate-900 dark:text-white">Add Parameter</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-5 space-y-3">
                    <div><label class="hms-label">Parameter Name *</label><input name="name" required class="hms-input" placeholder="e.g. WBC Count"></div>
                    <div class="grid grid-cols-3 gap-3">
                        <div><label class="hms-label">Unit</label><input name="unit" class="hms-input" placeholder="×10⁹/L"></div>
                        <div><label class="hms-label">Critical Low</label><input name="critical_low" type="number" step="0.001" class="hms-input"></div>
                        <div><label class="hms-label">Critical High</label><input name="critical_high" type="number" step="0.001" class="hms-input"></div>
                    </div>
                    <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="is_numeric" value="1" checked class="h-4 w-4 rounded border-slate-300 text-tealmed-600"> Numeric result (auto-flagged)</label>
                    <button class="btn-ghost w-full justify-center"><x-icon name="plus" class="h-4 w-4" /> Add Parameter</button>
                </div>
            </form>
        </div>

        <div class="space-y-6 lg:col-span-3">
            @forelse($test->parameters as $parameter)
                <div class="card p-6">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="font-bold text-slate-900 dark:text-white">{{ $parameter->name }}</h2>
                        @if($parameter->unit)<span class="badge bg-navy-50 text-navy-700 ring-1 ring-navy-100">{{ $parameter->unit }}</span>@endif
                        @if($parameter->critical_low !== null || $parameter->critical_high !== null)<span class="badge bg-red-50 text-red-700 ring-1 ring-red-100">Critical: {{ $parameter->critical_low ?? '—' }} / {{ $parameter->critical_high ?? '—' }}</span>@endif
                        <form method="POST" action="{{ route('lab.tests.parameters.destroy', [$test, $parameter]) }}" class="ml-auto" onsubmit="return confirm('Remove parameter {{ $parameter->name }}?')">
                            @csrf @method('DELETE')
                            <button class="rounded-full p-2 text-red-600 ring-1 ring-red-100 hover:bg-red-50 dark:ring-red-900" title="Remove parameter"><x-icon name="trash-2" class="h-4 w-4" /></button>
                        </form>
                    </div>
                    <div class="teal-rule !mt-2"></div>

                    <div class="mt-4 space-y-2">
                        @forelse($parameter->ranges as $range)
                            <div class="flex flex-wrap items-center gap-2 rounded-2xl bg-slate-50 px-3.5 py-2.5 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                                <span class="text-sm font-bold">{{ $range->rangeLabel() }}</span>
                                <span class="badge bg-tealmed-50 text-tealmed-700 ring-1 ring-tealmed-100">{{ $range->appliesLabel() }}</span>
                                <form method="POST" action="{{ route('lab.tests.ranges.destroy', [$test, $parameter, $range]) }}" class="ml-auto" onsubmit="return confirm('Remove this reference range?')">
                                    @csrf @method('DELETE')
                                    <button class="text-xs font-semibold text-red-600 hover:underline">Remove</button>
                                </form>
                            </div>
                        @empty
                            <p class="text-sm text-amber-600">No reference range yet — results for this parameter will not flag HIGH/LOW.</p>
                        @endforelse
                    </div>

                    <form method="POST" action="{{ route('lab.tests.ranges.store', [$test, $parameter]) }}" class="mt-4 grid gap-2 border-t border-slate-100 pt-4 dark:border-navy-800 sm:grid-cols-3 lg:grid-cols-6">
                        @csrf
                        <div><label class="hms-label">Gender</label><select name="gender" class="hms-input !py-2 text-xs"><option value="any">All</option><option value="male">Male</option><option value="female">Female</option></select></div>
                        <div><label class="hms-label">Age From</label><input name="age_from" type="number" min="0" class="hms-input !py-2 text-xs" placeholder="0"></div>
                        <div><label class="hms-label">Age To</label><input name="age_to" type="number" min="0" class="hms-input !py-2 text-xs" placeholder="150"></div>
                        <div><label class="hms-label">Min</label><input name="min_value" type="number" step="0.001" class="hms-input !py-2 text-xs"></div>
                        <div><label class="hms-label">Max</label><input name="max_value" type="number" step="0.001" class="hms-input !py-2 text-xs"></div>
                        <div class="flex items-end"><button class="btn-teal w-full justify-center !py-2 text-xs">Add Range</button></div>
                    </form>
                </div>
            @empty
                <div class="card p-10 text-center">
                    <p class="font-bold text-slate-900 dark:text-white">No parameters yet</p>
                    <p class="mt-1 text-sm text-slate-500">Add a parameter on the left — each parameter becomes a result field with its own reference ranges.</p>
                </div>
            @endforelse
        </div>
    </div>
</x-app-layout>
