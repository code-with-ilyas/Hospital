<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\Appointment;
use App\Models\AppointmentWaitlist;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\OpdVisit;
use App\Models\Patient;
use App\Services\SlotService;
use App\Support\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AppointmentController extends Controller
{
    public function __construct(private SlotService $slots) {}

    public function index(Request $request): View
    {
        $date = $request->input('date', now()->toDateString());

        $appointments = Appointment::with(['patient', 'doctor', 'department', 'opdVisit'])
            ->forDate($date)
            ->when($request->filled('doctor_id'), fn ($q) => $q->where('doctor_id', $request->doctor_id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), fn ($q) => $q->whereHas('patient', fn ($p) => $p->search($request->search)))
            ->orderBy('slot_start')
            ->paginate(15)
            ->withQueryString();

        // Waiting entries surfaced for the selected date (a freed slot shows here).
        $waitlist = AppointmentWaitlist::with(['patient', 'doctor'])
            ->where('status', 'waiting')
            ->whereDate('preferred_date', $date)
            ->when($request->filled('doctor_id'), fn ($q) => $q->where('doctor_id', $request->doctor_id))
            ->latest()
            ->get();

        $todayCounts = Appointment::forDate(now())
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')->pluck('total', 'status');

        return view('appointments.index', [
            'appointments' => $appointments,
            'waitlist' => $waitlist,
            'doctors' => Doctor::active()->with('department')->orderBy('name')->get(),
            'date' => $date,
            'todayCounts' => $todayCounts,
        ]);
    }

    public function create(Request $request): View
    {
        return view('appointments.create', [
            'departments' => Department::active()->orderBy('name')->get(),
            'doctors' => Doctor::active()->with('department')->orderBy('name')->get(),
            'preselectedPatient' => $request->filled('patient_id') ? Patient::find($request->patient_id) : null,
            'preselectedDoctor' => $request->filled('doctor_id') ? Doctor::find($request->doctor_id) : null,
        ]);
    }

    /** JSON: available slots for doctor + date (booking UI grid). */
    public function slots(Request $request): JsonResponse
    {
        $data = $request->validate([
            'doctor_id' => ['required', 'exists:doctors,id'],
            'date' => ['required', 'date'],
        ]);

        $doctor = Doctor::findOrFail($data['doctor_id']);

        return response()->json([
            'doctor' => [
                'id' => $doctor->id,
                'name' => $doctor->name,
                'fee' => (float) $doctor->consultation_fee,
                'on_leave' => $doctor->isOnApprovedLeave($data['date']),
                'scheduled' => $doctor->isScheduledOn($data['date']),
            ],
            'slots' => $this->slots->slotsFor($doctor, $data['date']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'doctor_id' => ['required', 'exists:doctors,id'],
            'date' => ['required', 'date', 'after_or_equal:today'],
            'slot_start' => ['required', 'date_format:H:i'],
            'type' => ['nullable', 'in:'.implode(',', array_keys(Appointment::TYPES))],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $doctor = Doctor::findOrFail($data['doctor_id']);

        if (! $this->slots->isSlotAvailable($doctor, $data['date'], $data['slot_start'])) {
            return back()->withInput()->withErrors([
                'slot_start' => 'This slot is no longer available (booked, on leave, or outside the doctor schedule). Please pick another slot or add the patient to the waiting list.',
            ]);
        }

        $slot = collect($this->slots->slotsFor($doctor, $data['date']))->firstWhere('start', $data['slot_start']);

        try {
            $appointment = DB::transaction(fn () => Appointment::create([
                'patient_id' => $data['patient_id'],
                'doctor_id' => $doctor->id,
                'department_id' => $doctor->department_id,
                'date' => $data['date'],
                'slot_start' => $data['slot_start'],
                'slot_end' => $slot['end'] ?? Carbon::parse($data['slot_start'])->addMinutes(15)->format('H:i'),
                'type' => $data['type'] ?? 'consultation',
                'fee' => $doctor->consultation_fee,
                'status' => 'scheduled',
                'notes' => $data['notes'] ?? null,
            ]));
        } catch (QueryException) {
            // UNIQUE active_slot_key — someone booked the same slot a moment earlier.
            return back()->withInput()->withErrors([
                'slot_start' => 'This slot was just booked by someone else. Please pick another slot.',
            ]);
        }

        AuditLogger::log('appointments.created', $appointment, "Appointment booked: {$appointment->patient->full_name} with {$doctor->name} on {$data['date']} {$data['slot_start']}");

        // Phase 6B: booking confirmation to the patient (never blocks booking).
        app(\App\Services\NotificationService::class)->safe(fn ($n) => $n->appointmentBooked($appointment));

        return redirect()->route('appointments.index', ['date' => $data['date']])
            ->with('success', "Appointment booked for {$appointment->patient->full_name} with {$doctor->name} at {$appointment->slotLabel()}.");
    }

    public function calendar(Request $request): View
    {
        $view = $request->input('view', 'week') === 'month' ? 'month' : 'week';
        $anchor = Carbon::parse($request->input('date', now()->toDateString()));
        $doctorId = $request->input('doctor_id');

        if ($view === 'week') {
            $start = $anchor->copy()->startOfWeek(Carbon::MONDAY);
            $end = $anchor->copy()->endOfWeek(Carbon::SUNDAY);
        } else {
            $start = $anchor->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
            $end = $anchor->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
        }

        $byDate = Appointment::with(['patient', 'doctor'])
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->when($doctorId, fn ($q) => $q->where('doctor_id', $doctorId))
            ->whereNotIn('status', ['cancelled'])
            ->orderBy('slot_start')
            ->get()
            ->groupBy(fn ($a) => $a->date->toDateString());

        $days = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $days[] = $d->copy();
        }

        return view('appointments.calendar', [
            'view' => $view,
            'anchor' => $anchor,
            'days' => $days,
            'byDate' => $byDate,
            'doctors' => Doctor::active()->orderBy('name')->get(),
            'doctorId' => $doctorId,
        ]);
    }

    public function confirm(Appointment $appointment): RedirectResponse
    {
        abort_unless($appointment->status === 'scheduled', 422, 'Only scheduled appointments can be confirmed.');
        $appointment->update(['status' => 'confirmed']);
        AuditLogger::log('appointments.confirmed', $appointment, 'Appointment confirmed');

        return back()->with('success', 'Appointment confirmed.');
    }

    public function cancel(Request $request, Appointment $appointment): RedirectResponse
    {
        $data = $request->validate(['cancelled_reason' => ['nullable', 'string', 'max:500']]);
        abort_unless($appointment->isActive(), 422, 'Only active appointments can be cancelled.');

        $appointment->update(['status' => 'cancelled', 'cancelled_reason' => $data['cancelled_reason'] ?? null]);
        AuditLogger::log('appointments.cancelled', $appointment, 'Appointment cancelled'.($data['cancelled_reason'] ? ": {$data['cancelled_reason']}" : ''));

        // A freed slot may match waiting patients — notify reception internally.
        $waiting = AppointmentWaitlist::where('doctor_id', $appointment->doctor_id)
            ->whereDate('preferred_date', $appointment->date->toDateString())
            ->where('status', 'waiting')
            ->with('patient')
            ->get();
        foreach ($waiting as $entry) {
            $entry->update(['status' => 'notified']);
            AppNotification::create([
                'type' => 'info',
                'title' => 'Waiting list: slot freed',
                'message' => "{$appointment->doctor->name} has a free slot on {$appointment->date->format('d-m-Y')} at {$appointment->slotLabel()}. Waiting patient: {$entry->patient->full_name} ({$entry->patient->phone}).",
            ]);
        }

        return back()->with('success', 'Appointment cancelled. The slot is now free.'.($waiting->isNotEmpty() ? " {$waiting->count()} waiting patient(s) notified." : ''));
    }

    public function noShow(Appointment $appointment): RedirectResponse
    {
        abort_unless(in_array($appointment->status, ['scheduled', 'confirmed'], true), 422, 'Only scheduled/confirmed appointments can be marked no-show.');
        $appointment->update(['status' => 'no_show']);
        AuditLogger::log('appointments.no_show', $appointment, 'Appointment marked no-show');

        return back()->with('success', 'Marked as no-show. The slot is now free.');
    }

    public function rescheduleForm(Appointment $appointment): View
    {
        abort_unless($appointment->isActive(), 422, 'Only active appointments can be rescheduled.');

        return view('appointments.reschedule', ['appointment' => $appointment->load(['patient', 'doctor'])]);
    }

    public function reschedule(Request $request, Appointment $appointment): RedirectResponse
    {
        abort_unless($appointment->isActive(), 422, 'Only active appointments can be rescheduled.');

        $data = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
            'slot_start' => ['required', 'date_format:H:i'],
        ]);

        $doctor = $appointment->doctor;
        if (! $this->slots->isSlotAvailable($doctor, $data['date'], $data['slot_start'])) {
            return back()->withInput()->withErrors(['slot_start' => 'That slot is not available. Please pick another.']);
        }

        $slot = collect($this->slots->slotsFor($doctor, $data['date']))->firstWhere('start', $data['slot_start']);

        try {
            $new = DB::transaction(function () use ($appointment, $data, $slot, $doctor) {
                $new = Appointment::create([
                    'patient_id' => $appointment->patient_id,
                    'doctor_id' => $doctor->id,
                    'department_id' => $doctor->department_id,
                    'date' => $data['date'],
                    'slot_start' => $data['slot_start'],
                    'slot_end' => $slot['end'] ?? Carbon::parse($data['slot_start'])->addMinutes(15)->format('H:i'),
                    'type' => $appointment->type,
                    'fee' => $appointment->fee,
                    'status' => 'scheduled',
                    'notes' => $appointment->notes,
                    'rescheduled_from_id' => $appointment->id,
                ]);
                $appointment->update(['status' => 'cancelled', 'cancelled_reason' => 'Rescheduled to '.$data['date'].' '.$data['slot_start']]);

                return $new;
            });
        } catch (QueryException) {
            return back()->withInput()->withErrors(['slot_start' => 'This slot was just booked by someone else. Please pick another slot.']);
        }

        AuditLogger::log('appointments.rescheduled', $new, "Appointment rescheduled from #{$appointment->id} to {$data['date']} {$data['slot_start']}");

        return redirect()->route('appointments.index', ['date' => $data['date']])
            ->with('success', "Rescheduled to {$new->date->format('d-m-Y')} at {$new->slotLabel()}. The old slot is now free.");
    }

    /** Check-in: creates the OPD visit + token and moves the patient into the queue. */
    public function checkIn(Appointment $appointment): RedirectResponse
    {
        abort_unless(in_array($appointment->status, ['scheduled', 'confirmed'], true), 422, 'Only scheduled/confirmed appointments can be checked in.');
        abort_if($appointment->opdVisit()->exists(), 422, 'This appointment is already checked in.');

        $visit = DB::transaction(function () use ($appointment) {
            $appointment->update(['status' => 'checked_in']);

            return OpdVisit::createWithToken([
                'patient_id' => $appointment->patient_id,
                'doctor_id' => $appointment->doctor_id,
                'appointment_id' => $appointment->id,
                'visit_date' => $appointment->date->toDateString(),
                'source' => 'appointment',
                'chief_complaint' => $appointment->notes,
            ]);
        });

        AuditLogger::log('appointments.checked_in', $appointment, "Checked in — OPD token {$visit->token} issued");

        return redirect()->route('opd.index', ['doctor_id' => $appointment->doctor_id])
            ->with('success', "Checked in. Token {$visit->token} issued for {$visit->patient->full_name}.");
    }

    public function waitlistStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'doctor_id' => ['required', 'exists:doctors,id'],
            'preferred_date' => ['required', 'date', 'after_or_equal:today'],
            'preferred_slot_start' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $doctor = Doctor::findOrFail($data['doctor_id']);
        $entry = AppointmentWaitlist::create([...$data, 'department_id' => $doctor->department_id, 'status' => 'waiting']);
        AuditLogger::log('appointments.waitlist_added', $entry, "Waitlist: {$entry->patient->full_name} for {$doctor->name} on {$data['preferred_date']}");

        return back()->with('success', 'Added to the waiting list. Reception will be notified when a slot frees up.');
    }

    public function waitlistBook(AppointmentWaitlist $waitlist): RedirectResponse
    {
        abort_unless(in_array($waitlist->status, ['waiting', 'notified'], true), 422, 'This waiting entry is already handled.');

        $doctor = $waitlist->doctor;
        $date = $waitlist->preferred_date->toDateString();
        $slotStart = $waitlist->preferred_slot_start
            ? Carbon::parse($waitlist->preferred_slot_start)->format('H:i')
            : null;

        if (! $slotStart || ! $this->slots->isSlotAvailable($doctor, $date, $slotStart)) {
            $first = collect($this->slots->slotsFor($doctor, $date))->firstWhere('available', true);
            $slotStart = $first['start'] ?? null;
        }

        if (! $slotStart) {
            return back()->withErrors(['waitlist' => 'No free slot for this doctor on the preferred date yet.']);
        }

        $slot = collect($this->slots->slotsFor($doctor, $date))->firstWhere('start', $slotStart);

        try {
            $appointment = DB::transaction(function () use ($waitlist, $doctor, $date, $slotStart, $slot) {
                $appointment = Appointment::create([
                    'patient_id' => $waitlist->patient_id,
                    'doctor_id' => $doctor->id,
                    'department_id' => $doctor->department_id,
                    'date' => $date,
                    'slot_start' => $slotStart,
                    'slot_end' => $slot['end'] ?? Carbon::parse($slotStart)->addMinutes(15)->format('H:i'),
                    'fee' => $doctor->consultation_fee,
                    'status' => 'confirmed',
                    'notes' => $waitlist->note,
                ]);
                $waitlist->update(['status' => 'booked']);

                return $appointment;
            });
        } catch (QueryException) {
            return back()->withErrors(['waitlist' => 'That slot was just taken. Please try again.']);
        }

        AuditLogger::log('appointments.waitlist_booked', $appointment, "Waiting patient booked into freed slot {$date} {$slotStart}");

        return redirect()->route('appointments.index', ['date' => $date])
            ->with('success', "Booked {$appointment->patient->full_name} at {$appointment->slotLabel()} from the waiting list.");
    }

    public function waitlistDestroy(AppointmentWaitlist $waitlist): RedirectResponse
    {
        $waitlist->update(['status' => 'cancelled']);

        return back()->with('success', 'Waiting entry removed.');
    }
}
