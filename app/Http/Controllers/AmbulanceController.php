<?php

namespace App\Http\Controllers;

use App\Models\Ambulance;
use App\Models\AmbulanceFuelLog;
use App\Models\AmbulanceMaintenance;
use App\Models\AmbulanceTrip;
use App\Models\HrEmployee;
use App\Models\Patient;
use App\Models\Setting;
use App\Services\AmbulanceService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Phase 6A — Ambulance fleet, dispatch and trips. All safety rules live
 * in AmbulanceService; this controller validates input and renders
 * Design C screens.
 */
class AmbulanceController extends Controller
{
    public function __construct(private AmbulanceService $ambulance) {}

    public function index(Request $request): View|Response
    {
        $trips = AmbulanceTrip::search($request->input('q'))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('patient_id'), fn ($q) => $q->where('patient_id', $request->patient_id))
            ->with(['ambulance', 'driver', 'patient'])
            ->latest('call_at')->latest('id')
            ->paginate(5)->withQueryString();

        if ($request->boolean('partial')) {
            return response(view('ambulance._trips_list', ['trips' => $trips])->render());
        }

        $fleet = Ambulance::with(['driver', 'paramedic', 'activeTrip.patient', 'openMaintenance'])
            ->orderBy('code')->get();

        $completedToday = AmbulanceTrip::where('status', 'completed')
            ->whereDate('completed_at', now()->toDateString())->get();
        $responseTimes = AmbulanceTrip::whereNotNull('pickup_at')
            ->whereDate('call_at', now()->toDateString())->get()
            ->map(fn (AmbulanceTrip $t) => $t->responseMinutes())->filter(fn ($m) => $m !== null);

