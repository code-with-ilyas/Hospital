<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\BillingAdvance;
use App\Models\BillingCharge;
use App\Models\BillingDiscountRequest;
use App\Models\BillingInvoice;
use App\Models\BillingPayment;
use App\Models\BillingRefund;
use App\Models\BillingService as BillingServiceModel;
use App\Models\LabOrder;
use App\Models\OpdBill;
use App\Models\OpdVisit;
use App\Models\Patient;
use App\Models\PharmacyBill;
use App\Models\ProgressNote;
use App\Models\RadiologyStudy;
use App\Models\Setting;
use App\Models\Surgery;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Phase 5A unified billing engine.
 *
 * Charges are collected from OPD bills, IPD bed days + doctor visits,
 * pharmacy bills, lab orders, radiology studies and OT surgeries. Every
 * amount is integer paisa, every total is recomputed here on the server,
 * every charge keeps its price snapshot, and a source charge can land on
 * exactly one invoice (unique source_key + conditional attach).
 */
class BillingService
{
    public function __construct(private AccountsService $accounts) {}

    public function discountLimitPercent(): float
    {
        return (float) Setting::get('billing_discount_limit_percent', 5);
    }

    public function taxPercent(): float
    {
        return (float) Setting::get('tax_percent', 0);
    }

    // ------------------------------------------------------------------
    // Charge collection
    // ------------------------------------------------------------------

