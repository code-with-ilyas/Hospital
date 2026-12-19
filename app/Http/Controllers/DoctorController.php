<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDoctorRequest;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\PublicImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DoctorController extends Controller
{
    public function index(Request $request): View
    {
        $doctors = Doctor::with('department')
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.$request->search.'%')
                ->orWhere('specialization', 'like', '%'.$request->search.'%')))
            ->when($request->filled('department'), fn ($q) => $q->where('department_id', $request->department))
            ->orderBy('name')
            ->paginate(10)->withQueryString();

        return view('doctors.index', [
            'doctors' => $doctors,
            'departments' => Department::active()->get(),
            // Doctor/Consultant user accounts that can be linked to a doctor profile.
            'doctorUsers' => User::role(['Doctor', 'Consultant'])->where('is_active', true)->orderBy('name')->get(),
            'availableToday' => Doctor::availableTodayCount(),
        ]);
    }

    public function show(Doctor $doctor): View
    {
        $doctor->load([
            'department', 'user',
            'schedules' => fn ($q) => $q->orderBy('day_of_week')->orderBy('start_time'),
            'leaves.approver',
            'attendances' => fn ($q) => $q->limit(14),
        ]);

        // Phase 2B: real upcoming appointments for this doctor.
        $upcomingAppointments = collect();
        $totalAppointments = 0;
        if (Schema::hasTable('appointments')) {
            $upcomingAppointments = $doctor->appointments()
                ->with('patient')
                ->active()
                ->whereDate('date', '>=', now()->toDateString())
                ->orderBy('date')->orderBy('slot_start')
                ->limit(8)->get();
            $totalAppointments = $doctor->appointments()->count();
        }

        return view('doctors.show', [
            'doctor' => $doctor,
            'upcomingAppointments' => $upcomingAppointments,
            'totalAppointments' => $totalAppointments,
            'hasAppointmentsTable' => Schema::hasTable('appointments'),
            'availableToday' => $doctor->isAvailableOn(),
            'canApproveLeave' => auth()->user()->hasAnyRole(['Super Admin', 'Hospital Administrator', 'Medical Director'])
                || auth()->user()->can('doctors.update'),
        ]);
    }

    public function store(StoreDoctorRequest $request): RedirectResponse
    {
        $data = $request->validated();
        if ($request->hasFile('photo')) {
            $data['photo'] = PublicImage::store($request->file('photo'), 'doctors', 'doctor');
        }

        $doctor = Doctor::create($data);
        AuditLogger::log('doctors.created', $doctor, "Doctor '{$doctor->name}' created");

        return back()->with('success', 'Doctor added successfully.');
    }

    public function update(StoreDoctorRequest $request, Doctor $doctor): RedirectResponse
    {
        $data = $request->validated();
        if ($request->hasFile('photo')) {
            $oldPhoto = $doctor->photo;
            $data['photo'] = PublicImage::store($request->file('photo'), 'doctors', 'doctor');
            PublicImage::delete($oldPhoto);
        }

        $doctor->update($data);
        AuditLogger::log('doctors.updated', $doctor, "Doctor '{$doctor->name}' updated");

        return back()->with('success', 'Doctor updated successfully.');
    }

    public function destroy(Doctor $doctor): RedirectResponse
    {
        $name = $doctor->name;
        PublicImage::delete($doctor->photo);
        $doctor->delete();
        AuditLogger::log('doctors.deleted', null, "Doctor '{$name}' deleted");

        return back()->with('success', 'Doctor removed successfully.');
    }
}
