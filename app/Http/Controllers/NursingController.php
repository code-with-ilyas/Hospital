<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\Doctor;
use App\Models\DoctorOrder;
use App\Models\IntakeOutputRecord;
use App\Models\MedicationAdministration;
use App\Models\NursingNote;
use App\Models\NursingVital;
use App\Models\ProgressNote;
use App\Models\ShiftHandover;
use App\Models\Ward;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Nursing + doctor IPD care (Phase 3B): vitals, notes, MAR, intake/output,
 * rounds, orders and shift handovers. Vitals readings are immutable — no
 * update/delete routes exist; a correction is a new reading.
 */
class NursingController extends Controller
{
    /** Nurse ward view: admitted patients by ward + vitals-overdue badges. */
    public function ward(Request $request): View
    {
        $wards = Ward::where('is_active', true)->orderBy('name')->get();
        $wardId = $request->integer('ward') ?: $wards->first()?->id;

        $patients = Admission::active()
            ->with(['patient', 'doctor', 'ward', 'bed', 'latestVital.recorder'])
            ->when($wardId, fn ($q) => $q->where('ward_id', $wardId))
            ->orderBy('admitted_at')
            ->get()
            ->map(function (Admission $a) {
                $a->vitals_overdue = NursingVital::isOverdueFor($a);

                return $a;
            });

        $overdue = NursingVital::overdueAdmissions();
        $handovers = ShiftHandover::with(['recorder', 'admission.patient'])
            ->when($wardId, fn ($q) => $q->where('ward_id', $wardId))
            ->latest('recorded_at')->latest('id')->limit(6)->get();

        return view('nursing.ward', [
            'wards' => $wards,
            'wardId' => $wardId,
            'patients' => $patients,
            'overdue' => $overdue,
            'handovers' => $handovers,
        ]);
    }

    /** Doctor IPD view: my admitted patients (all for admin roles). */
    public function doctorPatients(Request $request): View
    {
        $user = auth()->user();
        $myDoctor = Doctor::where('user_id', $user->id)->first();

        $patients = Admission::active()
            ->with(['patient', 'doctor', 'ward', 'bed', 'latestVital.recorder'])
            ->when($myDoctor, fn ($q) => $q->where('doctor_id', $myDoctor->id))
            ->orderBy('admitted_at')
            ->get()
            ->map(function (Admission $a) {
                $a->vitals_overdue = NursingVital::isOverdueFor($a);

                return $a;
            });

        return view('nursing.doctor', [
            'patients' => $patients,
            'myDoctor' => $myDoctor,
        ]);
    }

