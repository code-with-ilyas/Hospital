<?php

namespace App\Http\Controllers;

use App\Models\BillingDayClosing;
use App\Models\BillingExpense;
use App\Models\BillingOpeningBalance;
use App\Models\User;
use App\Services\AccountsService;
use App\Services\BillingService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\View\View;

/**
 * Phase 5A accounts: daily cash closing, expenses, opening balances,
 * day book, cashier/doctor reports and income/expense summary.
 */
class AccountsController extends Controller
{
    public function __construct(private AccountsService $accounts, private BillingService $billing) {}

    public function index(Request $request): View
    {
        $date = $request->input('date') ?: now()->toDateString();
        $user = $request->user();
        $canManage = $user->can('billing.manage');

        // Cashiers see and close only their own day; accountants/admins pick any cashier.
        $cashierId = $canManage && $request->filled('cashier_id')
            ? (int) $request->input('cashier_id')
            : $user->id;
        $cashier = User::find($cashierId) ?? $user;

        $dayBook = $this->accounts->dayBook($date);
        $page = max(1, (int) $request->input('daybook_page', 1));
        $dayBookPage = new LengthAwarePaginator(
            $dayBook->forPage($page, 5)->values(), $dayBook->count(), 5, $page,
            ['path' => route('accounts.index'), 'query' => ['date' => $date, 'cashier_id' => $cashierId], 'pageName' => 'daybook_page'],
        );

        return view('accounts.index', [
            'date' => $date,
            'summary' => $this->accounts->incomeExpenseSummary($date),
            'outstandingPaisa' => $this->billing->outstandingPaisa(),
            'aging' => $this->accounts->baqayaAging(),
            'cashier' => $cashier,
            'cashiers' => $this->accounts->cashiers(),
            'canManage' => $canManage,
            'cashSummary' => $this->accounts->cashSummary($cashier->id, $date),
            'closing' => BillingDayClosing::where('cashier_id', $cashier->id)->whereDate('closing_date', $date)->with('closer')->first(),
            'openingBalance' => BillingOpeningBalance::where('cashier_id', $cashier->id)->whereDate('balance_date', $date)->first(),
            'expenses' => BillingExpense::search($request->input('q'))->whereDate('expense_date', $date)
                ->with('paidBy')->latest('id')->paginate(5, ['*'], 'expenses_page')->withQueryString(),
            'closings' => BillingDayClosing::with(['cashier', 'closer'])->latest('closing_date')->latest('id')
                ->paginate(5, ['*'], 'closings_page')->withQueryString(),
            'dayBook' => $dayBookPage,
            'cashierReport' => $this->accounts->cashierReport($date),
            'doctorReport' => $this->accounts->doctorReport($date),
        ]);
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(BillingExpense::CATEGORIES)],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'paid_by' => ['required', 'integer', 'exists:users,id'],
            'expense_date' => ['required', 'date'],
            'method' => ['required', Rule::in(array_keys(BillingExpense::METHODS))],
            'reference' => ['nullable', 'string', 'max:120'],
            'receipt' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $expense = $this->accounts->recordExpense([
            'category' => $data['category'],
            'description' => $data['description'],
            'amount_paisa' => Money::toPaisa($data['amount']),
            'paid_by' => $data['paid_by'],
            'expense_date' => $data['expense_date'],
            'method' => $data['method'],
            'reference' => $data['reference'] ?? null,
        ], $request->user(), $request->file('receipt'));

        return back()->with('success', "Expense recorded — {$expense->expense_number} · ".Money::pkr((int) $expense->amount_paisa).'.');
    }

    /** Private receipt download — authorized route only, never a public URL. */
    public function expenseReceipt(BillingExpense $expense): StreamedResponse
    {
        abort_unless($expense->receipt_path && Storage::disk('private')->exists($expense->receipt_path), 404);

        // Phase 7: private expense-receipt downloads are audited.
        \App\Support\AuditLogger::log('accounts.expense_receipt_downloaded', $expense, "Expense receipt downloaded for {$expense->expense_number}");

        return Storage::disk('private')->download($expense->receipt_path, $expense->receipt_name ?: 'receipt');
    }

    public function storeOpening(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'cashier_id' => ['nullable', 'integer', 'exists:users,id'],
            'balance_date' => ['required', 'date'],
            'opening' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $cashier = $this->resolveCashier($request, $data['cashier_id'] ?? null);
        $this->accounts->setOpeningBalance($cashier, $data['balance_date'], Money::toPaisa($data['opening']), $request->user(), $data['notes'] ?? null);

        return back()->with('success', 'Opening balance saved for '.$cashier->name.'.');
    }

    public function storeClosing(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'cashier_id' => ['nullable', 'integer', 'exists:users,id'],
            'closing_date' => ['required', 'date'],
            'opening' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'counted' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'difference_reason' => ['nullable', 'string', 'max:500'],
        ]);
        $cashier = $this->resolveCashier($request, $data['cashier_id'] ?? null);
        $closing = $this->accounts->closeDay(
            $cashier,
            $data['closing_date'],
            Money::toPaisa($data['counted']),
            isset($data['opening']) ? Money::toPaisa($data['opening']) : null,
            $data['difference_reason'] ?? null,
            $request->user(),
        );

        return back()->with('success', $closing->isMatched()
            ? 'Day closing matched — '.Money::pkr((int) $closing->counted_paisa).' handed over. The day is now locked.'
            : 'Day closed with a difference of '.Money::pkr((int) $closing->difference_paisa).' (reason recorded). The day is now locked.');
    }

    /** Only billing.manage may act for another cashier; everyone else closes their own day. */
    private function resolveCashier(Request $request, ?int $cashierId): User
    {
        if ($cashierId && $cashierId !== $request->user()->id) {
            abort_unless($request->user()->can('billing.manage'), 403, 'You can close only your own day.');
        }

        return User::findOrFail($cashierId ?? $request->user()->id);
    }
}
