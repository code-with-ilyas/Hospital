<?php

namespace App\Services;

use App\Models\BillingAdvance;
use App\Models\BillingDayClosing;
use App\Models\BillingExpense;
use App\Models\BillingInvoice;
use App\Models\BillingOpeningBalance;
use App\Models\BillingPayment;
use App\Models\BillingRefund;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phase 5A accounts: expenses, opening balances, cashier day closing with
 * backdated-entry locking, day book, cashier/doctor collection reports and
 * baqaya aging. All amounts integer paisa.
 */
class AccountsService
{
    // ------------------------------------------------------------------
    // Day-closing lock
    // ------------------------------------------------------------------

    /** A closed cashier/date rejects backdated cash entries. */
    public function assertCashDateOpen(int $cashierId, string $date): void
    {
        if (BillingDayClosing::where('cashier_id', $cashierId)->whereDate('closing_date', $date)->exists()) {
            throw ValidationException::withMessages([
                'payment_date' => 'This day is already closed and locked for this cashier. Record the correction as a new entry dated today.',
            ]);
        }
    }

    public function isDateClosed(int $cashierId, string $date): bool
    {
        return BillingDayClosing::where('cashier_id', $cashierId)->whereDate('closing_date', $date)->exists();
    }

    // ------------------------------------------------------------------
    // Cash summary + closing
    // ------------------------------------------------------------------

    /**
     * Cash position for one cashier/date.
     * Expected = opening + cash receipts (payments + advances)
     *          − cash refunds − cash expenses.
     *
     * @return array<string, int>
     */
    public function cashSummary(int $cashierId, string $date): array
    {
        $opening = (int) (BillingOpeningBalance::where('cashier_id', $cashierId)
            ->whereDate('balance_date', $date)->value('opening_paisa') ?? 0);
        $cashPayments = (int) BillingPayment::where('received_by', $cashierId)
            ->whereDate('payment_date', $date)->where('method', 'cash')->sum('amount_paisa');
        $cashAdvances = (int) BillingAdvance::where('received_by', $cashierId)
            ->whereDate('payment_date', $date)->where('method', 'cash')->sum('amount_paisa');
        $cashRefunds = (int) BillingRefund::where('refunded_by', $cashierId)
            ->whereDate('payment_date', $date)->where('method', 'cash')->sum('amount_paisa');
        $cashExpenses = (int) BillingExpense::where('paid_by', $cashierId)
            ->whereDate('expense_date', $date)->where('method', 'cash')->sum('amount_paisa');

        $receipts = $cashPayments + $cashAdvances;

        return [
            'opening_paisa' => $opening,
            'cash_payments_paisa' => $cashPayments,
            'cash_advances_paisa' => $cashAdvances,
            'cash_receipts_paisa' => $receipts,
            'cash_refunds_paisa' => $cashRefunds,
            'cash_expenses_paisa' => $cashExpenses,
            'expected_paisa' => $opening + $receipts - $cashRefunds - $cashExpenses,
        ];
    }

    public function setOpeningBalance(User $cashier, string $date, int $openingPaisa, User $enteredBy, ?string $notes = null): BillingOpeningBalance
    {
        $date = Carbon::parse($date)->toDateString();
        if ($date > now()->toDateString()) {
            throw ValidationException::withMessages(['balance_date' => 'Opening balance date cannot be in the future.']);
        }
        $this->assertCashDateOpen($cashier->id, $date);
        if ($openingPaisa < 0) {
            throw ValidationException::withMessages(['opening' => 'Opening balance cannot be negative.']);
        }

        $balance = BillingOpeningBalance::updateOrCreate(
            ['cashier_id' => $cashier->id, 'balance_date' => $date],
            ['opening_paisa' => $openingPaisa, 'entered_by' => $enteredBy->id, 'notes' => $notes],
        );
        AuditLogger::log('accounts.opening_balance_set', $balance,
            "Opening balance ".Money::pkr($openingPaisa)." set for {$cashier->name} on ".Carbon::parse($date)->format('d-m-Y'));

        return $balance;
    }

