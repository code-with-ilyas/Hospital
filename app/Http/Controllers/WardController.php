<?php

namespace App\Http\Controllers;

use App\Models\Bed;
use App\Models\Ward;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WardController extends Controller
{
    /** Bed Board: ward tabs with counts, color-coded bed grid, selected-bed panel. */
    public function index(Request $request): View
    {
        $wards = Ward::active()->withCount('beds')->orderBy('name')->get();

        $ward = $request->filled('ward')
            ? $wards->firstWhere('id', (int) $request->input('ward'))
            : $wards->first();

        $beds = collect();
        $selectedBed = null;
        if ($ward) {
            $beds = $ward->beds()->with(['activeAdmission.patient', 'activeAdmission.doctor'])->get();
            $selectedBed = $request->filled('bed')
                ? $beds->firstWhere('id', (int) $request->input('bed'))
                : $beds->firstWhere('status', 'occupied') ?? $beds->first();
        }

        // Per-ward occupied/available counts for the tabs.
        $counts = Bed::selectRaw('ward_id, status, COUNT(*) as total')
            ->groupBy('ward_id', 'status')->get()
            ->groupBy('ward_id')
            ->map(fn ($rows) => $rows->pluck('total', 'status')->all());

        return view('wards.index', [
            'wards' => $wards,
            'ward' => $ward,
            'beds' => $beds,
            'selectedBed' => $selectedBed,
            'counts' => $counts,
            'totalBeds' => Bed::count(),
            'availableBeds' => Bed::available()->count(),
        ]);
    }

    /** Ward management list (capacity auto from beds). */
    public function manage(): View
    {
        return view('wards.manage', [
            'wards' => Ward::withCount('beds')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('wards.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateWard($request);
        $ward = Ward::create($data);
        AuditLogger::log('wards.created', $ward, "Ward '{$ward->name}' created");

        return redirect()->route('wards.index', ['ward' => $ward->id])
            ->with('success', "Ward {$ward->name} created. Add beds to start admitting patients.");
    }

    public function edit(Ward $ward): View
    {
        return view('wards.edit', ['ward' => $ward->loadCount('beds')]);
    }

    public function update(Request $request, Ward $ward): RedirectResponse
    {
        $ward->update($this->validateWard($request));
        AuditLogger::log('wards.updated', $ward, "Ward '{$ward->name}' updated");

        return redirect()->route('wards.index', ['ward' => $ward->id])
            ->with('success', "Ward {$ward->name} updated.");
    }

    /** Admin-only (wards.delete). Blocked while beds exist — deactivate instead. */
    public function destroy(Ward $ward): RedirectResponse
    {
        if ($ward->beds()->exists()) {
            return back()->with('error', "Ward {$ward->name} still has beds and admission history, so it cannot be deleted. Deactivate it instead (Edit → Active off).");
        }

        $name = $ward->name;
        $ward->delete();
        AuditLogger::log('wards.deleted', null, "Ward '{$name}' deleted");

        return redirect()->route('wards.index')->with('success', "Ward {$name} deleted.");
    }

    // ---- Beds ----

    public function storeBed(Request $request, Ward $ward): RedirectResponse
    {
        $data = $this->validateBed($request, $ward);
        $bed = $ward->beds()->create($data + ['status' => 'available']);
        AuditLogger::log('wards.bed_created', $bed, "Bed {$bed->bed_number} added to {$ward->name}");

        return redirect()->route('wards.index', ['ward' => $ward->id, 'bed' => $bed->id])
            ->with('success', "Bed {$bed->bed_number} added to {$ward->name}.");
    }

    public function editBed(Bed $bed): View
    {
        return view('wards.bed-edit', ['bed' => $bed->load('ward')]);
    }

    public function updateBed(Request $request, Bed $bed): RedirectResponse
    {
        $data = $this->validateBed($request, $bed->ward, $bed);

        // Status changes through edit are limited: an occupied bed's status is
        // owned by its admission (discharge/transfer moves it), never by hand.
        if ($bed->status === 'occupied' && ($data['status'] ?? 'occupied') !== 'occupied') {
            return back()->withInput()->with('error', 'This bed is occupied — discharge or transfer the patient to change its status.');
        }
        if (($data['status'] ?? $bed->status) === 'occupied' && $bed->status !== 'occupied') {
            return back()->withInput()->with('error', 'A bed becomes Occupied only through an admission. Use New Admission to allocate it.');
        }

        $bed->update($data);
        AuditLogger::log('wards.bed_updated', $bed, "Bed {$bed->bed_number} ({$bed->ward->name}) updated — status {$bed->statusLabel()}");

        return redirect()->route('wards.index', ['ward' => $bed->ward_id, 'bed' => $bed->id])
            ->with('success', "Bed {$bed->bed_number} updated.");
    }

    public function destroyBed(Bed $bed): RedirectResponse
    {
        if ($bed->activeAdmission()->exists() || $bed->admissions()->exists()) {
            return back()->with('error', "Bed {$bed->bed_number} has admission history and cannot be deleted. Set it to Maintenance or deactivate it instead.");
        }

        $label = $bed->label();
        $bed->delete();
        AuditLogger::log('wards.bed_deleted', null, "{$label} deleted");

        return redirect()->route('wards.index', ['ward' => $bed->ward_id])->with('success', "{$label} deleted.");
    }

    /** One-click: Cleaning → Available after housekeeping (approved decision #4). */
    public function markAvailable(Bed $bed): RedirectResponse
    {
        abort_unless($bed->status === 'cleaning', 422, 'Only a bed in Cleaning can be marked Available.');

        $bed->update(['status' => 'available']);
        AuditLogger::log('wards.bed_available', $bed, "Bed {$bed->bed_number} ({$bed->ward->name}) marked Available after cleaning");

        return back()->with('success', "Bed {$bed->bed_number} is now Available.");
    }

    private function validateWard(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(Ward::TYPES))],
            'floor' => ['nullable', 'string', 'max:50'],
            'daily_charge' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]) + ['daily_charge' => $request->input('daily_charge', 0), 'is_active' => $request->boolean('is_active', true)];
    }

    private function validateBed(Request $request, Ward $ward, ?Bed $bed = null): array
    {
        return $request->validate([
            'bed_number' => ['required', 'string', 'max:30',
                Rule::unique('beds', 'bed_number')->where('ward_id', $ward->id)->ignore($bed?->id)],
            'bed_type' => ['required', Rule::in(array_keys(Bed::TYPES))],
            'status' => ['sometimes', Rule::in(array_keys(Bed::STATUSES))],
            'daily_charge' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]) + ['is_active' => $request->boolean('is_active', true)];
    }
}
