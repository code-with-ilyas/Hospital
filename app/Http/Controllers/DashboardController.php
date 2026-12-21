<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(DashboardService $dashboard): View|RedirectResponse
    {
        // Phase 6B: Patient-role accounts belong to the Patient Portal.
        if (auth()->user()->hasRole('Patient') && ! auth()->user()->can('patients.view')) {
            return redirect()->route('portal');
        }

        $kpis = $dashboard->kpis();

        return view('dashboard', [
            'kpis' => $kpis,
            'alerts' => $dashboard->alerts($kpis),
            'charts' => $dashboard->charts(),
            'notifications' => $dashboard->recentNotifications(auth()->user()),
            'recentDoctors' => \App\Models\Doctor::active()->with('department')->latest()->limit(5)->get(),
            'erQueue' => \Illuminate\Support\Facades\Schema::hasTable('emergency_visits')
                ? \App\Models\EmergencyVisit::active()->with('patient')->queueOrder()->limit(5)->get()
                : collect(),
            'vitalsOverdue' => \Illuminate\Support\Facades\Schema::hasTable('nursing_vitals')
                ? \App\Models\NursingVital::overdueAdmissions()->take(5)
                : collect(),
            'todayAppointments' => \Illuminate\Support\Facades\Schema::hasTable('appointments')
                ? \App\Models\Appointment::with(['patient', 'doctor'])->forDate(now())->orderBy('slot_start')->limit(6)->get()
                : collect(),
            'recentAdmissions' => \Illuminate\Support\Facades\Schema::hasTable('admissions')
                ? \App\Models\Admission::with(['patient', 'ward', 'bed'])->latest('admitted_at')->limit(5)->get()
                : collect(),
            // Phase 7: backup status card (admins only — backups.view).
            'backupStatus' => auth()->user()->can('backups.view') && \Illuminate\Support\Facades\Schema::hasTable('backups')
                ? app(\App\Services\BackupService::class)->status()
                : null,
        ]);
    }
}
