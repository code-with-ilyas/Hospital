<?php

namespace App\Http\Controllers;

use App\Models\BillingInvoice;
use App\Models\ClaimDocument;
use App\Models\InsuranceClaim;
use App\Models\InsuranceCompany;
use App\Models\Patient;
use App\Models\PatientPolicy;
use App\Services\InsuranceService;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Phase 6A — Insurance companies, patient policies and claims. All money
 * rules live in InsuranceService; claim documents live on the PRIVATE
 * disk and download only through the permission-checked route below.
 */
class InsuranceController extends Controller
{
    public function __construct(private InsuranceService $insurance) {}

    public function index(Request $request): View|Response
    {
        $claims = InsuranceClaim::search($request->input('q'))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->with(['patient', 'invoice', 'policy.company'])
            ->latest('id')
            ->paginate(5)->withQueryString();

        if ($request->boolean('partial')) {
            return response(view('insurance._claims_list', ['claims' => $claims])->render());
        }

        $monthClaims = InsuranceClaim::whereMonth('created_at', now()->month)->whereYear('created_at', now()->year);

        return view('insurance.index', [
            'claims' => $claims,
            'kpis' => [
                'claims_month' => (clone $monthClaims)->count(),
                'claimed_month_paisa' => (int) (clone $monthClaims)->sum('claimed_paisa'),
                'awaiting' => InsuranceClaim::where('status', 'submitted')->count(),
                'approved_unpaid_paisa' => (int) InsuranceClaim::where('status', 'approved')->get()->sum(fn (InsuranceClaim $c) => $c->companyOutstandingPaisa()),
                'rejected' => InsuranceClaim::where('status', 'rejected')->count(),
            ],
            'companies' => InsuranceCompany::search($request->input('q'))->orderBy('name')->get(),
            'policies' => PatientPolicy::search($request->input('q'))->with(['patient', 'company'])
                ->orderBy('expiry_date')->paginate(5, ['*'], 'policies_page')->withQueryString(),
            'expiringSoon' => PatientPolicy::with(['patient', 'company'])
                ->where('status', 'active')
                ->whereBetween('expiry_date', [now()->toDateString(), now()->addDays(30)->toDateString()])
                ->orderBy('expiry_date')->limit(5)->get(),
            'expiredPolicies' => PatientPolicy::where('status', 'active')
                ->whereDate('expiry_date', '<', now()->toDateString())->count(),
            'aging' => InsuranceClaim::where('status', 'submitted')->with(['patient', 'policy.company'])
                ->oldest('submitted_at')->limit(5)->get(),
            'approvedUnpaid' => InsuranceClaim::where('status', 'approved')->with(['patient', 'policy.company'])
                ->oldest('decided_at')->limit(5)->get(),
            'rejectedClaims' => InsuranceClaim::where('status', 'rejected')->with(['patient', 'policy.company'])
                ->latest('decided_at')->limit(5)->get(),
            'patients' => Patient::orderBy('full_name')->limit(200)->get(['id', 'full_name', 'mr_number', 'phone']),
            'claimableInvoices' => BillingInvoice::where('status', '!=', 'void')
                ->where('total_paisa', '>', 0)
                ->whereDoesntHave('insuranceClaimActive')
                ->with('patient')->latest('id')->limit(50)->get(),
            'usablePolicies' => PatientPolicy::with(['patient', 'company'])->orderBy('expiry_date')->limit(100)->get(),
        ]);
    }

    public function show(InsuranceClaim $claim): View
    {
        $claim->load(['patient', 'invoice.patient', 'invoice.charges', 'policy.company', 'documents.uploader', 'payments.receiver', 'payments.billingPayment', 'previousClaim', 'decider', 'creator']);

        return view('insurance.show', ['claim' => $claim]);
    }

    // ------------------------------------------------------------------
    // Companies + policies
    // ------------------------------------------------------------------

    public function storeCompany(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        $company = InsuranceCompany::create([...$data, 'is_active' => true]);

        return back()->with('success', "Insurance company {$company->name} added.");
    }

    public function updateCompany(Request $request, InsuranceCompany $company): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $company->update([...$data, 'is_active' => $request->boolean('is_active', true)]);

