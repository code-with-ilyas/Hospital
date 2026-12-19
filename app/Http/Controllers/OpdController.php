<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\OpdVisit;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\Setting;
use App\Services\SlotService;
use App\Support\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OpdController extends Controller
{
    public function __construct(private SlotService $slots) {}

    /** Today's queue per doctor (waiting ordered by token). */
    public function index(Request $request): View
    {
        $date = $request->input('date', now()->toDateString());
        $doctorId = $request->input('doctor_id');

        // A linked doctor lands on their own queue by default.
        if (! $doctorId && auth()->user()->doctorProfile) {
            $doctorId = auth()->user()->doctorProfile->id;
        }

        $visits = OpdVisit::with(['patient', 'doctor', 'bill'])
            ->whereDate('visit_date', $date)
            ->when($doctorId, fn ($q) => $q->where('doctor_id', $doctorId))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderByRaw("CASE status WHEN 'in_consultation' THEN 0 WHEN 'waiting' THEN 1 ELSE 2 END")
            ->orderBy('doctor_id')->orderBy('token_number')
            ->get();

        $counts = [
            'waiting' => $visits->where('status', 'waiting')->count(),
            'in_consultation' => $visits->where('status', 'in_consultation')->count(),
            'completed' => $visits->where('status', 'completed')->count(),
        ];

        return view('opd.index', [
            'visits' => $visits,
            'counts' => $counts,
            'doctors' => Doctor::active()->with('department')->orderBy('name')->get(),
            'date' => $date,
            'doctorId' => $doctorId,
            'myDoctorId' => auth()->user()->doctorProfile?->id,
        ]);
    }

    /** Walk-in registration: existing patient, or quick-register a minimal new patient. */
    public function walkIn(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'doctor_id' => ['required', 'exists:doctors,id'],
            'patient_id' => ['nullable', 'exists:patients,id'],
            'quick_name' => ['nullable', 'string', 'max:150'],
            'quick_phone' => ['nullable', 'string', 'max:30'],
            'quick_gender' => ['nullable', 'in:male,female,other'],
            'chief_complaint' => ['nullable', 'string', 'max:500'],
        ]);

        $patient = null;
        if (! empty($data['patient_id'])) {
            $patient = Patient::findOrFail($data['patient_id']);
        } elseif (! empty($data['quick_name']) && ! empty($data['quick_phone'])) {
            $patient = Patient::create([
                'full_name' => $data['quick_name'],
                'phone' => $data['quick_phone'],
                'gender' => $data['quick_gender'] ?? 'male',
                'status' => 'active',
            ]);
            AuditLogger::log('patients.created', $patient, "Quick-registered at OPD walk-in: {$patient->mr_number}");
        } else {
            return back()->withInput()->withErrors(['patient_id' => 'Select a patient, or enter name + phone for a quick registration.']);
        }

        $visit = OpdVisit::createWithToken([
            'patient_id' => $patient->id,
            'doctor_id' => $data['doctor_id'],
            'visit_date' => now()->toDateString(),
            'source' => 'walk_in',
            'chief_complaint' => $data['chief_complaint'] ?? null,
        ]);

        AuditLogger::log('opd.walk_in', $visit, "Walk-in registered — token {$visit->token} for {$patient->full_name}");

        return redirect()->route('opd.index', ['doctor_id' => $data['doctor_id']])
            ->with('success', "Walk-in registered. Token {$visit->token} issued for {$patient->full_name} ({$patient->mr_number}).");
    }

    /** Call the next waiting patient for this visit's doctor into consultation. */
    public function callNext(OpdVisit $visit): RedirectResponse
    {
        $this->authorizeConsultation($visit, allowQueueStaff: true);
        abort_unless($visit->status === 'waiting', 422, 'Only waiting patients can be called in.');

        $visit->update(['status' => 'in_consultation', 'started_at' => $visit->started_at ?? now()]);
        AuditLogger::log('opd.called_in', $visit, "Token {$visit->token} called into consultation");

        return redirect()->route('opd.consultation', $visit)
            ->with('success', "Token {$visit->token} — {$visit->patient->full_name} is now in consultation.");
    }

    public function consultation(OpdVisit $visit): View
    {
        $this->authorizeConsultation($visit, allowQueueStaff: true);
        $visit->load(['patient', 'doctor.department', 'appointment', 'prescription.items', 'requests', 'bill']);

        $history = OpdVisit::with(['doctor', 'prescription'])
            ->where('patient_id', $visit->patient_id)
            ->where('status', 'completed')
            ->whereKeyNot($visit->id)
            ->latest('visit_date')->limit(5)->get();

        // Phase 4A: verified lab results for this patient (unverified ones
        // never reach the doctor) + catalog names for the form datalists.
        $verifiedLabItems = \Illuminate\Support\Facades\Schema::hasTable('lab_order_items')
            ? app(\App\Services\LabService::class)->verifiedItemsForPatient($visit->patient, 5)
            : collect();
        $medicineNames = \Illuminate\Support\Facades\Schema::hasTable('medicines')
            ? \App\Models\Medicine::active()->orderBy('name')->get()->map(fn ($m) => $m->generic_name ? $m->generic_name.' '.$m->strength : $m->name)->unique()->values()
            : collect();
        $labTestNames = \Illuminate\Support\Facades\Schema::hasTable('lab_tests')
            ? \App\Models\LabTest::active()->orderBy('name')->pluck('name')
            : collect();

        // Phase 4B: verified radiology reports + catalog names (unverified
        // studies never reach the doctor).
        $verifiedRadStudies = \Illuminate\Support\Facades\Schema::hasTable('radiology_studies')
            ? app(\App\Services\RadiologyService::class)->verifiedStudiesForPatient($visit->patient, 5)
            : collect();
        $radInvestigationNames = \Illuminate\Support\Facades\Schema::hasTable('radiology_investigations')
            ? \App\Models\RadiologyInvestigation::active()->orderBy('name')->pluck('name')
            : collect();

        return view('opd.consultation', [
            'visit' => $visit,
            'history' => $history,
            'canConsult' => $this->canConsult($visit),
            'verifiedLabItems' => $verifiedLabItems,
            'medicineNames' => $medicineNames,
            'labTestNames' => $labTestNames,
            'verifiedRadStudies' => $verifiedRadStudies,
            'radInvestigationNames' => $radInvestigationNames,
        ]);
    }

    /** Vitals — doctor or nurse (opd.update). */
    public function saveVitals(Request $request, OpdVisit $visit): RedirectResponse
    {
        $this->authorizeConsultation($visit, allowQueueStaff: true);

        $data = $request->validate([
            'bp_systolic' => ['nullable', 'integer', 'min:40', 'max:300'],
            'bp_diastolic' => ['nullable', 'integer', 'min:20', 'max:200'],
            'temperature' => ['nullable', 'numeric', 'min:90', 'max:115'],
            'pulse' => ['nullable', 'integer', 'min:20', 'max:250'],
            'weight' => ['nullable', 'numeric', 'min:0.5', 'max:500'],
            'height' => ['nullable', 'numeric', 'min:20', 'max:300'],
            'spo2' => ['nullable', 'integer', 'min:50', 'max:100'],
            'respiratory_rate' => ['nullable', 'integer', 'min:4', 'max:80'],
            'chief_complaint' => ['nullable', 'string', 'max:1000'],
        ]);

        $visit->update($data);
        AuditLogger::log('opd.vitals', $visit, "Vitals recorded for token {$visit->token}");

        return back()->with('success', 'Vitals saved.');
    }

    /**
     * Save the consultation: symptoms, diagnosis, notes, prescription rows,
     * lab/radiology requests and an optional follow-up appointment.
     */
    public function saveConsultation(Request $request, OpdVisit $visit): RedirectResponse
    {
        $this->authorizeConsultation($visit);
        abort_unless(in_array($visit->status, ['waiting', 'in_consultation'], true), 422, 'This visit is already completed.');

        $data = $request->validate([
            'symptoms' => ['nullable', 'string', 'max:2000'],
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'clinical_notes' => ['nullable', 'string', 'max:5000'],
            'follow_up_date' => ['nullable', 'date', 'after:today'],
            'medicines' => ['nullable', 'array', 'max:20'],
            'medicines.*.medicine_name' => ['nullable', 'string', 'max:200'],
            'medicines.*.dosage' => ['nullable', 'string', 'max:100'],
            'medicines.*.frequency' => ['nullable', 'string', 'max:100'],
            'medicines.*.duration_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'medicines.*.instructions' => ['nullable', 'string', 'max:500'],
            'medicines.*.quantity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'requests' => ['nullable', 'array', 'max:10'],
            'requests.*.type' => ['nullable', 'in:lab,radiology'],
            'requests.*.test_name' => ['nullable', 'string', 'max:200'],
            'requests.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $followUpMessage = null;

        DB::transaction(function () use ($data, $visit, &$followUpMessage) {
            if ($visit->status === 'waiting') {
                $visit->started_at = $visit->started_at ?? now();
                $visit->status = 'in_consultation';
            }
            $visit->fill([
                'symptoms' => $data['symptoms'] ?? $visit->symptoms,
                'diagnosis' => $data['diagnosis'] ?? $visit->diagnosis,
                'clinical_notes' => $data['clinical_notes'] ?? $visit->clinical_notes,
                'follow_up_date' => $data['follow_up_date'] ?? $visit->follow_up_date,
            ])->save();

            $medicines = collect($data['medicines'] ?? [])
                ->filter(fn ($m) => ! empty(trim($m['medicine_name'] ?? '')))
                ->values();

            if ($medicines->isNotEmpty()) {
                $prescription = Prescription::create([
                    'opd_visit_id' => $visit->id,
                    'patient_id' => $visit->patient_id,
                    'doctor_id' => $visit->doctor_id,
                    'created_by' => auth()->id(),
                ]);
                foreach ($medicines as $i => $m) {
                    // Phase 4A: link the row to the pharmacy catalog when the
                    // name matches, so it lands in the dispensing queue ready.
                    $catalogMedicine = \Illuminate\Support\Facades\Schema::hasTable('medicines')
                        ? \App\Models\Medicine::matchByName(trim($m['medicine_name']))
                        : null;
                    $prescription->items()->create([
                        'medicine_name' => trim($m['medicine_name']),
                        'medicine_id' => $catalogMedicine?->id,
                        'quantity' => $m['quantity'] ?? null,
                        'dosage' => $m['dosage'] ?? null,
                        'frequency' => $m['frequency'] ?? null,
                        'duration_days' => $m['duration_days'] ?? null,
                        'instructions' => $m['instructions'] ?? null,
                        'sort_order' => $i,
                    ]);
                }
            }

            foreach (collect($data['requests'] ?? [])->filter(fn ($r) => ! empty(trim($r['test_name'] ?? ''))) as $r) {
                $opdRequest = $visit->requests()->create([
                    'type' => $r['type'] ?? 'lab',
                    'test_name' => trim($r['test_name']),
                    'notes' => $r['notes'] ?? null,
                    'status' => 'pending',
                    'created_by' => auth()->id(),
                ]);

                // Phase 4B: a radiology request that matches the
                // investigation catalog becomes a real study immediately;
                // unmatched names stay pending in the radiology inbox.
                if (($r['type'] ?? 'lab') === 'radiology' && \Illuminate\Support\Facades\Schema::hasTable('radiology_studies')) {
                    $investigation = \App\Models\RadiologyInvestigation::matchByName(trim($r['test_name']));
                    if ($investigation) {
                        app(\App\Services\RadiologyService::class)->createStudy(
                            patient: $visit->patient,
                            investigation: $investigation,
                            doctor: $visit->doctor,
                            source: 'opd',
                            opdVisitId: $visit->id,
                            clinicalIndication: $r['notes'] ?? null,
                            opdRequest: $opdRequest,
                        );
                    }
                }

                // Phase 4A: a lab request that matches the test catalog
                // becomes a real lab order immediately; unmatched names stay
                // pending in the lab inbox for manual conversion.
                if (($r['type'] ?? 'lab') === 'lab' && \Illuminate\Support\Facades\Schema::hasTable('lab_orders')) {
                    $labTest = \App\Models\LabTest::matchByName(trim($r['test_name']));
                    if ($labTest) {
                        app(\App\Services\LabService::class)->createOrder(
                            patient: $visit->patient,
                            testIds: [$labTest->id],
                            doctor: $visit->doctor,
                            source: 'opd',
                            opdVisitId: $visit->id,
                            notes: $r['notes'] ?? null,
                            opdRequest: $opdRequest,
                        );
                    }
                }
            }

            if (! empty($data['follow_up_date'])) {
                $slot = $this->slots->firstAvailable($visit->doctor, $data['follow_up_date']);
                if ($slot) {
                    $appointment = Appointment::create([
                        'patient_id' => $visit->patient_id,
                        'doctor_id' => $visit->doctor_id,
                        'department_id' => $visit->doctor->department_id,
                        'date' => $slot['date'],
                        'slot_start' => $slot['start'],
                        'slot_end' => $slot['end'],
                        'type' => 'follow_up',
                        'fee' => $visit->doctor->consultation_fee,
                        'status' => 'scheduled',
                        'notes' => 'Follow-up from OPD visit '.$visit->token,
                    ]);
                    $followUpMessage = "Follow-up booked for {$appointment->date->format('d-m-Y')} at {$appointment->slotLabel()}.";
                } else {
                    $followUpMessage = 'Follow-up date saved, but no free slot was found in the next 30 days — please book manually.';
                }
            }
        });

        AuditLogger::log('opd.consultation_saved', $visit, "Consultation saved for token {$visit->token}");

        return back()->with('success', 'Consultation saved.'.($followUpMessage ? ' '.$followUpMessage : ''));
    }

    /** Complete the visit → appointment completed + OPD bill auto-created. */
    public function complete(OpdVisit $visit): RedirectResponse
    {
        $this->authorizeConsultation($visit);
        abort_unless(in_array($visit->status, ['waiting', 'in_consultation'], true), 422, 'This visit is already completed.');

        DB::transaction(function () use ($visit) {
            $visit->update([
                'status' => 'completed',
                'started_at' => $visit->started_at ?? now(),
                'completed_at' => now(),
            ]);
            $visit->appointment?->update(['status' => 'completed']);
            $visit->ensureBill();
        });

        AuditLogger::log('opd.completed', $visit, "Visit completed — token {$visit->token}, bill generated");

        return redirect()->route('opd.index', ['doctor_id' => $visit->doctor_id])
            ->with('success', "Visit completed for {$visit->patient->full_name}. Bill of Rs ".number_format($visit->bill->total)." generated — collect payment from the queue.");
    }

    public function cancelVisit(OpdVisit $visit): RedirectResponse
    {
        $this->authorizeConsultation($visit, allowQueueStaff: true);
        abort_unless(in_array($visit->status, ['waiting', 'in_consultation'], true), 422, 'Only active visits can be cancelled.');

        $visit->update(['status' => 'cancelled']);
        AuditLogger::log('opd.cancelled', $visit, "Visit cancelled — token {$visit->token}");

        return back()->with('success', 'Visit cancelled.');
    }

    public function prescriptionPrint(OpdVisit $visit): View
    {
        $visit->load(['patient', 'doctor.department', 'prescription.items']);
        abort_unless($visit->prescription, 404, 'No prescription for this visit yet.');

        return view('opd.prescription-print', [
            'visit' => $visit,
            'hospitalName' => Setting::get('hospital_name'),
            'hospitalAddress' => Setting::get('address'),
            'hospitalPhone' => Setting::get('phone'),
        ]);
    }

    public function prescriptionPdf(OpdVisit $visit)
    {
        $visit->load(['patient', 'doctor.department', 'prescription.items']);
        abort_unless($visit->prescription, 404, 'No prescription for this visit yet.');
        AuditLogger::log('opd.prescription_pdf', $visit, "Prescription PDF generated for {$visit->patient->mr_number}");

        $pdf = Pdf::loadView('opd.prescription-pdf', [
            'visit' => $visit,
            'hospitalName' => Setting::get('hospital_name'),
            'hospitalAddress' => Setting::get('address'),
            'hospitalPhone' => Setting::get('phone'),
        ])->setPaper('a4');

        return $pdf->download("prescription-{$visit->patient->mr_number}-{$visit->visit_date->format('Ymd')}.pdf");
    }

    /** Collect OPD payment (cashier/receptionist per billing/opd permissions). */
    public function collectPayment(Request $request, OpdVisit $visit): RedirectResponse
    {
        $bill = $visit->ensureBill();

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_method' => ['required', 'in:cash,card,bank'],
            'discount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $bill->discount = $data['discount'] ?? $bill->discount;
        $bill->paid = (float) $bill->paid + (float) $data['amount'];
        $bill->payment_method = $data['payment_method'];
        $bill->collected_by = auth()->id();
        $bill->paid_at = now();
        $bill->recalculateStatus();
        $bill->save();

        AuditLogger::log('opd.payment', $visit, 'OPD payment Rs '.number_format($data['amount'])." collected ({$data['payment_method']}) — bill {$bill->status}");

        return back()->with('success', 'Payment collected. Bill is now '.strtoupper($bill->status).'. Balance: Rs '.number_format($bill->balance()).'.');
    }

    public function receipt(OpdVisit $visit): View
    {
        $visit->load(['patient', 'doctor.department', 'bill.collector']);
        abort_unless($visit->bill, 404, 'No bill for this visit yet.');

        return view('opd.receipt', [
            'visit' => $visit,
            'hospitalName' => Setting::get('hospital_name'),
            'hospitalAddress' => Setting::get('address'),
            'hospitalPhone' => Setting::get('phone'),
            'receiptFooter' => Setting::get('receipt_footer'),
        ]);
    }

    /**
     * Doctor scoping: a linked Doctor/Consultant may only consult their OWN
     * queue. Admins bypass. Queue staff (nurse/reception) may view + vitals
     * when $allowQueueStaff is true.
     */
    private function authorizeConsultation(OpdVisit $visit, bool $allowQueueStaff = false): void
    {
        $user = auth()->user();

        if ($user->hasAnyRole(['Super Admin', 'Hospital Administrator', 'Medical Director'])) {
            return;
        }

        $profile = $user->doctorProfile;
        if ($profile) {
            abort_unless($profile->id === $visit->doctor_id, 403, 'You can only open consultations from your own queue.');

            return;
        }

        if ($allowQueueStaff && $user->can('opd.update')) {
            return; // nurse vitals / reception queue handling
        }

        abort(403, 'You do not have access to this consultation.');
    }

    private function canConsult(OpdVisit $visit): bool
    {
        $user = auth()->user();
        if ($user->hasAnyRole(['Super Admin', 'Hospital Administrator', 'Medical Director'])) {
            return true;
        }

        return $user->doctorProfile?->id === $visit->doctor_id;
    }
}
