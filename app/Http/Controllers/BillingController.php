<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\BillingAdvance;
use App\Models\BillingCharge;
use App\Models\BillingDiscountRequest;
use App\Models\BillingInvoice;
use App\Models\BillingPayment;
use App\Models\BillingService;
use App\Models\OpdVisit;
use App\Models\Patient;
use App\Models\Setting;
use App\Services\AccountsService;
use App\Services\BillingService as BillingEngine;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Phase 5A — unified patient billing. All money math lives in
 * BillingEngine (integer paisa, server-side totals); this controller only
 * validates input, enforces doctor scoping and renders Design C screens.
 */
class BillingController extends Controller
{
    public function __construct(private BillingEngine $billing, private AccountsService $accounts) {}

    public function index(Request $request): View|Response
    {
        $invoices = BillingInvoice::visibleTo($request->user())
            ->search($request->input('q'))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->with(['patient', 'admission', 'opdVisit', 'doctor'])
            ->latest('invoice_date')->latest('id')
            ->paginate(5)->withQueryString();

        if ($request->boolean('partial')) {
            return response(view('billing._list', ['invoices' => $invoices])->render());
        }

        return view('billing.index', [
            'invoices' => $invoices,
            'kpis' => $this->billing->kpis(),
            'pendingDiscounts' => BillingDiscountRequest::where('status', 'pending')
                ->with(['invoice.patient', 'requester'])->latest('id')->limit(5)->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $patient = $request->filled('patient_id') ? Patient::find($request->patient_id) : null;

        return view('billing.create', [
            'patient' => $patient,
            'admissionId' => $request->input('admission_id'),
            'opdVisitId' => $request->input('opd_visit_id'),
        ]);
    }

    /** Encounters for the New Invoice form (admissions + OPD visits). */
    public function encounters(Request $request): JsonResponse
    {
        $patient = Patient::findOrFail($request->validate(['patient_id' => ['required', 'integer']])['patient_id']);

        return response()->json([
            'admissions' => $patient->admissions()->with(['ward', 'bed', 'doctor'])->limit(10)->get()
                ->map(fn (Admission $a) => [
                    'id' => $a->id,
                    'label' => $a->admission_number.' · '.$a->ward->name.' Bed '.$a->bed?->bed_number
                        .' · '.$a->admitted_at->format('d-m-Y').' · '.$a->statusLabel(),
                ]),
            'opd_visits' => $patient->opdVisits()->with('doctor')->limit(10)->get()
                ->map(fn (OpdVisit $v) => [
                    'id' => $v->id,
                    'label' => 'Token '.$v->token.' · '.$v->visit_date->format('d-m-Y').' · '.$v->doctor->name.' · '.$v->statusLabel(),
                ]),
        ]);
    }

    /** Live preview of charges that will land on the invoice. */
    public function previewCharges(Request $request): JsonResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'integer'],
            'admission_id' => ['nullable', 'integer'],
            'opd_visit_id' => ['nullable', 'integer'],
        ]);
        $patient = Patient::findOrFail($data['patient_id']);
        $admission = ! empty($data['admission_id']) ? Admission::findOrFail($data['admission_id']) : null;
        $opdVisit = ! empty($data['opd_visit_id']) ? OpdVisit::findOrFail($data['opd_visit_id']) : null;
        abort_unless(($admission === null || $admission->patient_id === $patient->id)
            && ($opdVisit === null || $opdVisit->patient_id === $patient->id), 422);

        $candidates = $this->billing->candidateCharges($patient, $admission, $opdVisit);

        return response()->json([
            'charges' => $candidates->map(fn ($c) => [
                'description' => $c['description'],
                'source_label' => BillingCharge::SOURCES[$c['source']] ?? $c['source'],
                'quantity' => $c['quantity'],
                'unit_price' => Money::pkr($c['unit_price_paisa']),
                'amount' => Money::pkr($c['amount_paisa']),
            ]),
            'subtotal' => Money::pkr((int) $candidates->sum('amount_paisa')),
            'count' => $candidates->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'integer'],
            'admission_id' => ['nullable', 'integer'],
            'opd_visit_id' => ['nullable', 'integer'],
        ]);
        $patient = Patient::findOrFail($data['patient_id']);
        $admission = ! empty($data['admission_id']) ? Admission::findOrFail($data['admission_id']) : null;
        $opdVisit = ! empty($data['opd_visit_id']) ? OpdVisit::findOrFail($data['opd_visit_id']) : null;
        abort_unless(($admission === null || $admission->patient_id === $patient->id)
            && ($opdVisit === null || $opdVisit->patient_id === $patient->id), 422);

        $invoice = $this->billing->createInvoice($patient, $admission, $opdVisit, $request->user());

        return redirect()->route('billing.show', $invoice)
            ->with('success', "Invoice {$invoice->invoice_number} ready — total ".Money::pkr((int) $invoice->total_paisa).', balance due '.Money::pkr($invoice->balancePaisa()).'.');
    }

    public function show(Request $request, BillingInvoice $invoice): View
    {
        $this->authorizeInvoice($request, $invoice);
        $invoice->load(['patient', 'admission.ward', 'admission.bed', 'opdVisit.doctor', 'doctor',
            'charges', 'payments.receiver', 'refunds.refunder', 'advanceApplications.advance',
            'discountRequests.requester', 'discountRequests.decider', 'creator', 'discountApprover', 'voider']);

        $availableAdvances = BillingAdvance::where('patient_id', $invoice->patient_id)
            ->whereColumn('applied_paisa', '<', 'amount_paisa')->latest('id')->get();

        return view('billing.show', [
            'invoice' => $invoice,
            'services' => BillingService::active()->orderBy('name')->get(),
            'availableAdvances' => $availableAdvances,
            'discountLimit' => $this->billing->discountLimitPercent(),
            'paymentKey' => (string) Str::uuid(),
            'refundKey' => (string) Str::uuid(),
        ]);
    }

    public function collectCharges(Request $request, BillingInvoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $attached = $this->billing->collectCharges($invoice, $request->user());

        return back()->with('success', $attached > 0
            ? "{$attached} new charge(s) collected. Total is now ".Money::pkr((int) $invoice->fresh()->total_paisa).'.'
            : 'No new charges found — this invoice already has everything from OPD, IPD, Pharmacy, Lab, Radiology and OT.');
    }

    public function storeCharge(Request $request, BillingInvoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $data = $request->validate([
            'billing_service_id' => ['nullable', 'integer', 'exists:billing_services,id'],
            'description' => ['nullable', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
        ]);
        $service = ! empty($data['billing_service_id']) ? BillingService::findOrFail($data['billing_service_id']) : null;
        if (! $service && (trim((string) ($data['description'] ?? '')) === '' || ! isset($data['price']))) {
            return back()->withErrors(['description' => 'Choose a service, or write a description and price for a manual charge.'])->withInput();
        }

        $charge = $this->billing->addManualCharge(
            $invoice,
            trim((string) ($data['description'] ?? '')),
            (int) $data['quantity'],
            Money::toPaisa($data['price'] ?? 0),
            $service,
            $request->user(),
        );

        return back()->with('success', "Charge added — {$charge->description} (".Money::pkr((int) $charge->amount_paisa).').');
    }

    public function destroyCharge(Request $request, BillingInvoice $invoice, BillingCharge $charge): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $this->billing->removeCharge($invoice, $charge, $request->user());

        return back()->with('success', 'Charge removed from this invoice.');
    }

    public function storeDiscount(Request $request, BillingInvoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $data = $request->validate([
            'discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'discount_reason' => ['required', 'string', 'max:500'],
        ]);

        $result = $this->billing->applyDiscount($invoice, (float) $data['discount_percent'], $data['discount_reason'], $request->user());
        if (! $result['applied']) {
            return back()->with('error', 'Discount of '.$data['discount_percent'].'% is above the '
                .$this->billing->discountLimitPercent().'% cashier limit — an Admin approval request has been sent. The invoice total is unchanged until approved.');
        }

        return back()->with('success', 'Discount applied — new total '.Money::pkr((int) $invoice->fresh()->total_paisa).'.');
    }

    public function approveDiscount(Request $request, BillingDiscountRequest $discountRequest): RedirectResponse
    {
        $data = $request->validate(['decision_reason' => ['nullable', 'string', 'max:500']]);
        $this->billing->decideDiscountRequest($discountRequest, true, $data['decision_reason'] ?? null, $request->user());

        return back()->with('success', 'Discount approved and applied to '.$discountRequest->invoice->invoice_number.'.');
    }

    public function rejectDiscount(Request $request, BillingDiscountRequest $discountRequest): RedirectResponse
    {
        $data = $request->validate(['decision_reason' => ['nullable', 'string', 'max:500']]);
        $this->billing->decideDiscountRequest($discountRequest, false, $data['decision_reason'] ?? null, $request->user());

        return back()->with('success', 'Discount request rejected.');
    }

    public function storePayment(Request $request, BillingInvoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'method' => ['required', Rule::in(array_keys(BillingPayment::METHODS))],
            'payment_date' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
        ]);

        $payment = $this->billing->recordPayment(
            $invoice, Money::toPaisa($data['amount']), $data['method'], $request->user(),
            $data['payment_date'] ?? null, $data['reference'] ?? null, $data['idempotency_key'] ?? null,
        );

        return back()->with('success', "Payment received — {$payment->receipt_number} · ".Money::pkr((int) $payment->amount_paisa)
            .' · Balance due '.Money::pkr($invoice->fresh()->balancePaisa()).'.');
    }

    public function storeAdvance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'integer'],
            'admission_id' => ['nullable', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'method' => ['required', Rule::in(array_keys(BillingPayment::METHODS))],
            'payment_date' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:120'],
            'invoice_id' => ['nullable', 'integer'],
        ]);
        $patient = Patient::findOrFail($data['patient_id']);
        $admission = ! empty($data['admission_id']) ? Admission::findOrFail($data['admission_id']) : null;

        $advance = $this->billing->recordAdvance(
            $patient, $admission, Money::toPaisa($data['amount']), $data['method'],
            $request->user(), $data['payment_date'] ?? null, $data['reference'] ?? null,
        );

        $target = ! empty($data['invoice_id'])
            ? redirect()->route('billing.show', $data['invoice_id'])
            : redirect()->route('billing.ledger', $patient);

        return $target->with('success', "Advance received — {$advance->advance_number} · ".Money::pkr((int) $advance->amount_paisa).'. Apply it to an invoice when billing.');
    }

    public function applyAdvance(Request $request, BillingInvoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $data = $request->validate([
            'billing_advance_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
        ]);
        $advance = BillingAdvance::findOrFail($data['billing_advance_id']);
        $this->billing->applyAdvance($invoice, $advance, Money::toPaisa($data['amount']), $request->user());

        return back()->with('success', 'Advance applied — balance due '.Money::pkr($invoice->fresh()->balancePaisa()).'.');
    }

    public function storeRefund(Request $request, BillingInvoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'method' => ['required', Rule::in(array_keys(BillingPayment::METHODS))],
            'reason' => ['required', 'string', 'max:500'],
            'payment_date' => ['nullable', 'date'],
            'billing_payment_id' => ['nullable', 'integer'],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
        ]);

        $refund = $this->billing->recordRefund(
            $invoice, Money::toPaisa($data['amount']), $data['method'], $data['reason'],
            $request->user(), $data['payment_date'] ?? null,
            $data['billing_payment_id'] ?? null, $data['idempotency_key'] ?? null,
        );

        return back()->with('success', "Refund recorded — {$refund->refund_number} · ".Money::pkr((int) $refund->amount_paisa).'.');
    }

    public function void(Request $request, BillingInvoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $data = $request->validate(['void_reason' => ['required', 'string', 'max:500']]);
        $this->billing->voidInvoice($invoice, $data['void_reason'], $request->user());

        return redirect()->route('billing.show', $invoice)
            ->with('success', "Invoice {$invoice->invoice_number} voided. Its charges are free to bill again.");
    }

    // ------------------------------------------------------------------
    // Print / PDF / receipts
    // ------------------------------------------------------------------

    public function print(Request $request, BillingInvoice $invoice): View
    {
        $this->authorizeInvoice($request, $invoice);

        return view('billing.print', $this->printData($invoice));
    }

    public function pdf(Request $request, BillingInvoice $invoice): Response
    {
        $this->authorizeInvoice($request, $invoice);
        $pdf = Pdf::loadView('billing.pdf', $this->printData($invoice))->setPaper('a4');

        return $pdf->download('invoice-'.$invoice->invoice_number.'.pdf');
    }

    public function receipt(Request $request, BillingPayment $payment): View
    {
        $this->authorizeInvoice($request, $payment->invoice);

        return view('billing.receipt', $this->receiptData($payment));
    }

    public function receiptPdf(Request $request, BillingPayment $payment): Response
    {
        $this->authorizeInvoice($request, $payment->invoice);
        $pdf = Pdf::loadView('billing.receipt-pdf', $this->receiptData($payment))->setPaper('a4');

        return $pdf->download('receipt-'.$payment->receipt_number.'.pdf');
    }

    private function printData(BillingInvoice $invoice): array
    {
        $invoice->load(['patient', 'admission', 'opdVisit', 'doctor', 'charges', 'payments.receiver', 'refunds', 'advanceApplications.advance']);

        return [
            'invoice' => $invoice,
            'hospitalName' => Setting::get('hospital_name'),
            'hospitalAddress' => Setting::get('address'),
            'hospitalPhone' => Setting::get('phone'),
            'hospitalEmail' => Setting::get('email'),
            'footer' => Setting::get('invoice_footer'),
        ];
    }

    private function receiptData(BillingPayment $payment): array
    {
        $payment->load(['invoice.patient', 'invoice.doctor', 'receiver']);

        return [
            'payment' => $payment,
            'invoice' => $payment->invoice,
            'hospitalName' => Setting::get('hospital_name'),
            'hospitalAddress' => Setting::get('address'),
            'hospitalPhone' => Setting::get('phone'),
            'footer' => Setting::get('receipt_footer'),
        ];
    }

    // ------------------------------------------------------------------
    // Ledger + baqaya
    // ------------------------------------------------------------------

    public function ledger(Request $request, Patient $patient): View
    {
        $invoices = BillingInvoice::visibleTo($request->user())
            ->where('patient_id', $patient->id)
            ->with(['admission', 'opdVisit', 'doctor'])
            ->latest('invoice_date')->latest('id')
            ->paginate(5)->withQueryString();

        return view('billing.ledger', [
            'patient' => $patient,
            'invoices' => $invoices,
            'advances' => BillingAdvance::where('patient_id', $patient->id)->with('receiver')->latest('id')->limit(10)->get(),
            'totalDuePaisa' => $this->billing->patientDuePaisa($patient),
            'totalBilledPaisa' => (int) BillingInvoice::where('patient_id', $patient->id)->where('status', '!=', 'void')->sum('total_paisa'),
            'totalCollectedPaisa' => (int) BillingInvoice::where('patient_id', $patient->id)->where('status', '!=', 'void')
                ->selectRaw('COALESCE(SUM(paid_paisa - refunded_paisa), 0) as net')->value('net'),
        ]);
    }

    public function baqaya(Request $request): View|Response
    {
        $invoices = BillingInvoice::outstanding()
            ->search($request->input('q'))
            ->with(['patient', 'admission', 'doctor'])
            ->oldest('invoice_date')->oldest('id')
            ->paginate(5)->withQueryString();

        if ($request->boolean('partial')) {
            return response(view('billing._baqaya_list', ['invoices' => $invoices])->render());
        }

        return view('billing.baqaya', [
            'invoices' => $invoices,
            'aging' => $this->accounts->baqayaAging(),
            'totalDuePaisa' => $this->billing->outstandingPaisa(),
        ]);
    }

    /** Doctors (linked profile, no collect/manage) see only their own patients. */
    private function authorizeInvoice(Request $request, BillingInvoice $invoice): void
    {
        $user = $request->user();
        $doctor = $user->doctorProfile;
        if ($doctor && ! $user->canAny(['billing.manage', 'billing.collect'])) {
            abort_unless($invoice->doctor_id === $doctor->id, 403, 'You can view billing only for your own patients.');
        }
    }
}
