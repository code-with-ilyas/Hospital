<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(DashboardService $dashboard): View
    {
        return view('dashboard', [
            'kpis' => $dashboard->kpis(),
            'charts' => $dashboard->charts(),
            'notifications' => $dashboard->recentNotifications(auth()->user()),
            'recentDoctors' => \App\Models\Doctor::active()->with('department')->latest()->limit(5)->get(),
            'todayAppointments' => \Illuminate\Support\Facades\Schema::hasTable('appointments')
                ? \App\Models\Appointment::with(['patient', 'doctor'])->forDate(now())->orderBy('slot_start')->limit(6)->get()
                : collect(),
        ]);
    }
}
