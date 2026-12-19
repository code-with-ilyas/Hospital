<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\Bed;
use App\Models\Doctor;
use App\Models\OperationTheatre;
use App\Models\Patient;
use App\Models\Surgery;
use App\Models\User;
use App\Services\SurgeryService;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OtController extends Controller
{
    public function __construct(private SurgeryService $surgeries) {}

    /** OT board — preview Screen 4: day view per theatre with time blocks. */
    public function index(Request $request): View
    {
        $date = $request->filled('date') ? Carbon::parse($request->input('date')) : now();
        $tab = $request->input('tab', 'board');

        $daySurgeries = Surgery::with(['patient', 'theatre', 'surgeon', 'anaesthetist', 'checklistItems'])
            ->whereDate('scheduled_at', $date->toDateString())
            ->orderBy('scheduled_at')->get();

        $list = Surgery::with(['patient', 'theatre', 'surgeon'])
            ->search($request->input('q'))
            ->when($tab === 'upcoming', fn ($q) => $q->where('status', 'scheduled')->where('scheduled_at', '>=', now()->startOfDay()))
            ->when($tab === 'in_progress', fn ($q) => $q->where('status', 'in_progress'))
            ->when($tab === 'completed', fn ($q) => $q->where('status', 'completed'))
            ->latest('scheduled_at')->latest('id')
            ->paginate(5)->withQueryString();

        if ($request->boolean('partial')) {
            return view('ot._surgeries', ['surgeries' => $list]);
        }

        $completedToday = Surgery::whereDate('ended_at', now()->toDateString())->where('status', 'completed')->get();
        $hoursUsed = $completedToday->sum(fn (Surgery $s) => $s->started_at && $s->ended_at
            ? $s->started_at->diffInMinutes($s->ended_at) : 0) / 60;
        $inProgress = Surgery::where('status', 'in_progress')->with('theatre')->first();
        $nextFree = $this->nextFreeHint();

        return view('ot.index', [
            'date' => $date,
            'tab' => $tab,
            'q' => $request->input('q', ''),
            'theatres' => OperationTheatre::orderBy('name')->get(),
            'daySurgeries' => $daySurgeries,
            'surgeries' => $list,
            'kpis' => [
                'today' => Surgery::whereDate('scheduled_at', now()->toDateString())->whereNotIn('status', ['cancelled'])->count(),
                'emergency_today' => Surgery::whereDate('scheduled_at', now()->toDateString())->where('type', 'emergency')->whereNotIn('status', ['cancelled'])->count(),
                'in_progress' => $inProgress,
                'hours_used' => round($hoursUsed, 1),
                'completed_today' => $completedToday->count(),
                'post_op_ipd' => Surgery::whereDate('ended_at', now()->toDateString())->whereNotNull('post_op_admission_id')->count(),
                'next_free' => $nextFree,
            ],
            'tabCounts' => [
                'board' => $daySurgeries->count(),
                'upcoming' => Surgery::where('status', 'scheduled')->where('scheduled_at', '>=', now()->startOfDay())->count(),
                'in_progress' => Surgery::where('status', 'in_progress')->count(),
                'completed' => Surgery::where('status', 'completed')->count(),
                'all' => Surgery::count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $admission = $request->filled('admission_id')
            ? Admission::active()->with('patient')->find($request->input('admission_id'))
            : null;
        $patient = $admission?->patient ?? ($request->filled('patient_id') ? Patient::find($request->input('patient_id')) : null);

        return view('ot.create', [
            'theatres' => OperationTheatre::active()->orderBy('name')->get(),
            'doctors' => Doctor::active()->orderBy('name')->get(),
            'nurses' => User::role('Nurse')->where('is_active', true)->orderBy('name')->get(),
            'admissions' => Admission::active()->with(['patient', 'ward', 'bed'])->orderByDesc('admitted_at')->get(),
            'patient' => $patient,
            'admission' => $admission,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'admission_id' => ['nullable', 'exists:admissions,id'],
            'operation_theatre_id' => ['required', 'exists:operation_theatres,id'],
            'procedure_name' => ['required', 'string', 'max:200'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'surgeon_id' => ['required', 'exists:doctors,id'],
            'anaesthetist_id' => ['nullable', 'exists:doctors,id'],
            'assistant_id' => ['nullable', 'exists:doctors,id'],
            'scrub_nurse_id' => ['nullable', 'exists:users,id'],
            'type' => ['nullable', Rule::in(['elective', 'emergency'])],
            'scheduled_at' => ['required', 'date'],
            'expected_minutes' => ['required', 'integer', 'min:10', 'max:1440'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! empty($data['admission_id'])) {
            $admission = Admission::findOrFail($data['admission_id']);
            abort_unless($admission->patient_id === (int) $data['patient_id'], 422, 'That admission belongs to a different patient.');
        }

        $data['price_paisa'] = \App\Support\Money::toPaisa($data['price'] ?? 0);
        $surgery = $this->surgeries->schedule($data);

        return redirect()->route('ot.surgeries.show', $surgery)
            ->with('success', "Surgery {$surgery->surgery_number} scheduled in {$surgery->theatre->name} — {$surgery->scheduled_at->format('d-m-Y g:i A')} to {$surgery->scheduledEnd()->format('g:i A')}. Complete the pre-op checklist before start.");
    }

    public function show(Surgery $surgery): View
    {
        $surgery->load(['patient', 'admission.ward', 'admission.bed', 'theatre', 'surgeon.department', 'anaesthetist', 'assistant', 'scrubNurse', 'scheduledBy', 'checklistItems.doneBy', 'postOpAdmission.ward', 'postOpBed']);

        return view('ot.show', [
            'surgery' => $surgery,
            'availableBeds' => Bed::available()->with('ward')->orderBy('ward_id')->orderBy('bed_number')->get(),
            'theatres' => OperationTheatre::active()->orderBy('name')->get(),
        ]);
    }

    public function checklist(Request $request, Surgery $surgery): RedirectResponse
    {
        $data = $request->validate([
            'item_key' => ['required', Rule::in(array_keys(Surgery::CHECKLIST))],
            'done' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->surgeries->tickChecklist($surgery, $data['item_key'], (bool) $data['done'], $data['notes'] ?? null);

        return back()->with('success', "Checklist updated — {$surgery->fresh()->checklistDoneCount()}/".count(Surgery::CHECKLIST).' complete.');
    }

    public function start(Surgery $surgery): RedirectResponse
    {
        $this->surgeries->start($surgery);

        return back()->with('success', "Surgery {$surgery->surgery_number} started in {$surgery->theatre->name}. Record findings and post-op instructions on completion.");
    }

    public function complete(Request $request, Surgery $surgery): RedirectResponse
    {
        $data = $request->validate([
            'findings' => ['nullable', 'string', 'max:10000'],
            'complications' => ['nullable', 'string', 'max:5000'],
            'post_op_instructions' => ['nullable', 'string', 'max:5000'],
            'post_op_bed_id' => ['nullable', 'exists:beds,id'],
        ]);

        $surgery = $this->surgeries->complete($surgery, $data);

        $message = "Surgery {$surgery->surgery_number} completed.";
        if ($surgery->post_op_admission_id) {
            $message .= " Post-op admission {$surgery->postOpAdmission->admission_number} — {$surgery->postOpAdmission->ward->name} Bed {$surgery->postOpBed?->bed_number}.";
        }

        return back()->with('success', $message);
    }

    public function cancel(Request $request, Surgery $surgery): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'postpone' => ['nullable', 'boolean'],
        ]);

        $postpone = $request->boolean('postpone');
        $this->surgeries->cancel($surgery, $data['reason'], $postpone);

        return back()->with('success', "Surgery {$surgery->surgery_number} ".($postpone ? 'postponed' : 'cancelled')." — the {$surgery->theatre->name} slot is free again.");
    }

    public function reschedule(Request $request, Surgery $surgery): RedirectResponse
    {
        $data = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'expected_minutes' => ['required', 'integer', 'min:10', 'max:1440'],
            'operation_theatre_id' => ['nullable', 'exists:operation_theatres,id'],
        ]);

        $this->surgeries->reschedule($surgery, Carbon::parse($data['scheduled_at']), (int) $data['expected_minutes'], $data['operation_theatre_id'] ?? null);

        return back()->with('success', "Surgery {$surgery->surgery_number} rescheduled — {$surgery->fresh()->scheduled_at->format('d-m-Y g:i A')}.");
    }

    // ---------- Theatres ----------

    public function storeTheatre(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:operation_theatres,name'],
            'type' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', Rule::in(['active', 'maintenance'])],
        ]);

        $theatre = OperationTheatre::create($data);
        AuditLogger::log('ot.theatre_created', $theatre, "Operation theatre added: {$theatre->name}");

        return back()->with('success', "Operation theatre {$theatre->name} added.");
    }

    public function updateTheatre(Request $request, OperationTheatre $theatre): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('operation_theatres', 'name')->ignore($theatre->id)],
            'type' => ['nullable', 'string', 'max:80'],
            'status' => ['required', Rule::in(['active', 'maintenance'])],
        ]);

        $theatre->update($data);
        AuditLogger::log('ot.theatre_updated', $theatre, "Operation theatre updated: {$theatre->name} ({$theatre->statusLabel()})");

        return back()->with('success', "Operation theatre {$theatre->name} updated.");
    }

    public function destroyTheatre(OperationTheatre $theatre): RedirectResponse
    {
        if ($theatre->surgeries()->exists()) {
            $theatre->update(['status' => 'maintenance']);

            return back()->with('success', "{$theatre->name} has surgeries on record, so it was set to maintenance instead of deleted.");
        }

        $theatre->delete();

        return back()->with('success', 'Operation theatre removed.');
    }

    /** Earliest theatre free-from time today (preview KPI "OT-2 Free From"). */
    private function nextFreeHint(): ?array
    {
        $now = now();
        foreach (OperationTheatre::active()->orderBy('name')->get() as $theatre) {
            $blocking = Surgery::where('operation_theatre_id', $theatre->id)
                ->whereIn('status', Surgery::BLOCKING_STATUSES)
                ->whereDate('scheduled_at', $now->toDateString())
                ->orderBy('scheduled_at')->get();

            $freeFrom = $now->copy();
            foreach ($blocking as $s) {
                if ($freeFrom->gte($s->scheduled_at) && $freeFrom->lt($s->scheduledEnd())) {
                    $freeFrom = $s->scheduledEnd();
                }
            }

            return ['theatre' => $theatre->name, 'free_from' => $freeFrom];
        }

        return null;
    }
}