    /**
     * Candidate charges for an encounter that are not yet on a live invoice.
     * Returns plain arrays; nothing is persisted until an invoice is made.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function candidateCharges(Patient $patient, ?Admission $admission = null, ?OpdVisit $opdVisit = null): Collection
    {
        $candidates = collect();

        // OPD bill(s): the visit's bill, or (general invoice) every OPD bill
        // that is not already part of an admission encounter.
        $opdBills = collect();
        if ($opdVisit) {
            $bill = $opdVisit->bill()->first() ?? $opdVisit->ensureBill();
            $opdBills = collect([$bill]);
        } elseif ($admission?->opd_visit_id) {
            $bill = OpdBill::where('opd_visit_id', $admission->opd_visit_id)->first();
            $opdBills = $bill ? collect([$bill]) : collect();
        } elseif (! $admission) {
            $admissionVisitIds = Admission::where('patient_id', $patient->id)
                ->whereNotNull('opd_visit_id')->pluck('opd_visit_id');
            $opdBills = OpdBill::where('patient_id', $patient->id)
                ->whereNotIn('opd_visit_id', $admissionVisitIds)->get();
        }
        foreach ($opdBills as $bill) {
            $totalPaisa = Money::toPaisa($bill->total);
            if ($totalPaisa <= 0) {
                continue;
            }
            $visit = $bill->visit;
            $candidates->push($this->candidate(
                source: 'opd',
                sourceKey: 'opd_bill:'.$bill->id,
                sourceType: OpdBill::class,
                sourceId: $bill->id,
                description: 'OPD Consultation'.($bill->doctor ? ' — '.$bill->doctor->name : '')
                    .($visit ? ' (Token '.$visit->token.')' : ''),
                quantity: 1,
                unitPricePaisa: $totalPaisa,
                doctorId: $bill->doctor_id,
                chargeDate: $visit?->visit_date?->toDateString() ?? $bill->created_at->toDateString(),
                opdVisitId: $bill->opd_visit_id,
                admissionId: $admission?->id,
            ));
        }

        // IPD bed charges: ward daily charge × occupied days, incremental so
        // a running bill only ever adds the days not yet charged.
        if ($admission && $admission->bed) {
            $ratePaisa = Money::toPaisa($admission->bed->effectiveDailyCharge());
            $chargedDays = (int) BillingCharge::where('source', 'ipd_bed')
                ->where('admission_id', $admission->id)
                ->whereHas('invoice', fn ($q) => $q->where('status', '!=', 'void'))
                ->sum('quantity');
            $days = $admission->dayOfStay() - $chargedDays;
            if ($days > 0 && $ratePaisa > 0) {
                $candidates->push($this->candidate(
                    source: 'ipd_bed',
                    sourceKey: 'ipd_bed:'.$admission->id.':'.($chargedDays + $days),
                    sourceType: Admission::class,
                    sourceId: $admission->id,
                    description: 'Ward Bed — '.$admission->ward->name.', Bed '.$admission->bed->bed_number
                        .' ('.$days.' day'.($days === 1 ? '' : 's').')',
                    quantity: $days,
                    unitPricePaisa: $ratePaisa,
                    doctorId: $admission->doctor_id,
                    chargeDate: now()->toDateString(),
                    admissionId: $admission->id,
                ));
            }

            // Doctor visits: one charge per recorded progress note (round).
            $visitService = BillingServiceModel::active()->where('code', 'DOCTOR-VISIT')->first();
            foreach (ProgressNote::where('admission_id', $admission->id)->with('doctor')->orderBy('id')->get() as $note) {
                $price = $visitService
                    ? (int) $visitService->price_paisa
                    : Money::toPaisa($note->doctor?->consultation_fee ?? 0);
                if ($price <= 0) {
                    continue;
                }
                $candidates->push($this->candidate(
                    source: 'ipd_visit',
                    sourceKey: 'progress_note:'.$note->id,
                    sourceType: ProgressNote::class,
                    sourceId: $note->id,
                    description: 'Doctor Visit — '.($note->doctor?->name ?? 'Doctor')
                        .' ('.$note->recorded_at->format('d-m-Y').')',
                    quantity: 1,
                    unitPricePaisa: $price,
                    doctorId: $note->doctor_id,
                    chargeDate: $note->recorded_at->toDateString(),
                    admissionId: $admission->id,
                    serviceId: $visitService?->id,
                ));
            }
        }

        // Lab orders: one charge per ordered test item (price snapshot).
        $labOrders = LabOrder::where('patient_id', $patient->id)
            ->where('status', '!=', 'cancelled')->with('items.test');
        if ($admission) {
            $labOrders->where('admission_id', $admission->id);
        } elseif ($opdVisit) {
            $labOrders->where('opd_visit_id', $opdVisit->id);
        } else {
            $labOrders->whereNull('admission_id');
        }
        foreach ($labOrders->get() as $order) {
            foreach ($order->items as $item) {
                if ((int) $item->price_paisa <= 0) {
                    continue;
                }
                $candidates->push($this->candidate(
                    source: 'lab',
                    sourceKey: 'lab_item:'.$item->id,
                    sourceType: 'App\\Models\\LabOrderItem',
                    sourceId: $item->id,
                    description: 'Lab — '.($item->test?->name ?? 'Test').' ('.$order->order_number.')',
                    quantity: 1,
                    unitPricePaisa: (int) $item->price_paisa,
                    doctorId: $order->doctor_id,
                    chargeDate: $order->ordered_at?->toDateString() ?? now()->toDateString(),
                    opdVisitId: $order->opd_visit_id,
                    admissionId: $order->admission_id,
                ));
            }
        }

        // Radiology studies (price snapshot taken at study creation).
        $studies = RadiologyStudy::where('patient_id', $patient->id)
            ->where('status', '!=', 'cancelled')->with('investigation');
        if ($admission) {
            $studies->where('admission_id', $admission->id);
        } elseif ($opdVisit) {
            $studies->where('opd_visit_id', $opdVisit->id);
        } else {
            $studies->whereNull('admission_id');
        }
        foreach ($studies->get() as $study) {
            if ((int) $study->price_paisa <= 0) {
                continue;
            }
            $candidates->push($this->candidate(
                source: 'radiology',
                sourceKey: 'radiology:'.$study->id,
                sourceType: RadiologyStudy::class,
                sourceId: $study->id,
                description: 'Radiology — '.($study->investigation?->name ?? 'Study').' ('.$study->study_number.')',
                quantity: 1,
                unitPricePaisa: (int) $study->price_paisa,
                doctorId: $study->doctor_id,
                chargeDate: $study->performed_at?->toDateString() ?? $study->created_at->toDateString(),
                opdVisitId: $study->opd_visit_id,
                admissionId: $study->admission_id,
            ));
        }

        // Pharmacy bills: one charge per dispensed line.
        foreach ($this->pharmacyCandidates($patient, $admission, $opdVisit) as $candidate) {
            $candidates->push($candidate);
        }

        // OT surgeries (completed). Price: the surgery's own price, else a
        // same-named active service from the catalog.
        $surgeries = Surgery::where('patient_id', $patient->id)->where('status', 'completed');
        if ($admission) {
            $surgeries->where(fn ($q) => $q->where('admission_id', $admission->id)
                ->orWhere('post_op_admission_id', $admission->id));
        } elseif ($opdVisit) {
            $surgeries->whereRaw('1 = 0'); // surgeries belong to admissions, not OPD visits
        } else {
            $surgeries->whereNull('admission_id')->whereNull('post_op_admission_id');
        }
        foreach ($surgeries->get() as $surgery) {
            $price = (int) ($surgery->price_paisa ?? 0);
            $serviceId = null;
            if ($price <= 0) {
                $service = BillingServiceModel::active()
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($surgery->procedure_name)])->first();
                $price = $service ? (int) $service->price_paisa : 0;
                $serviceId = $service?->id;
            }
            if ($price <= 0) {
                continue;
            }
            $candidates->push($this->candidate(
                source: 'ot',
                sourceKey: 'surgery:'.$surgery->id,
                sourceType: Surgery::class,
                sourceId: $surgery->id,
                description: 'OT Surgery — '.$surgery->procedure_name.' ('.$surgery->surgery_number.')',
                quantity: 1,
                unitPricePaisa: $price,
                doctorId: $surgery->surgeon_id,
                chargeDate: $surgery->ended_at?->toDateString() ?? $surgery->scheduled_at->toDateString(),
                admissionId: $surgery->admission_id ?? $surgery->post_op_admission_id,
                serviceId: $serviceId,
            ));
        }

        // Drop anything already attached to a live (non-void) invoice.
        $invoicedKeys = BillingCharge::whereIn('source_key', $candidates->pluck('source_key')->filter()->all())
            ->whereHas('invoice', fn ($q) => $q->where('status', '!=', 'void'))
            ->pluck('source_key')->all();

        return $candidates
            ->reject(fn ($c) => in_array($c['source_key'], $invoicedKeys, true))
            ->values();
    }

    /** Pharmacy line candidates matched to the encounter. */
    private function pharmacyCandidates(Patient $patient, ?Admission $admission, ?OpdVisit $opdVisit): Collection
    {
        $bills = PharmacyBill::where('patient_id', $patient->id)
            ->with(['lines', 'dispensations.prescriptionItem.prescription', 'dispensations.doctorOrder'])
            ->get();

        $candidates = collect();
        foreach ($bills as $bill) {
            $billAdmissionId = null;
            $billOpdVisitId = null;
            foreach ($bill->dispensations as $dispensation) {
                $billAdmissionId ??= $dispensation->doctorOrder?->admission_id;
                $billOpdVisitId ??= $dispensation->prescriptionItem?->prescription?->opd_visit_id;
            }

            $matches = match (true) {
                $admission !== null => $billAdmissionId === $admission->id
                    || ($billAdmissionId === null && $billOpdVisitId === null
                        && $bill->created_at->gte($admission->admitted_at)
                        && ($admission->discharged_at === null || $bill->created_at->lte($admission->discharged_at))),
                $opdVisit !== null => $billOpdVisitId === $opdVisit->id
                    || ($billAdmissionId === null && $billOpdVisitId === null
                        && $bill->created_at->isSameDay($opdVisit->visit_date)),
                default => $billAdmissionId === null,
            };
            if (! $matches) {
                continue;
            }

            foreach ($bill->lines as $line) {
                if ((int) $line->total_paisa <= 0) {
                    continue;
                }
                $candidates->push($this->candidate(
                    source: 'pharmacy',
                    sourceKey: 'pharmacy_line:'.$line->id,
                    sourceType: 'App\\Models\\PharmacyBillLine',
                    sourceId: $line->id,
                    description: 'Pharmacy — '.$line->description.' ('.$bill->bill_number.')',
                    quantity: (int) $line->quantity,
                    unitPricePaisa: (int) $line->unit_price_paisa,
                    doctorId: null,
                    chargeDate: $bill->created_at->toDateString(),
                    opdVisitId: $billOpdVisitId,
                    admissionId: $billAdmissionId ?? $admission?->id,
                ));
            }
        }

        return $candidates;
    }