    public function storeVital(Request $request, Admission $admission): RedirectResponse
    {
        abort_unless($admission->isActive(), 422, 'This admission is closed — vitals can no longer be recorded.');

        $data = $request->validate([
            'bp_systolic' => ['nullable', 'integer', 'min:40', 'max:300'],
            'bp_diastolic' => ['nullable', 'integer', 'min:20', 'max:200'],
            'temperature_f' => ['nullable', 'numeric', 'min:90', 'max:110'],
            'pulse' => ['nullable', 'integer', 'min:20', 'max:250'],
            'spo2' => ['nullable', 'integer', 'min:50', 'max:100'],
            'respiratory_rate' => ['nullable', 'integer', 'min:4', 'max:60'],
            'weight_kg' => ['nullable', 'numeric', 'min:1', 'max:400'],
            'pain_score' => ['nullable', 'integer', 'min:0', 'max:10'],
            'blood_sugar' => ['nullable', 'integer', 'min:20', 'max:800'],
            'recorded_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], [], );

        $hasReading = collect(['bp_systolic', 'bp_diastolic', 'temperature_f', 'pulse', 'spo2', 'respiratory_rate', 'weight_kg', 'pain_score', 'blood_sugar'])
            ->contains(fn ($f) => ($data[$f] ?? null) !== null);
        if (! $hasReading) {
            return back()->withErrors(['vitals' => 'Enter at least one reading (BP, temperature, pulse, SpO2, …).'])->withInput();
        }

        $vital = NursingVital::create([
            'admission_id' => $admission->id,
            'recorded_at' => $data['recorded_at'] ?? now(),
            ...collect($data)->except('recorded_at')->all(),
        ]);
        AuditLogger::log('nursing.vitals_recorded', $vital, "Vitals recorded for {$admission->admission_number}".($vital->hasAbnormal() ? ' (abnormal: '.implode(', ', $vital->abnormalFields()).')' : ''));

        return back()->with('success', 'Vitals recorded for '.$admission->patient->full_name.'.');
    }

    public function storeNote(Request $request, Admission $admission): RedirectResponse
    {
        abort_unless($admission->isActive(), 422, 'This admission is closed.');

        $data = $request->validate([
            'shift' => ['required', Rule::in(array_keys(NursingNote::SHIFTS))],
            'note' => ['required', 'string', 'max:3000'],
        ]);

        $note = NursingNote::create(['admission_id' => $admission->id, ...$data]);
        AuditLogger::log('nursing.note_added', $note, "Nursing note added for {$admission->admission_number}");

        return back()->with('success', 'Nursing note added.');
    }

    /** Doctor creates a medication order → MAR doses are generated. */
    public function storeOrder(Request $request, Admission $admission): RedirectResponse
    {
        abort_unless($admission->isActive(), 422, 'This admission is closed.');

        $data = $request->validate([
            'medicine' => ['required', 'string', 'max:200'],
            'dose' => ['required', 'string', 'max:100'],
            'frequency' => ['required', Rule::in(array_keys(DoctorOrder::FREQUENCIES))],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'start_at' => ['nullable', 'date'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        $user = auth()->user();
        $doctor = Doctor::where('user_id', $user->id)->first() ?? $admission->doctor;

        // Phase 4A: link to the pharmacy catalog so the order joins the
        // dispensing queue; quantity blank = one unit per MAR dose.
        $catalogMedicine = \Illuminate\Support\Facades\Schema::hasTable('medicines')
            ? \App\Models\Medicine::matchByName($data['medicine'])
            : null;

        $order = DoctorOrder::create([
            'admission_id' => $admission->id,
            'doctor_id' => $doctor?->id,
            'medicine' => $data['medicine'],
            'medicine_id' => $catalogMedicine?->id,
            'quantity' => $data['quantity'] ?? null,
            'dose' => $data['dose'],
            'frequency' => $data['frequency'],
            'instructions' => $data['instructions'] ?? null,
            'start_at' => $data['start_at'] ?? now(),
            'status' => 'active',
        ]);
        $doses = $order->generateDoses();
        AuditLogger::log('orders.created', $order, "Order: {$order->medicine} {$order->dose} ({$order->frequencyLabel()}) for {$admission->admission_number} — {$doses} MAR dose(s)");

        return back()->with('success', "Order saved — {$order->medicine} {$order->dose}, {$doses} dose(s) scheduled on the MAR.");
    }

    public function stopOrder(DoctorOrder $order): RedirectResponse
    {
        $order->update(['status' => 'stopped', 'end_at' => now()]);
        $order->administrations()->where('status', 'scheduled')->where('scheduled_at', '>', now())->delete();
        AuditLogger::log('orders.stopped', $order, "Order stopped: {$order->medicine} {$order->dose}");

        return back()->with('success', "Order stopped — {$order->medicine}.");
    }

    /** Nurse marks a scheduled MAR dose Given / Missed (audited). */
    public function markDose(Request $request, MedicationAdministration $dose): RedirectResponse
    {
        abort_unless($dose->status === 'scheduled', 422, 'This dose is already marked.');

        $data = $request->validate([
            'status' => ['required', Rule::in(['given', 'missed'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $dose->update([
            'status' => $data['status'],
            'given_at' => $data['status'] === 'given' ? now() : null,
            'administered_by' => auth()->id(),
            'notes' => $data['notes'] ?? null,
        ]);
        AuditLogger::log('nursing.mar_'.$data['status'], $dose, "MAR dose {$data['status']}: {$dose->order->medicine} {$dose->order->dose} for {$dose->admission->admission_number}");

        return back()->with('success', "Dose marked {$data['status']} — {$dose->order->medicine} {$dose->order->dose}.");
    }

    public function storeIntakeOutput(Request $request, Admission $admission): RedirectResponse
    {
        abort_unless($admission->isActive(), 422, 'This admission is closed.');

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(IntakeOutputRecord::TYPES))],
            'item' => ['required', 'string', 'max:100'],
            'volume_ml' => ['required', 'integer', 'min:1', 'max:10000'],
            'recorded_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $record = IntakeOutputRecord::create([
            'admission_id' => $admission->id,
            'recorded_at' => $data['recorded_at'] ?? now(),
            ...collect($data)->except('recorded_at')->all(),
        ]);
        AuditLogger::log('nursing.intake_output', $record, ucfirst($data['type'])." {$data['volume_ml']} ml ({$data['item']}) for {$admission->admission_number}");

        return back()->with('success', ucfirst($data['type'])." recorded — {$data['volume_ml']} ml.");
    }

    /** Doctor rounds / progress note. */
    public function storeProgressNote(Request $request, Admission $admission): RedirectResponse
    {
        abort_unless($admission->isActive(), 422, 'This admission is closed.');

        $data = $request->validate(['note' => ['required', 'string', 'max:5000']]);
        $doctor = Doctor::where('user_id', auth()->id())->first() ?? $admission->doctor;

        $note = ProgressNote::create(['admission_id' => $admission->id, 'doctor_id' => $doctor?->id, 'note' => $data['note']]);
        AuditLogger::log('orders.rounds_note', $note, "Doctor rounds note for {$admission->admission_number}");

        return back()->with('success', 'Rounds note saved.');
    }

    public function storeHandover(Request $request, Admission $admission): RedirectResponse
    {
        abort_unless($admission->isActive(), 422, 'This admission is closed.');

        $data = $request->validate([
            'shift' => ['required', Rule::in(array_keys(NursingNote::SHIFTS))],
            'note' => ['required', 'string', 'max:3000'],
        ]);

        $handover = ShiftHandover::create([
            'admission_id' => $admission->id,
            'ward_id' => $admission->ward_id,
            ...$data,
        ]);
        AuditLogger::log('nursing.handover', $handover, "Shift handover for {$admission->admission_number}");

        return back()->with('success', 'Shift handover note saved.');
    }

    /** Ward-level handover from the nurse ward view. */
    public function storeWardHandover(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ward_id' => ['required', 'exists:wards,id'],
            'shift' => ['required', Rule::in(array_keys(NursingNote::SHIFTS))],
            'note' => ['required', 'string', 'max:3000'],
        ]);

        $handover = ShiftHandover::create($data);
        AuditLogger::log('nursing.handover', $handover, "Ward shift handover ({$handover->ward->name})");

        return back()->with('success', 'Ward handover note saved.');
    }
}