        return view('ambulance.index', [
            'fleet' => $fleet,
            'trips' => $trips,
            'kpis' => [
                'available' => $fleet->where('status', 'available')->where('is_active', true)->count(),
                'fleet_total' => $fleet->count(),
                'active_trips' => AmbulanceTrip::whereIn('status', AmbulanceTrip::ACTIVE_STATUSES)->count(),
                'requested' => AmbulanceTrip::where('status', 'requested')->count(),
                'trips_today' => AmbulanceTrip::whereDate('call_at', now()->toDateString())->count(),
                'completed_today' => $completedToday->count(),
                'avg_response' => $responseTimes->isNotEmpty() ? (int) round($responseTimes->avg()) : null,
                'maintenance' => $fleet->where('status', 'maintenance')->count(),
            ],
            'employees' => HrEmployee::where('is_active', true)->orderBy('name')->get(),
            'patients' => Patient::orderBy('full_name')->limit(200)->get(['id', 'full_name', 'mr_number', 'phone']),
            'maintenances' => AmbulanceMaintenance::with('ambulance')->latest('from_date')->limit(5)->get(),
            'fuelLogs' => AmbulanceFuelLog::with('ambulance')->latest('fuel_date')->latest('id')->limit(5)->get(),
            'baseChargePaisa' => $this->ambulance->baseChargePaisa(),
            'perKmPaisa' => $this->ambulance->perKmPaisa(),
            'patientFilter' => $request->filled('patient_id') ? Patient::find($request->patient_id) : null,
        ]);
    }

    public function show(AmbulanceTrip $trip): View
    {
        $trip->load(['ambulance', 'driver', 'paramedic', 'patient', 'invoice', 'billingCharge', 'creator']);

        return view('ambulance.show', [
            'trip' => $trip,
            'fleet' => Ambulance::orderBy('code')->get(),
            'employees' => HrEmployee::where('is_active', true)->orderBy('name')->get(),
            'patients' => Patient::orderBy('full_name')->limit(200)->get(['id', 'full_name', 'mr_number', 'phone']),
            'baseChargePaisa' => $this->ambulance->baseChargePaisa(),
            'perKmPaisa' => $this->ambulance->perKmPaisa(),
        ]);
    }

    // ------------------------------------------------------------------
    // Fleet
    // ------------------------------------------------------------------

    public function storeAmbulance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:ambulances,code'],
            'plate_number' => ['required', 'string', 'max:30', 'unique:ambulances,plate_number'],
            'type' => ['required', Rule::in(array_keys(Ambulance::TYPES))],
            'driver_employee_id' => ['nullable', 'exists:hr_employees,id'],
            'paramedic_employee_id' => ['nullable', 'exists:hr_employees,id'],
            'fuel_notes' => ['nullable', 'string', 'max:255'],
            'oxygen_notes' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $ambulance = Ambulance::create([...$data, 'status' => 'available', 'is_active' => true]);

        return back()->with('success', "Ambulance {$ambulance->code} ({$ambulance->plate_number}) added to the fleet.");
    }

    public function updateAmbulance(Request $request, Ambulance $ambulance): RedirectResponse
    {
        $data = $request->validate([
            'plate_number' => ['required', 'string', 'max:30', Rule::unique('ambulances', 'plate_number')->ignore($ambulance->id)],
            'type' => ['required', Rule::in(array_keys(Ambulance::TYPES))],
            'driver_employee_id' => ['nullable', 'exists:hr_employees,id'],
            'paramedic_employee_id' => ['nullable', 'exists:hr_employees,id'],
            'fuel_notes' => ['nullable', 'string', 'max:255'],
            'oxygen_notes' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $ambulance->update([...$data, 'is_active' => $request->boolean('is_active', true)]);

        return back()->with('success', "Ambulance {$ambulance->code} updated.");
    }

    public function updateRates(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'base_charge' => ['required', 'numeric', 'min:0'],
            'per_km_charge' => ['required', 'numeric', 'min:0'],
        ]);

        Setting::set('ambulance_base_charge_paisa', Money::toPaisa($data['base_charge']), 'ambulance');
        Setting::set('ambulance_per_km_paisa', Money::toPaisa($data['per_km_charge']), 'ambulance');

        return back()->with('success', 'Ambulance rates updated — base '.Money::pkr(Money::toPaisa($data['base_charge'])).' + '.Money::pkr(Money::toPaisa($data['per_km_charge'])).' per km. A zero rate means a free ambulance.');
    }

    // ------------------------------------------------------------------
    // Trips
    // ------------------------------------------------------------------

    public function storeTrip(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'patient_id' => ['nullable', 'exists:patients,id'],
            'source' => ['required', Rule::in(array_keys(AmbulanceTrip::SOURCES))],
            'caller_name' => ['nullable', 'string', 'max:255'],
            'caller_phone' => ['nullable', 'string', 'max:30'],
            'pickup_location' => ['required', 'string', 'max:255'],
            'destination' => ['nullable', 'string', 'max:255'],
            'condition' => ['nullable', 'string', 'max:255'],
            'distance_km' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'call_at' => ['nullable', 'date'],
            // Quick dispatch in the same submit (emergency entry).
            'ambulance_id' => ['nullable', 'exists:ambulances,id'],
            'driver_employee_id' => ['nullable', 'exists:hr_employees,id'],
            'paramedic_employee_id' => ['nullable', 'exists:hr_employees,id'],
        ]);

        $trip = $this->ambulance->requestTrip($data, $request->user());

        if (! empty($data['ambulance_id'])) {
            $trip = $this->ambulance->dispatch(
                $trip,
                (int) $data['ambulance_id'],
                $data['driver_employee_id'] ?? null,
                $data['paramedic_employee_id'] ?? null,
                $request->user(),
            );

            return redirect()->route('ambulance.trips.show', $trip)
                ->with('success', "Trip {$trip->trip_number} dispatched — {$trip->ambulance?->code} is on its way.");
        }

        return redirect()->route('ambulance.trips.show', $trip)
            ->with('success', "Trip {$trip->trip_number} recorded — dispatch an ambulance when ready.");
    }

    public function dispatch(Request $request, AmbulanceTrip $trip): RedirectResponse
    {
        $data = $request->validate([
            'ambulance_id' => ['required', 'exists:ambulances,id'],
            'driver_employee_id' => ['nullable', 'exists:hr_employees,id'],
            'paramedic_employee_id' => ['nullable', 'exists:hr_employees,id'],
            'dispatched_at' => ['nullable', 'date'],
        ]);

        $trip = $this->ambulance->dispatch(
            $trip,
            (int) $data['ambulance_id'],
            $data['driver_employee_id'] ?? null,
            $data['paramedic_employee_id'] ?? null,
            $request->user(),
            isset($data['dispatched_at']) ? Carbon::parse($data['dispatched_at']) : null,
        );

        return back()->with('success', "Trip {$trip->trip_number} dispatched — {$trip->ambulance?->code} assigned.");
    }

    public function progress(Request $request, AmbulanceTrip $trip): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['required', Rule::in(['en_route', 'picked_up', 'arrived', 'completed'])],
            'at' => ['nullable', 'date'],
            'distance_km' => ['nullable', 'numeric', 'min:0', 'max:9999'],
        ]);

        $trip = $this->ambulance->progress(
            $trip,
            $data['to'],
            $request->user(),
            isset($data['at']) ? Carbon::parse($data['at']) : null,
            isset($data['distance_km']) ? (float) $data['distance_km'] : null,
        );

        $message = $trip->status === 'completed'
            ? "Trip {$trip->trip_number} completed — charge {$trip->chargeLabel()} ({$trip->chargeStatusLabel()})."
            : "Trip {$trip->trip_number} — {$trip->statusLabel()} recorded.";

        return back()->with('success', $message);
    }

    public function cancel(Request $request, AmbulanceTrip $trip): RedirectResponse
    {
        $data = $request->validate(['cancel_reason' => ['required', 'string', 'max:1000']]);

        $trip = $this->ambulance->cancel($trip, $data['cancel_reason'], $request->user());

        return back()->with('success', "Trip {$trip->trip_number} cancelled — the ambulance and driver are free again.");
    }

    public function attachPatient(Request $request, AmbulanceTrip $trip): RedirectResponse
    {
        $data = $request->validate(['patient_id' => ['required', 'exists:patients,id']]);

        $trip = $this->ambulance->attachPatient($trip, Patient::findOrFail($data['patient_id']), $request->user());

        $message = $trip->charge_status === 'posted'
            ? "Patient linked — ambulance charge {$trip->chargeLabel()} posted to invoice {$trip->invoice?->invoice_number}."
            : 'Patient linked to trip '.$trip->trip_number.'.';

        return back()->with('success', $message);
    }

    public function waiveCharge(Request $request, AmbulanceTrip $trip): RedirectResponse
    {
        $data = $request->validate(['waive_reason' => ['required', 'string', 'max:1000']]);

        $this->ambulance->waiveCharge($trip, $data['waive_reason'], $request->user());

        return back()->with('success', "Ambulance charge for trip {$trip->trip_number} waived and removed from the bill.");
    }

    // ------------------------------------------------------------------
    // Maintenance + fuel
    // ------------------------------------------------------------------

    public function storeMaintenance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ambulance_id' => ['required', 'exists:ambulances,id'],
            'description' => ['required', 'string', 'max:255'],
            'from_date' => ['nullable', 'date'],
            'expected_back_date' => ['nullable', 'date'],
            'cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $record = $this->ambulance->startMaintenance(Ambulance::findOrFail($data['ambulance_id']), [
            'description' => $data['description'],
            'from_date' => $data['from_date'] ?? now()->toDateString(),
            'expected_back_date' => $data['expected_back_date'] ?? null,
            'cost_paisa' => Money::toPaisa($data['cost'] ?? 0),
        ], $request->user());

        return back()->with('success', "{$record->ambulance->code} is in maintenance — dispatch is blocked until an admin marks it fit.");
    }

    public function markFit(Request $request, AmbulanceMaintenance $maintenance): RedirectResponse
    {
        $record = $this->ambulance->markFit($maintenance, $request->user());

        return back()->with('success', "{$record->ambulance->code} marked fit — it can be dispatched again.");
    }

    public function storeFuel(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ambulance_id' => ['required', 'exists:ambulances,id'],
            'fuel_date' => ['nullable', 'date'],
            'litres' => ['required', 'numeric', 'min:0'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'odometer_km' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        AmbulanceFuelLog::create([
            'ambulance_id' => $data['ambulance_id'],
            'fuel_date' => $data['fuel_date'] ?? now()->toDateString(),
            'litres' => $data['litres'],
            'cost_paisa' => Money::toPaisa($data['cost'] ?? 0),
            'odometer_km' => $data['odometer_km'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        return back()->with('success', 'Fuel entry recorded.');
    }
}
