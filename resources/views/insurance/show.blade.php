<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('insurance.index') }}" class="hover:text-navy-900 dark:hover:text-white">Insurance</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $claim->claim_number }}</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 6A · Insurance Claim</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $claim->claim_number }}</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $claim->patient?->full_name }} ({{ $claim->patient?->mr_number }}) · {{ $claim->policy?->company?->name }} policy {{ $claim->policy?->policy_number }} · Invoice {{ $claim->invoice?->invoice_number }}</p>
            </div>
            <span class="badge {{ $claim->statusBadgeClasses() }} !px-4 !py-2 text-sm">{{ $claim->statusLabel() }}</span>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    {{-- Money math --}}
    <div class="card p-6">
        <h2 class="font-bold text-slate-900 dark:text-white">The Money — Exact, Server-Calculated</h2><div class="teal-rule !mt-2"></div>
        <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            <div class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Invoice Total</p>
                <p class="mt-1 font-display text-lg font-semibold text-navy-900 dark:text-white">{{ $claim->invoice?->totalLabel() }}</p>
            </div>
            <div class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Claimed</p>
                <p class="mt-1 font-display text-lg font-semibold text-navy-900 dark:text-white">{{ $claim->claimedLabel() }}</p>
            </div>
            <div class="rounded-2xl bg-tealmed-50 px-4 py-3 ring-1 ring-tealmed-100 dark:bg-tealmed-950/30 dark:ring-tealmed-900">
                <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Approved by Company</p>
                <p class="mt-1 font-display text-lg font-semibold text-tealmed-700 dark:text-tealmed-300">{{ $claim->approvedLabel() }}</p>
            </div>
            <div class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Not Covered</p>
                <p class="mt-1 font-display text-lg font-semibold text-navy-900 dark:text-white">{{ \App\Support\Money::pkr($claim->notCoveredPaisa()) }}</p>
            </div>
            <div class="rounded-2xl bg-red-50 px-4 py-3 ring-1 ring-red-100 dark:bg-red-950/30 dark:ring-red-900">
                <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Patient Payable</p>
                <p class="mt-1 font-display text-lg font-semibold text-red-600 dark:text-red-300">{{ $claim->patientPayableLabel() }}</p>
            </div>
        </div>
        <p class="mt-3 text-sm text-slate-500">Patient payable = invoice total − approved amount. Invoice balance right now: <strong class="text-navy-900 dark:text-white">{{ $claim->invoice?->balanceLabel() }}</strong> ({{ $claim->invoice?->statusLabel() }}) — <a href="{{ route('billing.show', $claim->invoice) }}" class="font-semibold text-tealmed-600">open the invoice</a>.</p>
        @if($claim->status === 'rejected')
            <p class="mt-3 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300"><strong>Rejected {{ $claim->decided_at?->format('d-m-Y') }}:</strong> {{ $claim->rejection_reason }} — a new claim can be opened on this invoice from the Insurance page; it will link back to this one.</p>
        @endif
        @if($claim->previousClaim)
            <p class="mt-3 text-sm text-slate-500">This claim follows earlier claim <a href="{{ route('insurance.claims.show', $claim->previousClaim) }}" class="font-semibold text-tealmed-600">{{ $claim->previousClaim->claim_number }}</a> ({{ $claim->previousClaim->statusLabel() }}).</p>
        @endif

        {{-- Workflow actions --}}
        <div class="mt-5 flex flex-wrap gap-3">
            @if($claim->status === 'draft')
                @can('insurance.manage')
                <form method="POST" action="{{ route('insurance.claims.submit', $claim) }}">@csrf<button class="btn-teal">Submit to {{ $claim->policy?->company?->name }}</button></form>
                <form method="POST" action="{{ route('insurance.claims.cancel', $claim) }}">@csrf<button class="btn-ghost">Cancel Claim</button></form>
                @endcan
                @if($claim->policy?->isExpired())
                    <p class="w-full rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">Warning: policy {{ $claim->policy->policy_number }} expired on {{ $claim->policy->expiry_date->format('d-m-Y') }} — submission will be blocked until the policy is renewed.</p>
                @endif
            @endif
            @if($claim->status === 'submitted')
                @can('insurance.claim.decide')
                <form method="POST" action="{{ route('insurance.claims.approve', $claim) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <div><label class="mb-1 block text-xs font-bold text-slate-500">Approved amount (PKR) — partial approval allowed</label><input type="number" step="0.01" min="0" name="approved" required class="hms-input w-44"></div>
                    <button class="btn-teal">Approve Claim</button>
                </form>
                <details>
                    <summary class="btn-ghost cursor-pointer list-none">Reject Claim</summary>
                    <form method="POST" action="{{ route('insurance.claims.reject', $claim) }}" class="mt-2 flex flex-wrap gap-2">
                        @csrf
                        <input name="rejection_reason" required placeholder="Reason (required) — e.g. Policy expired 30-11-2026" class="hms-input min-w-[300px]">
                        <button class="btn-ghost !text-red-600">Confirm Rejection</button>
                    </form>
                </details>
                @endcan
                <p class="w-full text-sm text-slate-500">Submitted {{ $claim->submitted_at?->format('d-m-Y H:i') }} — {{ $claim->agingDays() }} day(s) with the company.</p>
            @endif
            @if(in_array($claim->status, ['approved', 'paid'], true))
                @can('insurance.claim.pay')
                @if($claim->companyOutstandingPaisa() > 0)
                <form method="POST" action="{{ route('insurance.claims.payments.store', $claim) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <div><label class="mb-1 block text-xs font-bold text-slate-500">Company payment (PKR)</label><input type="number" step="0.01" min="0" name="amount" required class="hms-input w-40"></div>
                    <div><label class="mb-1 block text-xs font-bold text-slate-500">Date</label><input type="date" name="payment_date" value="{{ now()->toDateString() }}" class="hms-input"></div>
                    <div><label class="mb-1 block text-xs font-bold text-slate-500">Reference (cheque / transfer)</label><input name="reference" class="hms-input"></div>
                    <button class="btn-teal">Record Company Payment</button>
                </form>
                <p class="w-full text-sm text-slate-500">Company still owes <strong class="text-tealmed-600">{{ \App\Support\Money::pkr($claim->companyOutstandingPaisa()) }}</strong>. The payment lands on invoice {{ $claim->invoice?->invoice_number }} as a Phase 5 receipt — it can never be recorded twice.</p>
                @else
                    <p class="text-sm font-semibold text-emerald-600">Company has paid the full approved amount. Claim settled {{ $claim->paid_at?->format('d-m-Y') }}.</p>
                @endif
                @endcan
            @endif
        </div>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        {{-- Documents --}}
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Claim Documents — Private</h2><div class="teal-rule !mt-2"></div>
            <p class="mt-2 text-xs text-slate-500">Files are stored privately and open only for staff with insurance access. Every download is written to the Audit Log.</p>
            @can('insurance.manage')
            <form method="POST" action="{{ route('insurance.claims.documents.store', $claim) }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-end gap-2">
                @csrf
                <div><label class="mb-1 block text-xs font-bold text-slate-500">Document type</label>
                    <select name="doc_type" class="hms-input">@foreach(\App\Models\ClaimDocument::TYPES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                <div class="min-w-[220px] flex-1"><label class="mb-1 block text-xs font-bold text-slate-500">File (PDF / JPG / PNG, max 5 MB)</label><input type="file" name="document" required accept=".pdf,.jpg,.jpeg,.png,.webp" class="hms-input w-full"></div>
                <button class="btn-teal">Attach Document</button>
            </form>
            @endcan
            <div class="mt-4 space-y-2">
                @forelse($claim->documents as $document)
                    <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $document->original_name }}</p>
                            <p class="text-xs text-slate-500">{{ $document->typeLabel() }} · {{ $document->sizeLabel() }} · {{ $document->created_at->format('d-m-Y') }} by {{ $document->uploader?->name ?? '—' }}</p>
                        </div>
                        <a href="{{ route('insurance.documents.download', $document) }}" class="btn-ghost !px-3 !py-1.5 text-xs">Download</a>
                        @can('insurance.manage')
                        <form method="POST" action="{{ route('insurance.documents.destroy', $document) }}">@csrf @method('DELETE')<button class="btn-ghost !px-3 !py-1.5 text-xs !text-red-600">Remove</button></form>
                        @endcan
                    </div>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">No documents attached yet — attach the claim form, reports and bill copy before submitting.</p>
                @endforelse
            </div>
        </div>

        {{-- Payments + details --}}
        <div class="card p-6">
            <h2 class="font-bold text-slate-900 dark:text-white">Company Payments &amp; Claim Details</h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4 space-y-2">
                @forelse($claim->payments as $payment)
                    <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-emerald-50/60 px-4 py-3 ring-1 ring-emerald-100 dark:bg-emerald-950/20 dark:ring-emerald-900">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $payment->amountLabel() }} — receipt {{ $payment->billingPayment?->receipt_number }}</p>
                            <p class="text-xs text-slate-500">{{ $payment->payment_date->format('d-m-Y') }}@if($payment->reference) · ref {{ $payment->reference }}@endif · received by {{ $payment->receiver?->name ?? '—' }}</p>
                        </div>
                    </div>
                @empty
                    <p class="py-2 text-center text-sm text-slate-500">No company payment recorded yet.</p>
                @endforelse
            </div>
            <dl class="mt-5 space-y-2 border-t border-slate-100 pt-4 text-sm dark:border-navy-700">
                <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Policy</dt><dd class="font-semibold">{{ $claim->policy?->company?->name }} · {{ $claim->policy?->policy_number }}</dd></div>
                <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Cover</dt><dd class="font-semibold">{{ $claim->policy?->coverageLabel() }}</dd></div>
                <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Policy period</dt><dd class="font-semibold">{{ $claim->policy?->start_date->format('d-m-Y') }} → {{ $claim->policy?->expiry_date->format('d-m-Y') }} <span class="badge {{ $claim->policy?->expiryBadge()[1] }}">{{ $claim->policy?->expiryBadge()[0] }}</span></dd></div>
                <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Drafted</dt><dd class="font-semibold">{{ $claim->created_at->format('d-m-Y H:i') }} by {{ $claim->creator?->name ?? '—' }}</dd></div>
                @if($claim->submitted_at)<div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Submitted</dt><dd class="font-semibold">{{ $claim->submitted_at->format('d-m-Y H:i') }}</dd></div>@endif
                @if($claim->decided_at)<div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Decided</dt><dd class="font-semibold">{{ $claim->decided_at->format('d-m-Y H:i') }} by {{ $claim->decider?->name ?? '—' }}</dd></div>@endif
                @if($claim->notes)<div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Notes</dt><dd class="font-semibold">{{ $claim->notes }}</dd></div>@endif
            </dl>
        </div>
    </div>
</x-app-layout>
