<?php

namespace App\Services;

use App\Models\BillingInvoice;
use App\Models\ClaimPayment;
use App\Models\InsuranceClaim;
use App\Models\PatientPolicy;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Phase 6A insurance engine.
 *
 * Safety rules, enforced here AND at the database level:
 *  - claims only on finalized (issued) Phase 5 invoices — never void,
 *    never an empty zero-total shell;
 *  - one active claim per invoice (unique active_invoice_key; a rejected
 *    claim frees the slot and the next claim links to it);
 *  - claimed ≤ invoice total (and ≤ the policy's eligible ceiling),
 *    approved ≤ claimed, rejection always needs a reason;
 *  - an expired policy blocks submission with a clear message;
 *  - company money lands on the Phase 5 invoice exactly once — the claim
 *    payment and the billing payment share one idempotency key;
 *  - patient payable = invoice total − approved, always server-side.
 */
class InsuranceService
{
    public function __construct(private BillingService $billing) {}

    /** A Phase 5 invoice is "finalized" once issued with a real total. */
    public function assertFinalized(BillingInvoice $invoice): void
    {
        if ($invoice->isVoid()) {
            throw ValidationException::withMessages(['billing_invoice_id' => 'Invoice '.$invoice->invoice_number.' is void — an insurance claim cannot be made on a void bill.']);
        }
        if ((int) $invoice->total_paisa <= 0 || $invoice->charges()->count() === 0) {
            throw ValidationException::withMessages(['billing_invoice_id' => 'Invoice '.$invoice->invoice_number.' is not finalized yet (no charges / zero total). Finalize the bill first, then open the claim.']);
        }
    }

    public function createClaim(BillingInvoice $invoice, PatientPolicy $policy, int $claimedPaisa, User $user, ?string $notes = null): InsuranceClaim
    {
        $this->assertFinalized($invoice);

        if ((int) $policy->patient_id !== (int) $invoice->patient_id) {
            throw ValidationException::withMessages(['patient_policy_id' => 'This policy belongs to a different patient than the invoice.']);
        }
        if ($claimedPaisa <= 0) {
            throw ValidationException::withMessages(['claimed' => 'Claimed amount must be greater than zero.']);
        }
        if ($claimedPaisa > (int) $invoice->total_paisa) {
            throw ValidationException::withMessages(['claimed' => 'Claimed amount cannot exceed the invoice total of '.Money::pkr((int) $invoice->total_paisa).'.']);
        }
        $eligible = $policy->eligiblePaisa((int) $invoice->total_paisa);
        if ($claimedPaisa > $eligible) {
            throw ValidationException::withMessages(['claimed' => 'Claimed amount exceeds this policy\'s eligible cover ('.$policy->coverageLabel().') — at most '.Money::pkr($eligible).' can be claimed on this invoice.']);
        }

        try {
            return DB::transaction(function () use ($invoice, $policy, $claimedPaisa, $user, $notes) {
                BillingInvoice::lockForUpdate()->findOrFail($invoice->id);

                $active = InsuranceClaim::where('active_invoice_key', 'inv:'.$invoice->id)->first();
                if ($active) {
                    throw ValidationException::withMessages(['billing_invoice_id' => 'Invoice '.$invoice->invoice_number.' already has an active claim ('.$active->claim_number.', '.$active->statusLabel().'). One invoice can carry only one active claim.']);
                }

                $previous = InsuranceClaim::where('billing_invoice_id', $invoice->id)
                    ->whereIn('status', ['rejected', 'cancelled'])->latest('id')->first();

                $claim = InsuranceClaim::create([
                    'billing_invoice_id' => $invoice->id,
                    'patient_policy_id' => $policy->id,
                    'patient_id' => $invoice->patient_id,
                    'previous_claim_id' => $previous?->id,
                    'claimed_paisa' => $claimedPaisa,
                    'status' => 'draft',
                    'notes' => $notes,
                    'created_by' => $user->id,
                ]);

                AuditLogger::log('insurance.claim_created', $claim,
                    "Claim {$claim->claim_number} drafted on invoice {$invoice->invoice_number} — claimed {$claim->claimedLabel()} ({$policy->company?->name}, policy {$policy->policy_number})".($previous ? ", following rejected claim {$previous->claim_number}" : ''));

                return $claim;
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'active_invoice_key')) {
                throw ValidationException::withMessages(['billing_invoice_id' => 'Invoice '.$invoice->invoice_number.' already has an active claim. One invoice can carry only one active claim.']);
            }
            throw $e;
        }
    }

    public function submit(InsuranceClaim $claim, User $user): InsuranceClaim
    {
        return DB::transaction(function () use ($claim, $user) {
            $claim = InsuranceClaim::lockForUpdate()->findOrFail($claim->id);
            if ($claim->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Only a draft claim can be submitted. This claim is '.$claim->statusLabel().'.']);
            }

            $policy = $claim->policy;
            if ($policy->isExpired()) {
                throw ValidationException::withMessages(['policy' => 'Policy '.$policy->policy_number.' expired on '.$policy->expiry_date->format('d-m-Y').' — this claim cannot be submitted. Renew the policy or record the bill as patient-payable.']);
            }
            if (! $policy->isUsable()) {
                throw ValidationException::withMessages(['policy' => 'Policy '.$policy->policy_number.' is not active yet (starts '.$policy->start_date->format('d-m-Y').') — this claim cannot be submitted.']);
            }
            $this->assertFinalized($claim->invoice);

            $claim->forceFill(['status' => 'submitted', 'submitted_at' => now()])->save();
            AuditLogger::log('insurance.claim_submitted', $claim,
                "Claim {$claim->claim_number} submitted to {$policy->company?->name} — claimed {$claim->claimedLabel()}");

            return $claim->fresh();
        });
    }

    public function approve(InsuranceClaim $claim, int $approvedPaisa, User $user): InsuranceClaim
    {
        return DB::transaction(function () use ($claim, $approvedPaisa, $user) {
            $claim = InsuranceClaim::lockForUpdate()->findOrFail($claim->id);
            if ($claim->status !== 'submitted') {
                throw ValidationException::withMessages(['status' => 'Only a submitted claim can be approved. This claim is '.$claim->statusLabel().'.']);
            }
            if ($approvedPaisa <= 0) {
                throw ValidationException::withMessages(['approved' => 'Approved amount must be greater than zero. To refuse the claim entirely, use Reject with a reason.']);
            }
            if ($approvedPaisa > (int) $claim->claimed_paisa) {
                throw ValidationException::withMessages(['approved' => 'Approved amount cannot exceed the claimed amount of '.$claim->claimedLabel().'.']);
            }

            $claim->forceFill([
                'status' => 'approved',
                'approved_paisa' => $approvedPaisa,
                'decided_at' => now(),
                'decided_by' => $user->id,
            ])->save();

            AuditLogger::log('insurance.claim_approved', $claim,
                "Claim {$claim->claim_number} approved — approved {$claim->approvedLabel()} of claimed {$claim->claimedLabel()}; patient payable {$claim->patientPayableLabel()}");

            $approved = $claim->fresh();

            // Phase 6B: notify the patient (idempotent, never blocks the decision).
            app(NotificationService::class)->safe(fn ($n) => $n->claimDecided($approved));

            return $approved;
        });
    }

    public function reject(InsuranceClaim $claim, string $reason, User $user): InsuranceClaim
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['rejection_reason' => 'A rejection reason is required — the record must say why the company refused this claim.']);
        }

        return DB::transaction(function () use ($claim, $reason, $user) {
            $claim = InsuranceClaim::lockForUpdate()->findOrFail($claim->id);
            if ($claim->status !== 'submitted') {
                throw ValidationException::withMessages(['status' => 'Only a submitted claim can be rejected. This claim is '.$claim->statusLabel().'.']);
            }

            $claim->forceFill([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'decided_at' => now(),
                'decided_by' => $user->id,
            ])->save();

            AuditLogger::log('insurance.claim_rejected', $claim,
                "Claim {$claim->claim_number} rejected — {$reason}. A new claim can now be opened on this invoice.");

            $rejected = $claim->fresh();

            // Phase 6B: notify the patient (idempotent, never blocks the decision).
            app(NotificationService::class)->safe(fn ($n) => $n->claimDecided($rejected));

            return $rejected;
        });
    }

    public function cancel(InsuranceClaim $claim, User $user): InsuranceClaim
    {
        return DB::transaction(function () use ($claim, $user) {
            $claim = InsuranceClaim::lockForUpdate()->findOrFail($claim->id);
            if (! in_array($claim->status, ['draft', 'submitted'], true)) {
                throw ValidationException::withMessages(['status' => 'Only a draft or submitted claim can be cancelled. This claim is '.$claim->statusLabel().'.']);
            }

            $claim->forceFill(['status' => 'cancelled'])->save();
            AuditLogger::log('insurance.claim_cancelled', $claim, "Claim {$claim->claim_number} cancelled");

            return $claim->fresh();
        });
    }

    /**
     * Record company money against the claim AND the Phase 5 invoice,
     * exactly once. The claim payment and the billing payment share the
     * idempotency key, so resubmitting the same payment returns the
     * original record instead of double-counting.
     */
    public function recordPayment(InsuranceClaim $claim, int $amountPaisa, User $user, ?string $paymentDate = null, ?string $reference = null, ?string $idempotencyKey = null): ClaimPayment
    {
        $idempotencyKey ??= 'claimpay:'.$claim->id.':'.Str::uuid();

        $existing = ClaimPayment::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($claim, $amountPaisa, $user, $paymentDate, $reference, $idempotencyKey) {
            $claim = InsuranceClaim::lockForUpdate()->findOrFail($claim->id);
            if (! in_array($claim->status, ['approved', 'paid'], true) || $claim->approved_paisa === null) {
                throw ValidationException::withMessages(['status' => 'Company payment can be recorded only on an approved claim. This claim is '.$claim->statusLabel().'.']);
            }
            if ($amountPaisa <= 0) {
                throw ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
            }
            $outstanding = $claim->companyOutstandingPaisa();
            if ($amountPaisa > $outstanding) {
                throw ValidationException::withMessages(['amount' => 'Payment exceeds the approved amount still outstanding ('.Money::pkr($outstanding).'). The company cannot pay more than it approved.']);
            }

            $invoice = BillingInvoice::lockForUpdate()->findOrFail($claim->billing_invoice_id);
            if ($amountPaisa > $invoice->balancePaisa()) {
                throw ValidationException::withMessages(['amount' => 'Invoice '.$invoice->invoice_number.' has only '.$invoice->balanceLabel().' outstanding — the patient has already paid part of the approved amount. Record at most the outstanding balance here and refund the patient the difference from Accounts.']);
            }

            $date = $paymentDate ? Carbon::parse($paymentDate)->toDateString() : now()->toDateString();

            $billingPayment = $this->billing->recordPayment(
                $invoice,
                $amountPaisa,
                'insurance',
                $user,
                $date,
                $reference ?: 'Claim '.$claim->claim_number,
                $idempotencyKey,
                'Insurance payment — claim '.$claim->claim_number.' ('.($claim->policy?->company?->name ?? 'Insurance').')',
            );

            $payment = ClaimPayment::create([
                'insurance_claim_id' => $claim->id,
                'billing_payment_id' => $billingPayment->id,
                'amount_paisa' => $amountPaisa,
                'payment_date' => $date,
                'reference' => $reference,
                'idempotency_key' => $idempotencyKey,
                'received_by' => $user->id,
            ]);

            $claim->paid_paisa = (int) $claim->payments()->sum('amount_paisa');
            if ($claim->paid_paisa >= (int) $claim->approved_paisa) {
                $claim->status = 'paid';
                $claim->paid_at = now();
            }
            $claim->save();

            AuditLogger::log('insurance.claim_payment', $claim,
                "Insurance payment ".Money::pkr($amountPaisa)." received for claim {$claim->claim_number} — receipt {$billingPayment->receipt_number}; company outstanding ".Money::pkr($claim->companyOutstandingPaisa()).", invoice balance ".$invoice->fresh()->balanceLabel());

            // Phase 6B: notify the patient once the claim is fully paid (idempotent).
            if ($claim->status === 'paid') {
                app(NotificationService::class)->safe(fn ($n) => $n->claimPaid($claim->fresh()));
            }

            return $payment;
        });
    }
}