        return back()->with('success', "Insurance company {$company->name} updated.");
    }

    public function storePolicy(Request $request): RedirectResponse
    {
        $data = $this->validatePolicy($request);

        $policy = PatientPolicy::create($data);

        return back()->with('success', "Policy {$policy->policy_number} recorded for {$policy->patient?->full_name} — expires {$policy->expiry_date->format('d-m-Y')}.");
    }

    public function updatePolicy(Request $request, PatientPolicy $policy): RedirectResponse
    {
        $policy->update($this->validatePolicy($request, $policy));

        return back()->with('success', "Policy {$policy->policy_number} updated.");
    }

    private function validatePolicy(Request $request, ?PatientPolicy $policy = null): array
    {
        $data = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'insurance_company_id' => ['required', 'exists:insurance_companies,id'],
            'policy_number' => [
                'required', 'string', 'max:60',
                Rule::unique('patient_policies', 'policy_number')
                    ->where('insurance_company_id', $request->input('insurance_company_id'))
                    ->ignore($policy?->id),
            ],
            'coverage_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'coverage_limit' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['required', 'date'],
            'expiry_date' => ['required', 'date', 'after:start_date'],
            'status' => ['nullable', Rule::in(array_keys(PatientPolicy::STATUSES))],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        return [
            'patient_id' => $data['patient_id'],
            'insurance_company_id' => $data['insurance_company_id'],
            'policy_number' => $data['policy_number'],
            'coverage_percent' => $data['coverage_percent'] ?? null,
            'coverage_limit_paisa' => isset($data['coverage_limit']) && $data['coverage_limit'] !== '' ? Money::toPaisa($data['coverage_limit']) : null,
            'start_date' => $data['start_date'],
            'expiry_date' => $data['expiry_date'],
            'status' => $data['status'] ?? 'active',
            'notes' => $data['notes'] ?? null,
        ];
    }

    // ------------------------------------------------------------------
    // Claims
    // ------------------------------------------------------------------

    public function storeClaim(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'billing_invoice_id' => ['required', 'exists:billing_invoices,id'],
            'patient_policy_id' => ['required', 'exists:patient_policies,id'],
            'claimed' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $claim = $this->insurance->createClaim(
            BillingInvoice::findOrFail($data['billing_invoice_id']),
            PatientPolicy::findOrFail($data['patient_policy_id']),
            Money::toPaisa($data['claimed']),
            $request->user(),
            $data['notes'] ?? null,
        );

        return redirect()->route('insurance.claims.show', $claim)
            ->with('success', "Claim {$claim->claim_number} drafted — attach documents, then submit it to the company.");
    }

    public function submitClaim(Request $request, InsuranceClaim $claim): RedirectResponse
    {
        $claim = $this->insurance->submit($claim, $request->user());

        return back()->with('success', "Claim {$claim->claim_number} submitted — the company now owes a decision on {$claim->claimedLabel()}.");
    }

    public function approveClaim(Request $request, InsuranceClaim $claim): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'numeric', 'min:0']]);

        $claim = $this->insurance->approve($claim, Money::toPaisa($data['approved']), $request->user());

        return back()->with('success', "Claim {$claim->claim_number} approved at {$claim->approvedLabel()} — patient payable is {$claim->patientPayableLabel()}.");
    }

    public function rejectClaim(Request $request, InsuranceClaim $claim): RedirectResponse
    {
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'max:1000']]);

        $claim = $this->insurance->reject($claim, $data['rejection_reason'], $request->user());

        return back()->with('success', "Claim {$claim->claim_number} rejected with the reason on record. A new claim can be opened on this invoice if the issue is fixed.");
    }

    public function cancelClaim(Request $request, InsuranceClaim $claim): RedirectResponse
    {
        $claim = $this->insurance->cancel($claim, $request->user());

        return back()->with('success', "Claim {$claim->claim_number} cancelled.");
    }

    public function recordPayment(Request $request, InsuranceClaim $claim): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0'],
            'payment_date' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
        ]);

        $payment = $this->insurance->recordPayment(
            $claim,
            Money::toPaisa($data['amount']),
            $request->user(),
            $data['payment_date'] ?? null,
            $data['reference'] ?? null,
            $data['idempotency_key'] ?? ('claimpay:'.$claim->id.':'.Str::uuid()),
        );

        $claim->refresh();

        return back()->with('success', 'Insurance payment '.Money::pkr((int) $payment->amount_paisa)." recorded — receipt {$payment->billingPayment?->receipt_number}. Claim is now {$claim->statusLabel()}; invoice balance {$claim->invoice->fresh()->balanceLabel()}.");
    }

    // ------------------------------------------------------------------
    // Claim documents (private storage)
    // ------------------------------------------------------------------

    public function storeDocument(Request $request, InsuranceClaim $claim): RedirectResponse
    {
        $data = $request->validate([
            'doc_type' => ['required', Rule::in(array_keys(ClaimDocument::TYPES))],
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $file = $request->file('document');
        $path = $file->store('claim-documents/'.$claim->id, 'private');

        $document = ClaimDocument::create([
            'insurance_claim_id' => $claim->id,
            'doc_type' => $data['doc_type'],
            'original_name' => $file->getClientOriginalName(),
            'file_path' => $path,
            'mime_type' => $file->getClientMimeType(),
            'size_bytes' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);

        AuditLogger::log('insurance.document_uploaded', $claim,
            "Document '{$document->original_name}' ({$document->typeLabel()}) attached to claim {$claim->claim_number}");

        return back()->with('success', "Document attached to claim {$claim->claim_number}.");
    }

    public function downloadDocument(Request $request, ClaimDocument $document): StreamedResponse
    {
        abort_unless(Storage::disk('private')->exists($document->file_path), 404);

        AuditLogger::log('insurance.document_downloaded', $document->claim,
            "Document '{$document->original_name}' of claim {$document->claim?->claim_number} downloaded");

        return Storage::disk('private')->download($document->file_path, $document->original_name);
    }

    public function destroyDocument(Request $request, ClaimDocument $document): RedirectResponse
    {
        $claim = $document->claim;
        Storage::disk('private')->delete($document->file_path);
        $document->delete();

        AuditLogger::log('insurance.document_deleted', $claim,
            "Document removed from claim {$claim?->claim_number}");

        return back()->with('success', 'Document removed from the claim.');
    }
}
