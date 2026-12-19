<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\Bed;
use App\Models\Doctor;
use App\Models\EmergencyNote;
use App\Models\EmergencyVisit;
use App\Models\OpdVisit;
use App\Models\Patient;
use App\Models\Ward;
use App\Services\AdmissionService;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Emergency & Triage (Phase 3B): quick minimal registration, triage queue,
 * treatment notes and dispositions (Admit → IPD, Send to OPD, Discharge,
 * Transfer Out, Deceased). A patient is never blocked by the form: only a
 * name (or Unknown) + phone are truly required.
 */
class EmergencyController extends Controller
{
    public function __construct(private AdmissionService $admissions) {}

    /** Emergency board: quick registration (left) + triage queue (right). */
    public function index(Request $request): View
    {
        $queue = EmergencyVisit::active()
            ->with(['patient', 'erDoctor'])
            ->queueOrder()
            ->get();

        $recent = EmergencyVisit::whereNotIn('status', EmergencyVisit::ACTIVE_STATUSES)
            ->with(['patient', 'erDoctor', 'admission'])
            ->latest('arrived_at')->latest('id')
            ->limit(8)->get();

        $kpis = [
            'waiting' => EmergencyVisit::where('status', 'waiting')->count(),
            'in_treatment' => EmergencyVisit::where('status', 'in_treatment')->count(),
            'critical' => EmergencyVisit::active()->where('triage_level', 'critical')->count(),
            'today' => EmergencyVisit::whereDate('arrived_at', now()->toDateString())->count(),
        ];

        return view('emergency.index', [
            'queue' => $queue,
            'recent' => $recent,
            'kpis' => $kpis,
            'doctors' => Doctor::active()->with('department')->orderBy('name')->get(),
        ]);
    }

    /** Phone lookup for the quick form: suggest the existing patient (no duplicate). */
    public function lookupPhone(Request $request): JsonResponse
    {
        $patient = Patient::findByPhone($request->input('phone'));
        if (! $patient) {
            return response()->json(['found' => false]);
        }

        return response()->json([
            'found' => true,
            'patient' => [
                'id' => $patient->id,
                'name' => $patient->full_name,
                'mr_number' => $patient->mr_number,
                'phone' => $patient->phone,
                'age_label' => $patient->age_label,
                'allergies' => $patient->allergies,
            ],
        ]);
    }