    private function candidate(
        string $source, string $sourceKey, string $sourceType, int $sourceId, string $description,
        int $quantity, int $unitPricePaisa, ?int $doctorId, string $chargeDate,
        ?int $opdVisitId = null, ?int $admissionId = null, ?int $serviceId = null,
    ): array {
        return [
            'source' => $source,
            'source_key' => $sourceKey,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'description' => $description,
            'quantity' => $quantity,
            'unit_price_paisa' => $unitPricePaisa,
            'amount_paisa' => $quantity * $unitPricePaisa,
            'doctor_id' => $doctorId,
            'charge_date' => $chargeDate,
            'opd_visit_id' => $opdVisitId,
            'admission_id' => $admissionId,
            'billing_service_id' => $serviceId,
        ];
    }

    // ------------------------------------------------------------------
    // Invoices
    // ------------------------------------------------------------------

    /**
     * Create (or top up) the invoice for an encounter and collect every
     * pending source charge onto it. One open invoice per encounter: an
     * existing unpaid/partial invoice is reused; a paid one is never edited
     * (a supplementary invoice is issued for later charges instead).
     */
    public function createInvoice(Patient $patient, ?Admission $admission, ?OpdVisit $opdVisit, User $user): BillingInvoice
    {
        return DB::transaction(function () use ($patient, $admission, $opdVisit, $user) {
            if ($admission) {
                $this->importAdmissionDeposit($admission);
            }

            $encounterKey = $this->encounterKey($patient, $admission, $opdVisit);
            $invoice = BillingInvoice::where('encounter_key', $encounterKey)
                ->whereIn('status', ['unpaid', 'partial'])->lockForUpdate()->first();

            $created = false;
            if (! $invoice) {
                if (BillingInvoice::where('encounter_key', $encounterKey)->exists()) {
                    $encounterKey .= ':supp:'.(BillingInvoice::where('patient_id', $patient->id)->count() + 1);
                }
                $invoice = BillingInvoice::create([
                    'patient_id' => $patient->id,
                    'admission_id' => $admission?->id,
                    'opd_visit_id' => $opdVisit?->id ?? $admission?->opd_visit_id,
                    'doctor_id' => $admission?->doctor_id ?? $opdVisit?->doctor_id,
                    'encounter_key' => $encounterKey,
                    'invoice_date' => now()->toDateString(),
                    'tax_percent' => $this->taxPercent(),
                    'created_by' => $user->id,
                ]);
                $created = true;
            }

            $attached = $this->attachCandidates($invoice, $patient, $admission, $opdVisit, $user);
            $this->recalculate($invoice);
            $this->applyLegacyOpdPayments($invoice, $user);
            $this->recalculate($invoice);

            AuditLogger::log(
                $created ? 'billing.invoice_created' : 'billing.charges_collected',
                $invoice,
                "Invoice {$invoice->invoice_number} for {$patient->mr_number} ({$patient->full_name}) — {$attached} charge(s) collected, total ".Money::pkr((int) $invoice->total_paisa),
            );

            return $invoice->fresh();
        });
    }

