<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\Doctor;
use App\Models\OpdRequest;
use App\Models\Patient;
use App\Models\RadiologyImage;
use App\Models\RadiologyInvestigation;
use App\Models\RadiologyStudy;
use App\Models\Setting;
use App\Services\RadiologyService;
use App\Support\AuditLogger;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RadiologyController extends Controller
{
    public function __construct(private RadiologyService $radiology) {}

    /** Radiology board — preview Screen 3. Verified-only for non-radiology staff. */
    public function index(Request $request): View
    {
        $user = auth()->user();
        $tab = $request->input('tab', 'all');

        $studies = RadiologyStudy::with(['patient', 'doctor', 'investigation', 'report'])
            ->visibleTo($user)
            ->search($request->input('q'))
            ->when($tab === 'requested', fn ($q) => $q->where('status', 'requested'))
            ->when($tab === 'scheduled', fn ($q) => $q->where('status', 'scheduled'))
            ->when($tab === 'reporting', fn ($q) => $q->whereIn('status', ['performed', 'report_writing']))
            ->when($tab === 'verified', fn ($q) => $q->where('status', 'verified'))
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 ELSE 1 END")
            ->latest('id')
            ->paginate(5)->withQueryString();

        if ($request->boolean('partial')) {
            return view('radiology._studies', ['studies' => $studies]);
        }

        $isRadStaff = $user->canAny(['radiology.schedule', 'radiology.perform', 'radiology.report', 'radiology.verify']);
        $today = RadiologyStudy::whereDate('created_at', now()->toDateString());

        return view('radiology.index', [
            'studies' => $studies,
            'tab' => $tab,
            'q' => $request->input('q', ''),
            'isRadStaff' => $isRadStaff,
            'kpis' => [
                'today' => (clone $today)->count(),
                'today_xray' => (clone $today)->whereHas('investigation', fn ($i) => $i->where('modality', 'xray'))->count(),
                'today_us' => (clone $today)->whereHas('investigation', fn ($i) => $i->where('modality', 'ultrasound'))->count(),
                'today_ct' => (clone $today)->whereHas('investigation', fn ($i) => $i->where('modality', 'ct'))->count(),
                'scheduled' => RadiologyStudy::where('status', 'scheduled')->where('scheduled_at', '>=', now()->startOfDay())->count(),
                'pending_reports' => RadiologyStudy::whereIn('status', ['performed', 'report_writing'])->count(),
                'verified_today' => RadiologyStudy::where('status', 'verified')->whereHas('report', fn ($r) => $r->whereDate('verified_at', now()->toDateString()))->count(),
            ],
            'tabCounts' => [
                'all' => RadiologyStudy::visibleTo($user)->count(),
                'requested' => RadiologyStudy::where('status', 'requested')->count(),
                'scheduled' => RadiologyStudy::where('status', 'scheduled')->count(),
                'reporting' => RadiologyStudy::whereIn('status', ['performed', 'report_writing'])->count(),
                'verified' => RadiologyStudy::where('status', 'verified')->count(),
            ],
            'pendingOpdRequests' => $isRadStaff
                ? OpdRequest::with(['visit.patient', 'visit.doctor'])->where('type', 'radiology')->whereNull('radiology_study_id')->latest('id')->limit(5)->get()
                : collect(),
        ]);
    }

    public function create(Request $request): View
    {
        $admission = $request->filled('admission_id') ? Admission::with('patient')->find($request->input('admission_id')) : null;
        $patient = $admission?->patient ?? ($request->filled('patient_id') ? Patient::find($request->input('patient_id')) : null);

        return view('radiology.create', [
            'investigations' => RadiologyInvestigation::active()->orderBy('modality')->orderBy('name')->get(),
            'doctors' => Doctor::active()->orderBy('name')->get(),
            'patient' => $patient,
            'admission' => $admission,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'radiology_investigation_id' => ['required', 'exists:radiology_investigations,id'],
            'doctor_id' => ['nullable', 'exists:doctors,id'],
            'priority' => ['nullable', Rule::in(['routine', 'urgent'])],
            'admission_id' => ['nullable', 'exists:admissions,id'],
            'clinical_indication' => ['nullable', 'string', 'max:2000'],
        ]);

        $patient = Patient::findOrFail($data['patient_id']);
        $doctor = ! empty($data['doctor_id']) ? Doctor::find($data['doctor_id']) : auth()->user()->doctorProfile;

        $study = $this->radiology->createStudy(
            patient: $patient,
            investigation: RadiologyInvestigation::findOrFail($data['radiology_investigation_id']),
            doctor: $doctor,
            source: ! empty($data['admission_id']) ? 'ipd' : 'direct',
            admissionId: $data['admission_id'] ?? null,
            priority: $data['priority'] ?? 'routine',
            clinicalIndication: $data['clinical_indication'] ?? null,
        );

        return redirect()->route('radiology.studies.show', $study)
            ->with('success', "Radiology study {$study->study_number} requested for {$patient->full_name} — {$study->priceLabel()}. Schedule a room slot next.");
    }

    /** Convert a pending OPD radiology request into a study. */
    public function convertOpdRequest(Request $request, OpdRequest $opdRequest): RedirectResponse
    {
        abort_unless($opdRequest->type === 'radiology' && ! $opdRequest->radiology_study_id, 422, 'This request has already been converted.');

        $data = $request->validate([
            'radiology_investigation_id' => ['required', 'exists:radiology_investigations,id'],
            'priority' => ['nullable', Rule::in(['routine', 'urgent'])],
        ]);

        $visit = $opdRequest->visit;
        $study = $this->radiology->createStudy(
            patient: $visit->patient,
            investigation: RadiologyInvestigation::findOrFail($data['radiology_investigation_id']),
            doctor: $visit->doctor,
            source: 'opd',
            opdVisitId: $visit->id,
            priority: $data['priority'] ?? 'routine',
            clinicalIndication: $opdRequest->notes,
            opdRequest: $opdRequest,
        );

        return redirect()->route('radiology.studies.show', $study)
            ->with('success', "OPD request converted — study {$study->study_number} for {$visit->patient->full_name}.");
    }

    /**
     * Study detail. Radiology staff see the full workflow; doctors see the
     * study only after verification (unverified → 403, nothing renders).
     */
    public function show(RadiologyStudy $study): View
    {
        $user = auth()->user();
        $isRadStaff = $user->canAny(['radiology.schedule', 'radiology.perform', 'radiology.report', 'radiology.verify']);
        abort_unless($isRadStaff || $study->isVerified(), 403, 'This report is not verified yet — it becomes visible after Radiologist verification.');

        $study->load(['patient', 'doctor.department', 'orderedBy', 'performer', 'admission.ward', 'admission.bed', 'opdVisit', 'investigation', 'images.uploader', 'report.reporter', 'report.verifier']);

        return view('radiology.show', ['study' => $study, 'isRadStaff' => $isRadStaff]);
    }

    public function schedule(Request $request, RadiologyStudy $study): RedirectResponse
    {
        $data = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'room' => ['required', 'string', 'max:50'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
        ]);

        $this->radiology->schedule($study, Carbon::parse($data['scheduled_at']), $data['room'], $data['duration_minutes'] ?? null);

        return back()->with('success', "Study {$study->study_number} scheduled in {$data['room']} — {$study->fresh()->scheduled_at->format('d-m-Y g:i A')}.");
    }

    public function perform(RadiologyStudy $study): RedirectResponse
    {
        $this->radiology->perform($study);

        return back()->with('success', "Study {$study->study_number} performed. Upload the images, then the radiologist writes the report.");
    }

    public function uploadImage(Request $request, RadiologyStudy $study): RedirectResponse
    {
        $request->validate(['image' => ['required', 'file', 'max:51200']]); // 50 MB

        $image = $this->radiology->uploadImage($study, $request->file('image'));

        return back()->with('success', "Image {$image->original_name} uploaded to study {$study->study_number}.");
    }

    public function deleteImage(RadiologyStudy $study, RadiologyImage $image): RedirectResponse
    {
        abort_unless($image->radiology_study_id === $study->id, 404);
        $this->radiology->deleteImage($image);

        return back()->with('success', 'Image removed from the study.');
    }

    /**
     * The ONLY way to reach a study image. Guests and unauthorized roles
     * get 403; before verification only radiology staff may view images.
     */
    public function image(RadiologyStudy $study, RadiologyImage $image, Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user, 403, 'Sign in to view radiology images.');
        abort_unless($image->radiology_study_id === $study->id, 404);
        abort_unless($user->can('radiology.view'), 403, 'You do not have radiology access.');

        $isRadStaff = $user->canAny(['radiology.perform', 'radiology.report', 'radiology.verify']);
        abort_unless($isRadStaff || $study->isVerified(), 403, 'Images become visible after the report is verified.');

        abort_unless(Storage::disk('private')->exists($image->file_path), 404);

        // Phase 7: every private radiology image view/download is audited.
        AuditLogger::log(
            $request->boolean('download') || ! $image->isPreviewable() ? 'radiology.image_downloaded' : 'radiology.image_viewed',
            $study,
            "Radiology image {$image->original_name} ".($request->boolean('download') ? 'downloaded' : 'viewed')." for study {$study->study_number} ({$study->patient->mr_number})",
        );

        if ($request->boolean('download') || ! $image->isPreviewable()) {
            return Storage::disk('private')->download($image->file_path, $image->original_name);
        }

        return Storage::disk('private')->response($image->file_path, $image->original_name, [
            'Content-Type' => $image->mime_type,
        ]);
    }

    public function saveReport(Request $request, RadiologyStudy $study): RedirectResponse
    {
        $data = $request->validate([
            'findings' => ['required', 'string', 'max:10000'],
            'impression' => ['required', 'string', 'max:5000'],
            'is_critical' => ['nullable', 'boolean'],
            'critical_note' => ['nullable', 'string', 'max:500'],
        ]);

        $report = $this->radiology->saveReport($study, $data['findings'], $data['impression'], $request->boolean('is_critical'), $data['critical_note'] ?? null);

        return back()->with('success', 'Draft report saved.'.($report->is_critical ? ' CRITICAL finding flagged — ordering doctor notified.' : ' Verify & release when ready.'));
    }

    public function verify(RadiologyStudy $study): RedirectResponse
    {
        $this->radiology->verify($study);

        return back()->with('success', "Report verified & released — {$study->study_number} for {$study->patient->full_name}. The doctor can now see the report and images.");
    }

    public function sendBack(Request $request, RadiologyStudy $study): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->radiology->sendBack($study, $data['reason']);

        return back()->with('success', 'Report sent back — the study returns to performed state for correction.');
    }

    public function cancel(RadiologyStudy $study): RedirectResponse
    {
        $this->radiology->cancel($study);

        return back()->with('success', "Study {$study->study_number} cancelled.");
    }

    /** Verified report — print view. */
    public function report(RadiologyStudy $study): View
    {
        $study = $this->loadVerifiedReport($study);

        return view('radiology.report', $this->reportData($study));
    }

    public function reportPdf(RadiologyStudy $study)
    {
        $study = $this->loadVerifiedReport($study);
        AuditLogger::log('radiology.report_pdf', $study, "Radiology report PDF generated: {$study->study_number} for {$study->patient->mr_number}");

        $pdf = Pdf::loadView('radiology.report-pdf', $this->reportData($study));

        return $pdf->download("radiology-report-{$study->study_number}-{$study->patient->mr_number}.pdf");
    }

    private function loadVerifiedReport(RadiologyStudy $study): RadiologyStudy
    {
        abort_unless($study->isVerified(), 403, 'No verified report yet — the report becomes available after Radiologist verification.');

        return $study->load(['patient', 'doctor.department', 'admission.ward', 'admission.bed', 'investigation', 'performer', 'images', 'report.reporter', 'report.verifier']);
    }

    private function reportData(RadiologyStudy $study): array
    {
        return [
            'study' => $study,
            'hospitalName' => Setting::get('hospital_name'),
            'hospitalAddress' => Setting::get('address'),
            'hospitalPhone' => Setting::get('phone'),
            'hospitalEmail' => Setting::get('email'),
            'logoUrl' => Setting::logoUrl(),
        ];
    }

    // ---------- Investigation catalog ----------

    public function investigations(Request $request): View
    {
        $investigations = RadiologyInvestigation::withCount('studies')
            ->search($request->input('q'))
            ->orderBy('modality')->orderBy('name')
            ->paginate(5)->withQueryString();

        if ($request->boolean('partial')) {
            return view('radiology._investigations', ['investigations' => $investigations]);
        }

        return view('radiology.investigations', ['investigations' => $investigations, 'q' => $request->input('q', '')]);
    }

    public function storeInvestigation(Request $request): RedirectResponse
    {
        $data = $this->validateInvestigation($request);

        $investigation = RadiologyInvestigation::create([
            'name' => $data['name'],
            'code' => strtoupper(trim($data['code'])),
            'modality' => $data['modality'],
            'price_paisa' => Money::toPaisa($data['price']),
            'preparation_instructions' => $data['preparation_instructions'] ?? null,
            'default_room' => $data['default_room'] ?? null,
            'duration_minutes' => $data['duration_minutes'] ?? 30,
            'is_active' => $request->boolean('is_active', true),
        ]);

        AuditLogger::log('radiology.investigation_created', $investigation, "Investigation added: {$investigation->name} ({$investigation->code}) — {$investigation->priceLabel()}");

        return back()->with('success', "Investigation {$investigation->name} added to the catalog.");
    }

    public function editInvestigation(RadiologyInvestigation $investigation): View
    {
        return view('radiology.investigation-edit', ['investigation' => $investigation]);
    }

    public function updateInvestigation(Request $request, RadiologyInvestigation $investigation): RedirectResponse
    {
        $data = $this->validateInvestigation($request, $investigation);

        $investigation->update([
            'name' => $data['name'],
            'code' => strtoupper(trim($data['code'])),
            'modality' => $data['modality'],
            'price_paisa' => Money::toPaisa($data['price']),
            'preparation_instructions' => $data['preparation_instructions'] ?? null,
            'default_room' => $data['default_room'] ?? null,
            'duration_minutes' => $data['duration_minutes'] ?? 30,
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('radiology.investigations')->with('success', "Investigation {$investigation->name} updated.");
    }

    public function destroyInvestigation(RadiologyInvestigation $investigation): RedirectResponse
    {
        if ($investigation->studies()->exists()) {
            $investigation->update(['is_active' => false]);

            return back()->with('success', "{$investigation->name} has studies on record, so it was deactivated instead of deleted.");
        }

        $investigation->delete();

        return back()->with('success', 'Investigation removed from the catalog.');
    }

    private function validateInvestigation(Request $request, ?RadiologyInvestigation $investigation = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'code' => ['required', 'string', 'max:30', Rule::unique('radiology_investigations', 'code')->ignore($investigation?->id)],
            'modality' => ['required', Rule::in(array_keys(RadiologyInvestigation::MODALITIES))],
            'price' => ['required', 'numeric', 'min:0'],
            'preparation_instructions' => ['nullable', 'string', 'max:2000'],
            'default_room' => ['nullable', 'string', 'max:50'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }
}