    /** Quick minimal registration → creates/links the patient + ER visit. */
    public function store(Request $request): RedirectResponse
    {
        $unknown = $request->boolean('unknown_mode');

        $data = $request->validate([
            'full_name' => [Rule::requiredIf(! $unknown), 'nullable', 'string', 'max:150'],
            'phone' => [Rule::requiredIf(! $unknown), 'nullable', 'string', 'max:30'],
            'age_approx' => ['nullable', 'integer', 'min:0', 'max:130'],
            'gender' => ['nullable', Rule::in(array_keys(Patient::GENDERS))],
            'arrival_mode' => ['required', Rule::in(array_keys(EmergencyVisit::ARRIVAL_MODES))],
            'chief_complaint' => ['nullable', 'string', 'max:1000'],
            'triage_level' => ['required', Rule::in(array_keys(EmergencyVisit::TRIAGE))],
            'er_doctor_id' => ['nullable', 'exists:doctors,id'],
            'existing_patient_id' => ['nullable', 'exists:patients,id'],
            'bp_systolic' => ['nullable', 'integer', 'min:40', 'max:300'],
            'bp_diastolic' => ['nullable', 'integer', 'min:20', 'max:200'],
            'temperature_f' => ['nullable', 'numeric', 'min:90', 'max:110'],
            'pulse' => ['nullable', 'integer', 'min:20', 'max:250'],
            'spo2' => ['nullable', 'integer', 'min:50', 'max:100'],
            'respiratory_rate' => ['nullable', 'integer', 'min:4', 'max:60'],
        ]);

        $linked = false;
        if (! empty($data['existing_patient_id'])) {
            $patient = Patient::findOrFail($data['existing_patient_id']);
            $linked = true;
        } elseif (! $unknown && ($existing = Patient::findByPhone($data['phone'] ?? null))) {
            // Same phone = same patient: link the existing MR, never duplicate.
            $patient = $existing;
            $linked = true;
        } else {
            $patient = Patient::create([
                'full_name' => $unknown ? Patient::nextUnknownName() : trim($data['full_name']),
                'phone' => ($data['phone'] ?? null) ?: 'Not available',
                'gender' => $data['gender'] ?? 'other',
                'date_of_birth' => ! empty($data['age_approx']) ? now()->subYears((int) $data['age_approx'])->toDateString() : null,
                'is_unknown' => $unknown,
                'status' => 'active',
            ]);
        }

        $visit = EmergencyVisit::create([
            'patient_id' => $patient->id,
            'arrived_at' => now(),
            'arrival_mode' => $data['arrival_mode'],
            'chief_complaint' => $data['chief_complaint'] ?? null,
            'triage_level' => $data['triage_level'],
            'status' => 'waiting',
            'er_doctor_id' => $data['er_doctor_id'] ?? null,
            'age_approx' => $data['age_approx'] ?? null,
            'bp_systolic' => $data['bp_systolic'] ?? null,
            'bp_diastolic' => $data['bp_diastolic'] ?? null,
            'temperature_f' => $data['temperature_f'] ?? null,
            'pulse' => $data['pulse'] ?? null,
            'spo2' => $data['spo2'] ?? null,
            'respiratory_rate' => $data['respiratory_rate'] ?? null,
        ]);

        EmergencyNote::create([
            'emergency_visit_id' => $visit->id,
            'note_type' => 'triage',
            'note' => 'Triaged as '.$visit->triageLabel().'.'.($visit->chief_complaint ? ' Complaint: '.$visit->chief_complaint : ''),
        ]);

        AuditLogger::log('emergency.registered', $visit, "Emergency {$visit->visit_number} registered for {$patient->full_name} ({$patient->mr_number}) — {$visit->triageLabel()}");

        $message = $linked
            ? "Existing patient linked: {$patient->full_name} ({$patient->mr_number}). Emergency {$visit->visit_number} is in the queue."
            : "Emergency {$visit->visit_number} registered — {$patient->full_name} ({$patient->mr_number}) added to the {$visit->triageLabel()} queue.";

        return redirect()->route('emergency.show', $visit)->with('success', $message);
    }

    public function show(EmergencyVisit $visit): View
    {
        $visit->load(['patient', 'erDoctor.department', 'notes.recorder', 'admission.ward', 'admission.bed', 'opdVisit.doctor', 'creator']);

        return view('emergency.show', [
            'visit' => $visit,
            'doctors' => Doctor::active()->with('department')->orderBy('name')->get(),
            'wards' => Ward::where('is_active', true)->with(['beds' => fn ($q) => $q->available()->orderBy('bed_number')])->orderBy('name')->get(),
            'activeAdmission' => Admission::active()->where('patient_id', $visit->patient_id)->with(['ward', 'bed'])->first(),
        ]);
    }

    public function startTreatment(EmergencyVisit $visit): RedirectResponse
    {
        abort_unless($visit->status === 'waiting', 422, 'This visit is not waiting.');
        $visit->update(['status' => 'in_treatment']);
        EmergencyNote::create(['emergency_visit_id' => $visit->id, 'note_type' => 'treatment', 'note' => 'Treatment started.']);
        AuditLogger::log('emergency.treatment_started', $visit, "Emergency {$visit->visit_number} moved to In Treatment");

        return back()->with('success', "{$visit->visit_number} is now In Treatment.");
    }

    public function assignDoctor(Request $request, EmergencyVisit $visit): RedirectResponse
    {
        abort_unless($visit->isActive(), 422, 'This visit is already closed.');
        $data = $request->validate(['er_doctor_id' => ['nullable', 'exists:doctors,id']]);
        $visit->update(['er_doctor_id' => $data['er_doctor_id'] ?? null]);
        $doctor = $visit->erDoctor;
        AuditLogger::log('emergency.doctor_assigned', $visit, "Emergency {$visit->visit_number} ER doctor → ".($doctor?->name ?? 'unassigned'));

        return back()->with('success', $doctor ? "ER doctor assigned: {$doctor->name}." : 'ER doctor unassigned.');
    }