    /** Collect newly-arrived source charges onto an existing open invoice. */
    public function collectCharges(BillingInvoice $invoice, User $user): int
    {
        $this->assertEditable($invoice);

        return DB::transaction(function () use ($invoice, $user) {
            $invoice = BillingInvoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->admission) {
                $this->importAdmissionDeposit($invoice->admission);
            }
            $attached = $this->attachCandidates($invoice, $invoice->patient, $invoice->admission, $invoice->opdVisit, $user);
            $this->recalculate($invoice);
            $this->applyLegacyOpdPayments($invoice, $user);
            $this->recalculate($invoice);
            AuditLogger::log('billing.charges_collected', $invoice,
                "{$attached} charge(s) collected onto {$invoice->invoice_number}; total ".Money::pkr((int) $invoice->total_paisa));

            return $attached;
        });
    }

    private function attachCandidates(BillingInvoice $invoice, Patient $patient, ?Admission $admission, ?OpdVisit $opdVisit, User $user): int
    {
        $attached = 0;
        foreach ($this->candidateCharges($patient, $admission, $opdVisit) as $candidate) {
            $charge = BillingCharge::firstOrCreate(
                ['source_key' => $candidate['source_key']],
                [
                    'patient_id' => $patient->id,
                    'admission_id' => $candidate['admission_id'],
                    'opd_visit_id' => $candidate['opd_visit_id'],
                    'doctor_id' => $candidate['doctor_id'],
                    'billing_service_id' => $candidate['billing_service_id'],
                    'source' => $candidate['source'],
                    'source_type' => $candidate['source_type'],
                    'source_id' => $candidate['source_id'],
                    'description' => $candidate['description'],
                    'quantity' => $candidate['quantity'],
                    'unit_price_paisa' => $candidate['unit_price_paisa'],
                    'charge_date' => $candidate['charge_date'],
                    'created_by' => $user->id,
                ],
            );
            // Conditional attach: a charge already on another live invoice
            // (or attached concurrently) is never moved or double-invoiced.
            $moved = BillingCharge::whereKey($charge->id)
                ->where(fn ($q) => $q->whereNull('billing_invoice_id')
                    ->orWhereHas('invoice', fn ($i) => $i->where('status', 'void')))
                ->update(['billing_invoice_id' => $invoice->id]);
            $attached += $moved;
        }

        return $attached;
    }

    private function encounterKey(Patient $patient, ?Admission $admission, ?OpdVisit $opdVisit): string
    {
        if ($admission) {
            return 'admission:'.$admission->id;
        }
        if ($opdVisit) {
            return 'opd:'.$opdVisit->id;
        }

        return 'general:'.$patient->id.':'.now()->toDateString();
    }

    /** The IPD admission deposit becomes an advance exactly once. */
    public function importAdmissionDeposit(Admission $admission): ?BillingAdvance
    {
        $amount = Money::toPaisa($admission->deposit_amount);
        if ($amount <= 0) {
            return null;
        }

        return BillingAdvance::firstOrCreate(
            ['source_key' => 'ipd_deposit:'.$admission->id],
            [
                'patient_id' => $admission->patient_id,
                'admission_id' => $admission->id,
                'amount_paisa' => $amount,
                'method' => in_array($admission->deposit_method, ['cash', 'card', 'bank'], true) ? $admission->deposit_method : 'cash',
                'received_by' => $admission->created_by,
                'received_at' => $admission->admitted_at,
                'payment_date' => $admission->admitted_at->toDateString(),
                'source' => 'ipd_deposit',
                'notes' => 'Deposit recorded at admission '.$admission->admission_number,
            ],
        );
    }

    /**
     * Money already taken at the OPD desk (legacy opd_bills.paid) is honoured
     * as a receipt on the unified invoice — never charged twice.
     */
    private function applyLegacyOpdPayments(BillingInvoice $invoice, User $user): void
    {
        $opdCharges = $invoice->charges()->where('source', 'opd')->get();
        foreach ($opdCharges as $charge) {
            $bill = OpdBill::find($charge->source_id);
            if (! $bill || Money::toPaisa($bill->paid) <= 0) {
                continue;
            }
            $key = 'opd_bill_payment:'.$bill->id;
            if (BillingPayment::where('idempotency_key', $key)->exists()) {
                continue;
            }
            $amount = min(Money::toPaisa($bill->paid), $invoice->balancePaisa());
            if ($amount <= 0) {
                continue;
            }
            BillingPayment::create([
                'billing_invoice_id' => $invoice->id,
                'amount_paisa' => $amount,
                'method' => in_array($bill->payment_method, ['cash', 'card', 'bank'], true) ? $bill->payment_method : 'cash',
                'received_by' => $bill->collected_by ?? $user->id,
                'received_at' => $bill->paid_at ?? now(),
                'payment_date' => ($bill->paid_at ?? now())->toDateString(),
                'idempotency_key' => $key,
                'notes' => 'Collected earlier at the OPD desk',
            ]);
        }
    }

    /** Recompute every money column from charges/payments/advances/refunds. */
    public function recalculate(BillingInvoice $invoice): BillingInvoice
    {
        $subtotal = (int) $invoice->charges()->sum('amount_paisa');

        $discount = 0;
        if ($invoice->discount_percent !== null && in_array($invoice->discount_status, ['direct', 'approved'], true)) {
            $discount = (int) round($subtotal * ((float) $invoice->discount_percent) / 100);
        }
        $discount = min($discount, $subtotal);

        $taxable = $subtotal - $discount;
        $tax = (int) round($taxable * ((float) $invoice->tax_percent) / 100);
        $total = $taxable + $tax;

        $paid = (int) $invoice->payments()->sum('amount_paisa')
            + (int) $invoice->advanceApplications()->sum('amount_paisa');
        $refunded = (int) $invoice->refunds()->sum('amount_paisa');
        $net = $paid - $refunded;

        $status = $invoice->status;
        if ($status !== 'void') {
            $status = match (true) {
                // An invoice with no charges yet stays open so manual
                // charges can still be added; a zero total WITH charges
                // (free service) is settled.
                $invoice->charges()->count() === 0 => 'unpaid',
                $total <= 0 => 'paid',
                $net >= $total => 'paid',
                $net > 0 => 'partial',
                default => 'unpaid',
            };
        }

        $invoice->forceFill([
            'subtotal_paisa' => $subtotal,
            'discount_paisa' => $discount,
            'tax_paisa' => $tax,
            'total_paisa' => $total,
            'paid_paisa' => $paid,
            'refunded_paisa' => $refunded,
            'status' => $status,
        ])->save();

        $this->syncOpdBill($invoice);

        return $invoice;
    }

    /** Keep the legacy OPD bill status roughly in step with unified billing. */
    private function syncOpdBill(BillingInvoice $invoice): void
    {
        if (! Schema::hasTable('opd_bills')) {
            return;
        }
        foreach ($invoice->charges()->where('source', 'opd')->get() as $charge) {
            $bill = OpdBill::find($charge->source_id);
            if (! $bill) {
                continue;
            }
            $netRupees = $invoice->netCollectedPaisa() / 100;
            $bill->paid = min((float) $bill->total, max((float) $bill->paid, $netRupees));
            $bill->recalculateStatus();
            $bill->save();
        }
    }

    // ------------------------------------------------------------------
    // Manual charges
    // ------------------------------------------------------------------

    public function addManualCharge(BillingInvoice $invoice, string $description, int $quantity, int $unitPricePaisa, ?BillingServiceModel $service, User $user): BillingCharge
    {
        $this->assertEditable($invoice);
        if ($quantity < 1 || $unitPricePaisa < 0) {
            throw ValidationException::withMessages(['quantity' => 'Quantity must be at least 1 and price cannot be negative.']);
        }

        return DB::transaction(function () use ($invoice, $description, $quantity, $unitPricePaisa, $service, $user) {
            $charge = BillingCharge::create([
                'billing_invoice_id' => $invoice->id,
                'patient_id' => $invoice->patient_id,
                'admission_id' => $invoice->admission_id,
                'opd_visit_id' => $invoice->opd_visit_id,
                'doctor_id' => $invoice->doctor_id,
                'billing_service_id' => $service?->id,
                'source' => $service ? 'service' : 'manual',
                'description' => $service ? $service->name.($description !== '' && $description !== $service->name ? ' — '.$description : '') : $description,
                'quantity' => $quantity,
                'unit_price_paisa' => $service ? (int) $service->price_paisa : $unitPricePaisa,
                'charge_date' => now()->toDateString(),
                'created_by' => $user->id,
            ]);
            $this->recalculate($invoice);
            AuditLogger::log('billing.charge_added', $invoice,
                "Charge '{$charge->description}' (".Money::pkr((int) $charge->amount_paisa).") added to {$invoice->invoice_number}");

            return $charge;
        });
    }

    public function removeCharge(BillingInvoice $invoice, BillingCharge $charge, User $user): void
    {
        $this->assertEditable($invoice);
        abort_unless($charge->billing_invoice_id === $invoice->id, 404);

        DB::transaction(function () use ($invoice, $charge) {
            // Removing a charge must never leave collected money above the total.
            $newSubtotal = (int) $invoice->subtotal_paisa - (int) $charge->amount_paisa;
            $discount = $invoice->discount_percent !== null && in_array($invoice->discount_status, ['direct', 'approved'], true)
                ? (int) round($newSubtotal * ((float) $invoice->discount_percent) / 100) : 0;
            $newTotal = ($newSubtotal - $discount) + (int) round(($newSubtotal - $discount) * ((float) $invoice->tax_percent) / 100);
            if ($newTotal < $invoice->netCollectedPaisa()) {
                throw ValidationException::withMessages(['charge' => 'This charge cannot be removed: payments already collected exceed the reduced total. Refund first.']);
            }

            if ($charge->isManual()) {
                $charge->delete();
            } else {
                // Source charges detach and can be collected again later.
                $charge->update(['billing_invoice_id' => null]);
            }
            $this->recalculate($invoice);
            AuditLogger::log('billing.charge_removed', $invoice,
                "Charge '{$charge->description}' removed from {$invoice->invoice_number}");
        });
    }

    // ------------------------------------------------------------------
    // Discounts
    // ------------------------------------------------------------------

    /**
     * Apply a discount. At or below the cashier limit (default 5%) it applies
     * directly; above it, a pending Admin approval request is created and
     * the invoice total does not change. Admins (billing.discount_approve)
     * may apply any discount directly with a reason.
     *
     * @return array{applied: bool, request: ?BillingDiscountRequest}
     */
    public function applyDiscount(BillingInvoice $invoice, float $percent, string $reason, User $user): array
    {
        $this->assertEditable($invoice);
        if ($percent < 0 || $percent > 100) {
            throw ValidationException::withMessages(['discount_percent' => 'Discount must be between 0% and 100%.']);
        }
        if ($percent > 0 && trim($reason) === '') {
            throw ValidationException::withMessages(['discount_reason' => 'A reason is required for every discount.']);
        }

        return DB::transaction(function () use ($invoice, $percent, $reason, $user) {
            $invoice = BillingInvoice::lockForUpdate()->findOrFail($invoice->id);
            $limit = $this->discountLimitPercent();

            if ($percent > $limit && ! $user->can('billing.discount_approve')) {
                $request = BillingDiscountRequest::create([
                    'billing_invoice_id' => $invoice->id,
                    'requested_by' => $user->id,
                    'requested_percent' => $percent,
                    'requested_paisa' => (int) round(((int) $invoice->subtotal_paisa) * $percent / 100),
                    'reason' => $reason,
                    'status' => 'pending',
                ]);
                $invoice->forceFill([
                    'discount_status' => $invoice->discount_percent !== null ? $invoice->discount_status : 'pending',
                    'discount_reason' => $reason,
                    'discount_requested_by' => $user->id,
                ])->save();
                AuditLogger::log('billing.discount_requested', $invoice,
                    "Discount {$percent}% requested on {$invoice->invoice_number} (above {$limit}% cashier limit) — {$reason}");

                return ['applied' => false, 'request' => $request];
            }

            $this->assertDiscountFits($invoice, $percent);
            $isAdminApproval = $percent > $limit;
            $invoice->forceFill([
                'discount_percent' => $percent > 0 ? $percent : null,
                'discount_status' => $percent > 0 ? ($isAdminApproval ? 'approved' : 'direct') : 'none',
                'discount_reason' => $percent > 0 ? $reason : null,
                'discount_requested_by' => $user->id,
                'discount_approved_by' => $isAdminApproval ? $user->id : null,
                'discount_approved_at' => $isAdminApproval ? now() : null,
            ])->save();
            $this->recalculate($invoice);
            AuditLogger::log('billing.discount_applied', $invoice,
                "Discount {$percent}% (".Money::pkr((int) $invoice->discount_paisa).") applied on {$invoice->invoice_number} — {$reason}");

            return ['applied' => true, 'request' => null];
        });
    }

    public function decideDiscountRequest(BillingDiscountRequest $request, bool $approve, ?string $decisionReason, User $user): BillingDiscountRequest
    {
        if (! $request->isPending()) {
            throw ValidationException::withMessages(['discount' => 'This discount request has already been decided.']);
        }

        return DB::transaction(function () use ($request, $approve, $decisionReason, $user) {
            $invoice = BillingInvoice::lockForUpdate()->findOrFail($request->billing_invoice_id);
            $this->assertEditable($invoice);

            $request->forceFill([
                'status' => $approve ? 'approved' : 'rejected',
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_reason' => $decisionReason,
            ])->save();

            if ($approve) {
                $percent = (float) $request->requested_percent;
                $this->assertDiscountFits($invoice, $percent);
                $invoice->forceFill([
                    'discount_percent' => $percent,
                    'discount_status' => 'approved',
                    'discount_reason' => $request->reason,
                    'discount_approved_by' => $user->id,
                    'discount_approved_at' => now(),
                ])->save();
                $this->recalculate($invoice);
                AuditLogger::log('billing.discount_approved', $invoice,
                    "Discount {$percent}% approved on {$invoice->invoice_number} — {$request->reason}");
            } else {
                if ($invoice->discount_percent === null) {
                    $invoice->forceFill(['discount_status' => 'rejected'])->save();
                }
                AuditLogger::log('billing.discount_rejected', $invoice,
                    "Discount {$request->requested_percent}% rejected on {$invoice->invoice_number}".($decisionReason ? " — {$decisionReason}" : ''));
            }

            return $request->fresh();
        });
    }

    private function assertDiscountFits(BillingInvoice $invoice, float $percent): void
    {
        $subtotal = (int) $invoice->subtotal_paisa;
        $discount = (int) round($subtotal * $percent / 100);
        $total = ($subtotal - $discount) + (int) round(($subtotal - $discount) * ((float) $invoice->tax_percent) / 100);
        if ($total < $invoice->netCollectedPaisa()) {
            throw ValidationException::withMessages(['discount_percent' => 'This discount would take the total below the amount already collected. Refund the difference first.']);
        }
    }

    // ------------------------------------------------------------------
    // Payments / advances / refunds / void
    // ------------------------------------------------------------------

    public function recordPayment(BillingInvoice $invoice, int $amountPaisa, string $method, User $user, ?string $paymentDate = null, ?string $reference = null, ?string $idempotencyKey = null, ?string $notes = null): BillingPayment
    {
        if ($idempotencyKey) {
            $existing = BillingPayment::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($invoice, $amountPaisa, $method, $user, $paymentDate, $reference, $idempotencyKey, $notes) {
            $invoice = BillingInvoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->isVoid()) {
                throw ValidationException::withMessages(['amount' => 'This invoice is void — payments cannot be recorded against it.']);
            }
            $date = $paymentDate ? Carbon::parse($paymentDate)->toDateString() : now()->toDateString();
            if ($date > now()->toDateString()) {
                throw ValidationException::withMessages(['payment_date' => 'Payment date cannot be in the future.']);
            }
            if ($method === 'cash') {
                $this->accounts->assertCashDateOpen($user->id, $date);
            }
            if ($amountPaisa <= 0) {
                throw ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
            }
            if ($amountPaisa > $invoice->balancePaisa()) {
                throw ValidationException::withMessages(['amount' => 'Payment exceeds the balance due of '.Money::pkr($invoice->balancePaisa()).'. Overpayment is not allowed — record extra money as an advance instead.']);
            }

            $payment = BillingPayment::create([
                'billing_invoice_id' => $invoice->id,
                'amount_paisa' => $amountPaisa,
                'method' => $method,
                'received_by' => $user->id,
                'received_at' => $date === now()->toDateString() ? now() : Carbon::parse($date)->setTime(12, 0),
                'payment_date' => $date,
                'reference' => $reference,
                'idempotency_key' => $idempotencyKey,
                'notes' => $notes,
            ]);
            $this->recalculate($invoice);
            AuditLogger::log('billing.payment_received', $invoice,
                "Payment ".Money::pkr($amountPaisa)." ({$payment->methodLabel()}) received on {$invoice->invoice_number} — receipt {$payment->receipt_number}, balance ".Money::pkr($invoice->balancePaisa()));

            return $payment;
        });
    }

    public function recordAdvance(Patient $patient, ?Admission $admission, int $amountPaisa, string $method, User $user, ?string $paymentDate = null, ?string $reference = null, ?string $notes = null): BillingAdvance
    {
        if ($amountPaisa <= 0) {
            throw ValidationException::withMessages(['amount' => 'Advance amount must be greater than zero.']);
        }
        $date = $paymentDate ? Carbon::parse($paymentDate)->toDateString() : now()->toDateString();
        if ($date > now()->toDateString()) {
            throw ValidationException::withMessages(['payment_date' => 'Advance date cannot be in the future.']);
        }
        if ($method === 'cash') {
            $this->accounts->assertCashDateOpen($user->id, $date);
        }

        $advance = BillingAdvance::create([
            'patient_id' => $patient->id,
            'admission_id' => $admission?->id,
            'amount_paisa' => $amountPaisa,
            'method' => $method,
            'received_by' => $user->id,
            'received_at' => $date === now()->toDateString() ? now() : Carbon::parse($date)->setTime(12, 0),
            'payment_date' => $date,
            'reference' => $reference,
            'source' => 'manual',
            'notes' => $notes,
        ]);
        AuditLogger::log('billing.advance_received', $advance,
            "Advance ".Money::pkr($amountPaisa)." received from {$patient->mr_number} ({$patient->full_name}) — {$advance->advance_number}");

        return $advance;
    }

    public function applyAdvance(BillingInvoice $invoice, BillingAdvance $advance, int $amountPaisa, User $user): void
    {
        DB::transaction(function () use ($invoice, $advance, $amountPaisa, $user) {
            $invoice = BillingInvoice::lockForUpdate()->findOrFail($invoice->id);
            $advance = BillingAdvance::lockForUpdate()->findOrFail($advance->id);
            if ($invoice->isVoid()) {
                throw ValidationException::withMessages(['advance' => 'This invoice is void.']);
            }
            if ($advance->patient_id !== $invoice->patient_id) {
                throw ValidationException::withMessages(['advance' => 'This advance belongs to a different patient.']);
            }
            if ($amountPaisa <= 0 || $amountPaisa > $advance->remainingPaisa()) {
                throw ValidationException::withMessages(['amount' => 'Advance amount exceeds the available advance balance of '.Money::pkr($advance->remainingPaisa()).'.']);
            }
            if ($amountPaisa > $invoice->balancePaisa()) {
                throw ValidationException::withMessages(['amount' => 'Advance applied cannot exceed the balance due of '.Money::pkr($invoice->balancePaisa()).'.']);
            }

            $application = $invoice->advanceApplications()->where('billing_advance_id', $advance->id)->first();
            if ($application) {
                $application->increment('amount_paisa', $amountPaisa);
            } else {
                $invoice->advanceApplications()->create([
                    'billing_advance_id' => $advance->id,
                    'amount_paisa' => $amountPaisa,
                    'applied_by' => $user->id,
                    'applied_at' => now(),
                ]);
            }
            $advance->increment('applied_paisa', $amountPaisa);
            $this->recalculate($invoice);
            AuditLogger::log('billing.advance_applied', $invoice,
                "Advance ".Money::pkr($amountPaisa)." ({$advance->advance_number}) applied to {$invoice->invoice_number}, balance ".Money::pkr($invoice->balancePaisa()));
        });
    }

    public function recordRefund(BillingInvoice $invoice, int $amountPaisa, string $method, string $reason, User $user, ?string $paymentDate = null, ?int $paymentId = null, ?string $idempotencyKey = null): BillingRefund
    {
        if ($idempotencyKey) {
            $existing = BillingRefund::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required for every refund.']);
        }

        return DB::transaction(function () use ($invoice, $amountPaisa, $method, $reason, $user, $paymentDate, $paymentId, $idempotencyKey) {
            $invoice = BillingInvoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->isVoid()) {
                throw ValidationException::withMessages(['amount' => 'This invoice is void.']);
            }
            $date = $paymentDate ? Carbon::parse($paymentDate)->toDateString() : now()->toDateString();
            if ($date > now()->toDateString()) {
                throw ValidationException::withMessages(['payment_date' => 'Refund date cannot be in the future.']);
            }
            if ($method === 'cash') {
                $this->accounts->assertCashDateOpen($user->id, $date);
            }
            if ($amountPaisa <= 0 || $amountPaisa > $invoice->netCollectedPaisa()) {
                throw ValidationException::withMessages(['amount' => 'Refund cannot exceed the amount collected ('.Money::pkr($invoice->netCollectedPaisa()).').']);
            }

            $refund = BillingRefund::create([
                'billing_invoice_id' => $invoice->id,
                'billing_payment_id' => $paymentId,
                'amount_paisa' => $amountPaisa,
                'method' => $method,
                'reason' => $reason,
                'refunded_by' => $user->id,
                'refunded_at' => $date === now()->toDateString() ? now() : Carbon::parse($date)->setTime(12, 0),
                'payment_date' => $date,
                'idempotency_key' => $idempotencyKey,
            ]);
            $this->recalculate($invoice);
            AuditLogger::log('billing.refund_recorded', $invoice,
                "Refund ".Money::pkr($amountPaisa)." on {$invoice->invoice_number} ({$refund->refund_number}) — {$reason}");

            return $refund;
        });
    }

    public function voidInvoice(BillingInvoice $invoice, string $reason, User $user): BillingInvoice
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['void_reason' => 'A reason is required to void an invoice.']);
        }

        return DB::transaction(function () use ($invoice, $reason, $user) {
            $invoice = BillingInvoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->isVoid()) {
                throw ValidationException::withMessages(['void_reason' => 'This invoice is already void.']);
            }
            if ($invoice->netCollectedPaisa() > 0) {
                throw ValidationException::withMessages(['void_reason' => 'This invoice has '.Money::pkr($invoice->netCollectedPaisa()).' collected. Refund it first, then void.']);
            }

            // Release charges so they can be billed again on a fresh invoice.
            $invoice->charges()->update(['billing_invoice_id' => null]);
            // Reverse advance applications back to the patient's advances.
            foreach ($invoice->advanceApplications()->with('advance')->get() as $application) {
                $application->advance?->decrement('applied_paisa', (int) $application->amount_paisa);
                $application->delete();
            }
            $invoice->discountRequests()->where('status', 'pending')
                ->update(['status' => 'rejected', 'decision_reason' => 'Invoice voided']);

            $invoice->forceFill([
                'status' => 'void',
                'void_reason' => $reason,
                'voided_by' => $user->id,
                'voided_at' => now(),
                'encounter_key' => $invoice->encounter_key ? $invoice->encounter_key.':void:'.$invoice->id : null,
            ])->save();
            $this->recalculate($invoice);
            AuditLogger::log('billing.invoice_voided', $invoice,
                "Invoice {$invoice->invoice_number} voided — {$reason}");

            return $invoice->fresh();
        });
    }

    private function assertEditable(BillingInvoice $invoice): void
    {
        if ($invoice->isVoid()) {
            throw ValidationException::withMessages(['invoice' => 'This invoice is void and cannot be changed.']);
        }
        if ($invoice->isPaid()) {
            throw ValidationException::withMessages(['invoice' => 'This invoice is paid and locked. Corrections are made through Void or Refund only.']);
        }
    }

    // ------------------------------------------------------------------
    // KPIs / ledgers
    // ------------------------------------------------------------------

    /** @return array<string, int> paisa KPIs for the billing dashboard */
    public function kpis(): array
    {
        $today = now()->toDateString();

        return [
            'invoices_today' => BillingInvoice::whereDate('invoice_date', $today)->where('status', '!=', 'void')->count(),
            'billed_today_paisa' => (int) BillingInvoice::whereDate('invoice_date', $today)->where('status', '!=', 'void')->sum('total_paisa'),
            'collected_today_paisa' => $this->accounts->collectionForDate($today),
            'outstanding_paisa' => $this->outstandingPaisa(),
            'outstanding_patients' => BillingInvoice::outstanding()->distinct('patient_id')->count('patient_id'),
            'discounts_today_paisa' => (int) BillingInvoice::whereDate('invoice_date', $today)->where('status', '!=', 'void')->sum('discount_paisa'),
            'pending_discounts' => BillingDiscountRequest::where('status', 'pending')->count(),
        ];
    }

    public function outstandingPaisa(): int
    {
        return (int) BillingInvoice::outstanding()
            ->selectRaw('COALESCE(SUM(total_paisa - (paid_paisa - refunded_paisa)), 0) as due')
            ->value('due');
    }

    public function patientDuePaisa(Patient $patient): int
    {
        return (int) BillingInvoice::outstanding()->where('patient_id', $patient->id)
            ->selectRaw('COALESCE(SUM(total_paisa - (paid_paisa - refunded_paisa)), 0) as due')
            ->value('due');
    }

    public function admissionDuePaisa(Admission $admission): int
    {
        return (int) BillingInvoice::outstanding()->where('admission_id', $admission->id)
            ->selectRaw('COALESCE(SUM(total_paisa - (paid_paisa - refunded_paisa)), 0) as due')
            ->value('due');
    }
}
