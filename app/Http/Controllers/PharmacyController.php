<?php

namespace App\Http\Controllers;

use App\Models\Dispensation;
use App\Models\DoctorOrder;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Patient;
use App\Models\PharmacyBill;
use App\Models\PrescriptionItem;
use App\Services\PharmacyService;
use App\Support\AllergyChecker;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PharmacyController extends Controller
{
    public function __construct(private PharmacyService $pharmacy) {}

    /** Dispensing queue (OPD + IPD), FEFO stock and alerts — preview Screen 1. */
    public function index(Request $request): View
    {
        $tab = $request->input('tab', 'waiting');
        $q = trim((string) $request->input('q', ''));

        $queue = $this->buildQueue($q);
        $waitingCount = $queue->count();
        $ipdCount = $queue->where('source', 'IPD')->count();

        if ($tab === 'ipd') {
            $queue = $queue->where('source', 'IPD')->values();
        }

        $page = max(1, (int) $request->input('page', 1));
        $queuePage = new LengthAwarePaginator(
            $queue->forPage($page, 5)->values(),
            $queue->count(),
            5,
            $page,
            ['path' => route('pharmacy.index'), 'query' => array_filter(['tab' => $tab, 'q' => $q])]
        );

        $dispensed = Dispensation::with(['medicine', 'batch', 'patient', 'dispenser', 'bill'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->whereHas('patient', fn ($p) => $p->where('full_name', 'like', "%{$q}%")->orWhere('mr_number', 'like', "%{$q}%"))
                ->orWhereHas('medicine', fn ($m) => $m->where('name', 'like', "%{$q}%")->orWhere('generic_name', 'like', "%{$q}%"))))
            ->latest('dispensed_at')->latest('id')
            ->paginate(5, ['*'], 'dispensed_page')->withQueryString();

        $batches = MedicineBatch::with('medicine')
            ->search($q)
            // Expired-but-active batches first (they need action), then FEFO.
            ->orderByRaw("CASE WHEN status = 'active' AND expiry_date < CURRENT_DATE THEN 0 WHEN status = 'active' THEN 1 ELSE 2 END")
            ->orderBy('expiry_date')->orderBy('id')
            ->paginate(5, ['*'], 'stock_page')->withQueryString();

        if ($request->boolean('partial')) {
            return view('pharmacy._queue', ['queue' => $queuePage, 'tab' => $tab]);
        }

        $lowStock = $this->pharmacy->lowStockMedicines();
        $expiring = $this->pharmacy->expiringSoonBatches();
        $expired = $this->pharmacy->expiredBatches();

        return view('pharmacy.index', [
            'queue' => $queuePage,
            'dispensed' => $dispensed,
            'batches' => $batches,
            'tab' => $tab,
            'q' => $q,
            'kpis' => [
                'waiting' => $waitingCount,
                'waiting_opd' => $waitingCount - $ipdCount,
                'waiting_ipd' => $ipdCount,
                'dispensed_today' => Dispensation::whereDate('dispensed_at', now()->toDateString())->count(),
                'low_stock' => $lowStock->count(),
                'expiring' => $expiring->count(),
                'expired' => $expired->count(),
            ],
            'lowStock' => $lowStock->take(5),
            'expiring' => $expiring->take(5),
            'expired' => $expired->take(5),
            'allergyAlert' => $queue->firstWhere(fn ($row) => ! empty($row['allergy'])),
        ]);
    }

    /** Unified OPD + IPD dispensing queue rows (pending / partially dispensed). */
    private function buildQueue(string $q = ''): Collection
    {
        $rows = collect();

        $rxItems = PrescriptionItem::with(['prescription.patient', 'prescription.doctor', 'prescription.visit', 'medicine'])
            ->whereIn('dispense_status', ['pending', 'partial'])
            ->latest('id')->get();

        foreach ($rxItems as $item) {
            $patient = $item->prescription?->patient;
            if (! $patient) {
                continue;
            }
            $medicine = $item->catalogMedicine();
            $rows->push([
                'key' => 'rx-'.$item->id,
                'type' => 'rx',
                'source' => 'OPD',
                'patient' => $patient,
                'doctor' => $item->prescription->doctor,
                'source_label' => 'OPD Token '.($item->prescription->visit?->token ?? '—'),
                'medicine_name' => $item->medicine_name,
                'dose_label' => trim(($item->dosage ?: '').' · '.($item->frequency ?: '').' · '.($item->duration_days ? $item->duration_days.' days' : ''), ' ·'),
                'medicine' => $medicine,
                'prescribed' => $item->prescribedQuantity(),
                'dispensed' => (int) $item->dispensed_quantity,
                'pending' => $item->pendingQuantity(),
                'status' => $item->dispense_status,
                'allergy' => AllergyChecker::conflict($patient, $medicine, $item->medicine_name),
                'created_at' => $item->created_at,
                'dispense_url' => route('pharmacy.dispense.rx', $item),
            ]);
        }

        $orders = DoctorOrder::with(['admission.patient', 'admission.ward', 'admission.bed', 'doctor', 'catalogMedicine', 'administrations'])
            ->where('status', 'active')
            ->whereIn('dispense_status', ['pending', 'partial'])
            ->latest('id')->get();

        foreach ($orders as $order) {
            $patient = $order->admission?->patient;
            if (! $patient || ! $order->admission->isActive()) {
                continue;
            }
            $medicine = $order->medicineModel();
            $rows->push([
                'key' => 'order-'.$order->id,
                'type' => 'order',
                'source' => 'IPD',
                'patient' => $patient,
                'doctor' => $order->doctor,
                'source_label' => 'IPD · '.($order->admission->ward?->name ?? '').' Bed '.($order->admission->bed?->bed_number ?? '—'),
                'medicine_name' => $order->medicine,
                'dose_label' => trim($order->dose.' · '.$order->frequencyLabel()),
                'medicine' => $medicine,
                'prescribed' => $order->prescribedQuantity(),
                'dispensed' => (int) $order->dispensed_quantity,
                'pending' => $order->pendingQuantity(),
                'status' => $order->dispense_status,
                'allergy' => AllergyChecker::conflict($patient, $medicine, $order->medicine),
                'created_at' => $order->created_at,
                'dispense_url' => route('pharmacy.dispense.order', $order),
            ]);
        }

        $rows = $rows->sortByDesc('created_at')->values();

        if ($q !== '') {
            $needle = mb_strtolower($q);
            $rows = $rows->filter(fn ($row) => str_contains(mb_strtolower($row['patient']->full_name), $needle)
                || str_contains(mb_strtolower($row['patient']->mr_number), $needle)
                || str_contains(mb_strtolower($row['medicine_name']), $needle)
                || str_contains(mb_strtolower($row['doctor']?->name ?? ''), $needle))->values();
        }

        return $rows;
    }

    // ---------- Medicines catalog ----------

    public function medicines(Request $request): View
    {
        $medicines = Medicine::with('batches')
            ->search($request->input('q'))
            ->orderBy('name')
            ->paginate(5)->withQueryString();

        if ($request->boolean('partial')) {
            return view('pharmacy._medicines', ['medicines' => $medicines]);
        }

        return view('pharmacy.medicines', ['medicines' => $medicines, 'q' => $request->input('q', '')]);
    }

    public function storeMedicine(Request $request): RedirectResponse
    {
        $medicine = Medicine::create($this->validateMedicine($request));
        AuditLogger::log('pharmacy.medicine_created', $medicine, "Medicine added: {$medicine->displayName()} — {$medicine->salePriceLabel()}");

        return back()->with('success', "Medicine saved — {$medicine->displayName()}. Now receive stock for it.");
    }

    public function updateMedicine(Request $request, Medicine $medicine): RedirectResponse
    {
        $medicine->update($this->validateMedicine($request));
        AuditLogger::log('pharmacy.medicine_updated', $medicine, "Medicine updated: {$medicine->displayName()}");

        return back()->with('success', "Medicine updated — {$medicine->displayName()}.");
    }

    public function destroyMedicine(Medicine $medicine): RedirectResponse
    {
        if ($medicine->dispensations()->exists()) {
            $medicine->update(['is_active' => false]);
            AuditLogger::log('pharmacy.medicine_deactivated', $medicine, "Medicine deactivated (has dispensing history): {$medicine->displayName()}");

            return back()->with('success', "{$medicine->displayName()} has dispensing history, so it was deactivated instead of deleted.");
        }

        $name = $medicine->displayName();
        $medicine->delete();
        AuditLogger::log('pharmacy.medicine_deleted', null, "Medicine deleted: {$name}");

        return back()->with('success', "Medicine deleted — {$name}.");
    }

    private function validateMedicine(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'generic_name' => ['nullable', 'string', 'max:200'],
            'form' => ['nullable', Rule::in(Medicine::FORMS)],
            'strength' => ['nullable', 'string', 'max:50'],
            'unit' => ['required', Rule::in(Medicine::UNITS)],
            'category' => ['nullable', 'string', 'max:80'],
            'sale_price' => ['required', 'numeric', 'min:0'],
            'reorder_level' => ['nullable', 'integer', 'min:0'],
            'allergy_group' => ['nullable', 'string', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return [
            'name' => $data['name'],
            'generic_name' => $data['generic_name'] ?? null,
            'form' => $data['form'] ?? null,
            'strength' => $data['strength'] ?? null,
            'unit' => $data['unit'],
            'category' => $data['category'] ?? null,
            'sale_price_paisa' => Money::toPaisa($data['sale_price']),
            'reorder_level' => $data['reorder_level'] ?? 0,
            'allergy_group' => isset($data['allergy_group']) ? mb_strtolower(trim($data['allergy_group'])) : null,
            'is_active' => $request->boolean('is_active', true),
        ];
    }

    // ---------- Stock & batches ----------

    public function stock(Request $request): View
    {
        $batches = MedicineBatch::with(['medicine', 'adjustments.adjuster'])
            ->search($request->input('q'))
            // Expired-but-active batches first (they need action), then FEFO.
            ->orderByRaw("CASE WHEN status = 'active' AND expiry_date < CURRENT_DATE THEN 0 WHEN status = 'active' THEN 1 ELSE 2 END")
            ->orderBy('expiry_date')->orderBy('id')
            ->paginate(5)->withQueryString();

        if ($request->boolean('partial')) {
            return view('pharmacy._batches', ['batches' => $batches]);
        }

        return view('pharmacy.stock', [
            'batches' => $batches,
            'medicines' => Medicine::active()->orderBy('name')->get(),
            'adjustments' => \App\Models\StockAdjustment::with(['batch.medicine', 'adjuster'])->latest('id')->limit(10)->get(),
            'q' => $request->input('q', ''),
        ]);
    }

    public function storeBatch(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'medicine_id' => ['required', 'exists:medicines,id'],
            'batch_number' => ['required', 'string', 'max:80'],
            'expiry_date' => ['required', 'date'],
            'quantity' => ['required', 'integer', 'min:1'],
            'purchase_price' => ['nullable', 'numeric', 'min:0'],
            'supplier' => ['nullable', 'string', 'max:200'],
            'received_at' => ['nullable', 'date'],
        ]);

        $exists = MedicineBatch::where('medicine_id', $data['medicine_id'])
            ->where('batch_number', $data['batch_number'])->exists();
        if ($exists) {
            return back()->withInput()->withErrors(['batch_number' => 'This batch number already exists for the medicine. Use stock adjustment to add quantity, or a new batch number.']);
        }

        $batch = MedicineBatch::create([
            'medicine_id' => $data['medicine_id'],
            'batch_number' => $data['batch_number'],
            'expiry_date' => $data['expiry_date'],
            'quantity' => $data['quantity'],
            'initial_quantity' => $data['quantity'],
            'purchase_price_paisa' => Money::toPaisa($data['purchase_price'] ?? 0),
            'supplier' => $data['supplier'] ?? null,
            'received_at' => $data['received_at'] ?? now()->toDateString(),
            'status' => 'active',
        ]);

        $expiredNote = $batch->isExpired() ? ' NOTE: this batch is already expired — it is BLOCKED and can never be dispensed.' : '';
        AuditLogger::log('pharmacy.stock_received', $batch,
            "Stock received: {$batch->medicine->displayName()} batch {$batch->batch_number} × {$batch->quantity}, expiry {$batch->expiry_date->format('d-m-Y')}");

        return back()->with('success', "Stock received — {$batch->medicine->displayName()}, batch {$batch->batch_number}, {$batch->quantity} {$batch->medicine->unit}(s).{$expiredNote}");
    }

    public function adjustBatch(Request $request, MedicineBatch $batch): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(\App\Models\StockAdjustment::TYPES))],
            'quantity' => ['nullable', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $adjustment = $this->pharmacy->adjustStock($batch, $data['type'], (int) ($data['quantity'] ?? 0), $data['reason']);

        return back()->with('success', "Stock adjusted — batch {$batch->batch_number}: {$adjustment->typeLabel()}, now {$adjustment->quantity_after} unit(s).");
    }

    // ---------- Dispensing ----------

    public function dispenseRxForm(PrescriptionItem $item): View
    {
        $item->load(['prescription.patient', 'prescription.doctor', 'prescription.visit', 'medicine', 'dispensations.batch']);
        abort_if($item->dispense_status === 'dispensed', 422, 'This prescription item is already fully dispensed.');

        return view('pharmacy.dispense', [
            'item' => $item,
            'order' => null,
            'patient' => $item->prescription->patient,
            'doctor' => $item->prescription->doctor,
            'sourceLabel' => 'OPD Prescription · Token '.($item->prescription->visit?->token ?? '—'),
            'medicineName' => $item->medicine_name,
            'doseLabel' => trim(($item->dosage ?: '').' · '.($item->frequency ?: '').' · '.($item->duration_days ? $item->duration_days.' days' : ''), ' ·'),
            'prescribed' => $item->prescribedQuantity(),
            'pending' => $item->pendingQuantity(),
            'selectedMedicine' => $item->catalogMedicine(),
            'medicines' => Medicine::active()->with('batches')->orderBy('name')->get(),
            'postUrl' => route('pharmacy.dispense.rx.store', $item),
        ]);
    }

    public function dispenseOrderForm(DoctorOrder $order): View
    {
        $order->load(['admission.patient', 'admission.ward', 'admission.bed', 'doctor', 'catalogMedicine', 'administrations', 'dispensations.batch']);
        abort_if($order->dispense_status === 'dispensed', 422, 'This order is already fully dispensed.');
        abort_unless($order->status === 'active', 422, 'This doctor order is no longer active.');

        return view('pharmacy.dispense', [
            'item' => null,
            'order' => $order,
            'patient' => $order->admission->patient,
            'doctor' => $order->doctor,
            'sourceLabel' => 'IPD Order · '.($order->admission->ward?->name ?? '').' Bed '.($order->admission->bed?->bed_number ?? '—').' · '.$order->admission->admission_number,
            'medicineName' => $order->medicine,
            'doseLabel' => trim($order->dose.' · '.$order->frequencyLabel()),
            'prescribed' => $order->prescribedQuantity(),
            'pending' => $order->pendingQuantity(),
            'selectedMedicine' => $order->medicineModel(),
            'medicines' => Medicine::active()->with('batches')->orderBy('name')->get(),
            'postUrl' => route('pharmacy.dispense.order.store', $order),
        ]);
    }

    public function dispenseRx(Request $request, PrescriptionItem $item): RedirectResponse
    {
        $item->load(['prescription.patient']);
        abort_if($item->dispense_status === 'dispensed', 422, 'This prescription item is already fully dispensed.');

        $data = $this->validateDispense($request);
        $medicine = Medicine::findOrFail($data['medicine_id']);

        $bill = $this->pharmacy->dispense(
            medicine: $medicine,
            quantity: (int) $data['quantity'],
            patient: $item->prescription->patient,
            prescriptionItem: $item,
            batchId: $data['batch_id'] ?? null,
            allergyOverrideReason: $data['allergy_override_reason'] ?? null,
            notes: $data['notes'] ?? null,
        );

        return redirect()->route('pharmacy.bills.show', $bill)
            ->with('success', "Dispensed — {$medicine->displayName()} × {$data['quantity']} · Bill {$bill->bill_number} ({$bill->totalLabel()}).");
    }

    public function dispenseOrder(Request $request, DoctorOrder $order): RedirectResponse
    {
        $order->load(['admission.patient']);
        abort_if($order->dispense_status === 'dispensed', 422, 'This order is already fully dispensed.');

        $data = $this->validateDispense($request);
        $medicine = Medicine::findOrFail($data['medicine_id']);

        $bill = $this->pharmacy->dispense(
            medicine: $medicine,
            quantity: (int) $data['quantity'],
            patient: $order->admission->patient,
            doctorOrder: $order,
            batchId: $data['batch_id'] ?? null,
            allergyOverrideReason: $data['allergy_override_reason'] ?? null,
            notes: $data['notes'] ?? null,
        );

        return redirect()->route('pharmacy.bills.show', $bill)
            ->with('success', "Dispensed to ward — {$medicine->displayName()} × {$data['quantity']} · Bill {$bill->bill_number} ({$bill->totalLabel()}). Medicine is on the Nursing MAR.");
    }

    private function validateDispense(Request $request): array
    {
        return $request->validate([
            'medicine_id' => ['required', 'exists:medicines,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'batch_id' => ['nullable', 'exists:medicine_batches,id'],
            'allergy_override_reason' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    // ---------- Walk-in counter sale ----------

    public function walkInForm(Request $request): View
    {
        return view('pharmacy.walk-in', [
            'medicines' => Medicine::active()->with('batches')->orderBy('name')->get(),
            'patient' => $request->filled('patient_id') ? Patient::find($request->input('patient_id')) : null,
        ]);
    }

    public function walkInStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'medicine_id' => ['required', 'exists:medicines,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'patient_id' => ['nullable', 'exists:patients,id'],
            'walk_in_name' => ['nullable', 'string', 'max:150'],
            'batch_id' => ['nullable', 'exists:medicine_batches,id'],
            'allergy_override_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $medicine = Medicine::findOrFail($data['medicine_id']);
        $patient = ! empty($data['patient_id']) ? Patient::findOrFail($data['patient_id']) : null;

        $bill = $this->pharmacy->dispense(
            medicine: $medicine,
            quantity: (int) $data['quantity'],
            patient: $patient,
            batchId: $data['batch_id'] ?? null,
            allergyOverrideReason: $data['allergy_override_reason'] ?? null,
            walkInName: $data['walk_in_name'] ?? null,
        );

        return redirect()->route('pharmacy.bills.show', $bill)
            ->with('success', "Counter sale complete — {$medicine->displayName()} × {$data['quantity']} · Bill {$bill->bill_number} ({$bill->totalLabel()}).");
    }

    // ---------- Bill / label ----------

    public function billShow(PharmacyBill $bill): View
    {
        $bill->load(['lines.medicine', 'dispensations.batch', 'dispensations.medicine', 'patient', 'creator']);

        return view('pharmacy.bill', ['bill' => $bill]);
    }

    public function billLabel(PharmacyBill $bill): View
    {
        $bill->load(['dispensations.medicine', 'dispensations.batch', 'patient']);

        return view('pharmacy.label', [
            'bill' => $bill,
            'hospitalName' => \App\Models\Setting::get('hospital_name'),
        ]);
    }

    /** JSON helper for the walk-in patient picker (live search). */
    public function patientSearch(Request $request)
    {
        $patients = Patient::search($request->input('q', ''))->limit(8)->get()
            ->map(fn (Patient $p) => [
                'id' => $p->id,
                'label' => "{$p->full_name} · {$p->mr_number}",
                'allergies' => $p->allergies,
            ]);

        return response()->json($patients);
    }
}
