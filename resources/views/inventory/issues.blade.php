<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('inventory.index') }}" class="hover:text-navy-900 dark:hover:text-white">Inventory</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Stock Issues</span>
        </nav>
        <p class="eyebrow">Phase 5B · Inventory</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Stock Issues</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Issuing decrements store stock immediately — an issue larger than available stock is rejected.</p>
    </x-slot>
    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2" x-data="issueSearch()">
            <div class="relative mb-4 w-full max-w-md">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                <input x-model="q" @input.debounce.300ms="fetchResults()" autocomplete="off" placeholder="Live search — issue no, issued to…" class="hms-input pl-9">
            </div>
            <div id="issue-list" @click="interceptPagination($event)">@include('inventory._issues_list')</div>
        </div>
        @can('inventory.issue')
            <form method="POST" action="{{ route('inventory.issues.store') }}" class="card h-fit p-6">
                @csrf
                <h2 class="font-bold text-slate-900 dark:text-white">Issue Stock</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-3">
                    <div><label class="hms-label">From Store *</label><select name="store_id" required class="hms-input">@foreach($stores as $store)<option value="{{ $store->id }}">{{ $store->name }}</option>@endforeach</select></div>
                    <div><label class="hms-label">Issued To Type *</label><select name="issued_to_type" required class="hms-input">@foreach(\App\Models\InvStockIssue::TO_TYPES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                    <div><label class="hms-label">Issued To (name) *</label><input name="issued_to_name" required placeholder="Ward A, OT-1, Emergency…" class="hms-input"></div>
                    <div><label class="hms-label">Department</label><select name="department_id" class="hms-input"><option value="">— Optional —</option>@foreach($departments as $dept)<option value="{{ $dept->id }}">{{ $dept->name }}</option>@endforeach</select></div>
                    <div><label class="hms-label">Date</label><input name="issue_date" type="date" value="{{ now()->toDateString() }}" class="hms-input"></div>
                    <div>
                        <label class="hms-label">Items &amp; Quantities</label>
                        <div class="max-h-64 space-y-2 overflow-y-auto rounded-2xl bg-slate-50 p-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                            @foreach($items as $item)
                                <div class="flex items-center gap-2">
                                    <span class="min-w-0 flex-1 truncate text-sm">{{ $item->name }} <span class="text-xs text-slate-400">({{ $item->stockLabel() }})</span></span>
                                    <input name="lines[{{ $item->id }}]" type="number" min="0" value="0" class="hms-input !w-20 !py-1.5 text-sm">
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div><label class="hms-label">Notes</label><input name="notes" class="hms-input"></div>
                    <button class="btn-teal w-full justify-center">Issue Stock</button>
                </div>
            </form>
        @endcan
    </div>
    <script>
        function issueSearch() {
            return {
                q: '',
                async fetchResults(url = null) {
                    const target = url || ('{{ route('inventory.issues') }}?partial=1&q=' + encodeURIComponent(this.q));
                    try { const res = await fetch(target, { headers: { 'Accept': 'text/html' } }); document.getElementById('issue-list').innerHTML = await res.text(); } catch (e) {}
                },
                interceptPagination(event) {
                    const link = event.target.closest('a[href*="page="]'); if (!link) return; event.preventDefault();
                    const url = new URL(link.href); url.searchParams.set('partial', '1'); url.searchParams.set('q', this.q);
                    this.fetchResults(url.toString());
                }
            };
        }
    </script>
</x-app-layout>