    public function closeDay(User $cashier, string $date, int $countedPaisa, ?int $openingPaisa, ?string $differenceReason, User $closedBy): BillingDayClosing
    {
        $date = Carbon::parse($date)->toDateString();
        if ($date > now()->toDateString()) {
            throw ValidationException::withMessages(['closing_date' => 'A future day cannot be closed.']);
        }

        return DB::transaction(function () use ($cashier, $date, $countedPaisa, $openingPaisa, $differenceReason, $closedBy) {
            if (BillingDayClosing::where('cashier_id', $cashier->id)->whereDate('closing_date', $date)->exists()) {
                throw ValidationException::withMessages(['closing_date' => 'This cashier day is already closed.']);
            }

            if ($openingPaisa !== null) {
                $this->setOpeningBalance($cashier, $date, $openingPaisa, $closedBy);
            }

            $summary = $this->cashSummary($cashier->id, $date);
            $difference = $countedPaisa - $summary['expected_paisa'];
            if ($difference !== 0 && trim((string) $differenceReason) === '') {
                throw ValidationException::withMessages([
                    'difference_reason' => 'Counted cash differs from expected by '.Money::pkr($difference).'. A reason is required to close the day.',
                ]);
            }

            $closing = BillingDayClosing::create([
                'cashier_id' => $cashier->id,
                'closing_date' => $date,
                'opening_paisa' => $summary['opening_paisa'],
                'cash_receipts_paisa' => $summary['cash_receipts_paisa'],
                'cash_refunds_paisa' => $summary['cash_refunds_paisa'],
                'cash_expenses_paisa' => $summary['cash_expenses_paisa'],
                'expected_paisa' => $summary['expected_paisa'],
                'counted_paisa' => $countedPaisa,
                'difference_paisa' => $difference,
                'difference_reason' => $difference !== 0 ? $differenceReason : null,
                'closed_by' => $closedBy->id,
                'closed_at' => now(),
            ]);
            AuditLogger::log('accounts.day_closed', $closing,
                "Day closed for {$cashier->name} on ".Carbon::parse($date)->format('d-m-Y')
                .': expected '.Money::pkr($summary['expected_paisa']).', counted '.Money::pkr($countedPaisa)
                .($difference !== 0 ? ', difference '.Money::pkr($difference)." — {$differenceReason}" : ' (matched)'));

            return $closing;
        });
    }

    // ------------------------------------------------------------------
    // Expenses
    // ------------------------------------------------------------------

    public function recordExpense(array $data, User $creator, ?UploadedFile $receipt = null): BillingExpense
    {
        $date = Carbon::parse($data['expense_date'])->toDateString();
        if ($date > now()->toDateString()) {
            throw ValidationException::withMessages(['expense_date' => 'Expense date cannot be in the future.']);
        }
        $paidById = (int) $data['paid_by'];
        if (($data['method'] ?? 'cash') === 'cash') {
            $this->assertCashDateOpen($paidById, $date);
        }

        $path = null;
        $name = null;
        if ($receipt) {
            // Private disk (storage/app/private) — served only by the
            // authorized receipt route, never a public URL.
            $path = $receipt->store('expense-receipts', 'private');
            $name = $receipt->getClientOriginalName();
        }

        $expense = BillingExpense::create([
            'category' => $data['category'],
            'description' => $data['description'],
            'amount_paisa' => (int) $data['amount_paisa'],
            'paid_by' => $paidById,
            'created_by' => $creator->id,
            'expense_date' => $date,
            'method' => $data['method'],
            'receipt_path' => $path,
            'receipt_name' => $name,
            'reference' => $data['reference'] ?? null,
        ]);
        AuditLogger::log('accounts.expense_recorded', $expense,
            "Expense {$expense->expense_number}: {$expense->description} (".Money::pkr((int) $expense->amount_paisa).", {$expense->category})");

        return $expense;
    }

    // ------------------------------------------------------------------
    // Reports
    // ------------------------------------------------------------------

    /** Net collection (payments + advances − refunds) for one date, all methods. */
    public function collectionForDate(string $date): int
    {
        $payments = (int) BillingPayment::whereDate('payment_date', $date)->sum('amount_paisa');
        $advances = (int) BillingAdvance::whereDate('payment_date', $date)->sum('amount_paisa');
        $refunds = (int) BillingRefund::whereDate('payment_date', $date)->sum('amount_paisa');

        return $payments + $advances - $refunds;
    }

