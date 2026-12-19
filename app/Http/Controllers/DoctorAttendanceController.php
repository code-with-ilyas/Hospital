<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\DoctorAttendance;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DoctorAttendanceController extends Controller
{
    /** Simple daily attendance sheet for all active doctors. */
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('doctors.view'), 403);

        $date = $request->input('date', now()->toDateString());
        $doctors = Doctor::active()->with('department')->orderBy('name')->get();
        $attendances = DoctorAttendance::whereDate('date', $date)
            ->get()->keyBy('doctor_id');

        return view('doctors.attendance', [
            'doctors' => $doctors,
            'attendances' => $attendances,
            'date' => $date,
            'statuses' => DoctorAttendance::STATUSES,
            'canMark' => $request->user()->can('doctors.update'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('doctors.update'), 403);

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'attendance' => ['required', 'array'],
            'attendance.*.status' => ['required', Rule::in(array_keys(DoctorAttendance::STATUSES))],
            'attendance.*.check_in' => ['nullable', 'date_format:H:i'],
            'attendance.*.check_out' => ['nullable', 'date_format:H:i'],
        ]);

        foreach ($validated['attendance'] as $doctorId => $row) {
            DoctorAttendance::updateOrCreate(
                ['doctor_id' => (int) $doctorId, 'date' => $validated['date']],
                [
                    'status' => $row['status'],
                    'check_in' => $row['check_in'] ?? null,
                    'check_out' => $row['check_out'] ?? null,
                ]
            );
        }

        AuditLogger::log('doctors.attendance_marked', null, "Doctor attendance marked for {$validated['date']}");

        return back()->with('success', 'Attendance saved for '.$validated['date'].'.');
    }
}
