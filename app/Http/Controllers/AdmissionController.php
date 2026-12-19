<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\Bed;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\OpdVisit;
use App\Models\Patient;
use App\Models\Setting;
use App\Models\Ward;
use App\Services\AdmissionService;
use App\Support\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdmissionController extends Controller
{
    public function __construct(private AdmissionService $admissions) {}

    /** Admissions list: 4 KPI cards, live search, status tabs, 5 per page. */
    public function index(Request $request): View
    {
        $status = $request->input('status', 'active');

        $query = Admission::with(['patient', 'doctor', 'ward', 'bed'])
            ->search($request->input('q'))
            ->when($status === 'active', fn ($q) => $q->active())
            ->when($status !== 'active' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest('admitted_at')->latest('id');

        $admissions = $query->paginate(5)->withQueryString();

        $kpis = [
            'currently_admitted' => Admission::active()->count(),
            'beds_available' => Bed::available()->count(),
            'beds_total' => Bed::count(),
            'admissions_today' => Admission::whereDate('admitted_at', now()->toDateString())->count(),
            'discharges_today' => Admission::whereDate('discharged_at', now()->toDateString())
                ->whereIn('status', Admission::OUTCOMES)->count(),
        ];

        $statusCounts = Admission::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $statusCounts['active'] = Admission::active()->count();
        $statusCounts['all'] = Admission::count();

        if ($request->boolean('partial')) {
            return view('admissions._list', ['admissions' => $admissions]);
        }

        return view('admissions.index', [
            'admissions' => $admissions,
            'kpis' => $kpis,
            'status' => $status,
            'statusCounts' => $statusCounts,
        ]);
    }

    public function create(Request $request): View
    {
        $patient = $request->filled('patient_id') ? Patient::find($request->input('patient_id')) : null;
        $opdVisit = $request->filled('opd_visit_id')
            ? OpdVisit::with(['patient', 'doctor'])->find($request->input('opd_visit_id'))
            : null;

        if ($opdVisit) {
            $patient = $opdVisit->patient;
        }

        return view('admissions.create', [
            'patient' => $patient,
            'opdVisit' => $opdVisit,
            'doctors' => Doctor::active()->with('department')->orderBy('name')->get(),
            'departments' => Department::active()->orderBy('sort_order')->get(),
            'wards' => Ward::active()->with(['beds' => fn ($q) => $q->available()->orderBy('bed_number')])
                ->orderBy('name')->get(),
            'preselectedBedId' => $request->input('bed_id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'patient_id' => ['nullable', 'exists:patients,id'],
            'quick_name' => ['nullable', 'string', 'max:150'],
            'quick_phone' => ['nullable', 'string', 'max:30'],
            'quick_gender' => ['nullable', 'in:male,female,other'],
            'doctor_id' => ['required', 'exists:doctors,id'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'bed_id' => ['required', 'exists:beds,id'],
            'opd_visit_id' => ['nullable', 'exists:opd_visits,id'],
            'admitted_at' => ['nullable', 'date'],
            'admission_type' => ['required', Rule::in(array_keys(Admission::TYPES))],
            'source' => ['required', Rule::in(array_keys(Admission::SOURCES))],
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'attendant_name' => ['nullable', 'string', 'max:150'],
            'attendant_phone' => ['nullable', 'string', 'max:30'],
            'attendant_relation' => ['nullable', 'string', 'max:50'],
            'expected_discharge_at' => ['nullable', 'date'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'deposit_method' => ['nullable', 'in:cash,card,bank'],
        ]);

        // Existing patient, or quick-register a new one (MR number auto-generated).
        if (! empty($data['patient_id'])) {
            $patient = Patient::findOrFail($data['patient_id']);
        } elseif (! empty($data['quick_name']) && ! empty($data['quick_phone'])) {
            $patient = Patient::create([
                'full_name' => $data['quick_name'],
                'phone' => $data['quick_phone'],
                'gender' => $data['quick_gender'] ?? 'male',
                'status' => 'active',
            ]);
            AuditLogger::log('patients.created', $patient, "Quick-registered at IPD admission: {$patient->mr_number}");
        } else {
            return back()->withInput()->withErrors(['patient_id' => 'Select a patient, or enter name + phone for a quick registration.']);
        }

        $data['patient_id'] = $patient->id;
        $data['department_id'] ??= Doctor::find($data['doctor_id'])?->department_id;

        $admission = $this->admissions->admit($data);

        AuditLogger::log('admissions.created', $admission,
            "Admitted {$patient->full_name} ({$patient->mr_number}) — {$admission->admission_number} at {$admission->ward->name} Bed {$admission->bed->bed_number} under {$admission->doctor->name}");

        return redirect()->route('admissions.show', $admission)
            ->with('success', "Admission saved — {$patient->full_name}, {$admission->ward->name} Bed {$admission->bed->bed_number} ({$admission->admission_number}).");
    }

    /** Patient IPD Detail: hero, admission summary, bed history, actions. */
    public function show(Admission $admission): View
    {
        $admission->load(['patient', 'doctor.department', 'department', 'ward', 'bed', 'opdVisit',
            'emergencyVisit',
            'bedTransfers.fromBed', 'bedTransfers.toBed', 'bedTransfers.fromWard', 'bedTransfers.toWard',
            'bedTransfers.transferredBy', 'creator', 'dischargedBy',
            'vitals.recorder', 'nursingNotes.recorder', 'orders.doctor', 'orders.orderedBy',
            'orders.administrations.administeredBy', 'intakeOutputs.recorder',
            'progressNotes.doctor', 'progressNotes.recorder', 'handovers.recorder']);

        // Vitals trend chart (Phase 3B): temperature + pulse, local Chart.js.
        $trend = $admission->vitals->filter(fn ($v) => $v->temperature_f !== null || $v->pulse !== null)->values();
        $vitalsChart = json_encode([
            'type' => 'line',
            'data' => [
                'labels' => $trend->map(fn ($v) => $v->recorded_at->format('d-m H:i'))->all(),
                'datasets' => [
                    ['label' => 'Temperature °F', 'data' => $trend->map(fn ($v) => $v->temperature_f !== null ? (float) $v->temperature_f : null)->all(), 'borderColor' => '#dc2626', 'backgroundColor' => 'rgba(220,38,38,0.10)', 'fill' => true, 'tension' => 0.35, 'yAxisID' => 'y', 'spanGaps' => true],
                    ['label' => 'Pulse /min', 'data' => $trend->map(fn ($v) => $v->pulse)->all(), 'borderColor' => '#0d9488', 'backgroundColor' => 'rgba(13,148,136,0.10)', 'fill' => true, 'tension' => 0.35, 'yAxisID' => 'y1', 'spanGaps' => true],
                ],
            ],
            'options' => [
                'responsive' => true, 'maintainAspectRatio' => false,
                'plugins' => ['legend' => ['position' => 'bottom']],
                'scales' => [
                    'y' => ['type' => 'linear', 'position' => 'left', 'title' => ['display' => true, 'text' => 'Temp °F']],
                    'y1' => ['type' => 'linear', 'position' => 'right', 'title' => ['display' => true, 'text' => 'Pulse'], 'grid' => ['drawOnChartArea' => false]],
                ],
            ],
        ]);

        // Phase 4A: lab orders for this admission (verified results only
        // carry values; pending orders show status, never unverified data).
        $labOrders = collect();
        $verifiedLabItems = collect();
        $labTests = collect();
        $medicineNames = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('lab_orders')) {
            $labOrders = $admission->labOrders()->with(['items.test', 'doctor'])->limit(10)->get();
            $verifiedLabItems = app(\App\Services\LabService::class)->verifiedItemsForPatient($admission->patient, 5);
            $labTests = \App\Models\LabTest::active()->orderBy('name')->get();
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('medicines')) {
            $medicineNames = \App\Models\Medicine::active()->orderBy('name')->get()
                ->map(fn ($m) => $m->generic_name ? $m->generic_name.' '.$m->strength : $m->name)->unique()->values();
        }

        // Phase 4B: radiology for this admission (verified reports carry
        // findings; pending studies show status only) + surgeries.
        $radStudies = collect();
        $verifiedRadStudies = collect();
        $radInvestigations = collect();
        $surgeries = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('radiology_studies')) {
            $radStudies = $admission->radiologyStudies()->with(['investigation', 'doctor'])->limit(10)->get();
            $verifiedRadStudies = app(\App\Services\RadiologyService::class)->verifiedStudiesForPatient($admission->patient, 5);
            $radInvestigations = \App\Models\RadiologyInvestigation::active()->orderBy('name')->get();
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('surgeries')) {
            $surgeries = $admission->surgeries()->with(['theatre', 'surgeon'])->limit(5)->get();
        }

        return view('admissions.show', [
            'admission' => $admission,
            'canDischarge' => $this->canDischarge($admission),
            'vitalsChart' => $vitalsChart,
            'vitalsOverdue' => \App\Models\NursingVital::isOverdueFor($admission),
            'ioTotals' => \App\Models\IntakeOutputRecord::dailyTotals($admission->id),
            'labOrders' => $labOrders,
            'verifiedLabItems' => $verifiedLabItems,
            'labTests' => $labTests,
            'medicineNames' => $medicineNames,
            'radStudies' => $radStudies,
            'verifiedRadStudies' => $verifiedRadStudies,
            'radInvestigations' => $radInvestigations,
            'surgeries' => $surgeries,
        ]);
    }

    /** Status flow within an active admission (observation / treatment / discharge planned). */
    public function updateStatus(Request $request, Admission $admission): RedirectResponse
    {
        abort_unless($admission->isActive(), 422, 'This admission is already closed.');

        $data = $request->validate([
            'status' => ['required', Rule::in(Admission::ACTIVE_STATUSES)],
        ]);

        $admission->update(['status' => $data['status']]);
        AuditLogger::log('admissions.status_changed', $admission, "Admission {$admission->admission_number} status → {$admission->statusLabel()}");

        return back()->with('success', "Status updated to {$admission->statusLabel()}.");
    }

    public function transferForm(Admission $admission): View
    {
        abort_unless($admission->isActive(), 422, 'This admission is already closed.');

        return view('admissions.transfer', [
            'admission' => $admission->load(['patient', 'doctor', 'ward', 'bed']),
            'wards' => Ward::active()->with(['beds' => fn ($q) => $q->available()->orderBy('bed_number')])
                ->orderBy('name')->get(),
        ]);
    }

    public function transfer(Request $request, Admission $admission): RedirectResponse
    {
        $data = $request->validate([
            'bed_id' => ['required', 'exists:beds,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $from = $admission->ward->name.' Bed '.$admission->bed->bed_number;
        $admission = $this->admissions->transfer($admission, (int) $data['bed_id'], $data['reason'] ?? null);

        AuditLogger::log('admissions.transferred', $admission,
            "Transferred {$admission->patient->full_name} ({$admission->admission_number}) from {$from} to {$admission->ward->name} Bed {$admission->bed->bed_number}".($data['reason'] ? " — {$data['reason']}" : ''));

        return redirect()->route('admissions.show', $admission)
            ->with('success', "Transferred to {$admission->ward->name} Bed {$admission->bed->bed_number}. Previous bed is in Cleaning.");
    }

    public function dischargeForm(Admission $admission): View
    {
        $this->authorizeDischarge($admission);
        abort_unless($admission->isActive(), 422, 'This admission is already closed.');

        return view('admissions.discharge', [
            'admission' => $admission->load(['patient', 'doctor', 'ward', 'bed']),
            'billingDuePaisa' => \Illuminate\Support\Facades\Schema::hasTable('billing_invoices')
                ? app(\App\Services\BillingService::class)->admissionDuePaisa($admission) : 0,
            'billingInvoice' => \Illuminate\Support\Facades\Schema::hasTable('billing_invoices')
                ? \App\Models\BillingInvoice::where('admission_id', $admission->id)->where('status', '!=', 'void')->latest('id')->first() : null,
        ]);
    }

    public function discharge(Request $request, Admission $admission): RedirectResponse
    {
        $this->authorizeDischarge($admission);

        $data = $request->validate([
            'outcome' => ['required', Rule::in(Admission::OUTCOMES)],
            'discharge_summary' => ['required', 'string', 'max:5000'],
            'discharge_condition' => ['nullable', Rule::in(array_keys(Admission::DISCHARGE_CONDITIONS))],
            'follow_up_date' => ['nullable', 'date'],
            'discharged_at' => ['nullable', 'date'],
        ]);

        $admission = $this->admissions->discharge($admission, $data);

        AuditLogger::log('admissions.discharged', $admission,
            "{$admission->statusLabel()}: {$admission->patient->full_name} ({$admission->admission_number}) from {$admission->ward->name} Bed {$admission->bed->bed_number}");

        return redirect()->route('admissions.show', $admission)
            ->with('success', "{$admission->patient->full_name} {$admission->statusLabel()} — Bed {$admission->bed->bed_number} is now in Cleaning.");
    }

    public function cancel(Admission $admission): RedirectResponse
    {
        $admission = $this->admissions->cancel($admission);
        AuditLogger::log('admissions.cancelled', $admission, "Admission {$admission->admission_number} cancelled");

        return redirect()->route('admissions.index')->with('success', "Admission {$admission->admission_number} cancelled. The bed is in Cleaning.");
    }

    /** Printable discharge summary (print returns to the same IPD page). */
    public function summary(Admission $admission): View
    {
        return view('admissions.summary-print', $this->summaryData($admission));
    }

    public function summaryPdf(Admission $admission)
    {
        $pdf = Pdf::loadView('admissions.summary-pdf', $this->summaryData($admission))->setPaper('a4');

        return $pdf->download('discharge-summary-'.$admission->admission_number.'.pdf');
    }

    /** Available beds for a ward — used by the admit / transfer bed pickers. */
    public function availableBeds(Request $request): JsonResponse
    {
        $beds = Bed::available()
            ->when($request->filled('ward_id'), fn ($q) => $q->where('ward_id', $request->input('ward_id')))
            ->orderBy('bed_number')->get()
            ->map(fn (Bed $bed) => [
                'id' => $bed->id,
                'bed_number' => $bed->bed_number,
                'bed_type' => $bed->typeLabel(),
                'daily_charge' => $bed->effectiveDailyCharge(),
            ]);

        return response()->json(['beds' => $beds]);
    }

    /**
     * Discharge rule: ipd.discharge permission (route) + a linked doctor may
     * discharge only their own patients; admins (no linked doctor profile,
     * or Super Admin / Hospital Administrator / Medical Director) any.
     */
    private function canDischarge(Admission $admission): bool
    {
        $user = auth()->user();
        if (! $user->can('ipd.discharge')) {
            return false;
        }
        if ($user->hasAnyRole(['Super Admin', 'Hospital Administrator', 'Medical Director'])) {
            return true;
        }

        return ! $user->doctorProfile || $user->doctorProfile->id === $admission->doctor_id;
    }

    private function authorizeDischarge(Admission $admission): void
    {
        abort_unless($this->canDischarge($admission), 403, 'You can discharge only your own patients.');
    }

    private function summaryData(Admission $admission): array
    {
        $admission->load(['patient', 'doctor.department', 'department', 'ward', 'bed',
            'bedTransfers.fromBed', 'bedTransfers.toBed', 'bedTransfers.fromWard', 'bedTransfers.toWard',
            'bedTransfers.transferredBy', 'dischargedBy']);

        $billingDuePaisa = 0;
        $billingInvoices = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('billing_invoices')) {
            $billingDuePaisa = app(\App\Services\BillingService::class)->admissionDuePaisa($admission);
            $billingInvoices = \App\Models\BillingInvoice::where('admission_id', $admission->id)
                ->where('status', '!=', 'void')->orderBy('id')->get();
        }

        return [
            'admission' => $admission,
            'billingDuePaisa' => $billingDuePaisa,
            'billingInvoices' => $billingInvoices,
            'hospitalName' => Setting::get('hospital_name'),
            'hospitalAddress' => Setting::get('address'),
            'hospitalPhone' => Setting::get('phone'),
            'hospitalEmail' => Setting::get('email'),
        ];
    }
}