    public function expensesForDate(string $date): int
    {
        return (int) BillingExpense::whereDate('expense_date', $date)->sum('amount_paisa');
    }

    /**
     * Income/expense summary for a date plus the running month.
     *
     * @return array<string, mixed>
     */
    public function incomeExpenseSummary(string $date): array
    {
        $monthStart = Carbon::parse($date)->startOfMonth()->toDateString();
        $monthEnd = Carbon::parse($date)->endOfMonth()->toDateString();

        // whereDate (not whereBetween): date casts may store a time part,
        // which a plain string between would wrongly exclude.
        $incomeBetween = fn (string $from, string $to) => (int) BillingPayment::whereDate('payment_date', '>=', $from)->whereDate('payment_date', '<=', $to)->sum('amount_paisa')
            + (int) BillingAdvance::whereDate('payment_date', '>=', $from)->whereDate('payment_date', '<=', $to)->sum('amount_paisa')
            - (int) BillingRefund::whereDate('payment_date', '>=', $from)->whereDate('payment_date', '<=', $to)->sum('amount_paisa');
        $expensesBetween = fn (string $from, string $to) => (int) BillingExpense::whereDate('expense_date', '>=', $from)->whereDate('expense_date', '<=', $to)->sum('amount_paisa');

        $todayIncome = $incomeBetween($date, $date);
        $todayExpenses = $expensesBetween($date, $date);
        $monthIncome = $incomeBetween($monthStart, $monthEnd);
        $monthExpenses = $expensesBetween($monthStart, $monthEnd);

        $byMethod = collect(BillingPayment::METHODS)->keys()->mapWithKeys(fn ($method) => [
            $method => (int) BillingPayment::whereDate('payment_date', $date)->where('method', $method)->sum('amount_paisa')
                + (int) BillingAdvance::whereDate('payment_date', $date)->where('method', $method)->sum('amount_paisa')
                - (int) BillingRefund::whereDate('payment_date', $date)->where('method', $method)->sum('amount_paisa'),
        ])->all();

        $expensesByCategory = BillingExpense::whereDate('expense_date', $date)
            ->selectRaw('category, SUM(amount_paisa) as total')->groupBy('category')
            ->pluck('total', 'category')->map(fn ($v) => (int) $v)->all();

        return [
            'today_income_paisa' => $todayIncome,
            'today_expenses_paisa' => $todayExpenses,
            'today_net_paisa' => $todayIncome - $todayExpenses,
            'month_income_paisa' => $monthIncome,
            'month_expenses_paisa' => $monthExpenses,
            'month_net_paisa' => $monthIncome - $monthExpenses,
            'by_method' => $byMethod,
            'expenses_by_category' => $expensesByCategory,
        ];
    }