    public function addNote(Request $request, EmergencyVisit $visit): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:3000']]);
        EmergencyNote::create(['emergency_visit_id' => $visit->id, 'note_type' => 'treatment', 'note' => $data['note']]);
        AuditLogger::log('emergency.note_added', $visit, "Treatment note added on {$visit->visit_number}");

        return back()->with('success', 'Treatment note added.');
    }

    /** Disposition: Admit to IPD through the Phase 3A admission safety flow. */
    public function admit(Request $request, EmergencyVisit $visit): RedirectResponse
    {
        abort_unless($visit->isActive(), 422, 'This visit is already closed.');

        $data = $request->validate([
            'doctor_id' => ['required', 'exists:doctors,id'],
            'bed_id' => ['required', 'exists:beds,id'],
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'attendant_name' => ['nullable', 'string', 'max:150'],
            'attendant_phone' => ['nullable', 'string', 'max:30'],
            'disposition_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $doctor = Doctor::findOrFail($data['doctor_id']);
        $bed = Bed::with('ward')->findOrFail($data['bed_id']);

        $admission = $this->admissions->admit([
            'patient_id' => $visit->patient_id,
            'doctor_id' => $doctor->id,
            'department_id' => $doctor->department_id,
            'bed_id' => $bed->id,
            'emergency_visit_id' => $visit->id,
            'admitted_at' => now(),
            'admission_type' => 'emergency',
            'source' => 'emergency',
            'diagnosis' => ($data['diagnosis'] ?? null) ?: $visit->chief_complaint,
            'reason' => 'Admitted from Emergency '.$visit->visit_number,
            'attendant_name' => $data['attendant_name'] ?? null,
            'attendant_phone' => $data['attendant_phone'] ?? null,
            'status' => 'admitted',
        ]);

        $visit->update([
            'status' => 'admitted',
            'outcome' => 'admitted',
            'admission_id' => $admission->id,
            'disposition_notes' => $data['disposition_notes'] ?? null,
            'disposed_at' => now(),
        ]);
        EmergencyNote::create(['emergency_visit_id' => $visit->id, 'note_type' => 'disposition', 'note' => "Admitted to IPD — {$admission->ward->name} Bed {$admission->bed->bed_number} ({$admission->admission_number})."]);
        AuditLogger::log('emergency.admitted', $visit, "Emergency {$visit->visit_number} admitted to IPD as {$admission->admission_number}");

        return redirect()->route('admissions.show', $admission)
            ->with('success', "Admitted to {$admission->ward->name} Bed {$admission->bed->bed_number} — {$admission->admission_number}.");
    }

    /** Disposition: Send to OPD — creates today's OPD token (Phase 2B queue). */
    public function sendToOpd(Request $request, EmergencyVisit $visit): RedirectResponse
    {
        abort_unless($visit->isActive(), 422, 'This visit is already closed.');

        $data = $request->validate([
            'doctor_id' => ['required', 'exists:doctors,id'],
            'disposition_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $opdVisit = OpdVisit::createWithToken([
            'patient_id' => $visit->patient_id,
            'doctor_id' => $data['doctor_id'],
            'visit_date' => now()->toDateString(),
            'source' => 'emergency',
            'chief_complaint' => $visit->chief_complaint,
            'bp_systolic' => $visit->bp_systolic,
            'bp_diastolic' => $visit->bp_diastolic,
            'temperature' => $visit->temperature_f,
            'pulse' => $visit->pulse,
            'spo2' => $visit->spo2,
            'respiratory_rate' => $visit->respiratory_rate,
        ]);

        $visit->update([
            'status' => 'sent_to_opd',
            'outcome' => 'sent_to_opd',
            'opd_visit_id' => $opdVisit->id,
            'disposition_notes' => $data['disposition_notes'] ?? null,
            'disposed_at' => now(),
        ]);
        EmergencyNote::create(['emergency_visit_id' => $visit->id, 'note_type' => 'disposition', 'note' => "Sent to OPD — token {$opdVisit->token} with {$opdVisit->doctor->name}."]);
        AuditLogger::log('emergency.sent_to_opd', $visit, "Emergency {$visit->visit_number} sent to OPD, token {$opdVisit->token}");

        return redirect()->route('emergency.index')
            ->with('success', "Sent to OPD — token {$opdVisit->token} ({$opdVisit->doctor->name}).");
    }

    /** Disposition: Discharge / Transfer Out / Deceased (notes required for the record). */
    public function close(Request $request, EmergencyVisit $visit): RedirectResponse
    {
        abort_unless($visit->isActive(), 422, 'This visit is already closed.');

        $data = $request->validate([
            'outcome' => ['required', Rule::in(['discharged', 'transferred_out', 'deceased'])],
            'disposition_notes' => ['required', 'string', 'max:3000'],
        ]);

        $visit->update([
            'status' => $data['outcome'],
            'outcome' => $data['outcome'],
            'disposition_notes' => $data['disposition_notes'],
            'disposed_at' => now(),
        ]);
        EmergencyNote::create(['emergency_visit_id' => $visit->id, 'note_type' => 'disposition', 'note' => $visit->statusLabel().': '.$data['disposition_notes']]);
        AuditLogger::log('emergency.'.$data['outcome'], $visit, "Emergency {$visit->visit_number} closed as {$visit->statusLabel()}");

        return redirect()->route('emergency.index')
            ->with('success', "{$visit->visit_number} closed — {$visit->statusLabel()}.");
    }

    /** Unknown → full registration: complete the same patient record (MR kept). */
    public function convertForm(EmergencyVisit $visit): View
    {
        abort_unless($visit->patient->is_unknown, 422, 'This patient is already fully registered.');

        return view('emergency.convert', ['visit' => $visit->load('patient')]);
    }

    public function convert(Request $request, EmergencyVisit $visit): RedirectResponse
    {
        $patient = $visit->patient;
        abort_unless($patient->is_unknown, 422, 'This patient is already fully registered.');

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'cnic' => ['nullable', 'string', 'max:20'],
            'gender' => ['required', Rule::in(array_keys(Patient::GENDERS))],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'age_approx' => ['nullable', 'integer', 'min:0', 'max:130'],
            'blood_group' => ['nullable', Rule::in(Patient::BLOOD_GROUPS)],
            'address' => ['nullable', 'string', 'max:500'],
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
            'allergies' => ['nullable', 'string', 'max:1000'],
        ]);

        $dob = $data['date_of_birth'] ?? (! empty($data['age_approx']) ? now()->subYears((int) $data['age_approx'])->toDateString() : $patient->date_of_birth?->toDateString());

        $patient->update([
            'full_name' => trim($data['full_name']),
            'phone' => $data['phone'],
            'cnic' => $data['cnic'] ?? $patient->cnic,
            'gender' => $data['gender'],
            'date_of_birth' => $dob,
            'blood_group' => $data['blood_group'] ?? $patient->blood_group,
            'address' => $data['address'] ?? $patient->address,
            'emergency_contact_name' => $data['emergency_contact_name'] ?? $patient->emergency_contact_name,
            'emergency_contact_phone' => $data['emergency_contact_phone'] ?? $patient->emergency_contact_phone,
            'allergies' => $data['allergies'] ?? $patient->allergies,
            'is_unknown' => false,
        ]);

        EmergencyNote::create(['emergency_visit_id' => $visit->id, 'note_type' => 'treatment', 'note' => "Patient identified — full registration completed as {$patient->full_name} (MR {$patient->mr_number} kept)."]);
        AuditLogger::log('emergency.unknown_converted', $visit, "Unknown patient converted to {$patient->full_name} ({$patient->mr_number})");

        return redirect()->route('emergency.show', $visit)
            ->with('success', "Registration completed — {$patient->full_name} ({$patient->mr_number}). Emergency history stays linked.");
    }
}
