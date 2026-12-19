<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DoctorScheduleController extends Controller
{
    public function index(Doctor $doctor): View
    {
        abort_unless(request()->user()->can('doctors.view') || $this->isOwnDoctor($doctor), 403);

        return view('doctors.schedule', [
            'doctor' => $doctor->load(['schedules' => fn ($q) => $q->orderBy('day_of_week')->orderBy('start_time'), 'department']),
            'days' => DoctorSchedule::DAYS,
            'canManage' => request()->user()->can('doctors.update'),
        ]);
    }

    public function store(Request $request, Doctor $doctor): RedirectResponse
    {
        abort_unless($request->user()->can('doctors.update'), 403);

        $validated = $request->validate([
            'day_of_week' => ['required', Rule::in(array_keys(DoctorSchedule::DAYS))],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'slot_duration_minutes' => ['nullable', 'integer', 'min:5', 'max:240'],
        ]);

        if (DoctorSchedule::overlaps($doctor->id, (int) $validated['day_of_week'], $validated['start_time'], $validated['end_time'])) {
            return back()->withInput()->withErrors([
                'start_time' => 'This time overlaps an existing schedule for '.DoctorSchedule::DAYS[(int) $validated['day_of_week']].'.',
            ]);
        }

        $validated['slot_duration_minutes'] = $validated['slot_duration_minutes'] ?? 15;
        $schedule = $doctor->schedules()->create($validated);
        AuditLogger::log('doctors.schedule_created', $doctor, "Schedule added for {$doctor->name}: {$schedule->dayName()} {$schedule->timeRange()}");

        return back()->with('success', 'Schedule added successfully.');
    }

    public function destroy(Doctor $doctor, DoctorSchedule $schedule): RedirectResponse
    {
        abort_unless(request()->user()->can('doctors.update'), 403);
        abort_unless($schedule->doctor_id === $doctor->id, 404);

        $schedule->delete();
        AuditLogger::log('doctors.schedule_deleted', $doctor, "Schedule removed for {$doctor->name}");

        return back()->with('success', 'Schedule removed.');
    }

    private function isOwnDoctor(Doctor $doctor): bool
    {
        return request()->user()?->doctorProfile?->id === $doctor->id;
    }
}