    /**
     * Day book: every money movement on a date, newest first.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function dayBook(string $date): Collection
    {
        $entries = collect();

        foreach (BillingPayment::whereDate('payment_date', $date)->with(['invoice.patient', 'receiver'])->get() as $payment) {
            $entries->push([
                'at' => $payment->received_at,
                'type' => 'Receipt',
                'reference' => $payment->receipt_number,
                'detail' => $payment->invoice->patient->full_name.' · '.$payment->invoice->invoice_number,
                'method' => $payment->methodLabel(),
                'by' => $payment->receiver?->name,
                'amount_paisa' => (int) $payment->amount_paisa,
                'url' => route('billing.receipt', $payment),
            ]);
        }
        foreach (BillingAdvance::whereDate('payment_date', $date)->with(['patient', 'receiver'])->get() as $advance) {
            $entries->push([
                'at' => $advance->received_at,
                'type' => 'Advance',
                'reference' => $advance->advance_number,
                'detail' => $advance->patient->full_name.' ('.$advance->patient->mr_number.')',
                'method' => BillingPayment::METHODS[$advance->method] ?? $advance->method,
                'by' => $advance->receiver?->name,
                'amount_paisa' => (int) $advance->amount_paisa,
                'url' => route('billing.ledger', $advance->patient),
            ]);
        }
        foreach (BillingRefund::whereDate('payment_date', $date)->with(['invoice.patient', 'refunder'])->get() as $refund) {
            $entries->push([
                'at' => $refund->refunded_at,
                'type' => 'Refund',
                'reference' => $refund->refund_number,
                'detail' => $refund->invoice->patient->full_name.' · '.$refund->invoice->invoice_number,
                'method' => BillingPayment::METHODS[$refund->method] ?? $refund->method,
                'by' => $refund->refunder?->name,
                'amount_paisa' => -(int) $refund->amount_paisa,
                'url' => route('billing.show', $refund->invoice),
            ]);
        }
        foreach (BillingExpense::whereDate('expense_date', $date)->with('paidBy')->get() as $expense) {
            $entries->push([
                'at' => $expense->created_at,
                'type' => 'Expense',
                'reference' => $expense->expense_number,
                'detail' => $expense->description.' · '.$expense->category,
                'method' => $expense->methodLabel(),
                'by' => $expense->paidBy?->name,
                'amount_paisa' => -(int) $expense->amount_paisa,
                'url' => null,
            ]);
        }

        return $entries->sortByDesc('at')->values();
    }

    /**
     * Cashier-wise collection for a date.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function cashierReport(string $date): Collection
    {
        $cashierIds = collect()
            ->merge(BillingPayment::whereDate('payment_date', $date)->pluck('received_by'))
            ->merge(BillingAdvance::whereDate('payment_date', $date)->pluck('received_by'))
            ->merge(BillingRefund::whereDate('payment_date', $date)->pluck('refunded_by'))
            ->merge(BillingExpense::whereDate('expense_date', $date)->pluck('paid_by'))
            ->filter()->unique()->values();

        return $cashierIds->map(function ($cashierId) use ($date) {
            $user = User::find($cashierId);
            $summary = $this->cashSummary((int) $cashierId, $date);
            $nonCash = (int) BillingPayment::where('received_by', $cashierId)->whereDate('payment_date', $date)
                ->where('method', '!=', 'cash')->sum('amount_paisa')
                + (int) BillingAdvance::where('received_by', $cashierId)->whereDate('payment_date', $date)
                    ->where('method', '!=', 'cash')->sum('amount_paisa')
                - (int) BillingRefund::where('refunded_by', $cashierId)->whereDate('payment_date', $date)
                    ->where('method', '!=', 'cash')->sum('amount_paisa');

            return [
                'cashier' => $user,
                ...$summary,
                'non_cash_paisa' => $nonCash,
                'closed' => $this->isDateClosed((int) $cashierId, $date),
            ];
        })->filter(fn ($row) => $row['cashier'] !== null)->values();
    }

    /**
     * Doctor-wise billing for a date (invoices raised that day).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function doctorReport(string $date): Collection
    {
        return BillingInvoice::whereDate('invoice_date', $date)->where('status', '!=', 'void')
            ->whereNotNull('doctor_id')->with('doctor')
            ->get()
            ->groupBy('doctor_id')
            ->map(fn ($invoices) => [
                'doctor' => $invoices->first()->doctor,
                'invoices' => $invoices->count(),
                'billed_paisa' => (int) $invoices->sum('total_paisa'),
                'collected_paisa' => (int) $invoices->sum(fn ($i) => $i->netCollectedPaisa()),
                'due_paisa' => (int) $invoices->sum(fn ($i) => $i->balancePaisa()),
            ])->values();
    }

    /**
     * Baqaya aging buckets: 0-30 / 31-60 / 61-90 / 90+ days.
     *
     * @return array<string, array{count: int, amount_paisa: int}>
     */
    public function baqayaAging(): array
    {
        $buckets = [
            '0-30' => ['count' => 0, 'amount_paisa' => 0],
            '31-60' => ['count' => 0, 'amount_paisa' => 0],
            '61-90' => ['count' => 0, 'amount_paisa' => 0],
            '90+' => ['count' => 0, 'amount_paisa' => 0],
        ];

        foreach (BillingInvoice::outstanding()->get() as $invoice) {
            $bucket = $invoice->agingBucket();
            $buckets[$bucket]['count']++;
            $buckets[$bucket]['amount_paisa'] += $invoice->balancePaisa();
        }

        return $buckets;
    }

    /** Users who can act as cashiers (collect payments / hold cash). */
    public function cashiers(): Collection
    {
        return User::where('is_active', true)->get()
            ->filter(fn (User $u) => $u->canAny(['billing.collect', 'billing.manage']))
            ->sortBy('name')->values();
    }
}
