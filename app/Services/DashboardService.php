<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class DashboardService
{
    /**
     * Real counts where Phase 1 tables exist; later-phase KPIs return 0
     * and light up automatically when their modules ship.
     */
    public function kpis(): array
    {
        $doctorsTotal = Doctor::active()->count();
        // Scheduled today + not on approved leave + not marked absent (Phase 2A).
        $doctorsAvailable = Doctor::availableTodayCount();
        $patientsTotal = Schema::hasTable('patients') ? Patient::count() : 0;

        // Phase 2B: real appointment + OPD counts for today.
        $appointmentsToday = 0;
        $opdWaiting = 0;
        $opdCompletedToday = 0;
        if (Schema::hasTable('appointments')) {
            $appointmentsToday = \App\Models\Appointment::forDate(now())->whereNotIn('status', ['cancelled'])->count();
        }
        if (Schema::hasTable('opd_visits')) {
            $opdWaiting = \App\Models\OpdVisit::whereDate('visit_date', now()->toDateString())->where('status', 'waiting')->count();
            $opdCompletedToday = \App\Models\OpdVisit::whereDate('visit_date', now()->toDateString())->where('status', 'completed')->count();
        }

        return [
            ['key' => 'patients_total', 'label' => 'Total Patients', 'value' => $patientsTotal, 'icon' => 'users', 'tone' => 'blue', 'phase' => 2],
            ['key' => 'appointments_today', 'label' => "Today's Appointments", 'value' => $appointmentsToday, 'icon' => 'calendar-days', 'tone' => 'teal', 'phase' => 2],
            ['key' => 'opd_waiting', 'label' => 'OPD Waiting', 'value' => $opdWaiting, 'icon' => 'clipboard-list', 'tone' => 'amber', 'phase' => 2],
            ['key' => 'opd_completed', 'label' => 'OPD Completed Today', 'value' => $opdCompletedToday, 'icon' => 'calendar-check', 'tone' => 'teal', 'phase' => 2],
            ['key' => 'doctors_total', 'label' => 'Total Doctors', 'value' => $doctorsTotal, 'icon' => 'stethoscope', 'tone' => 'blue', 'phase' => 1],
            ['key' => 'doctors_available', 'label' => 'Available Doctors', 'value' => $doctorsAvailable, 'icon' => 'user-check', 'tone' => 'teal', 'phase' => 1],
            ['key' => 'admitted', 'label' => 'Admitted Patients', 'value' => $this->countIfExists('admissions'), 'icon' => 'bed-double', 'tone' => 'blue', 'phase' => 3],
            ['key' => 'discharged', 'label' => 'Discharged Patients', 'value' => 0, 'icon' => 'log-out', 'tone' => 'teal', 'phase' => 3],
            ['key' => 'emergency', 'label' => 'Emergency Patients', 'value' => $this->countIfExists('emergency_cases'), 'icon' => 'siren', 'tone' => 'red', 'phase' => 3],
            ['key' => 'beds_available', 'label' => 'Available Beds', 'value' => $this->countIfExists('beds'), 'icon' => 'bed', 'tone' => 'teal', 'phase' => 3],
            ['key' => 'beds_occupied', 'label' => 'Occupied Beds', 'value' => 0, 'icon' => 'bed', 'tone' => 'amber', 'phase' => 3],
            ['key' => 'revenue_today', 'label' => "Today's Revenue", 'value' => 0, 'money' => true, 'icon' => 'banknote', 'tone' => 'teal', 'phase' => 5],
            ['key' => 'revenue_month', 'label' => 'Monthly Revenue', 'value' => 0, 'money' => true, 'icon' => 'trending-up', 'tone' => 'blue', 'phase' => 5],
            ['key' => 'pending_payments', 'label' => 'Pending Payments', 'value' => 0, 'money' => true, 'icon' => 'clock', 'tone' => 'amber', 'phase' => 5],
            ['key' => 'pharmacy_sales', 'label' => 'Pharmacy Sales', 'value' => 0, 'money' => true, 'icon' => 'pill', 'tone' => 'teal', 'phase' => 4],
            ['key' => 'lab_tests', 'label' => 'Laboratory Tests', 'value' => $this->countIfExists('lab_orders'), 'icon' => 'flask-conical', 'tone' => 'blue', 'phase' => 4],
            ['key' => 'lab_pending', 'label' => 'Pending Lab Reports', 'value' => 0, 'icon' => 'file-clock', 'tone' => 'amber', 'phase' => 4],
            ['key' => 'ot_schedule', 'label' => 'OT Schedule Today', 'value' => $this->countIfExists('operations'), 'icon' => 'scissors', 'tone' => 'blue', 'phase' => 4],
            ['key' => 'departments', 'label' => 'Departments', 'value' => Department::where('is_active', true)->count(), 'icon' => 'building-2', 'tone' => 'blue', 'phase' => 1],
            ['key' => 'staff_total', 'label' => 'Total Staff Users', 'value' => User::where('is_active', true)->count(), 'icon' => 'user-cog', 'tone' => 'teal', 'phase' => 1],
        ];
    }

    public function charts(): array
    {
        $days = collect(range(6, 0))->map(fn ($i) => now()->subDays($i)->format('D d M'))->all();
        $deptLabels = Department::active()->limit(6)->pluck('name')->all();
        $deptData = Department::active()->withCount('doctors')->limit(6)->pluck('doctors_count')->all();

        $line = fn (string $label, array $data, string $color, string $fill) => json_encode([
            'type' => 'line',
            'data' => ['labels' => $days, 'datasets' => [['label' => $label, 'data' => $data, 'borderColor' => $color, 'backgroundColor' => $fill, 'fill' => true, 'tension' => 0.4]]],
            'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]]],
        ]);

        // Patient registration trend — last 30 days, real data (Phase 2A).
        $regDays = collect(range(29, 0))->map(fn ($i) => now()->subDays($i));
        $regLabels = $regDays->map(fn ($d) => $d->format('d M'))->all();
        $regData = array_fill(0, 30, 0);
        if (Schema::hasTable('patients')) {
            $counts = Patient::where('created_at', '>=', now()->subDays(29)->startOfDay())
                ->get(['created_at'])
                ->groupBy(fn ($p) => $p->created_at->toDateString())
                ->map->count();
            $regData = $regDays->map(fn ($d) => $counts[$d->toDateString()] ?? 0)->all();
        }

        // Appointment status mix for today — real data (Phase 2B).
        $statusLabels = ['Scheduled', 'Confirmed', 'Checked In', 'Completed', 'No Show', 'Cancelled'];
        $statusKeys = ['scheduled', 'confirmed', 'checked_in', 'completed', 'no_show', 'cancelled'];
        $statusData = array_fill(0, 6, 0);
        if (Schema::hasTable('appointments')) {
            $counts = \App\Models\Appointment::forDate(now())
                ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
            $statusData = array_map(fn ($k) => (int) ($counts[$k] ?? 0), $statusKeys);
        }

        return [
            'appointments_status' => json_encode([
                'type' => 'doughnut',
                'data' => ['labels' => $statusLabels, 'datasets' => [['data' => $statusData, 'backgroundColor' => ['#0F2A4A', '#0D9488', '#f59e0b', '#10b981', '#94a3b8', '#ef4444']]]],
                'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['position' => 'bottom']]],
            ]),
            'appointments_status_empty' => array_sum($statusData) === 0,
            'revenue' => $line('Revenue (Rs)', array_fill(0, 7, 0), '#0d9488', 'rgba(13,148,136,0.12)'),
            'revenue_empty' => true,
            'registrations' => json_encode([
                'type' => 'bar',
                'data' => ['labels' => $regLabels, 'datasets' => [['label' => 'Registrations', 'data' => $regData, 'backgroundColor' => '#0d9488', 'borderRadius' => 4]]],
                'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['ticks' => ['maxTicksLimit' => 10]], 'y' => ['ticks' => ['stepSize' => 1], 'beginAtZero' => true]]],
            ]),
            'registrations_empty' => array_sum($regData) === 0,
            'beds' => json_encode([
                'type' => 'doughnut',
                'data' => ['labels' => ['Available', 'Occupied', 'Reserved', 'Cleaning'], 'datasets' => [['data' => [0, 0, 0, 0], 'backgroundColor' => ['#0d9488', '#0F2A4A', '#f59e0b', '#94a3b8']]]],
                'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['position' => 'bottom']]],
            ]),
            'beds_empty' => true,
            'departments' => json_encode([
                'type' => 'bar',
                'data' => ['labels' => $deptLabels, 'datasets' => [['label' => 'Doctors', 'data' => $deptData, 'backgroundColor' => '#0d9488', 'borderRadius' => 6]]],
                'options' => ['indexAxis' => 'y', 'responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['ticks' => ['stepSize' => 1]]]],
            ]),
        ];
    }

    public function recentNotifications(User $user)
    {
        return AppNotification::visibleTo($user)->latest()->limit(6)->get();
    }

    private function countIfExists(string $table): int
    {
        return Schema::hasTable($table) ? (int) \DB::table($table)->count() : 0;
    }
}
