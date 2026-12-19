<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\Doctor;
use App\Models\LabOrder;
use App\Models\LabOrderItem;
use App\Models\LabReferenceRange;
use App\Models\LabTest;
use App\Models\LabTestParameter;
use App\Models\OpdRequest;
use App\Models\Patient;
use App\Models\Setting;
use App\Services\LabService;
use App\Support\AuditLogger;
use App\Support\Money;
use App\Support\QrCodeGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LabController extends Controller
{
    public function __construct(private LabService $lab) {}

    /** Lab orders board — preview Screen 2. Verified-only for non-lab staff. */
    public function index(Request $request): View
    {
        $user = auth()->user();
        $tab = $request->input('tab', 'all');

        $orders = LabOrder::with(['patient', 'doctor', 'items.test'])
            ->visibleTo($user)
            ->search($request->input('q'))
            ->when($tab === 'sample_pending', fn ($q) => $q->whereHas('items', fn ($i) => $i->where('status', 'ordered')))
            ->when($tab === 'result_entry', fn ($q) => $q->whereHas('items', fn ($i) => $i->whereIn('status', ['sample_collected', 'processing', 'sent_back'])))
            ->when($tab === 'verify', fn ($q) => $q->whereHas('items', fn ($i) => $i->where('status', 'result_entered')))
            ->when($tab === 'verified', fn ($q) => $q->where('status', 'verified'))
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 ELSE 1 END")
            ->latest('ordered_at')->latest('id')
            ->paginate(5)->withQueryString();

        if ($request->boolean('partial')) {
            return view('lab._orders', ['orders' => $orders]);
        }

        $isLabStaff = $user->canAny(['lab.collect', 'lab.results', 'lab.verify']);

        return view('lab.index', [
            'orders' => $orders,
            'tab' => $tab,
            'q' => $request->input('q', ''),
            'isLabStaff' => $isLabStaff,
            'kpis' => [
                'today' => LabOrder::whereDate('ordered_at', now()->toDateString())->count(),
                'today_opd' => LabOrder::whereDate('ordered_at', now()->toDateString())->where('source', 'opd')->count(),
                'today_ipd' => LabOrder::whereDate('ordered_at', now()->toDateString())->where('source', 'ipd')->count(),
                'awaiting_sample' => LabOrderItem::where('status', 'ordered')->count(),
                'urgent_pending' => LabOrderItem::where('status', 'ordered')->whereHas('order', fn ($q) => $q->where('priority', 'urgent'))->count(),
                'pending_verification' => LabOrderItem::where('status', 'result_entered')->count(),
                'verified_today' => LabOrderItem::where('status', 'verified')->whereDate('verified_at', now()->toDateString())->count(),
            ],
            'tabCounts' => [
                'all' => LabOrder::visibleTo($user)->count(),
                'sample_pending' => LabOrderItem::where('status', 'ordered')->count(),
                'result_entry' => LabOrderItem::whereIn('status', ['sample_collected', 'processing', 'sent_back'])->count(),
                'verify' => LabOrderItem::where('status', 'result_entered')->count(),
                'verified' => LabOrder::where('status', 'verified')->count(),
            ],
            'pendingOpdRequests' => $isLabStaff
                ? OpdRequest::with(['visit.patient', 'visit.doctor'])->where('type', 'lab')->whereNull('lab_order_id')->latest('id')->limit(5)->get()
                : collect(),
        ]);
    }

    public function createOrder(Request $request): View
    {
        $admission = $request->filled('admission_id') ? Admission::with('patient')->find($request->input('admission_id')) : null;
        $patient = $admission?->patient ?? ($request->filled('patient_id') ? Patient::find($request->input('patient_id')) : null);

        return view('lab.create-order', [
            'tests' => LabTest::active()->with('parameters')->orderBy('category')->orderBy('name')->get(),
            'doctors' => Doctor::active()->orderBy('name')->get(),
            'patient' => $patient,
            'admission' => $admission,
        ]);
    }

    public function storeOrder(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'doctor_id' => ['nullable', 'exists:doctors,id'],
            'test_ids' => ['required', 'array', 'min:1'],
            'test_ids.*' => ['exists:lab_tests,id'],
            'priority' => ['nullable', Rule::in(['routine', 'urgent'])],
            'admission_id' => ['nullable', 'exists:admissions,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $patient = Patient::findOrFail($data['patient_id']);
        $doctor = ! empty($data['doctor_id']) ? Doctor::find($data['doctor_id']) : auth()->user()->doctorProfile;

        $order = $this->lab->createOrder(
            patient: $patient,
            testIds: $data['test_ids'],
            doctor: $doctor,
            source: ! empty($data['admission_id']) ? 'ipd' : 'direct',
            admissionId: $data['admission_id'] ?? null,
            priority: $data['priority'] ?? 'routine',
            notes: $data['notes'] ?? null,
        );

        return redirect()->route('lab.orders.show', $order)
            ->with('success', "Lab order {$order->order_number} created for {$patient->full_name} — {$order->totalLabel()}. Collect the sample to proceed.");
    }

    /** Convert a pending OPD lab request into a lab order. */
    public function convertOpdRequest(Request $request, OpdRequest $opdRequest): RedirectResponse
    {
        abort_unless($opdRequest->type === 'lab' && ! $opdRequest->lab_order_id, 422, 'This request has already been converted.');

        $data = $request->validate([
            'lab_test_id' => ['required', 'exists:lab_tests,id'],
            'priority' => ['nullable', Rule::in(['routine', 'urgent'])],
        ]);

        $visit = $opdRequest->visit;
        $order = $this->lab->createOrder(
            patient: $visit->patient,
            testIds: [(int) $data['lab_test_id']],
            doctor: $visit->doctor,
            source: 'opd',
            opdVisitId: $visit->id,
            priority: $data['priority'] ?? 'routine',
            notes: $opdRequest->notes,
            opdRequest: $opdRequest,
        );

        return redirect()->route('lab.orders.show', $order)
            ->with('success', "OPD request converted — lab order {$order->order_number} for {$visit->patient->full_name}.");
    }

    /**
     * Order detail. Lab staff see the full workflow; doctors see ONLY
     * verified items/results (unverified values never render for them).
     */
    public function showOrder(LabOrder $order): View
    {
        $user = auth()->user();
        $isLabStaff = $user->canAny(['lab.collect', 'lab.results', 'lab.verify']);

        $order->load([
            'patient', 'doctor', 'orderedBy', 'admission.ward', 'admission.bed', 'opdVisit',
            'items.test.parameters.ranges', 'items.results', 'items.collector', 'items.enteredBy', 'items.verifier',
        ]);

        $visibleItems = $isLabStaff ? $order->items : $order->items->where('status', 'verified')->values();

        return view('lab.show', [
            'order' => $order,
            'items' => $visibleItems,
            'isLabStaff' => $isLabStaff,
            'hasVerified' => $order->items->contains(fn (LabOrderItem $i) => $i->isVerified()),
        ]);
    }

    public function collect(LabOrder $order, LabOrderItem $item): RedirectResponse
    {
        $this->assertItemBelongs($order, $item);
        $this->lab->collectSample($item);

        return back()->with('success', "Sample collected — {$item->fresh()->sample_id}. Print the sample label for the tube.");
    }

    public function process(LabOrder $order, LabOrderItem $item): RedirectResponse
    {
        $this->assertItemBelongs($order, $item);
        $this->lab->startProcessing($item);

        return back()->with('success', "Processing started — {$item->test->name}.");
    }

    public function enterResults(Request $request, LabOrder $order, LabOrderItem $item): RedirectResponse
    {
        $this->assertItemBelongs($order, $item);

        $data = $request->validate([
            'results' => ['required', 'array'],
            'results.*' => ['nullable', 'string', 'max:100'],
        ]);

        $item = $this->lab->enterResults($item, $data['results']);

        return back()->with('success', "Results saved for {$item->test->name} — sent to the Pathologist for verification.".($item->has_critical ? ' CRITICAL value flagged — ordering doctor notified.' : ''));
    }

    public function verify(LabOrder $order, LabOrderItem $item): RedirectResponse
    {
        $this->assertItemBelongs($order, $item);
        $this->lab->verify($item);

        return back()->with('success', "Report verified & released — {$item->test->name} for {$order->patient->full_name}. The doctor can now see it.");
    }

    public function sendBack(Request $request, LabOrder $order, LabOrderItem $item): RedirectResponse
    {
        $this->assertItemBelongs($order, $item);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->lab->sendBack($item, $data['reason']);

        return back()->with('success', "Sent back for correction — {$item->test->name}. The technician can now re-enter the results.");
    }

    /** Sample label (QR + sample ID) for the tube — print view. */
    public function label(LabOrderItem $item): View
    {
        $item->load(['order.patient', 'test', 'collector']);
        abort_unless($item->sample_id, 422, 'Collect the sample first — the label needs a sample ID.');

        return view('lab.label', [
            'item' => $item,
            'hospitalName' => Setting::get('hospital_name'),
            'qr' => QrCodeGenerator::dataUri($item->sample_id.'|'.$item->order->patient->mr_number.'|'.$item->test->code, 160),
        ]);
    }

    /** Verified report — print view (verified items only). */
    public function report(LabOrder $order): View
    {
        $order = $this->loadVerifiedReport($order);

        return view('lab.report', $this->reportData($order));
    }

    public function reportPdf(LabOrder $order)
    {
        $order = $this->loadVerifiedReport($order);
        AuditLogger::log('lab.report_pdf', $order, "Lab report PDF generated: {$order->order_number} for {$order->patient->mr_number}");

        $pdf = Pdf::loadView('lab.report-pdf', $this->reportData($order));

        return $pdf->download("lab-report-{$order->order_number}-{$order->patient->mr_number}.pdf");
    }

    private function loadVerifiedReport(LabOrder $order): LabOrder
    {
        $order->load(['patient', 'doctor.department', 'admission.ward', 'admission.bed',
            'items' => fn ($q) => $q->where('status', 'verified')->with(['test', 'results', 'collector', 'enteredBy', 'verifier'])]);

        abort_if($order->items->isEmpty(), 403, 'No verified results yet — the report becomes available after Pathologist verification.');

        return $order;
    }

    private function reportData(LabOrder $order): array
    {
        return [
            'order' => $order,
            'hospitalName' => Setting::get('hospital_name'),
            'hospitalAddress' => Setting::get('address'),
            'hospitalPhone' => Setting::get('phone'),
            'hospitalEmail' => Setting::get('email'),
            'logoUrl' => Setting::logoUrl(),
        ];
    }

    private function assertItemBelongs(LabOrder $order, LabOrderItem $item): void
    {
        abort_unless($item->lab_order_id === $order->id, 404);
    }

    // ---------- Test catalog ----------

    public function tests(Request $request): View
    {
        $tests = LabTest::with('parameters.ranges')->search($request->input('q'))
            ->orderBy('category')->orderBy('name')
            ->paginate(5)->withQueryString();

        if ($request->boolean('partial')) {
            return view('lab._tests', ['tests' => $tests]);
        }

        return view('lab.tests', ['tests' => $tests, 'q' => $request->input('q', '')]);
    }

    public function storeTest(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'code' => ['required', 'string', 'max:30', 'unique:lab_tests,code'],
            'category' => ['nullable', 'string', 'max:80'],
            'sample_type' => ['nullable', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:0'],
            'turnaround_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'is_active' => ['nullable', 'boolean'],
            'parameters' => ['nullable', 'array'],
            'parameters.*.name' => ['nullable', 'string', 'max:200'],
            'parameters.*.unit' => ['nullable', 'string', 'max:40'],
            'parameters.*.min_value' => ['nullable', 'numeric'],
            'parameters.*.max_value' => ['nullable', 'numeric'],
            'parameters.*.gender' => ['nullable', Rule::in(['male', 'female', 'any'])],
            'parameters.*.critical_low' => ['nullable', 'numeric'],
            'parameters.*.critical_high' => ['nullable', 'numeric'],
        ]);

        $test = LabTest::create([
            'name' => $data['name'],
            'code' => strtoupper(trim($data['code'])),
            'category' => $data['category'] ?? null,
            'sample_type' => $data['sample_type'] ?? null,
            'price_paisa' => Money::toPaisa($data['price']),
            'turnaround_hours' => $data['turnaround_hours'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        foreach (collect($data['parameters'] ?? [])->filter(fn ($p) => ! empty(trim($p['name'] ?? '')))->values() as $i => $p) {
            $parameter = $test->parameters()->create([
                'name' => trim($p['name']),
                'unit' => $p['unit'] ?? null,
                'is_numeric' => true,
                'critical_low' => $p['critical_low'] ?? null,
                'critical_high' => $p['critical_high'] ?? null,
                'sort_order' => $i,
            ]);
            if (isset($p['min_value']) || isset($p['max_value'])) {
                $parameter->ranges()->create([
                    'gender' => $p['gender'] ?? 'any',
                    'min_value' => $p['min_value'] ?? null,
                    'max_value' => $p['max_value'] ?? null,
                    'unit' => $p['unit'] ?? null,
                ]);
            }
        }

        AuditLogger::log('lab.test_created', $test, "Lab test added: {$test->name} ({$test->code}) — {$test->priceLabel()}");

        return redirect()->route('lab.tests.edit', $test)
            ->with('success', "Lab test saved — {$test->name}. Add gender/age reference ranges below if needed.");
    }

    public function editTest(LabTest $test): View
    {
        $test->load('parameters.ranges');

        return view('lab.test-edit', ['test' => $test]);
    }

    public function updateTest(Request $request, LabTest $test): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'code' => ['required', 'string', 'max:30', Rule::unique('lab_tests', 'code')->ignore($test->id)],
            'category' => ['nullable', 'string', 'max:80'],
            'sample_type' => ['nullable', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:0'],
            'turnaround_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $test->update([
            'name' => $data['name'],
            'code' => strtoupper(trim($data['code'])),
            'category' => $data['category'] ?? null,
            'sample_type' => $data['sample_type'] ?? null,
            'price_paisa' => Money::toPaisa($data['price']),
            'turnaround_hours' => $data['turnaround_hours'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        AuditLogger::log('lab.test_updated', $test, "Lab test updated: {$test->name} ({$test->code})");

        return back()->with('success', "Lab test updated — {$test->name}.");
    }

    public function destroyTest(LabTest $test): RedirectResponse
    {
        if ($test->orderItems()->exists()) {
            $test->update(['is_active' => false]);
            AuditLogger::log('lab.test_deactivated', $test, "Lab test deactivated (has orders): {$test->name}");

            return back()->with('success', "{$test->name} has lab orders, so it was deactivated instead of deleted.");
        }

        $name = $test->name;
        $test->delete();
        AuditLogger::log('lab.test_deleted', null, "Lab test deleted: {$name}");

        return back()->with('success', "Lab test deleted — {$name}.");
    }

    public function storeParameter(Request $request, LabTest $test): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'unit' => ['nullable', 'string', 'max:40'],
            'is_numeric' => ['nullable', 'boolean'],
            'critical_low' => ['nullable', 'numeric'],
            'critical_high' => ['nullable', 'numeric'],
        ]);

        $parameter = $test->parameters()->create([
            'name' => $data['name'],
            'unit' => $data['unit'] ?? null,
            'is_numeric' => $request->boolean('is_numeric', true),
            'critical_low' => $data['critical_low'] ?? null,
            'critical_high' => $data['critical_high'] ?? null,
            'sort_order' => (int) $test->parameters()->max('sort_order') + 1,
        ]);

        AuditLogger::log('lab.parameter_added', $test, "Parameter added to {$test->name}: {$parameter->name}");

        return back()->with('success', "Parameter added — {$parameter->name}. Now add its reference range.");
    }

    public function destroyParameter(LabTest $test, LabTestParameter $parameter): RedirectResponse
    {
        abort_unless($parameter->lab_test_id === $test->id, 404);
        $name = $parameter->name;
        $parameter->delete();
        AuditLogger::log('lab.parameter_deleted', $test, "Parameter removed from {$test->name}: {$name}");

        return back()->with('success', "Parameter removed — {$name}.");
    }

    public function storeRange(Request $request, LabTest $test, LabTestParameter $parameter): RedirectResponse
    {
        abort_unless($parameter->lab_test_id === $test->id, 404);

        $data = $request->validate([
            'gender' => ['required', Rule::in(['male', 'female', 'any'])],
            'age_from' => ['nullable', 'integer', 'min:0', 'max:150'],
            'age_to' => ['nullable', 'integer', 'min:0', 'max:150'],
            'min_value' => ['nullable', 'numeric'],
            'max_value' => ['nullable', 'numeric'],
            'unit' => ['nullable', 'string', 'max:40'],
        ]);

        $range = $parameter->ranges()->create([
            'gender' => $data['gender'],
            'age_from' => $data['age_from'] ?? null,
            'age_to' => $data['age_to'] ?? null,
            'min_value' => $data['min_value'] ?? null,
            'max_value' => $data['max_value'] ?? null,
            'unit' => $data['unit'] ?? $parameter->unit,
        ]);

        AuditLogger::log('lab.range_added', $test, "Reference range added for {$parameter->name}: {$range->rangeLabel()} ({$range->appliesLabel()})");

        return back()->with('success', "Reference range saved for {$parameter->name} — {$range->rangeLabel()} ({$range->appliesLabel()}).");
    }

    public function destroyRange(LabTest $test, LabTestParameter $parameter, LabReferenceRange $range): RedirectResponse
    {
        abort_unless($parameter->lab_test_id === $test->id && $range->lab_test_parameter_id === $parameter->id, 404);
        $range->delete();
        AuditLogger::log('lab.range_deleted', $test, "Reference range removed for {$parameter->name}");

        return back()->with('success', "Reference range removed for {$parameter->name}.");
    }
}
