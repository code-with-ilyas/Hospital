<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Admission;
use App\Models\Appointment;
use App\Models\BillingInvoice;
use App\Models\BillingPayment;
use App\Models\Doctor;
use App\Models\LabOrder;
use App\Models\NotificationMessage;
use App\Models\OpdVisit;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\RadiologyStudy;
use App\Models\Setting;
use App\Services\NotificationService;
use App\Services\PortalOtpService;
use App\Services\SlotService;
use App\Support\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Patient Portal pages (Phase 6B) — IDOR-proof by construction:
 * every query is scoped by the authenticated portal patient_id, and
 * every record route re-verifies ownership (404 on mismatch). The
 * portal can view, download, book and cancel — never edit or delete
 * clinical/financial records. Unverified lab/radiology reports appear
 * only as "Not Yet Visible" (test name + date, never values/findings).
 */
class PortalController extends Controller
{
    public function __construct(
        private SlotService $slots,
        private PortalOtpService $otp,
        private NotificationService $notifications,
    ) {}

    private function patient(Request $request): Patient
    {
        return $request->attributes->get('portal_patient');
    }

    /** Ownership gate: another patient's record is a 404, never data. */
    private function own(Model $record, Patient $patient): void
    {
        abort_unless((int) $record->patient_id === (int) $patient->id, 404);
    }

    /* ------------------------------------------------------------------ */
    /* Dashboard + profile                                                 */
    /* ------------------------------------------------------------------ */

    public function dashboard(Request $request): View
    {
        $patient = $this->patient($request);

        $nextAppointment = Appointment::where('patient_id', $patient->id)
            ->active()->whereDate('date', '>=', now()->toDateString())
            ->with(['doctor.department'])->orderBy('date')->orderBy('slot_start')->first();

        $labReady = LabOrder::where('patient_id', $patient->id)
            ->whereHas('items', fn ($q) => $q->where('status', 'verified'))->count();
        $radReady = RadiologyStudy::where('patient_id', $patient->id)->where('status', 'verified')->count();

        $balanceDue = BillingInvoice::where('patient_id', $patient->id)
            ->whereIn('status', ['unpaid', 'partial'])->get()
            ->sum(fn (BillingInvoice $i) => $i->balancePaisa());

        $activePrescription = Prescription::where('patient_id', $patient->id)
            ->with(['doctor', 'items', 'visit'])->latest('id')->first();

        $recentReports = $this->reportRows($patient, 5);

        return view('portal.dashboard', compact(
            'patient', 'nextAppointment', 'labReady', 'radReady', 'balanceDue', 'activePrescription', 'recentReports'
        ));
    }

    public function profile(Request $request): View
    {
        return view('portal.profile', ['patient' => $this->patient($request)]);
    }

