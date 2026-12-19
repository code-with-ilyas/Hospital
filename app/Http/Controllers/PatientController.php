<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePatientRequest;
use App\Models\Patient;
use App\Models\Setting;
use App\Support\AuditLogger;
use App\Support\PublicImage;
use App\Support\QrCodeGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class PatientController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Patient::class);

        $patients = Patient::query()
            ->search($request->input('search'))
            ->when($request->filled('gender'), fn ($q) => $q->where('gender', $request->gender))
            ->when($request->filled('blood_group'), fn ($q) => $q->where('blood_group', $request->blood_group))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('patients.index', [
            'patients' => $patients,
            'totalPatients' => Patient::count(),
        ]);
    }

    /** AJAX live search (debounced in the UI): MR / name / phone / CNIC. */
    public function search(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Patient::class);

        $term = trim((string) $request->input('q', ''));
        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $results = Patient::search($term)
            ->orderBy('full_name')
            ->limit(10)
            ->get()
            ->map(fn (Patient $p) => [
                'id' => $p->id,
                'mr_number' => $p->mr_number,
                'full_name' => $p->full_name,
                'phone' => $p->phone,
                'cnic' => $p->cnic,
                'age_label' => $p->age_label,
                'blood_group' => $p->blood_group,
                'url' => route('patients.show', $p),
            ]);

        return response()->json(['results' => $results]);
    }

    public function create(): View
    {
        $this->authorize('create', Patient::class);

        return view('patients.create', ['patient' => new Patient]);
    }

    public function store(StorePatientRequest $request): RedirectResponse
    {
        $data = $request->validated();
        unset($data['photo']);
        if ($request->hasFile('photo')) {
            $data['photo'] = PublicImage::store($request->file('photo'), 'patients', 'patient');
        }
        $data['status'] = $data['status'] ?? 'active';

        $patient = Patient::create($data);
        AuditLogger::log('patients.created', $patient, "Patient {$patient->mr_number} ({$patient->full_name}) registered");

        return redirect()->route('patients.show', $patient)
            ->with('success', "Patient registered successfully. MR Number: {$patient->mr_number}");
    }

    public function show(Patient $patient): View
    {
        $this->authorize('view', $patient);
        // Viewing a patient record is sensitive — always audit it.
        AuditLogger::log('patients.viewed', $patient, "Patient {$patient->mr_number} profile viewed");

        $patient->load(['documents.uploader', 'creator']);

        // Phase 2B: real appointments + OPD visit history.
        $visits = collect();
        $appointments = collect();
        if (Schema::hasTable('appointments')) {
            $appointments = $patient->appointments()->with(['doctor', 'department'])->limit(15)->get();
        }
        if (Schema::hasTable('opd_visits')) {
            $visits = $patient->opdVisits()->with(['doctor', 'prescription', 'bill'])->limit(15)->get();
        }

        // Phase 3A: real IPD admission history.
        $admissions = collect();
        $activeAdmission = null;
        if (Schema::hasTable('admissions')) {
            $admissions = $patient->admissions()->with(['doctor', 'ward', 'bed'])->limit(15)->get();
            $activeAdmission = $admissions->firstWhere(fn ($a) => $a->isActive());
        }

        // Phase 4A: lab history (verified reports only — unverified results
        // never appear on the patient record) + pharmacy dispensing history.
        $labHistory = collect();
        $pendingLabCount = 0;
        $dispensations = collect();
        if (Schema::hasTable('lab_order_items')) {
            $labHistory = app(\App\Services\LabService::class)->verifiedItemsForPatient($patient, 15);
            $pendingLabCount = \App\Models\LabOrderItem::whereHas('order', fn ($q) => $q->where('patient_id', $patient->id))
                ->where('status', '!=', 'verified')->count();
        }
        if (Schema::hasTable('dispensations')) {
            $dispensations = $patient->dispensations()->with(['medicine', 'batch', 'dispenser', 'bill'])->limit(20)->get();
        }

        // Phase 4B: radiology history (verified reports only) + surgeries.
        $radHistory = collect();
        $pendingRadCount = 0;
        $surgeries = collect();
        if (Schema::hasTable('radiology_studies')) {
            $radHistory = app(\App\Services\RadiologyService::class)->verifiedStudiesForPatient($patient, 15);
            $pendingRadCount = $patient->radiologyStudies()->whereNotIn('status', ['verified', 'cancelled'])->count();
        }
        if (Schema::hasTable('surgeries')) {
            $surgeries = $patient->surgeries()->with(['theatre', 'surgeon'])->limit(10)->get();
        }

        // Phase 5A: billing tab (doctor-scoped like the billing screens).
        $billingInvoices = collect();
        $billingDuePaisa = 0;
        if (Schema::hasTable('billing_invoices') && auth()->user()->can('billing.view')) {
            $billingInvoices = \App\Models\BillingInvoice::visibleTo(auth()->user())
                ->where('patient_id', $patient->id)->with(['admission', 'opdVisit'])
                ->latest('invoice_date')->latest('id')->limit(5)->get();
            $billingDuePaisa = app(\App\Services\BillingService::class)->patientDuePaisa($patient);
        }

        // Phase 6A: ambulance trip history + insurance claims on the record.
        $ambulanceTrips = collect();
        $insuranceClaims = collect();
        if (Schema::hasTable('ambulance_trips') && auth()->user()->can('ambulance.view')) {
            $ambulanceTrips = \App\Models\AmbulanceTrip::where('patient_id', $patient->id)
                ->with('ambulance')->latest('call_at')->limit(5)->get();
        }
        if (Schema::hasTable('insurance_claims') && auth()->user()->can('insurance.view')) {
            $insuranceClaims = \App\Models\InsuranceClaim::where('patient_id', $patient->id)
                ->with(['invoice', 'policy.company'])->latest('id')->limit(5)->get();
        }

        return view('patients.show', [
            'patient' => $patient,
            'ambulanceTrips' => $ambulanceTrips,
            'insuranceClaims' => $insuranceClaims,
            'visits' => $visits,
            'appointments' => $appointments,
            'hasAppointmentsTable' => Schema::hasTable('appointments'),
            'admissions' => $admissions,
            'activeAdmission' => $activeAdmission,
            'labHistory' => $labHistory,
            'pendingLabCount' => $pendingLabCount,
            'dispensations' => $dispensations,
            'radHistory' => $radHistory,
            'pendingRadCount' => $pendingRadCount,
            'surgeries' => $surgeries,
            'billingInvoices' => $billingInvoices,
            'billingDuePaisa' => $billingDuePaisa,
        ]);
    }

    public function edit(Patient $patient): View
    {
        $this->authorize('update', $patient);

        return view('patients.edit', ['patient' => $patient]);
    }

    public function update(StorePatientRequest $request, Patient $patient): RedirectResponse
    {
        $data = $request->validated();
        unset($data['photo']);
        if ($request->hasFile('photo')) {
            $oldPhoto = $patient->photo;
            $data['photo'] = PublicImage::store($request->file('photo'), 'patients', 'patient');
            PublicImage::delete($oldPhoto);
        }

        $patient->update($data);
        AuditLogger::log('patients.updated', $patient, "Patient {$patient->mr_number} updated");

        return redirect()->route('patients.show', $patient)
            ->with('success', 'Patient updated successfully.');
    }

    public function destroy(Patient $patient): RedirectResponse
    {
        $this->authorize('delete', $patient);

        $label = "{$patient->mr_number} ({$patient->full_name})";
        $patient->delete(); // soft delete — record is retained
        AuditLogger::log('patients.deleted', $patient, "Patient {$label} deleted (soft)");

        return redirect()->route('patients.index')
            ->with('success', 'Patient record deleted.');
    }

    /** Printable registration card (browser print view). */
    public function card(Patient $patient): View
    {
        $this->authorize('view', $patient);
        AuditLogger::log('patients.card_printed', $patient, "Registration card printed for {$patient->mr_number}");

        return view('patients.card', [
            'patient' => $patient,
            'qr' => QrCodeGenerator::dataUri($patient->mr_number),
            'hospitalName' => Setting::get('hospital_name'),
            'hospitalPhone' => Setting::get('phone'),
        ]);
    }

    /** Registration card as a downloadable PDF (DomPDF). */
    public function cardPdf(Patient $patient)
    {
        $this->authorize('view', $patient);
        AuditLogger::log('patients.card_pdf', $patient, "Registration card PDF generated for {$patient->mr_number}");

        // DomPDF cannot fetch URLs reliably — embed the photo as a data URI
        // resolved from the local file (uploads/ or legacy public disk).
        $photoData = PublicImage::dataUri($patient->photo);

        $pdf = Pdf::loadView('patients.card-pdf', [
            'patient' => $patient,
            'qr' => QrCodeGenerator::dataUri($patient->mr_number, 200),
            'photoData' => $photoData,
            'hospitalName' => Setting::get('hospital_name'),
            'hospitalPhone' => Setting::get('phone'),
            'hospitalAddress' => Setting::get('address'),
        ])->setPaper([0, 0, 242.65, 153.07], 'landscape'); // CR80 card size

        return $pdf->download("patient-card-{$patient->mr_number}.pdf");
    }
}
