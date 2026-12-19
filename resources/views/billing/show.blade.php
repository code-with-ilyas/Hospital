<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('billing.index') }}" class="hover:text-navy-900 dark:hover:text-white">Billing</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $invoice->invoice_number }}</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 5A · Invoice</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $invoice->invoice_number }} — {{ $invoice->patient->full_name }}</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $invoice->patient->mr_number }} · {{ $invoice->encounterLabel() }} · {{ $invoice->invoice_date->format('d-m-Y') }}@if($invoice->doctor) · {{ $invoice->doctor->name }}@endif</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('billing.print', $invoice) }}" target="_blank" class="btn-ghost"><x-icon name="printer" class="h-4 w-4" /> Print Invoice</a>
                <a href="{{ route('billing.pdf', $invoice) }}" class="btn-ghost"><x-icon name="download" class="h-4 w-4" /> A4 PDF</a>
                @if($invoice->whatsappReminderUrl() && $invoice->balancePaisa() > 0)
                    <a href="{{ $invoice->whatsappReminderUrl() }}" target="_blank" rel="noopener" class="btn-ghost"><x-icon name="message-circle" class="h-4 w-4" /> WhatsApp Reminder</a>
                @endif
                <a href="{{ route('billing.ledger', $invoice->patient) }}" class="btn-ghost"><x-icon name="scroll-text" class="h-4 w-4" /> Patient Ledger</a>
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    @if($invoice->isVoid())
        <div class="mb-5 flex items-start gap-3 rounded-3xl bg-red-50 px-5 py-4 ring-1 ring-red-200 dark:bg-red-950/30 dark:ring-red-900">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-red-600 text-white"><x-icon name="x" class="h-5 w-5" /></span>
            <p class="text-sm text-red-900 dark:text-red-200"><strong>This invoice is VOID</strong> — voided by {{ $invoice->voider?->name }} on {{ $invoice->voided_at?->format('d-m-Y g:i A') }}. Reason: {{ $invoice->void_reason }}. Its charges were released and can be billed again.</p>
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <div class="card p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-bold text-slate-900 dark:text-white">Charges</h2><div class="teal-rule !mt-2"></div>
                    </div>
                    <span class="badge {{ $invoice->statusBadgeClasses() }}">{{ $invoice->statusLabel() }}</span>
                </div>

                <div class="mt-4 overflow-x-hidden"><table class="hms-table w-full">
                    <thead><tr><th>Charge</th><th class="hidden 2xl:table-cell">Source</th><th class="hidden sm:table-cell">Qty</th><th class="hidden xl:table-cell">Rate (PKR)</th><th class="text-right">Amount</th>@if($invoice->isEditable())<th class="text-right"><span class="sr-only">Remove</span></th>@endif</tr></thead>
                    <tbody>
                        @forelse($invoice->charges as $charge)
                            <tr>
                                <td class="max-w-[125px] sm:max-w-[200px] xl:max-w-[250px]"><span class="block truncate font-semibold" title="{{ $charge->description }}">{{ $charge->description }}</span><span class="block text-xs text-slate-400">{{ $charge->charge_date->format('d-m-Y') }}<span class="2xl:hidden"> · {{ $charge->sourceLabel() }}</span><span class="sm:hidden"> · Qty {{ $charge->quantity }}</span></span></td>
                                <td class="hidden 2xl:table-cell"><span class="badge {{ $charge->sourceBadgeClasses() }}">{{ $charge->sourceLabel() }}</span></td>
                                <td class="hidden sm:table-cell">{{ $charge->quantity }}</td>
                                <td class="hidden whitespace-nowrap sm:table-cell">{{ $charge->unitPriceLabel() }}</td>
                                <td class="whitespace-nowrap text-right font-semibold">{{ $charge->amountLabel() }}</td>
                                @if($invoice->isEditable())
                                    <td class="text-right">
                                        @canany(['billing.create', 'billing.manage'])
                                            <form method="POST" action="{{ route('billing.charges.destroy', [$invoice, $charge]) }}" onsubmit="return confirm('Remove this charge from the invoice?')">
                                                @csrf @method('DELETE')
                                                <button class="btn-ghost !px-2.5 !py-1.5 text-xs text-red-600"><x-icon name="trash-2" class="h-3.5 w-3.5" /></button>
                                            </form>
                                        @endcanany
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-8 text-center text-sm text-slate-500">No charges yet. Use “Collect Charges” or add a manual charge below.</td></tr>
                        @endforelse
                    </tbody>
                </table></div>

                <dl class="mt-4 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Subtotal</dt><dd class="font-semibold">{{ \App\Support\Money::pkr((int) $invoice->subtotal_paisa) }}</dd></div>
                    @if($invoice->discount_paisa > 0)
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Discount @if($invoice->discount_percent)({{ rtrim(rtrim(number_format($invoice->discount_percent, 2), '0'), '.') }}%)@endif
                            @if($invoice->discount_status === 'approved')<span class="badge ml-1 bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300">Admin approved</span>@endif
                            <span class="block text-xs text-slate-400">{{ $invoice->discount_reason }}@if($invoice->discountApprover) · approved by {{ $invoice->discountApprover->name }}@endif</span></dt>
                            <dd class="font-semibold text-red-600">−{{ \App\Support\Money::pkr((int) $invoice->discount_paisa) }}</dd></div>
                    @endif
                    @if($invoice->tax_paisa > 0)
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Tax ({{ rtrim(rtrim(number_format($invoice->tax_percent, 2), '0'), '.') }}%)</dt><dd class="font-semibold">{{ \App\Support\Money::pkr((int) $invoice->tax_paisa) }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-3 border-t border-slate-200 pt-2 dark:border-navy-700"><dt class="font-bold text-navy-900 dark:text-white">Invoice Total</dt><dd class="font-bold text-navy-900 dark:text-white">{{ $invoice->totalLabel() }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Received</dt><dd class="font-semibold text-emerald-600">{{ $invoice->receivedLabel() }}</dd></div>
                    @if($invoice->refunded_paisa > 0)
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Refunded</dt><dd class="font-semibold text-amber-600">{{ \App\Support\Money::pkr((int) $invoice->refunded_paisa) }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-3 border-t border-slate-200 pt-2 dark:border-navy-700"><dt class="font-bold {{ $invoice->balancePaisa() > 0 ? 'text-red-600' : 'text-emerald-600' }}">Balance Due (Baqaya)</dt><dd class="text-lg font-bold {{ $invoice->balancePaisa() > 0 ? 'text-red-600' : 'text-emerald-600' }}">{{ $invoice->balanceLabel() }}</dd></div>
                </dl>

                @if($invoice->isEditable())
                    <div class="mt-5 flex flex-wrap gap-2">
                        @canany(['billing.create', 'billing.manage'])
                            <form method="POST" action="{{ route('billing.collectCharges', $invoice) }}">@csrf<button class="btn-teal"><x-icon name="refresh-cw" class="h-4 w-4" /> Collect Charges from OPD / IPD / Pharmacy / Lab / Radiology / OT</button></form>
                        @endcanany
                    </div>
                    <p class="mt-3 text-xs text-slate-500">Collect Charges pulls any new pending charges for this encounter. A charge that is already billed is never added twice. Once this invoice is fully paid it locks — later charges go on a new invoice.</p>
                @elseif($invoice->isPaid())
                    <p class="mt-4 rounded-2xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800 ring-1 ring-emerald-100 dark:bg-emerald-950/30 dark:text-emerald-300">This invoice is <strong>paid and locked</strong>. Corrections are made through Refund (or Void after refunding) — the invoice itself is never edited.</p>
                @endif
            </div>

            @if($invoice->isEditable())
                @canany(['billing.create', 'billing.manage'])
                    <div class="card p-6">
                        <h2 class="font-bold text-slate-900 dark:text-white">Add Charge</h2><div class="teal-rule !mt-2"></div>
                        <form method="POST" action="{{ route('billing.charges.store', $invoice) }}" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            @csrf
                            <div class="lg:col-span-2">
                                <label class="hms-label">Service (catalog price is snapshotted)</label>
                                <select name="billing_service_id" class="hms-input">
                                    <option value="">— Manual charge —</option>
                                    @foreach($services as $service)
                                        <option value="{{ $service->id }}">{{ $service->name }} · {{ $service->priceLabel() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div><label class="hms-label">Quantity</label><input name="quantity" type="number" min="1" max="999" value="1" class="hms-input" required></div>
                            <div><label class="hms-label">Manual price (PKR)</label><input name="price" type="number" step="0.01" min="0" class="hms-input" placeholder="Only for manual"></div>
                            <div class="sm:col-span-2 lg:col-span-3"><label class="hms-label">Description (manual charge, or note)</label><input name="description" class="hms-input" placeholder="e.g. Dressing change"></div>
                            <div class="flex items-end"><button class="btn-teal w-full justify-center"><x-icon name="plus" class="h-4 w-4" /> Add Charge</button></div>
                        </form>
                        @can('billing.manage')<p class="mt-3 text-xs text-slate-500">Manage catalog prices in <a href="{{ route('billing.services.index') }}" class="font-semibold text-tealmed-600 hover:underline">Services</a> — changing a price never changes charges already billed.</p>@endcan
                    </div>
                @endcanany

                @canany(['billing.collect', 'billing.manage', 'billing.discount_approve'])
                    <div class="card p-6">
                        <h2 class="font-bold text-slate-900 dark:text-white">Discount</h2><div class="teal-rule !mt-2"></div>
                        <p class="mt-2 text-sm text-slate-500">Cashier limit: <strong>{{ rtrim(rtrim(number_format($discountLimit, 2), '0'), '.') }}%</strong>. Above that, the discount waits for Admin approval and the total does not change until approved.</p>
                        <form method="POST" action="{{ route('billing.discount.store', $invoice) }}" class="mt-4 grid gap-3 sm:grid-cols-3">
                            @csrf
                            <div><label class="hms-label">Discount %</label><input name="discount_percent" type="number" step="0.01" min="0" max="100" value="{{ old('discount_percent') }}" class="hms-input" required></div>
                            <div class="sm:col-span-2"><label class="hms-label">Reason *</label><input name="discount_reason" class="hms-input" placeholder="e.g. Welfare — deserving patient" required></div>
                            <div class="sm:col-span-3"><button class="btn-ghost"><x-icon name="percent" class="h-4 w-4" /> Apply / Request Discount</button></div>
                        </form>
                        @foreach($invoice->discountRequests->where('status', 'pending') as $pending)
                            <div class="mt-4 flex flex-wrap items-center gap-3 rounded-2xl bg-amber-50 px-4 py-3 ring-1 ring-amber-100 dark:bg-amber-950/30 dark:ring-amber-900">
                                <p class="min-w-0 flex-1 text-sm text-amber-900 dark:text-amber-200"><strong>{{ number_format($pending->requested_percent, 2) }}% ({{ $pending->requestedLabel() }})</strong> requested by {{ $pending->requester?->name }} — {{ $pending->reason }}</p>
                                @can('billing.discount_approve')
                                    <form method="POST" action="{{ route('billing.discount.approve', $pending) }}">@csrf<button class="btn-teal !px-4 !py-2 text-xs">Approve</button></form>
                                    <form method="POST" action="{{ route('billing.discount.reject', $pending) }}">@csrf<button class="btn-ghost !px-4 !py-2 text-xs">Reject</button></form>
                                @else
                                    <span class="badge bg-amber-100 text-amber-800 ring-amber-200">Waiting for Admin</span>
                                @endcan
                            </div>
                        @endforeach
                    </div>
                @endcanany
            @endif

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Payments &amp; Receipts</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 overflow-x-hidden"><table class="hms-table w-full">
                    <thead><tr><th>Receipt</th><th class="hidden sm:table-cell">Method</th><th class="hidden md:table-cell">Received</th><th class="text-right">Amount</th><th class="text-right">Print</th></tr></thead>
                    <tbody>
                        @forelse($invoice->payments as $payment)
                            <tr>
                                <td class="whitespace-nowrap font-semibold">{{ $payment->receipt_number }}<span class="block text-xs font-normal text-slate-400 sm:hidden">{{ $payment->methodLabel() }}</span>@if($payment->reference)<span class="block text-xs font-normal text-slate-400">Ref {{ $payment->reference }}</span>@endif</td>
                                <td class="hidden sm:table-cell">{{ $payment->methodLabel() }}</td>
                                <td class="hidden whitespace-nowrap md:table-cell">{{ $payment->payment_date->format('d-m-Y') }}<span class="block text-xs text-slate-400">{{ $payment->receiver?->name }}</span></td>
                                <td class="whitespace-nowrap text-right font-semibold text-emerald-600">{{ $payment->amountLabel() }}</td>
                                <td class="whitespace-nowrap text-right">
                                    <a href="{{ route('billing.receipt', $payment) }}" target="_blank" class="btn-ghost !px-3 !py-1.5 text-xs">Thermal</a>
                                    <a href="{{ route('billing.receipt.pdf', $payment) }}" class="btn-ghost !px-3 !py-1.5 text-xs hidden sm:inline-flex">PDF</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-8 text-center text-sm text-slate-500">No payments yet.</td></tr>
                        @endforelse
                        @foreach($invoice->advanceApplications as $application)
                            <tr>
                                <td class="whitespace-nowrap font-semibold">{{ $application->advance->advance_number }}<span class="block text-xs font-normal text-slate-400">Advance applied</span></td>
                                <td class="hidden sm:table-cell">{{ \App\Models\BillingPayment::METHODS[$application->advance->method] ?? $application->advance->method }}</td>
                                <td class="hidden whitespace-nowrap md:table-cell">{{ $application->applied_at->format('d-m-Y') }}</td>
                                <td class="whitespace-nowrap text-right font-semibold text-tealmed-600">{{ \App\Support\Money::pkr((int) $application->amount_paisa) }}</td>
                                <td></td>
                            </tr>
                        @endforeach
                        @foreach($invoice->refunds as $refund)
                            <tr>
                                <td class="whitespace-nowrap font-semibold">{{ $refund->refund_number }}<span class="block max-w-[220px] truncate text-xs font-normal text-slate-400" title="{{ $refund->reason }}">{{ $refund->reason }}</span></td>
                                <td class="hidden sm:table-cell">{{ \App\Models\BillingPayment::METHODS[$refund->method] ?? $refund->method }}<span class="badge ml-1 bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300">Refund</span></td>
                                <td class="hidden whitespace-nowrap md:table-cell">{{ $refund->payment_date->format('d-m-Y') }}<span class="block text-xs text-slate-400">{{ $refund->refunder?->name }}</span></td>
                                <td class="whitespace-nowrap text-right font-semibold text-red-600">−{{ $refund->amountLabel() }}</td>
                                <td></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
                <p class="mt-3 text-xs text-slate-500">Print returns you to this page. Partial payments are welcome — the balance stays clearly visible as Baqaya.</p>
            </div>
        </div>

        <div class="space-y-6">
            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Payment Summary</h2><div class="teal-rule !mt-2"></div>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Total</dt><dd class="font-bold">{{ $invoice->totalLabel() }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Received</dt><dd class="font-bold text-emerald-600">{{ $invoice->receivedLabel() }}</dd></div>
                    <div class="flex justify-between gap-3 border-t border-slate-200 pt-3 dark:border-navy-700"><dt class="font-bold {{ $invoice->balancePaisa() > 0 ? 'text-red-600' : 'text-emerald-600' }}">Balance Due</dt><dd class="text-xl font-bold {{ $invoice->balancePaisa() > 0 ? 'text-red-600' : 'text-emerald-600' }}">{{ $invoice->balanceLabel() }}</dd></div>
                </dl>
                <div class="mt-4 grid grid-cols-2 gap-2 text-center text-xs">
                    <a href="{{ route('patients.show', $invoice->patient) }}" class="rounded-2xl bg-slate-50 px-3 py-2.5 font-semibold ring-1 ring-slate-100 hover:ring-tealmed-200 dark:bg-navy-800/60 dark:ring-navy-700">Patient Profile</a>
                    @if($invoice->admission)<a href="{{ route('admissions.show', $invoice->admission) }}" class="rounded-2xl bg-slate-50 px-3 py-2.5 font-semibold ring-1 ring-slate-100 hover:ring-tealmed-200 dark:bg-navy-800/60 dark:ring-navy-700">IPD Detail</a>@endif
                    @if($invoice->opdVisit)<a href="{{ route('opd.consultation', $invoice->opdVisit) }}" class="rounded-2xl bg-slate-50 px-3 py-2.5 font-semibold ring-1 ring-slate-100 hover:ring-tealmed-200 dark:bg-navy-800/60 dark:ring-navy-700">OPD Visit</a>@endif
                    <a href="{{ route('billing.ledger', $invoice->patient) }}" class="rounded-2xl bg-slate-50 px-3 py-2.5 font-semibold ring-1 ring-slate-100 hover:ring-tealmed-200 dark:bg-navy-800/60 dark:ring-navy-700">Full Ledger</a>
                </div>
            </div>

            @can('billing.collect')
                @unless($invoice->isVoid())
                    <div class="card p-6">
                        <h2 class="font-bold text-slate-900 dark:text-white">Receive Payment</h2><div class="teal-rule !mt-2"></div>
                        <form method="POST" action="{{ route('billing.payments.store', $invoice) }}" class="mt-4 space-y-3">
                            @csrf
                            <input type="hidden" name="idempotency_key" value="{{ $paymentKey }}">
                            <div><label class="hms-label">Amount (PKR) *</label><input name="amount" type="number" step="0.01" min="0.01" value="{{ old('amount', $invoice->balancePaisa() > 0 ? \App\Support\Money::rupees($invoice->balancePaisa()) : '') }}" class="hms-input" required></div>
                            <div><label class="hms-label">Method *</label>
                                <select name="method" class="hms-input">
                                    @foreach(\App\Models\BillingPayment::METHODS as $value => $label)<option value="{{ $value }}" @selected(old('method') === $value)>{{ $label }}</option>@endforeach
                                </select></div>
                            <div><label class="hms-label">Payment date</label><input name="payment_date" type="date" value="{{ old('payment_date', now()->toDateString()) }}" class="hms-input"></div>
                            <div><label class="hms-label">Reference (card/bank/online)</label><input name="reference" class="hms-input" placeholder="e.g. TXN-12345"></div>
                            <button class="btn-teal w-full justify-center"><x-icon name="banknote" class="h-4 w-4" /> Receive Payment</button>
                            <p class="text-xs text-slate-500">Payment cannot exceed the balance due. Extra money is recorded as an advance below. A closed cashier day rejects backdated cash.</p>
                        </form>
                    </div>

                    <div class="card p-6">
                        <h2 class="font-bold text-slate-900 dark:text-white">Advances</h2><div class="teal-rule !mt-2"></div>
                        @forelse($availableAdvances as $advance)
                            <form method="POST" action="{{ route('billing.advances.apply', $invoice) }}" class="mt-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                                @csrf
                                <input type="hidden" name="billing_advance_id" value="{{ $advance->id }}">
                                <p class="text-sm font-semibold">{{ $advance->advance_number }} · {{ $advance->remainingLabel() }} available</p>
                                <p class="text-xs text-slate-500">{{ \App\Models\BillingAdvance::SOURCES[$advance->source] ?? $advance->source }} · {{ $advance->payment_date->format('d-m-Y') }}</p>
                                <div class="mt-3 flex items-end gap-2">
                                    <div class="flex-1"><label class="hms-label">Apply (PKR)</label><input name="amount" type="number" step="0.01" min="0.01" value="{{ \App\Support\Money::rupees(min($advance->remainingPaisa(), $invoice->balancePaisa())) }}" class="hms-input"></div>
                                    <button class="btn-teal !px-4 !py-2.5 text-xs">Apply</button>
                                </div>
                            </form>
                        @empty
                            <p class="mt-3 text-sm text-slate-500">No advance balance for this patient.</p>
                        @endforelse
                        <form method="POST" action="{{ route('billing.advances.store') }}" class="mt-4 space-y-3 border-t border-slate-200 pt-4 dark:border-navy-700">
                            @csrf
                            <input type="hidden" name="patient_id" value="{{ $invoice->patient_id }}">
                            <input type="hidden" name="admission_id" value="{{ $invoice->admission_id }}">
                            <input type="hidden" name="invoice_id" value="{{ $invoice->id }}">
                            <p class="text-sm font-semibold">Record new advance</p>
                            <div><label class="hms-label">Amount (PKR) *</label><input name="amount" type="number" step="0.01" min="0.01" class="hms-input" required></div>
                            <div><label class="hms-label">Method *</label>
                                <select name="method" class="hms-input">
                                    @foreach(\App\Models\BillingPayment::METHODS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                </select></div>
                            <div><label class="hms-label">Reference</label><input name="reference" class="hms-input"></div>
                            <button class="btn-ghost w-full justify-center">Record Advance</button>
                        </form>
                    </div>
                @endunless
            @endcan

            @can('billing.refund')
                @unless($invoice->isVoid())
                    <div class="card p-6">
                        <h2 class="font-bold text-slate-900 dark:text-white">Refund</h2><div class="teal-rule !mt-2"></div>
                        <form method="POST" action="{{ route('billing.refunds.store', $invoice) }}" class="mt-4 space-y-3" onsubmit="return confirm('Record this refund? The original receipt stays in history.')">
                            @csrf
                            <input type="hidden" name="idempotency_key" value="{{ $refundKey }}">
                            <div><label class="hms-label">Amount (PKR) *</label><input name="amount" type="number" step="0.01" min="0.01" class="hms-input" required></div>
                            <div><label class="hms-label">Method *</label>
                                <select name="method" class="hms-input">
                                    @foreach(\App\Models\BillingPayment::METHODS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                </select></div>
                            <div><label class="hms-label">Reason *</label><input name="reason" class="hms-input" placeholder="e.g. Test not performed" required></div>
                            <button class="btn-ghost w-full justify-center text-red-600">Record Refund</button>
                            <p class="text-xs text-slate-500">Refund cannot exceed the amount collected ({{ $invoice->receivedLabel() }}). The original receipt is never deleted.</p>
                        </form>
                    </div>
                @endunless
            @endcan

            @can('billing.void')
                @unless($invoice->isVoid())
                    <div class="card border-red-200 p-6 dark:border-red-900">
                        <h2 class="font-bold text-red-700 dark:text-red-300">Void Invoice (Admin)</h2><div class="teal-rule !mt-2"></div>
                        <form method="POST" action="{{ route('billing.void', $invoice) }}" class="mt-4 space-y-3" onsubmit="return confirm('Void this invoice? Its charges will be released to bill again.')">
                            @csrf
                            <div><label class="hms-label">Void reason *</label><input name="void_reason" class="hms-input" placeholder="e.g. Wrong patient billed" required></div>
                            <button class="inline-flex w-full items-center justify-center gap-2 rounded-full bg-red-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-red-500"><x-icon name="x" class="h-4 w-4" /> Void Invoice</button>
                            <p class="text-xs text-slate-500">Collected money must be refunded first. Voiding is recorded in the Audit Log with your name.</p>
                        </form>
                    </div>
                @endunless
            @endcan
        </div>
    </div>
</x-app-layout>