    /** Phone update, step 1: OTP to the NEW number. */
    public function requestPhoneOtp(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'new_phone' => ['required', 'string', 'max:20'],
        ]);

        $patient = $this->patient($request);
        $this->otp->requestPhoneUpdateOtp($patient, $data['new_phone']);

        return back()->with('success', 'A 6-digit code has been sent to the new number. Enter it below to confirm the change. The code is valid for 5 minutes.');
    }

    /** Phone update, step 2: verify OTP, then change the number. */
    public function verifyPhoneOtp(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $patient = $this->patient($request);
        if (! $this->otp->verifyPhoneUpdateOtp($patient, $data['code'])) {
            return back()->withErrors(['code' => 'That code is not valid (wrong, expired, already used, or locked). Please request a new code.']);
        }

        return back()->with('success', 'Your phone number has been updated.');
    }

    /* ------------------------------------------------------------------ */
    /* Appointments                                                        */
    /* ------------------------------------------------------------------ */

    public function appointments(Request $request): View
    {
        $patient = $this->patient($request);

        $appointments = Appointment::where('patient_id', $patient->id)
            ->with(['doctor.department'])
            ->when($request->filled('q'), fn ($q) => $q->whereHas('doctor', fn ($d) => $d->where('name', 'like', '%'.$request->q.'%')))
            ->orderByDesc('date')->orderByDesc('slot_start')
            ->paginate(5)->withQueryString();

        return view('portal.appointments', compact('patient', 'appointments'));
    }

    public function book(Request $request): View
    {
        $patient = $this->patient($request);
        $doctors = Doctor::active()->with('department')->orderBy('name')->get();

        return view('portal.book', compact('patient', 'doctors'));
    }

    /** JSON slot grid for the portal booking form (existing slot logic). */
    public function slots(Request $request): JsonResponse
    {
        $data = $request->validate([
            'doctor_id' => ['required', 'exists:doctors,id'],
            'date' => ['required', 'date'],
        ]);

        $doctor = Doctor::findOrFail($data['doctor_id']);

        return response()->json(['slots' => $this->slots->slotsFor($doctor, $data['date'])]);
    }

    public function storeAppointment(Request $request): RedirectResponse
    {
        $patient = $this->patient($request);

        $data = $request->validate([
            'doctor_id' => ['required', 'exists:doctors,id'],
            'date' => ['required', 'date', 'after_or_equal:today'],
            'slot_start' => ['required', 'date_format:H:i'],
            'type' => ['nullable', 'in:consultation,follow_up,procedure,review'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $doctor = Doctor::findOrFail($data['doctor_id']);

        if (! $this->slots->isSlotAvailable($doctor, $data['date'], $data['slot_start'])) {
            return back()->withInput()->withErrors([
                'slot_start' => 'This slot is no longer available. Please pick another slot.',
            ]);
        }

        $slot = collect($this->slots->slotsFor($doctor, $data['date']))->firstWhere('start', $data['slot_start']);

        try {
            $appointment = Appointment::create([
                'patient_id' => $patient->id, // always the portal patient — never from input
                'doctor_id' => $doctor->id,
                'department_id' => $doctor->department_id,
                'date' => $data['date'],
                'slot_start' => $data['slot_start'],
                'slot_end' => $slot['end'] ?? Carbon::parse($data['slot_start'])->addMinutes(15)->format('H:i'),
                'type' => $data['type'] ?? 'consultation',
                'fee' => $doctor->consultation_fee ?? 0,
                'status' => 'scheduled',
                'notes' => $data['notes'] ?? null,
                'created_by' => null,
            ]);
        } catch (QueryException) {
            return back()->withInput()->withErrors([
                'slot_start' => 'This slot was just booked by someone else. Please pick another slot.',
            ]);
        }

        AuditLogger::log('portal.appointment_booked', $appointment,
            "Portal booking: {$patient->full_name} ({$patient->mr_number}) with {$doctor->name} on {$data['date']} {$data['slot_start']}");

        $this->notifications->safe(fn (NotificationService $n) => $n->appointmentBooked($appointment));

        return redirect()->route('portal.appointments')
            ->with('success', "Appointment booked with {$doctor->name} on ".Carbon::parse($data['date'])->format('d-m-Y')." at {$appointment->slotLabel()}.");
    }

    public function cancelAppointment(Request $request, Appointment $appointment): RedirectResponse
    {
        $patient = $this->patient($request);
        $this->own($appointment, $patient);

        abort_unless($appointment->isActive() && $appointment->date->gte(now()->startOfDay()), 422,
            'Only your own upcoming appointments can be cancelled.');

        $appointment->update([
            'status' => 'cancelled',
            'cancelled_reason' => 'Cancelled by patient from portal',
        ]);

        AuditLogger::log('portal.appointment_cancelled', $appointment,
            "Portal cancellation: {$patient->full_name} ({$patient->mr_number}) cancelled appointment on {$appointment->date->format('d-m-Y')}");

        return back()->with('success', 'Your appointment has been cancelled. The slot is now free.');
    }

    /* ------------------------------------------------------------------ */
    /* OPD visits + prescriptions                                          */
    /* ------------------------------------------------------------------ */

    public function visits(Request $request): View
    {
        $patient = $this->patient($request);

        $visits = OpdVisit::where('patient_id', $patient->id)
            ->with(['doctor.department', 'prescription.items'])
            ->when($request->filled('q'), fn ($q) => $q->whereHas('doctor', fn ($d) => $d->where('name', 'like', '%'.$request->q.'%')))
            ->latest('visit_date')->latest('id')
            ->paginate(5)->withQueryString();

        return view('portal.visits', compact('patient', 'visits'));
    }

    public function prescription(Request $request, Prescription $prescription): View
    {
        $patient = $this->patient($request);
        $this->own($prescription, $patient);

        $prescription->load(['doctor.department', 'items', 'visit']);
        AuditLogger::log('portal.prescription_viewed', $prescription,
            "Portal prescription viewed: {$patient->mr_number}");

        return view('portal.prescription', compact('patient', 'prescription'));
    }

    public function prescriptionPdf(Request $request, Prescription $prescription)
    {
        $patient = $this->patient($request);
        $this->own($prescription, $patient);

        $visit = $prescription->visit()->with(['patient', 'doctor.department', 'prescription.items'])->first();
        abort_unless($visit, 404);

        AuditLogger::log('portal.prescription_downloaded', $prescription,
            "Portal prescription PDF downloaded: {$patient->mr_number}");

        $pdf = Pdf::loadView('opd.prescription-pdf', [
            'visit' => $visit,
            'hospitalName' => Setting::get('hospital_name'),
            'hospitalAddress' => Setting::get('address'),
            'hospitalPhone' => Setting::get('phone'),
        ])->setPaper('a4');

        return $pdf->download("prescription-{$patient->mr_number}-{$visit->visit_date->format('Ymd')}.pdf");
    }

    /* ------------------------------------------------------------------ */
    /* Reports (verified-only downloads; unverified = Not Yet Visible)     */
    /* ------------------------------------------------------------------ */

    public function reports(Request $request): View
    {
        $patient = $this->patient($request);

        return view('portal.reports', [
            'patient' => $patient,
            'reports' => $this->reportRows($patient, 5, $request->input('q')),
        ]);
    }

    /**
     * Unified report rows for the portal. Unverified rows carry ONLY the
     * test name + date — results/findings are never loaded for them.
     */
    private function reportRows(Patient $patient, int $perPage, ?string $q = null)
    {
        $labItems = \App\Models\LabOrderItem::whereHas('order', fn ($o) => $o->where('patient_id', $patient->id))
            ->with(['test', 'order'])
            ->when($q, fn ($query) => $query->whereHas('test', fn ($t) => $t->where('name', 'like', "%{$q}%")))
            ->latest('id')->get()
            ->map(fn ($item) => [
                'kind' => 'lab',
                'id' => $item->lab_order_id,
                'name' => $item->test?->name ?? 'Lab Test',
                'date' => $item->order?->ordered_at ?? $item->created_at,
                'verified' => $item->isVerified(),
                'number' => $item->order?->order_number,
            ]);

        $radStudies = RadiologyStudy::where('patient_id', $patient->id)
            ->with('investigation')
            ->when($q, fn ($query) => $query->whereHas('investigation', fn ($i) => $i->where('name', 'like', "%{$q}%")))
            ->latest('id')->get()
            ->map(fn ($study) => [
                'kind' => 'radiology',
                'id' => $study->id,
                'name' => $study->investigation?->name ?? 'Radiology Study',
                'date' => $study->performed_at ?? $study->created_at,
                'verified' => $study->isVerified(),
                'number' => $study->study_number,
            ]);

        $rows = $labItems->concat($radStudies)->sortByDesc('date')->values();

        // Manual pagination (5/page) over the merged list.
        $page = max(1, (int) request('page', 1));

        return new \Illuminate\Pagination\LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    public function labReportPdf(Request $request, LabOrder $order)
    {
        $patient = $this->patient($request);
        $this->own($order, $patient);

        $order->load(['patient', 'doctor.department', 'admission.ward', 'admission.bed',
            'items' => fn ($q) => $q->where('status', 'verified')->with(['test', 'results', 'collector', 'enteredBy', 'verifier'])]);

        abort_if($order->items->isEmpty(), 403, 'This report is not verified yet — it becomes available after Pathologist verification.');

        AuditLogger::log('portal.lab_report_downloaded', $order,
            "Portal lab report downloaded: {$order->order_number} by {$patient->mr_number}");

        $pdf = Pdf::loadView('lab.report-pdf', [
            'order' => $order,
            'hospitalName' => Setting::get('hospital_name'),
            'hospitalAddress' => Setting::get('address'),
            'hospitalPhone' => Setting::get('phone'),
            'hospitalEmail' => Setting::get('email'),
            'logoUrl' => Setting::logoUrl(),
        ]);

        return $pdf->download("lab-report-{$order->order_number}-{$patient->mr_number}.pdf");
    }

    public function radiologyReportPdf(Request $request, RadiologyStudy $study)
    {
        $patient = $this->patient($request);
        $this->own($study, $patient);

        abort_unless($study->isVerified(), 403, 'This report is not verified yet — it becomes available after Radiologist verification.');

        $study->load(['patient', 'doctor.department', 'admission.ward', 'admission.bed', 'investigation', 'performer', 'images', 'report.reporter', 'report.verifier']);

        AuditLogger::log('portal.radiology_report_downloaded', $study,
            "Portal radiology report downloaded: {$study->study_number} by {$patient->mr_number}");

        $pdf = Pdf::loadView('radiology.report-pdf', [
            'study' => $study,
            'hospitalName' => Setting::get('hospital_name'),
            'hospitalAddress' => Setting::get('address'),
            'hospitalPhone' => Setting::get('phone'),
            'hospitalEmail' => Setting::get('email'),
            'logoUrl' => Setting::logoUrl(),
        ]);

        return $pdf->download("radiology-report-{$study->study_number}-{$patient->mr_number}.pdf");
    }

    /* ------------------------------------------------------------------ */
    /* Discharge summaries                                                 */
    /* ------------------------------------------------------------------ */

    public function discharges(Request $request): View
    {
        $patient = $this->patient($request);

        $admissions = Admission::where('patient_id', $patient->id)
            ->whereNotNull('discharge_summary')
            ->with(['doctor', 'ward', 'bed'])
            ->latest('discharged_at')->latest('id')
            ->paginate(5)->withQueryString();

        return view('portal.discharges', compact('patient', 'admissions'));
    }

    public function discharge(Request $request, Admission $admission): View
    {
        $patient = $this->patient($request);
        $this->own($admission, $patient);
        abort_unless($admission->discharge_summary, 404);

        $admission->load(['patient', 'doctor.department', 'department', 'ward', 'bed']);
        AuditLogger::log('portal.discharge_viewed', $admission,
            "Portal discharge summary viewed: {$admission->admission_number} by {$patient->mr_number}");

        return view('portal.discharge', compact('patient', 'admission'));
    }

    public function dischargePdf(Request $request, Admission $admission)
    {
        $patient = $this->patient($request);
        $this->own($admission, $patient);
        abort_unless($admission->discharge_summary, 404);

        $admission->load(['patient', 'doctor.department', 'department', 'ward', 'bed',
            'bedTransfers.fromBed', 'bedTransfers.toBed', 'bedTransfers.fromWard', 'bedTransfers.toWard',
            'bedTransfers.transferredBy', 'dischargedBy']);
        AuditLogger::log('portal.discharge_downloaded', $admission,
            "Portal discharge summary downloaded: {$admission->admission_number} by {$patient->mr_number}");

        $pdf = Pdf::loadView('admissions.summary-pdf', [
            'admission' => $admission,
            'billingDuePaisa' => app(\App\Services\BillingService::class)->admissionDuePaisa($admission),
            'billingInvoices' => BillingInvoice::where('admission_id', $admission->id)
                ->where('status', '!=', 'void')->orderBy('id')->get(),
            'hospitalName' => Setting::get('hospital_name'),
            'hospitalAddress' => Setting::get('address'),
            'hospitalPhone' => Setting::get('phone'),
        ])->setPaper('a4');

        return $pdf->download('discharge-summary-'.$admission->admission_number.'.pdf');
    }

    /* ------------------------------------------------------------------ */
    /* Bills                                                               */
    /* ------------------------------------------------------------------ */

    public function bills(Request $request): View
    {
        $patient = $this->patient($request);

        $invoices = BillingInvoice::where('patient_id', $patient->id)
            ->where('status', '!=', 'void')
            ->when($request->filled('q'), fn ($q) => $q->where('invoice_number', 'like', '%'.$request->q.'%'))
            ->latest('invoice_date')->latest('id')
            ->paginate(5)->withQueryString();

        $balanceDue = BillingInvoice::where('patient_id', $patient->id)
            ->whereIn('status', ['unpaid', 'partial'])->get()
            ->sum(fn (BillingInvoice $i) => $i->balancePaisa());

        return view('portal.bills', compact('patient', 'invoices', 'balanceDue'));
    }

    public function bill(Request $request, BillingInvoice $invoice): View
    {
        $patient = $this->patient($request);
        $this->own($invoice, $patient);
        abort_if($invoice->status === 'void', 404);

        $invoice->load(['charges', 'payments', 'doctor']);
        AuditLogger::log('portal.bill_viewed', $invoice,
            "Portal bill viewed: {$invoice->invoice_number} by {$patient->mr_number}");

        return view('portal.bill', compact('patient', 'invoice'));
    }

    public function receipt(Request $request, BillingPayment $payment): View
    {
        $patient = $this->patient($request);
        $payment->load('invoice');
        abort_unless($payment->invoice && (int) $payment->invoice->patient_id === (int) $patient->id, 404);

        $payment->load(['invoice.patient', 'invoice.doctor', 'receiver']);
        AuditLogger::log('portal.receipt_viewed', $payment,
            "Portal receipt viewed: {$payment->receipt_number} by {$patient->mr_number}");

        return view('billing.receipt', [
            'payment' => $payment,
            'invoice' => $payment->invoice,
            'hospitalName' => Setting::get('hospital_name'),
            'hospitalAddress' => Setting::get('address'),
            'hospitalPhone' => Setting::get('phone'),
            'footer' => Setting::get('receipt_footer'),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Portal notifications                                                */
    /* ------------------------------------------------------------------ */

    public function notifications(Request $request): View
    {
        $patient = $this->patient($request);

        // The patient's own messages — OTP codes are never shown here.
        $messages = NotificationMessage::where('patient_id', $patient->id)
            ->where('template_key', '!=', 'portal_otp')
            ->latest('id')
            ->paginate(5)->withQueryString();

        return view('portal.notifications', compact('patient', 'messages'));
    }
}
