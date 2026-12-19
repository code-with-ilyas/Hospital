<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\DoctorLeave;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DoctorLeaveController extends Controller
{
    /** Leave can be requested by an admin (doctors.update) or by the doctor themselves. */
    public function store(Request $request, Doctor $doctor): RedirectResponse
    {
        abort_unless($request->user()->can('doctors.update') || $request->user()->doctorProfile?->id === $doctor->id, 403);

        $validated = $request->validate([
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $leave = $doctor->leaves()->create([...$validated, 'status' => 'pending']);
        AuditLogger::log('doctors.leave_requested', $doctor, "Leave requested for {$doctor->name}: {$leave->from_date->format('d-m-Y')} to {$leave->to_date->format('d-m-Y')}");

        return back()->with('success', 'Leave request submitted. It is pending approval.');
    }

    public function approve(Request $request, Doctor $doctor, DoctorLeave $leave): RedirectResponse
    {
        $this->authorizeApproval($request->user());
        abort_unless($leave->doctor_id === $doctor->id, 404);

        $leave->update(['status' => 'approved', 'approved_by' => $request->user()->id]);
        AuditLogger::log('doctors.leave_approved', $doctor, "Leave approved for {$doctor->name}");

        return back()->with('success', 'Leave approved.');
    }

    public function reject(Request $request, Doctor $doctor, DoctorLeave $leave): RedirectResponse
    {
        $this->authorizeApproval($request->user());
        abort_unless($leave->doctor_id === $doctor->id, 404);

        $leave->update(['status' => 'rejected', 'approved_by' => $request->user()->id]);
        AuditLogger::log('doctors.leave_rejected', $doctor, "Leave rejected for {$doctor->name}");

        return back()->with('success', 'Leave rejected.');
    }

    /** Hospital Administrator / Medical Director / Super Admin approve leave. */
    private function authorizeApproval(User $user): void
    {
        abort_unless(
            $user->hasAnyRole(['Super Admin', 'Hospital Administrator', 'Medical Director'])
                || $user->can('doctors.update'),
            403
        );
    }
}
