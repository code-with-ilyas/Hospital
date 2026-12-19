<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/** Doctor-role scoping: a user linked to a doctor profile sees only their own data. */
class MyScheduleController extends Controller
{
    public function index(Request $request): View
    {
        $doctor = $request->user()->doctorProfile;
        abort_unless($doctor, 403, 'No doctor profile is linked to your account.');

        $doctor->load([
            'department',
            'schedules' => fn ($q) => $q->where('is_active', true)->orderBy('day_of_week')->orderBy('start_time'),
            'leaves',
            'attendances' => fn ($q) => $q->limit(14),
        ]);

        return view('doctors.my-schedule', [
            'doctor' => $doctor,
            'availableToday' => $doctor->isAvailableOn(),
        ]);
    }
}
