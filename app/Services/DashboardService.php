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

        // Phase 3A: real IPD + bed counts.
        $admittedPatients = 0;
        $admissionsToday = 0;
        $dischargesToday = 0;
        $bedsAvailable = 0;
        $bedsOccupied = 0;
        if (Schema::hasTable('admissions')) {
            $admittedPatients = \App\Models\Admission::active()->count();
            $admissionsToday = \App\Models\Admission::whereDate('admitted_at', now()->toDateString())->count();
            $dischargesToday = \App\Models\Admission::whereDate('discharged_at', now()->toDateString())
                ->whereIn('status', \App\Models\Admission::OUTCOMES)->count();
        }
        if (Schema::hasTable('beds')) {
            $bedsAvailable = \App\Models\Bed::available()->count();
            $bedsOccupied = \App\Models\Bed::where('status', 'occupied')->count();
        }

        // Phase 3B: real emergency queue + vitals-overdue counts.
        $emergencyWaiting = 0;
        $emergencyCritical = 0;
        $vitalsOverdue = 0;
        if (Schema::hasTable('emergency_visits')) {
            $emergencyWaiting = \App\Models\EmergencyVisit::active()->count();
            $emergencyCritical = \App\Models\EmergencyVisit::active()->where('triage_level', 'critical')->count();
        }
        if (Schema::hasTable('nursing_vitals') && Schema::hasTable('admissions')) {
            $vitalsOverdue = \App\Models\NursingVital::overdueAdmissions()->count();
        }

        // Phase 4A: real pharmacy + lab counts.
        $pharmacyWaiting = 0;
        $pharmacySalesToday = 0;
        $lowStockCount = 0;
        $labOrdersToday = 0;
        $labAwaitingSample = 0;
        $labPendingVerification = 0;
        if (Schema::hasTable('prescription_items')) {
            $pharmacyWaiting += \App\Models\PrescriptionItem::whereIn('dispense_status', ['pending', 'partial'])->count();
        }
        if (Schema::hasTable('doctor_orders')) {
            $pharmacyWaiting += \App\Models\DoctorOrder::where('status', 'active')->whereIn('dispense_status', ['pending', 'partial'])->count();
        }
        if (Schema::hasTable('pharmacy_bills')) {
            $pharmacySalesToday = (int) round(\App\Models\PharmacyBill::whereDate('created_at', now()->toDateString())->sum('total_paisa') / 100);
        }
        if (Schema::hasTable('medicines')) {
            $lowStockCount = \App\Models\Medicine::active()->with('batches')->get()->filter(fn ($m) => $m->isLowStock())->count();
        }
        if (Schema::hasTable('lab_orders')) {
            $labOrdersToday = \App\Models\LabOrder::whereDate('ordered_at', now()->toDateString())->count();
            $labAwaitingSample = \App\Models\LabOrderItem::where('status', 'ordered')->count();
            $labPendingVerification = \App\Models\LabOrderItem::where('status', 'result_entered')->count();
        }

        // Phase 4B: real radiology + OT counts.
        $radToday = 0;
        $radPendingReports = 0;
        $surgeriesToday = 0;
        $surgeriesInProgress = 0;
        if (Schema::hasTable('radiology_studies')) {
            $radToday = \App\Models\RadiologyStudy::whereDate('created_at', now()->toDateString())->count();
            $radPendingReports = \App\Models\RadiologyStudy::whereIn('status', ['performed', 'report_writing'])->count();
        }
        if (Schema::hasTable('surgeries')) {
            $surgeriesToday = \App\Models\Surgery::whereDate('scheduled_at', now()->toDateString())->whereNotIn('status', ['cancelled'])->count();
            $surgeriesInProgress = \App\Models\Surgery::where('status', 'in_progress')->count();
        }

        // Phase 5A: real billing KPIs (collection / baqaya / invoices today).
        $collectionToday = 0;
        $collectionMonth = 0;
        $outstandingBaqaya = 0;
        $invoicesToday = 0;
        if (Schema::hasTable('billing_invoices')) {
            $accounts = app(AccountsService::class);
            $collectionToday = (int) round($accounts->collectionForDate(now()->toDateString()) / 100);
            $collectionMonth = (int) round($accounts->incomeExpenseSummary(now()->toDateString())['month_income_paisa'] / 100);
            $outstandingBaqaya = (int) round(app(BillingService::class)->outstandingPaisa() / 100);
            $invoicesToday = \App\Models\BillingInvoice::whereDate('invoice_date', now()->toDateString())->where('status', '!=', 'void')->count();
        }

        // Phase 5B: HR + general inventory KPIs.
        $staffOnLeaveToday = 0;
        $staffPresentToday = 0;
        $generalLowStock = 0;
        $pendingPos = 0;
        $payrollStatus = '—';
        if (Schema::hasTable('hr_attendances')) {
            $staffOnLeaveToday = \App\Models\HrAttendance::whereDate('date', now()->toDateString())->where('status', 'on_leave')->count();
            $staffPresentToday = \App\Models\HrAttendance::whereDate('date', now()->toDateString())->whereIn('status', ['present', 'late', 'half_day'])->count();
        }
        if (Schema::hasTable('inv_items')) {
            $generalLowStock = app(InventoryService::class)->lowStockItems()->count();
            $pendingPos = \App\Models\InvPurchaseOrder::where('status', 'pending')->count();
        }
        if (Schema::hasTable('hr_payrolls')) {
            $currentPayroll = \App\Models\HrPayroll::where('year', now()->year)->where('month', now()->month)->first();
            $payrollStatus = $currentPayroll ? ($currentPayroll->isFinalized() ? 'Finalized' : 'Draft') : 'Not generated';
        }

        // Phase 6A: ambulance fleet + insurance claim KPIs.
        $ambulancesAvailable = 0;
        $activeTrips = 0;
        $tripsToday = 0;
        $claimsAwaiting = 0;
        $approvedUnpaid = 0;
        $policiesExpiring = 0;
        if (Schema::hasTable('ambulances')) {
            $ambulancesAvailable = \App\Models\Ambulance::where('status', 'available')->where('is_active', true)->count();
        }
        if (Schema::hasTable('ambulance_trips')) {
            $activeTrips = \App\Models\AmbulanceTrip::whereIn('status', \App\Models\AmbulanceTrip::ACTIVE_STATUSES)->count();
            $tripsToday = \App\Models\AmbulanceTrip::whereDate('call_at', now()->toDateString())->count();
        }
        if (Schema::hasTable('insurance_claims')) {
            $claimsAwaiting = \App\Models\InsuranceClaim::where('status', 'submitted')->count();
            $approvedUnpaid = (int) round(\App\Models\InsuranceClaim::where('status', 'approved')->get()
                ->sum(fn ($c) => $c->companyOutstandingPaisa()) / 100);
        }
        if (Schema::hasTable('patient_policies')) {
            $policiesExpiring = \App\Models\PatientPolicy::where('status', 'active')
                ->whereBetween('expiry_date', [now()->toDateString(), now()->addDays(30)->toDateString()])->count();
        }

        return [
            ['key' => 'patients_total', 'label' => 'Total Patients', 'value' => $patientsTotal, 'icon' => 'users', 'tone' => 'blue', 'phase' => 2, 'category' => 'clinical'],
            ['key' => 'appointments_today', 'label' => "Today's Appointments", 'value' => $appointmentsToday, 'icon' => 'calendar-days', 'tone' => 'teal', 'phase' => 2, 'category' => 'clinical', 'summary' => true],
            ['key' => 'opd_waiting', 'label' => 'OPD Waiting', 'value' => $opdWaiting, 'icon' => 'clipboard-list', 'tone' => 'amber', 'phase' => 2, 'category' => 'clinical', 'summary' => true],
            ['key' => 'opd_completed', 'label' => 'OPD Completed Today', 'value' => $opdCompletedToday, 'icon' => 'calendar-check', 'tone' => 'teal', 'phase' => 2, 'category' => 'clinical'],
            ['key' => 'doctors_total', 'label' => 'Total Doctors', 'value' => $doctorsTotal, 'icon' => 'stethoscope', 'tone' => 'blue', 'phase' => 1, 'category' => 'clinical'],
            ['key' => 'doctors_available', 'label' => 'Available Doctors', 'value' => $doctorsAvailable, 'icon' => 'user-check', 'tone' => 'teal', 'phase' => 1, 'category' => 'clinical', 'summary' => true],
            ['key' => 'admitted', 'label' => 'Admitted Patients', 'value' => $admittedPatients, 'icon' => 'bed-double', 'tone' => 'blue', 'phase' => 3, 'category' => 'clinical', 'summary' => true],
            ['key' => 'admissions_today', 'label' => 'Admissions Today', 'value' => $admissionsToday, 'icon' => 'log-in', 'tone' => 'teal', 'phase' => 3, 'category' => 'clinical'],
            ['key' => 'discharged', 'label' => 'Discharges Today', 'value' => $dischargesToday, 'icon' => 'log-out', 'tone' => 'teal', 'phase' => 3, 'category' => 'clinical'],
            ['key' => 'emergency', 'label' => 'Emergency Waiting', 'value' => $emergencyWaiting, 'icon' => 'siren', 'tone' => 'red', 'phase' => 3, 'category' => 'clinical'],
            ['key' => 'emergency_critical', 'label' => 'Emergency Critical', 'value' => $emergencyCritical, 'icon' => 'siren', 'tone' => 'red', 'phase' => 3, 'category' => 'clinical', 'summary' => true],
            ['key' => 'vitals_overdue', 'label' => 'Vitals Overdue (4h+)', 'value' => $vitalsOverdue, 'icon' => 'heart-pulse', 'tone' => 'amber', 'phase' => 3, 'category' => 'clinical', 'summary' => true],
            ['key' => 'beds_available', 'label' => 'Available Beds', 'value' => $bedsAvailable, 'icon' => 'bed', 'tone' => 'teal', 'phase' => 3, 'category' => 'clinical', 'summary' => true],
            ['key' => 'beds_occupied', 'label' => 'Occupied Beds', 'value' => $bedsOccupied, 'icon' => 'bed', 'tone' => 'amber', 'phase' => 3, 'category' => 'clinical'],
            ['key' => 'revenue_today', 'label' => "Today's Collection", 'value' => $collectionToday, 'money' => true, 'icon' => 'banknote', 'tone' => 'teal', 'phase' => 5, 'category' => 'billing', 'summary' => true],
            ['key' => 'revenue_month', 'label' => 'Monthly Collection', 'value' => $collectionMonth, 'money' => true, 'icon' => 'trending-up', 'tone' => 'blue', 'phase' => 5, 'category' => 'billing'],
            ['key' => 'pending_payments', 'label' => 'Outstanding Baqaya', 'value' => $outstandingBaqaya, 'money' => true, 'icon' => 'clock', 'tone' => 'amber', 'phase' => 5, 'category' => 'billing', 'summary' => true],
            ['key' => 'invoices_today', 'label' => "Today's Invoices", 'value' => $invoicesToday, 'icon' => 'receipt', 'tone' => 'blue', 'phase' => 5, 'category' => 'billing'],
            ['key' => 'pharmacy_waiting', 'label' => 'Prescriptions Waiting', 'value' => $pharmacyWaiting, 'icon' => 'pill', 'tone' => 'amber', 'phase' => 4, 'category' => 'pharmacy_lab_ot', 'summary' => true],
            ['key' => 'pharmacy_sales', 'label' => 'Pharmacy Sales Today', 'value' => $pharmacySalesToday, 'money' => true, 'icon' => 'pill', 'tone' => 'teal', 'phase' => 4, 'category' => 'pharmacy_lab_ot'],
            ['key' => 'low_stock', 'label' => 'Low Stock Alerts', 'value' => $lowStockCount, 'icon' => 'package', 'tone' => 'red', 'phase' => 4, 'category' => 'pharmacy_lab_ot'],
            ['key' => 'lab_tests', 'label' => 'Lab Orders Today', 'value' => $labOrdersToday, 'icon' => 'flask-conical', 'tone' => 'blue', 'phase' => 4, 'category' => 'pharmacy_lab_ot'],
            ['key' => 'lab_awaiting_sample', 'label' => 'Lab Awaiting Sample', 'value' => $labAwaitingSample, 'icon' => 'droplet', 'tone' => 'amber', 'phase' => 4, 'category' => 'pharmacy_lab_ot'],
            ['key' => 'lab_pending', 'label' => 'Lab Pending Verification', 'value' => $labPendingVerification, 'icon' => 'file-clock', 'tone' => 'amber', 'phase' => 4, 'category' => 'pharmacy_lab_ot', 'summary' => true],
            ['key' => 'radiology_today', 'label' => 'Radiology Studies Today', 'value' => $radToday, 'icon' => 'scan', 'tone' => 'blue', 'phase' => 4, 'category' => 'pharmacy_lab_ot'],
            ['key' => 'radiology_pending', 'label' => 'Radiology Pending Reports', 'value' => $radPendingReports, 'icon' => 'file-clock', 'tone' => 'amber', 'phase' => 4, 'category' => 'pharmacy_lab_ot'],
            ['key' => 'ot_schedule', 'label' => "Today's Surgeries", 'value' => $surgeriesToday, 'icon' => 'scissors', 'tone' => 'blue', 'phase' => 4, 'category' => 'pharmacy_lab_ot'],
            ['key' => 'ot_in_progress', 'label' => 'Surgeries In Progress', 'value' => $surgeriesInProgress, 'icon' => 'activity', 'tone' => 'teal', 'phase' => 4, 'category' => 'pharmacy_lab_ot'],
            ['key' => 'departments', 'label' => 'Departments', 'value' => Department::where('is_active', true)->count(), 'icon' => 'building-2', 'tone' => 'blue', 'phase' => 1, 'category' => 'hr_inventory'],
            ['key' => 'staff_total', 'label' => 'Total Staff Users', 'value' => User::where('is_active', true)->count(), 'icon' => 'user-cog', 'tone' => 'teal', 'phase' => 1, 'category' => 'hr_inventory'],
            ['key' => 'staff_present', 'label' => 'Staff Present Today', 'value' => $staffPresentToday, 'icon' => 'user-check', 'tone' => 'teal', 'phase' => 5, 'category' => 'hr_inventory'],
            ['key' => 'staff_on_leave', 'label' => 'Staff on Leave Today', 'value' => $staffOnLeaveToday, 'icon' => 'calendar-days', 'tone' => 'amber', 'phase' => 5, 'category' => 'hr_inventory'],
            ['key' => 'payroll_status', 'label' => 'Payroll — '.now()->format('M Y'), 'value' => $payrollStatus, 'icon' => 'wallet', 'tone' => 'blue', 'phase' => 5, 'category' => 'hr_inventory'],
            ['key' => 'inventory_low_stock', 'label' => 'Inventory Low Stock', 'value' => $generalLowStock, 'icon' => 'package', 'tone' => 'red', 'phase' => 5, 'category' => 'hr_inventory'],
            ['key' => 'pending_pos', 'label' => 'POs Pending Approval', 'value' => $pendingPos, 'icon' => 'clipboard-list', 'tone' => 'amber', 'phase' => 5, 'category' => 'hr_inventory'],
            ['key' => 'ambulances_available', 'label' => 'Ambulances Available', 'value' => $ambulancesAvailable, 'icon' => 'ambulance', 'tone' => 'teal', 'phase' => 6, 'category' => 'ambulance_insurance'],
            ['key' => 'active_trips', 'label' => 'Active Ambulance Trips', 'value' => $activeTrips, 'icon' => 'ambulance', 'tone' => 'amber', 'phase' => 6, 'category' => 'ambulance_insurance', 'summary' => true],
            ['key' => 'trips_today', 'label' => 'Ambulance Trips Today', 'value' => $tripsToday, 'icon' => 'ambulance', 'tone' => 'blue', 'phase' => 6, 'category' => 'ambulance_insurance'],
            ['key' => 'claims_awaiting', 'label' => 'Claims Awaiting Company', 'value' => $claimsAwaiting, 'icon' => 'shield-check', 'tone' => 'amber', 'phase' => 6, 'category' => 'ambulance_insurance'],
            ['key' => 'approved_unpaid', 'label' => 'Insurance Approved-Unpaid', 'value' => $approvedUnpaid, 'money' => true, 'icon' => 'shield-check', 'tone' => 'teal', 'phase' => 6, 'category' => 'ambulance_insurance'],
            ['key' => 'policies_expiring', 'label' => 'Policies Expiring (30d)', 'value' => $policiesExpiring, 'icon' => 'file-clock', 'tone' => 'red', 'phase' => 6, 'category' => 'ambulance_insurance'],
        ];
    }

    /**
     * Urgent KPI alerts for the dashboard strip — shown on every tab so
     * critical items are never hidden behind a category. Derived from the
     * already-computed KPI list (no extra queries); empty when all clear.
     */
    public function alerts(array $kpis): array
    {
        $routes = [
            'emergency_critical' => 'emergency.index',
            'vitals_overdue' => 'nursing.ward',
            'low_stock' => 'pharmacy.medicines',
            'inventory_low_stock' => 'inventory.index',
        ];

        $alerts = [];
        foreach ($kpis as $kpi) {
            if (! isset($routes[$kpi['key']]) || ! is_numeric($kpi['value']) || $kpi['value'] <= 0) {
                continue;
            }
            $alerts[] = [
                'key' => $kpi['key'],
                'label' => $kpi['label'],
                'value' => $kpi['value'],
                'tone' => $kpi['tone'],
                'route' => $routes[$kpi['key']],
            ];
        }

        return $alerts;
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

        // Phase 5A: real 7-day collection trend (payments + advances − refunds).
        $revenueData = array_fill(0, 7, 0);
        if (Schema::hasTable('billing_payments')) {
            $accounts = app(AccountsService::class);
            foreach (range(6, 0) as $i) {
                $revenueData[6 - $i] = (int) round($accounts->collectionForDate(now()->subDays($i)->toDateString()) / 100);
            }
        }

        return [
            'appointments_status' => json_encode([
                'type' => 'doughnut',
                'data' => ['labels' => $statusLabels, 'datasets' => [['data' => $statusData, 'backgroundColor' => ['#0F2A4A', '#0D9488', '#f59e0b', '#10b981', '#94a3b8', '#ef4444']]]],
                'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['position' => 'bottom']]],
            ]),
            'appointments_status_empty' => array_sum($statusData) === 0,
            'revenue' => $line('Collection (Rs)', $revenueData, '#0d9488', 'rgba(13,148,136,0.12)'),
            'revenue_empty' => array_sum($revenueData) === 0,
            'registrations' => json_encode([
                'type' => 'bar',
                'data' => ['labels' => $regLabels, 'datasets' => [['label' => 'Registrations', 'data' => $regData, 'backgroundColor' => '#0d9488', 'borderRadius' => 4]]],
                'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['ticks' => ['maxTicksLimit' => 10]], 'y' => ['ticks' => ['stepSize' => 1], 'beginAtZero' => true]]],
            ]),
            'registrations_empty' => array_sum($regData) === 0,
            'beds' => json_encode([
                'type' => 'doughnut',
                'data' => ['labels' => ['Available', 'Occupied', 'Reserved', 'Cleaning'], 'datasets' => [['data' => $this->bedStatusCounts(), 'backgroundColor' => ['#0d9488', '#0F2A4A', '#f59e0b', '#94a3b8']]]],
                'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['position' => 'bottom']]],
            ]),
            'beds_empty' => array_sum($this->bedStatusCounts()) === 0,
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

    /** [available, occupied, reserved, cleaning] — real bed counts (Phase 3A). */
    private function bedStatusCounts(): array
    {
        if (! Schema::hasTable('beds')) {
            return [0, 0, 0, 0];
        }
        $counts = \App\Models\Bed::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            (int) ($counts['available'] ?? 0),
            (int) ($counts['occupied'] ?? 0),
            (int) ($counts['reserved'] ?? 0),
            (int) ($counts['cleaning'] ?? 0),
        ];
    }

    private function countIfExists(string $table): int
    {
        return Schema::hasTable($table) ? (int) \DB::table($table)->count() : 0;
    }
}
