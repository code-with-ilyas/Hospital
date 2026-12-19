<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Insurance</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 6A · Insurance</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Insurance Claims &amp; Policies</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Claims stand on finalized Phase 5 invoices. The patient payable is always invoice total − approved amount, calculated on the server.</p>
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card border-t-4 !border-t-navy-900 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Claims This Month</p>
            <p class="kpi-value mt-2">{{ $kpis['claims_month'] }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ \App\Support\Money::pkr($kpis['claimed_month_paisa']) }} claimed</p>
        </div>
        <div class="card border-t-4 !border-t-amber-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Awaiting Company</p>
            <p class="kpi-value mt-2">{{ $kpis['awaiting'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Submitted, decision pending</p>
        </div>
        <div class="card border-t-4 !border-t-tealmed-600 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Approved — Unpaid</p>
            <p class="kpi-value mt-2">{{ \App\Support\Money::pkr($kpis['approved_unpaid_paisa']) }}</p>
            <p class="mt-1 text-xs text-slate-500">Company money still to receive</p>
        </div>
        <div class="card border-t-4 !border-t-red-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Rejected</p>
            <p class="kpi-value mt-2">{{ $kpis['rejected'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Every rejection carries its reason · {{ $expiredPolicies }} expired polic{{ $expiredPolicies === 1 ? 'y' : 'ies' }}</p>
        </div>
    </div>

    <div class="mt-5 flex items-start gap-3 rounded-3xl bg-amber-50 px-5 py-4 ring-1 ring-amber-200 dark:bg-amber-950/30 dark:ring-amber-900">
        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-amber-500 text-white"><x-icon name="shield-check" class="h-5 w-5" /></span>
        <p class="text-sm text-amber-900 dark:text-amber-200"><strong>Claim rules:</strong> a claim opens only on a finalized (issued) invoice; one invoice carries one active claim — the database refuses a second; approved can never exceed claimed; a rejection always needs a reason; an expired policy blocks submission; company payment is recorded on the Phase 5 invoice exactly once.</p>
    </div>

    @if($expiringSoon->isNotEmpty())
        <div class="card mt-6 border-l-4 !border-l-amber-500 p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Policy Expiry Alerts — Next 30 Days</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4 space-y-2">
                @foreach($expiringSoon as $policy)
                    <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-amber-50 px-4 py-3 ring-1 ring-amber-100 dark:bg-amber-950/30 dark:ring-amber-900">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $policy->patient?->full_name }} — {{ $policy->company?->name }} · {{ $policy->policy_number }}</p>
                            <p class="text-xs text-slate-500">Expires {{ $policy->expiry_date->format('d-m-Y') }} · cover {{ $policy->coverageLabel() }}</p>
                        </div>
                        <span class="badge {{ $policy->expiryBadge()[1] }}">{{ $policy->expiryBadge()[0] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Claims --}}
    <div class="card mt-6 p-6" x-data="insuranceSearch()" x-init="init()">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><h2 class="font-bold text-slate-900 dark:text-white">Claims</h2><div class="teal-rule !mt-2"></div></div>
            @can('insurance.manage')
            <details class="w-full sm:w-auto">
                <summary class="btn-teal cursor-pointer list-none"><x-icon name="plus" class="h-4 w-4" /> New Claim</summary>
                <form method="POST" action="{{ route('insurance.claims.store') }}" class="mt-3 grid gap-3 rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700 sm:grid-cols-2">
                    @csrf
                    <div class="sm:col-span-2"><label class="mb-1 block text-xs font-bold text-slate-500">Finalized invoice (no active claim)</label>
                        <select name="billing_invoice_id" required class="hms-input w-full"><option value="">Select invoice</option>
                        @foreach($claimableInvoices as $invoice)<option value="{{ $invoice->id }}">{{ $invoice->invoice_number }} · {{ $invoice->patient?->full_name }} · {{ $invoice->totalLabel() }} · {{ $invoice->statusLabel() }}</option>@endforeach</select></div>
                    <div class="sm:col-span-2"><label class="mb-1 block text-xs font-bold text-slate-500">Patient policy (same patient as invoice)</label>
                        <select name="patient_policy_id" required class="hms-input w-full"><option value="">Select policy</option>
                        @foreach($usablePolicies as $policy)<option value="{{ $policy->id }}">{{ $policy->patient?->full_name }} · {{ $policy->company?->name }} · {{ $policy->policy_number }} · expires {{ $policy->expiry_date->format('d-m-Y') }}{{ $policy->isExpired() ? ' (EXPIRED)' : '' }}</option>@endforeach</select></div>
                    <div><label class="mb-1 block text-xs font-bold text-slate-500">Claimed amount (PKR)</label><input type="number" step="0.01" min="0" name="claimed" required class="hms-input w-full"></div>
                    <div><label class="mb-1 block text-xs font-bold text-slate-500">Notes</label><input name="notes" class="hms-input w-full"></div>
                    <button class="btn-teal sm:col-span-2">Draft Claim</button>
                </form>
            </details>
            @endcan
        </div>
        <div class="mt-4 flex flex-wrap gap-3">
            <div class="relative min-w-[220px] flex-1">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-tealmed-600"><x-icon name="search" class="h-4 w-4" /></span>
                <input type="text" x-model="q" @input.debounce.300ms="fetchResults()" placeholder="Live search — claim, patient, MR, invoice, policy, company…" class="hms-input w-full pl-9">
            </div>
            <select x-model="status" @change="fetchResults()" class="hms-input">
                <option value="">All statuses</option>
                @foreach(\App\Models\InsuranceClaim::STATUSES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
            </select>
        </div>
        <div id="claims-list" class="mt-4" @click="interceptPagination($event)">
            @include('insurance._claims_list', ['claims' => $claims])
        </div>
    </div>

    {{-- Reports --}}
    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Aging — With Company Longest</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4 space-y-2">
                @forelse($aging as $claim)
                    <a href="{{ route('insurance.claims.show', $claim) }}" class="block rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                        <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $claim->claim_number }} — {{ $claim->patient?->full_name }}</p>
                        <p class="text-xs text-slate-500">{{ $claim->policy?->company?->name }} · submitted {{ $claim->submitted_at?->format('d-m-Y') }} · <strong class="text-amber-600">{{ $claim->agingDays() }} day(s)</strong></p>
                    </a>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">No claims are waiting on a company.</p>
                @endforelse
            </div>
        </div>
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Approved — Company Payment Due</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4 space-y-2">
                @forelse($approvedUnpaid as $claim)
                    <a href="{{ route('insurance.claims.show', $claim) }}" class="block rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                        <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $claim->claim_number }} — {{ $claim->patient?->full_name }}</p>
                        <p class="text-xs text-slate-500">{{ $claim->policy?->company?->name }} owes <strong class="text-tealmed-600">{{ \App\Support\Money::pkr($claim->companyOutstandingPaisa()) }}</strong> of {{ $claim->approvedLabel() }}</p>
                    </a>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">No approved claim is waiting for payment.</p>
                @endforelse
            </div>
        </div>
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Rejected — With Reasons</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4 space-y-2">
                @forelse($rejectedClaims as $claim)
                    <a href="{{ route('insurance.claims.show', $claim) }}" class="block rounded-2xl bg-red-50/60 px-4 py-3 ring-1 ring-red-100 dark:bg-red-950/20 dark:ring-red-900">
                        <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $claim->claim_number }} — {{ $claim->patient?->full_name }}</p>
                        <p class="text-xs text-red-600 dark:text-red-300">{{ $claim->rejection_reason }}</p>
                    </a>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">No rejected claims.</p>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Policies + companies --}}
    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <div class="card p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="font-bold text-slate-900 dark:text-white">Patient Policies</h2><div class="teal-rule !mt-2"></div></div>
                @can('insurance.manage')
                <details>
                    <summary class="btn-teal cursor-pointer list-none"><x-icon name="plus" class="h-4 w-4" /> Add Policy</summary>
                    <form method="POST" action="{{ route('insurance.policies.store') }}" class="mt-3 grid gap-3 rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700 sm:grid-cols-2">
                        @csrf
                        <select name="patient_id" required class="hms-input sm:col-span-2"><option value="">Select patient</option>@foreach($patients as $p)<option value="{{ $p->id }}">{{ $p->full_name }} · {{ $p->mr_number }}</option>@endforeach</select>
                        <select name="insurance_company_id" required class="hms-input sm:col-span-2"><option value="">Select company</option>@foreach($companies as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
                        <input name="policy_number" required placeholder="Policy number — POL-884120" class="hms-input sm:col-span-2">
                        <div><label class="mb-1 block text-xs font-bold text-slate-500">Coverage % (optional)</label><input type="number" step="0.01" min="0" max="100" name="coverage_percent" class="hms-input w-full"></div>
                        <div><label class="mb-1 block text-xs font-bold text-slate-500">Coverage limit PKR (optional)</label><input type="number" step="0.01" min="0" name="coverage_limit" class="hms-input w-full"></div>
                        <div><label class="mb-1 block text-xs font-bold text-slate-500">Start date</label><input type="date" name="start_date" required value="{{ now()->toDateString() }}" class="hms-input w-full"></div>
                        <div><label class="mb-1 block text-xs font-bold text-slate-500">Expiry date</label><input type="date" name="expiry_date" required class="hms-input w-full"></div>
                        <button class="btn-teal sm:col-span-2">Save Policy</button>
                    </form>
                </details>
                @endcan
            </div>
            <div class="mt-4 space-y-2">
                @forelse($policies as $policy)
                    <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $policy->patient?->full_name }} — {{ $policy->policy_number }}</p>
                            <p class="text-xs text-slate-500">{{ $policy->company?->name }} · cover {{ $policy->coverageLabel() }} · {{ $policy->start_date->format('d-m-Y') }} → {{ $policy->expiry_date->format('d-m-Y') }}</p>
                        </div>
                        <span class="badge {{ $policy->expiryBadge()[1] }}">{{ $policy->expiryBadge()[0] }}</span>
                    </div>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">No policies recorded yet.</p>
                @endforelse
            </div>
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <p class="text-xs text-slate-500">Showing {{ $policies->firstItem() ?? 0 }}–{{ $policies->lastItem() ?? 0 }} of {{ $policies->total() }} policies · 5 per page</p>
                <div>{{ $policies->links() }}</div>
            </div>
        </div>

        <div class="card p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="font-bold text-slate-900 dark:text-white">Insurance Companies</h2><div class="teal-rule !mt-2"></div></div>
                @can('insurance.manage')
                <details>
                    <summary class="btn-teal cursor-pointer list-none"><x-icon name="plus" class="h-4 w-4" /> Add Company</summary>
                    <form method="POST" action="{{ route('insurance.companies.store') }}" class="mt-3 grid gap-3 rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                        @csrf
                        <input name="name" required placeholder="Company name — e.g. State Life" class="hms-input">
                        <input name="contact_person" placeholder="Contact person" class="hms-input">
                        <input name="phone" placeholder="Phone" class="hms-input">
                        <input name="email" type="email" placeholder="Email" class="hms-input">
                        <button class="btn-teal">Save Company</button>
                    </form>
                </details>
                @endcan
            </div>
            <div class="mt-4 space-y-2">
                @forelse($companies as $company)
                    <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $company->name }}</p>
                            <p class="text-xs text-slate-500">{{ $company->contact_person ?: '—' }}@if($company->phone) · {{ $company->phone }}@endif · {{ $company->policies->count() }} polic{{ $company->policies->count() === 1 ? 'y' : 'ies' }}</p>
                        </div>
                        <span class="badge {{ $company->is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900' : 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-navy-800 dark:text-slate-400 dark:ring-navy-700' }}">{{ $company->is_active ? 'Active' : 'Inactive' }}</span>
                    </div>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">No insurance companies yet.</p>
                @endforelse
            </div>
        </div>
    </div>

    <script>
        function insuranceSearch() {
            return {
                q: '', status: '',
                init() {},
                async fetchResults(url = null) {
                    const target = url || ('{{ route('insurance.index') }}?partial=1&q=' + encodeURIComponent(this.q) + '&status=' + encodeURIComponent(this.status));
                    try {
                        const res = await fetch(target, { headers: { 'Accept': 'text/html' } });
                        document.getElementById('claims-list').innerHTML = await res.text();
                    } catch (e) { /* keep current list on network hiccup */ }
                },
                interceptPagination(event) {
                    const link = event.target.closest('a[href*="page="]');
                    if (!link) return;
                    event.preventDefault();
                    const url = new URL(link.href);
                    if (url.searchParams.has('policies_page')) return; // policies paginate normally
                    url.searchParams.set('partial', '1');
                    url.searchParams.set('q', this.q);
                    url.searchParams.set('status', this.status);
                    this.fetchResults(url.toString());
                }
            };
        }
    </script>
</x-app-layout>
