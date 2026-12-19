<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Accounts</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="eyebrow">Phase 5A · Accounts</p>
                <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Accounts &amp; Daily Closing</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Daily collection, expenses and the cashier's day closing — once a day is closed, its cash figures are locked.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('accounts.index') }}" class="flex flex-wrap items-center gap-2">
                    <input type="date" name="date" value="{{ $date }}" onchange="this.form.submit()" class="hms-input !w-auto">
                    @if($canManage)
                        <select name="cashier_id" onchange="this.form.submit()" class="hms-input !w-auto max-w-[220px]">
                            @foreach($cashiers as $c)<option value="{{ $c->id }}" @selected($cashier->id === $c->id)>{{ $c->name }}</option>@endforeach
                        </select>
                    @endif
                </form>
                <a href="{{ route('billing.baqaya') }}" class="btn-ghost"><x-icon name="clock" class="h-4 w-4" /> Baqaya</a>
                <a href="{{ route('billing.index') }}" class="btn-ghost"><x-icon name="receipt" class="h-4 w-4" /> Billing</a>
            </div>
        </div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card border-t-4 !border-t-tealmed-600 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">{{ \Illuminate\Support\Carbon::parse($date)->isToday() ? "Today's" : 'Day' }} Collection</p>
            <p class="kpi-value mt-2">{{ \App\Support\Money::pkr($summary['today_income_paisa']) }}</p>
            <p class="mt-1 text-xs text-slate-500">Cash {{ \App\Support\Money::pkr($summary['by_method']['cash'] ?? 0) }} · Card {{ \App\Support\Money::pkr($summary['by_method']['card'] ?? 0) }} · Bank {{ \App\Support\Money::pkr($summary['by_method']['bank'] ?? 0) }}</p>
        </div>
        <div class="card border-t-4 !border-t-red-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">{{ \Illuminate\Support\Carbon::parse($date)->isToday() ? "Today's" : 'Day' }} Expenses</p>
            <p class="kpi-value mt-2">{{ \App\Support\Money::pkr($summary['today_expenses_paisa']) }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ collect($summary['expenses_by_category'])->keys()->implode(', ') ?: 'No expenses recorded' }}</p>
        </div>
        <div class="card border-t-4 !border-t-navy-900 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Net (Day)</p>
            <p class="kpi-value mt-2">{{ \App\Support\Money::pkr($summary['today_net_paisa']) }}</p>
            <p class="mt-1 text-xs text-slate-500">Month net {{ \App\Support\Money::pkr($summary['month_net_paisa']) }} (in {{ \App\Support\Money::pkr($summary['month_income_paisa']) }} − out {{ \App\Support\Money::pkr($summary['month_expenses_paisa']) }})</p>
        </div>
        <div class="card border-t-4 !border-t-amber-500 p-5">
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Outstanding Baqaya</p>
            <p class="kpi-value mt-2">{{ \App\Support\Money::pkr($outstandingPaisa) }}</p>
            <p class="mt-1 text-xs text-slate-500">0–30d {{ \App\Support\Money::pkr($aging['0-30']['amount_paisa']) }} · 90+d {{ \App\Support\Money::pkr($aging['90+']['amount_paisa']) }}</p>
        </div>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <div class="card p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-bold text-slate-900 dark:text-white">Cashier Day Closing — {{ \Illuminate\Support\Carbon::parse($date)->format('d-m-Y') }} · {{ $cashier->name }}</h2>
                    @if($closing)<span class="badge bg-navy-900 text-white ring-navy-900 dark:bg-white dark:text-navy-900"><x-icon name="lock" class="mr-1 h-3 w-3" /> Closed &amp; Locked</span>@endif
                </div>
                <div class="teal-rule !mt-2"></div>

                <div class="mt-4 overflow-x-hidden"><table class="hms-table w-full">
                    <thead><tr><th>Item</th><th class="text-right">Expected</th><th class="hidden text-right sm:table-cell">Counted</th><th>Status</th></tr></thead>
                    <tbody>
                        <tr><td>Opening cash (float)</td><td class="text-right">{{ \App\Support\Money::pkr($cashSummary['opening_paisa']) }}</td><td class="hidden text-right sm:table-cell">{{ $closing ? \App\Support\Money::pkr((int) $closing->opening_paisa) : '—' }}</td><td><span class="badge bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300">OK</span></td></tr>
                        <tr><td>Cash receipts (payments + advances)</td><td class="text-right">{{ \App\Support\Money::pkr($cashSummary['cash_receipts_paisa']) }}</td><td class="hidden text-right sm:table-cell">{{ $closing ? \App\Support\Money::pkr((int) $closing->cash_receipts_paisa) : '—' }}</td><td><span class="badge bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300">OK</span></td></tr>
                        <tr><td>Cash refunds</td><td class="text-right">−{{ \App\Support\Money::pkr($cashSummary['cash_refunds_paisa']) }}</td><td class="hidden text-right sm:table-cell">{{ $closing ? '−'.\App\Support\Money::pkr((int) $closing->cash_refunds_paisa) : '—' }}</td><td><span class="badge bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300">OK</span></td></tr>
                        <tr><td>Cash expenses paid</td><td class="text-right">−{{ \App\Support\Money::pkr($cashSummary['cash_expenses_paisa']) }}</td><td class="hidden text-right sm:table-cell">{{ $closing ? '−'.\App\Support\Money::pkr((int) $closing->cash_expenses_paisa) : '—' }}</td><td><span class="badge bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300">OK</span></td></tr>
                        <tr class="font-bold"><td>Closing cash to hand over</td><td class="text-right">{{ \App\Support\Money::pkr($cashSummary['expected_paisa']) }}</td><td class="hidden text-right sm:table-cell">{{ $closing ? \App\Support\Money::pkr((int) $closing->counted_paisa) : '—' }}</td>
                            <td>@if($closing)<span class="badge {{ $closing->isMatched() ? 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300' : 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300' }}">{{ $closing->isMatched() ? 'Matched ✓' : 'Difference '.$closing->differenceLabel() }}</span>@else<span class="badge bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300">Open</span>@endif</td></tr>
                    </tbody>
                </table></div>

                @if($closing)
                    <p class="mt-4 rounded-2xl bg-navy-50 px-4 py-3 text-sm text-navy-800 ring-1 ring-navy-100 dark:bg-navy-800/60 dark:text-slate-200 dark:ring-navy-700">
                        Closed by {{ $closing->closer?->name }} at {{ $closing->closed_at->format('d-m-Y g:i A') }}.
                        @if($closing->difference_reason) Difference reason: {{ $closing->difference_reason }}.@endif
                        Backdated cash entries for this cashier/date are now rejected — corrections go in as today's entries.
                    </p>
                @else
                    <div class="mt-5 grid gap-4 lg:grid-cols-2">
                        <form method="POST" action="{{ route('accounts.opening.store') }}" class="rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                            @csrf
                            <input type="hidden" name="cashier_id" value="{{ $cashier->id }}">
                            <input type="hidden" name="balance_date" value="{{ $date }}">
                            <p class="text-sm font-bold">Opening Balance</p>
                            <div class="mt-2"><label class="hms-label">Opening cash (PKR)</label><input name="opening" type="number" step="0.01" min="0" value="{{ \App\Support\Money::rupees($cashSummary['opening_paisa']) }}" class="hms-input"></div>
                            <button class="btn-ghost mt-3">Save Opening</button>
                        </form>
                        <form method="POST" action="{{ route('accounts.closing.store') }}" class="rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700" onsubmit="return confirm('Close this day? Cash entries for this date will be locked.')">
                            @csrf
                            <input type="hidden" name="cashier_id" value="{{ $cashier->id }}">
                            <input type="hidden" name="closing_date" value="{{ $date }}">
                            <p class="text-sm font-bold">Count &amp; Close Day</p>
                            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                <div><label class="hms-label">Opening (PKR)</label><input name="opening" type="number" step="0.01" min="0" value="{{ \App\Support\Money::rupees($cashSummary['opening_paisa']) }}" class="hms-input"></div>
                                <div><label class="hms-label">Counted cash (PKR) *</label><input name="counted" type="number" step="0.01" min="0" class="hms-input" required></div>
                            </div>
                            <div class="mt-2"><label class="hms-label">Difference reason (required if counted ≠ expected)</label><input name="difference_reason" class="hms-input" placeholder="e.g. PKR 50 short — coin change given"></div>
                            <button class="btn-teal mt-3"><x-icon name="lock" class="h-4 w-4" /> Close Day &amp; Lock</button>
                        </form>
                    </div>
                @endif
            </div>

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Day Book — {{ \Illuminate\Support\Carbon::parse($date)->format('d-m-Y') }}</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 overflow-x-hidden"><table class="hms-table w-full">
                    <thead><tr><th>Entry</th><th class="hidden sm:table-cell">Detail</th><th class="hidden md:table-cell">Method / By</th><th class="text-right">Amount</th></tr></thead>
                    <tbody>
                        @forelse($dayBook as $entry)
                            <tr>
                                <td class="whitespace-nowrap"><span class="badge {{ $entry['type'] === 'Expense' || $entry['type'] === 'Refund' ? 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300' : 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300' }}">{{ $entry['type'] }}</span><span class="block text-xs text-slate-400">{{ $entry['reference'] }} · {{ $entry['at']->format('g:i A') }}</span><span class="block max-w-[170px] truncate text-xs text-slate-500 sm:hidden">{{ $entry['detail'] }}</span></td>
                                <td class="hidden max-w-[260px] sm:table-cell"><span class="block truncate">{{ $entry['detail'] }}</span></td>
                                <td class="hidden md:table-cell">{{ $entry['method'] }}<span class="block text-xs text-slate-400">{{ $entry['by'] }}</span></td>
                                <td class="whitespace-nowrap text-right font-semibold {{ $entry['amount_paisa'] < 0 ? 'text-red-600' : 'text-emerald-600' }}">{{ \App\Support\Money::pkr($entry['amount_paisa']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-8 text-center text-sm text-slate-500">No money movements on this date.</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-slate-500">Showing {{ $dayBook->firstItem() ?? 0 }}–{{ $dayBook->lastItem() ?? 0 }} of {{ $dayBook->total() }} entries · 5 per page</p>
                    <div>{{ $dayBook->links() }}</div>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Cashier-wise Collection</h2><div class="teal-rule !mt-2"></div>
                    <div class="mt-4 overflow-x-hidden"><table class="hms-table w-full">
                        <thead><tr><th>Cashier</th><th class="text-right">Cash Expected</th><th class="hidden text-right sm:table-cell">Non-cash</th><th>Day</th></tr></thead>
                        <tbody>
                            @forelse($cashierReport as $row)
                                <tr>
                                    <td class="font-semibold">{{ $row['cashier']->name }}<span class="block text-xs font-normal text-slate-400">Receipts {{ \App\Support\Money::pkr($row['cash_receipts_paisa']) }} · Expenses {{ \App\Support\Money::pkr($row['cash_expenses_paisa']) }}</span></td>
                                    <td class="whitespace-nowrap text-right font-semibold">{{ \App\Support\Money::pkr($row['expected_paisa']) }}</td>
                                    <td class="hidden whitespace-nowrap text-right sm:table-cell">{{ \App\Support\Money::pkr($row['non_cash_paisa']) }}</td>
                                    <td><span class="badge {{ $row['closed'] ? 'bg-navy-900 text-white ring-navy-900 dark:bg-white dark:text-navy-900' : 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300' }}">{{ $row['closed'] ? 'Closed' : 'Open' }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-8 text-center text-sm text-slate-500">No cashier activity on this date.</td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
                </div>
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Doctor-wise Collection</h2><div class="teal-rule !mt-2"></div>
                    <div class="mt-4 overflow-x-hidden"><table class="hms-table w-full">
                        <thead><tr><th>Doctor</th><th class="hidden text-right sm:table-cell">Billed</th><th class="text-right">Collected</th><th class="text-right">Due</th></tr></thead>
                        <tbody>
                            @forelse($doctorReport as $row)
                                <tr>
                                    <td class="font-semibold">{{ $row['doctor']?->name }}<span class="block text-xs font-normal text-slate-400">{{ $row['invoices'] }} invoice(s)</span></td>
                                    <td class="hidden whitespace-nowrap text-right sm:table-cell">{{ \App\Support\Money::pkr($row['billed_paisa']) }}</td>
                                    <td class="whitespace-nowrap text-right text-emerald-600">{{ \App\Support\Money::pkr($row['collected_paisa']) }}</td>
                                    <td class="whitespace-nowrap text-right {{ $row['due_paisa'] > 0 ? 'font-bold text-red-600' : '' }}">{{ \App\Support\Money::pkr($row['due_paisa']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-8 text-center text-sm text-slate-500">No doctor invoices on this date.</td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
                </div>
            </div>
        </div>

        <div class="space-y-6">
            @can('billing.manage')
                <div class="card p-6">
                    <h2 class="font-bold text-slate-900 dark:text-white">Record Expense</h2><div class="teal-rule !mt-2"></div>
                    <form method="POST" action="{{ route('accounts.expenses.store') }}" enctype="multipart/form-data" class="mt-4 space-y-3">
                        @csrf
                        <div><label class="hms-label">Description *</label><input name="description" class="hms-input" placeholder="e.g. Generator diesel 40L" required></div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><label class="hms-label">Category *</label>
                                <select name="category" class="hms-input">
                                    @foreach(\App\Models\BillingExpense::CATEGORIES as $category)<option value="{{ $category }}">{{ $category }}</option>@endforeach
                                </select></div>
                            <div><label class="hms-label">Amount (PKR) *</label><input name="amount" type="number" step="0.01" min="0.01" class="hms-input" required></div>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><label class="hms-label">Paid by (cashier) *</label>
                                <select name="paid_by" class="hms-input">
                                    @foreach($cashiers as $c)<option value="{{ $c->id }}" @selected($cashier->id === $c->id)>{{ $c->name }}</option>@endforeach
                                </select></div>
                            <div><label class="hms-label">Method *</label>
                                <select name="method" class="hms-input">
                                    @foreach(\App\Models\BillingExpense::METHODS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                </select></div>
                        </div>
                        <div><label class="hms-label">Expense date *</label><input name="expense_date" type="date" value="{{ $date }}" class="hms-input" required></div>
                        <div><label class="hms-label">Receipt (PDF/image, private)</label><input name="receipt" type="file" accept=".pdf,.jpg,.jpeg,.png" class="hms-input"></div>
                        <div><label class="hms-label">Reference</label><input name="reference" class="hms-input"></div>
                        <button class="btn-teal w-full justify-center"><x-icon name="plus" class="h-4 w-4" /> Record Expense</button>
                        <p class="text-xs text-slate-500">Cash expenses count in that cashier's day closing and are rejected for closed dates.</p>
                    </form>
                </div>
            @endcan

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Expenses — {{ \Illuminate\Support\Carbon::parse($date)->format('d-m-Y') }}</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-3">
                    @forelse($expenses as $expense)
                        <div class="flex items-start gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-semibold">{{ $expense->description }}</p>
                                <p class="text-xs text-slate-500">{{ $expense->expense_number }} · {{ $expense->category }} · {{ $expense->methodLabel() }} · by {{ $expense->paidBy?->name }}</p>
                                @if($expense->receipt_path && auth()->user()->can('billing.manage'))
                                    <a href="{{ route('accounts.expenses.receipt', $expense) }}" class="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-tealmed-600 hover:underline"><x-icon name="download" class="h-3.5 w-3.5" /> Receipt</a>
                                @endif
                            </div>
                            <p class="whitespace-nowrap font-bold text-red-600">{{ $expense->amountLabel() }}</p>
                        </div>
                    @empty
                        <p class="py-6 text-center text-sm text-slate-500">No expenses on this date.</p>
                    @endforelse
                </div>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-slate-500">{{ $expenses->total() }} expense(s) · 5 per page</p>
                    <div>{{ $expenses->links() }}</div>
                </div>
            </div>

            <div class="card p-6">
                <h2 class="font-bold text-slate-900 dark:text-white">Recent Day Closings</h2><div class="teal-rule !mt-2"></div>
                <div class="mt-4 space-y-3">
                    @forelse($closings as $recent)
                        <div class="rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="min-w-0 flex-1 text-sm font-semibold">{{ $recent->cashier->name }} · {{ $recent->closing_date->format('d-m-Y') }}</p>
                                <span class="badge {{ $recent->isMatched() ? 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300' : 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-950/40 dark:text-red-300' }}">{{ $recent->isMatched() ? 'Matched' : 'Diff '.$recent->differenceLabel() }}</span>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">Expected {{ $recent->expectedLabel() }} · Counted {{ $recent->countedLabel() }} · closed by {{ $recent->closer?->name }}</p>
                        </div>
                    @empty
                        <p class="py-6 text-center text-sm text-slate-500">No day closings yet.</p>
                    @endforelse
                </div>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-slate-500">{{ $closings->total() }} closing(s) · 5 per page</p>
                    <div>{{ $closings->links() }}</div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
