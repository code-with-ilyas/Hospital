<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\AmbulanceTrip;
use App\Models\Appointment;
use App\Models\Bed;
use App\Models\BillingCharge;
use App\Models\BillingInvoice;
use App\Models\BillingPayment;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\EmergencyVisit;
use App\Models\HrAttendance;
use App\Models\HrLeaveRequest;
use App\Models\HrPayroll;
use App\Models\InsuranceClaim;
use App\Models\LabOrderItem;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\OpdVisit;
use App\Models\OperationTheatre;
use App\Models\Patient;
use App\Models\PharmacyBill;
use App\Models\RadiologyStudy;
use App\Models\Surgery;
use App\Models\User;
use App\Models\Ward;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7 report-definition service — the single source of truth for every
 * report. The on-screen table, the branded PDF, the Excel workbook and the
 * print view ALL consume run()'s rows + totals, so an export can never
 * disagree with what the user saw on screen.
 *
 * Money stays integer paisa end-to-end and is formatted only for display
 * (Money::pkr). Dates display DD-MM-YYYY (Asia/Karachi app timezone).
 */
class ReportService
{
    /** key => definition. 'requires' is the module permission (plus reports.view). */
    public static function catalog(): array
    {
        return [
            // Patients
            'patients-registrations' => ['title' => 'Patient Registrations by Day', 'group' => 'Patients', 'icon' => 'users', 'requires' => 'patients.view', 'description' => 'New patient registrations for each day in the selected period.'],
            'patients-by-department' => ['title' => 'Patients Seen by Department', 'group' => 'Patients', 'icon' => 'building-2', 'requires' => 'patients.view', 'department' => true, 'description' => 'Distinct patients with appointments, grouped by department.'],
            'patients-demographics' => ['title' => 'Patients by Gender & Age Group', 'group' => 'Patients', 'icon' => 'users', 'requires' => 'patients.view', 'description' => 'Registrations in the period split by gender and age group.'],
            // Appointments
            'appointments-volume' => ['title' => 'Appointment Volume & Status', 'group' => 'Appointments', 'icon' => 'calendar-days', 'requires' => 'appointments.view', 'department' => true, 'doctor' => true, 'description' => 'Daily appointment totals with completed, cancelled and no-show counts.'],
            'appointments-no-show' => ['title' => 'No-Show Rate by Doctor', 'group' => 'Appointments', 'icon' => 'calendar-days', 'requires' => 'appointments.view', 'department' => true, 'doctor' => true, 'description' => 'No-show rate = no-shows ÷ appointments due (cancelled excluded).'],
            // OPD
            'opd-doctor-load' => ['title' => 'OPD Visits & Doctor Load', 'group' => 'OPD', 'icon' => 'clipboard-list', 'requires' => 'opd.view', 'department' => true, 'doctor' => true, 'description' => 'OPD tokens and completed consultations per doctor.'],
            // IPD
            'ipd-admissions' => ['title' => 'Admissions, Discharges & Stay', 'group' => 'IPD', 'icon' => 'bed-double', 'requires' => 'ipd.view', 'description' => 'Admissions and discharges per ward with average length of stay.'],
            'ipd-bed-occupancy' => ['title' => 'Bed Occupancy by Ward', 'group' => 'IPD', 'icon' => 'bed', 'requires' => 'wards.view', 'description' => 'Live bed occupancy snapshot per ward (current status).'],
            // Pharmacy
            'pharmacy-sales' => ['title' => 'Pharmacy Dispensing Sales', 'group' => 'Pharmacy', 'icon' => 'pill', 'requires' => 'pharmacy.view', 'description' => 'Daily pharmacy bills and dispensing sales value.'],
            'pharmacy-low-stock' => ['title' => 'Pharmacy Low Stock', 'group' => 'Pharmacy', 'icon' => 'pill', 'requires' => 'pharmacy.view', 'description' => 'Medicines at or below their reorder level right now.'],
            'pharmacy-expiring' => ['title' => 'Expiring Medicine Batches', 'group' => 'Pharmacy', 'icon' => 'pill', 'requires' => 'pharmacy.view', 'description' => 'Active batches expiring within the next 90 days.'],
            // Lab / Radiology / OT
            'lab-volumes' => ['title' => 'Lab Test Volumes & Turnaround', 'group' => 'Laboratory', 'icon' => 'flask-conical', 'requires' => 'lab.view', 'description' => 'Test items, verified reports, pending verification and turnaround.'],
            'radiology-volumes' => ['title' => 'Radiology Study Volumes', 'group' => 'Radiology', 'icon' => 'scan', 'requires' => 'radiology.view', 'description' => 'Studies per investigation with verified and pending reports.'],
            'ot-utilization' => ['title' => 'OT Utilization by Theatre', 'group' => 'Operation Theatre', 'icon' => 'scissors', 'requires' => 'ot.view', 'description' => 'Theatre use against 12 working hours per day in the period.'],
            'ot-by-surgeon' => ['title' => 'Surgeries by Surgeon', 'group' => 'Operation Theatre', 'icon' => 'scissors', 'requires' => 'ot.view', 'doctor' => true, 'description' => 'Scheduled, completed and emergency surgeries per surgeon.'],
            // Emergency / Ambulance / Insurance
            'emergency-triage' => ['title' => 'Emergency Triage & Dispositions', 'group' => 'Emergency', 'icon' => 'siren', 'requires' => 'emergency.view', 'description' => 'Triage levels with admission, OPD, discharge and other outcomes.'],
            'ambulance-trips' => ['title' => 'Ambulance Trips & Response Times', 'group' => 'Ambulance', 'icon' => 'ambulance', 'requires' => 'ambulance.view', 'description' => 'Trips per ambulance with average response and trip times.'],
            'insurance-claims' => ['title' => 'Insurance Claims by Status & Aging', 'group' => 'Insurance', 'icon' => 'shield-check', 'requires' => 'insurance.view', 'description' => 'Claim counts and amounts by status, with pending-claim aging.'],
            // Financial (Admin / Accountant / Super Admin only)
            'financial-collection-cashier' => ['title' => 'Collection by Cashier', 'group' => 'Financial', 'icon' => 'banknote', 'requires' => 'billing.manage', 'financial' => true, 'description' => 'Payments received per cashier in the period.'],
            'financial-collection-method' => ['title' => 'Collection by Payment Method', 'group' => 'Financial', 'icon' => 'wallet', 'requires' => 'billing.manage', 'financial' => true, 'description' => 'Payments received per method (cash, card, bank, online).'],
            'financial-department-revenue' => ['title' => 'Department Revenue', 'group' => 'Financial', 'icon' => 'trending-up', 'requires' => 'billing.manage', 'financial' => true, 'department' => true, 'description' => 'Billed charges grouped by the treating doctor\'s department.'],
            'financial-outstanding-aging' => ['title' => 'Outstanding (Baqaya) Aging', 'group' => 'Financial', 'icon' => 'file-clock', 'requires' => 'billing.manage', 'financial' => true, 'description' => 'Unpaid balances aged 0–30 / 31–60 / 61–90 / 90+ days as of the end date.'],
            'financial-doctor-performance' => ['title' => 'Doctor Performance (Collected)', 'group' => 'Financial', 'icon' => 'stethoscope', 'requires' => 'billing.manage', 'financial' => true, 'doctor' => true, 'description' => 'Invoiced and collected amounts per doctor in the period.'],
            // HR
            'hr-attendance' => ['title' => 'Staff Attendance Summary', 'group' => 'HR', 'icon' => 'user-check', 'requires' => 'hr.view', 'description' => 'Present, late, absent and leave days per employee.'],
            'hr-leave' => ['title' => 'Staff Leave Summary', 'group' => 'HR', 'icon' => 'calendar-check', 'requires' => 'hr.view', 'description' => 'Leave requests and approved leave days per employee.'],
            'hr-payroll' => ['title' => 'Payroll Summary', 'group' => 'HR', 'icon' => 'wallet', 'requires' => 'hr.view', 'description' => 'Gross, deductions and net pay per payroll period.'],
        ];
    }

    public function definition(string $key): ?array
    {
        $def = static::catalog()[$key] ?? null;

        return $def ? array_merge(['key' => $key, 'financial' => false, 'department' => false, 'doctor' => false], $def) : null;
    }

    /** Financial reports: Super Admin / Hospital Administrator / Accountant (billing.manage). */
    public function canView(User $user, array $def): bool
    {
        if (! $user->can('reports.view')) {
            return false;
        }
        if (! empty($def['financial'])) {
            return $user->can('billing.manage') || $user->hasRole('Super Admin');
        }

        return $user->can($def['requires']);
    }

    public function canExport(User $user, array $def): bool
    {
        return $this->canView($user, $def) && $user->can('reports.export');
    }

    /** Catalog grouped for the index page, filtered to what the user may open. */
    public function groupedCatalog(User $user): array
    {
        $groups = [];
        foreach (static::catalog() as $key => $def) {
            $def = $this->definition($key);
            if ($this->canView($user, $def)) {
                $groups[$def['group']][] = $def;
            }
        }

        return $groups;
    }

    /** Normalize + validate filters. Defaults: last 30 days including today. */
    public function normalizeFilters(array $input): array
    {
        $to = $this->parseDate($input['to'] ?? null) ?? now()->startOfDay();
        $from = $this->parseDate($input['from'] ?? null) ?? now()->subDays(29)->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        // Cap the window so per-day reports stay fast and printable.
        if ($from->diffInDays($to) > 365) {
            $from = $to->copy()->subDays(365);
        }

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'department_id' => ! empty($input['department_id']) ? (int) $input['department_id'] : null,
            'doctor_id' => ! empty($input['doctor_id']) ? (int) $input['doctor_id'] : null,
        ];
    }

    public function filterSummary(array $filters, array $def): string
    {
        $parts = ['Period: '.Carbon::parse($filters['from'])->format('d-m-Y').' to '.Carbon::parse($filters['to'])->format('d-m-Y')];
        if (! empty($def['department']) && $filters['department_id']) {
            $parts[] = 'Department: '.(Department::find($filters['department_id'])?->name ?? '#'.$filters['department_id']);
        }
        if (! empty($def['doctor']) && $filters['doctor_id']) {
            $parts[] = 'Doctor: '.(Doctor::find($filters['doctor_id'])?->name ?? '#'.$filters['doctor_id']);
        }

        return implode(' · ', $parts);
    }

    /**
     * Run a report. Returns definition, columns (key => label), rows
     * (list of key => display value), totals (key => value) and the
     * normalized filters. Screen, PDF, Excel and print all use this.
     */
    public function run(string $key, array $filters): array
    {
        $def = $this->definition($key);
        abort_unless($def, 404);
        $filters = $this->normalizeFilters($filters);

        $method = 'report'.str_replace(' ', '', ucwords(str_replace('-', ' ', $key)));
        [$columns, $rows, $totals] = $this->{$method}($filters);

        return [
            'definition' => $def,
            'columns' => $columns,
            'rows' => $rows,
            'totals' => $totals,
            'filters' => $filters,
            'filter_summary' => $this->filterSummary($filters, $def),
            'generated_at' => now(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    private function parseDate(?string $value): ?Carbon
    {
        if (! $value) {
            return null;
        }
        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function range(array $f): array
    {
        return [Carbon::parse($f['from'])->startOfDay(), Carbon::parse($f['to'])->endOfDay()];
    }

    private function days(array $f): array
    {
        $days = [];
        $cursor = Carbon::parse($f['from']);
        $end = Carbon::parse($f['to']);
        while ($cursor->lte($end)) {
            $days[] = $cursor->copy();
            $cursor->addDay();
        }

        return $days;
    }

    private function pct(int|float $num, int|float $den): string
    {
        return $den > 0 ? number_format($num / $den * 100, 1).'%' : '0.0%';
    }

    /* ------------------------------------------------------------------ */
    /* Patients                                                            */
    /* ------------------------------------------------------------------ */

    private function reportPatientsRegistrations(array $f): array
    {
        [$from, $to] = $this->range($f);
        $counts = Patient::whereBetween('created_at', [$from, $to])
            ->get(['created_at'])
            ->groupBy(fn ($p) => $p->created_at->toDateString())
            ->map->count();

        $rows = [];
        foreach ($this->days($f) as $day) {
            $rows[] = ['date' => $day->format('d-m-Y'), 'registrations' => (int) ($counts[$day->toDateString()] ?? 0)];
        }

        return [
            ['date' => 'Date', 'registrations' => 'Registrations'],
            $rows,
            ['registrations' => array_sum(array_column($rows, 'registrations'))],
        ];
    }

    private function reportPatientsByDepartment(array $f): array
    {
        $query = Appointment::whereDate('date', '>=', $f['from'])->whereDate('date', '<=', $f['to']);
        if ($f['department_id']) {
            $query->where('department_id', $f['department_id']);
        }
        $appointments = $query->get(['patient_id', 'department_id']);

        $rows = [];
        foreach (Department::active()->orderBy('name')->get() as $dept) {
            if ($f['department_id'] && $dept->id !== $f['department_id']) {
                continue;
            }
            $deptAppointments = $appointments->where('department_id', $dept->id);
            $rows[] = [
                'department' => $dept->name,
                'patients_seen' => $deptAppointments->pluck('patient_id')->unique()->count(),
                'appointments' => $deptAppointments->count(),
            ];
        }

        return [
            ['department' => 'Department', 'patients_seen' => 'Patients Seen', 'appointments' => 'Appointments'],
            $rows,
            ['patients_seen' => array_sum(array_column($rows, 'patients_seen')), 'appointments' => array_sum(array_column($rows, 'appointments'))],
        ];
    }

    private function reportPatientsDemographics(array $f): array
    {
        [$from, $to] = $this->range($f);
        $patients = Patient::whereBetween('created_at', [$from, $to])->get(['gender', 'date_of_birth']);

        $groups = ['0–12', '13–18', '19–40', '41–60', '61+', 'Age Unknown'];
        $rows = [];
        foreach ($groups as $group) {
            $inGroup = $patients->filter(fn ($p) => $this->ageGroup($p->date_of_birth) === $group);
            $rows[] = [
                'age_group' => $group.' years',
                'male' => $inGroup->where('gender', 'male')->count(),
                'female' => $inGroup->where('gender', 'female')->count(),
                'other' => $inGroup->where('gender', 'other')->count(),
                'total' => $inGroup->count(),
            ];
        }

        return [
            ['age_group' => 'Age Group', 'male' => 'Male', 'female' => 'Female', 'other' => 'Other', 'total' => 'Total'],
            $rows,
            ['male' => array_sum(array_column($rows, 'male')), 'female' => array_sum(array_column($rows, 'female')), 'other' => array_sum(array_column($rows, 'other')), 'total' => array_sum(array_column($rows, 'total'))],
        ];
    }

    private function ageGroup($dob): string
    {
        if (! $dob) {
            return 'Age Unknown';
        }
        $age = Carbon::parse($dob)->age;

        return match (true) {
            $age <= 12 => '0–12',
            $age <= 18 => '13–18',
            $age <= 40 => '19–40',
            $age <= 60 => '41–60',
            default => '61+',
        };
    }

    /* ------------------------------------------------------------------ */
    /* Appointments                                                        */
    /* ------------------------------------------------------------------ */

    private function appointmentQuery(array $f)
    {
        $query = Appointment::whereDate('date', '>=', $f['from'])->whereDate('date', '<=', $f['to']);
        if ($f['department_id']) {
            $query->where('department_id', $f['department_id']);
        }
        if ($f['doctor_id']) {
            $query->where('doctor_id', $f['doctor_id']);
        }

        return $query;
    }

    private function reportAppointmentsVolume(array $f): array
    {
        $appointments = $this->appointmentQuery($f)->get(['date', 'status'])
            ->groupBy(fn ($a) => Carbon::parse($a->date)->toDateString());

        $rows = [];
        foreach ($this->days($f) as $day) {
            $dayAppointments = $appointments->get($day->toDateString(), collect());
            $rows[] = [
                'date' => $day->format('d-m-Y'),
                'total' => $dayAppointments->count(),
                'completed' => $dayAppointments->whereIn('status', ['checked_in', 'completed'])->count(),
                'pending' => $dayAppointments->whereIn('status', ['scheduled', 'confirmed'])->count(),
                'cancelled' => $dayAppointments->where('status', 'cancelled')->count(),
                'no_show' => $dayAppointments->where('status', 'no_show')->count(),
            ];
        }

        $totals = [];
        foreach (['total', 'completed', 'pending', 'cancelled', 'no_show'] as $key) {
            $totals[$key] = array_sum(array_column($rows, $key));
        }

        return [
            ['date' => 'Date', 'total' => 'Total', 'completed' => 'Completed / Checked In', 'pending' => 'Pending', 'cancelled' => 'Cancelled', 'no_show' => 'No Show'],
            $rows,
            $totals,
        ];
    }

    private function reportAppointmentsNoShow(array $f): array
    {
        $appointments = $this->appointmentQuery($f)->with(['doctor.department'])->get();

        $rows = [];
        foreach ($appointments->groupBy('doctor_id') as $doctorAppointments) {
            $doctor = $doctorAppointments->first()->doctor;
            $total = $doctorAppointments->count();
            $cancelled = $doctorAppointments->where('status', 'cancelled')->count();
            $noShow = $doctorAppointments->where('status', 'no_show')->count();
            $due = $total - $cancelled;
            $rows[] = [
                'doctor' => $doctor?->name ?? 'Unknown',
                'department' => $doctor?->department?->name ?? '—',
                'total' => $total,
                'cancelled' => $cancelled,
                'due' => $due,
                'no_show' => $noShow,
                'no_show_rate' => $this->pct($noShow, $due),
                '_rate' => $due > 0 ? $noShow / $due : 0,
            ];
        }
        usort($rows, fn ($a, $b) => $b['_rate'] <=> $a['_rate']);
        foreach ($rows as &$row) {
            unset($row['_rate']);
        }

        $totalAll = array_sum(array_column($rows, 'total'));
        $cancelledAll = array_sum(array_column($rows, 'cancelled'));
        $noShowAll = array_sum(array_column($rows, 'no_show'));

        return [
            ['doctor' => 'Doctor', 'department' => 'Department', 'total' => 'Total', 'cancelled' => 'Cancelled', 'due' => 'Due', 'no_show' => 'No Show', 'no_show_rate' => 'No-Show Rate'],
            $rows,
            ['total' => $totalAll, 'cancelled' => $cancelledAll, 'due' => $totalAll - $cancelledAll, 'no_show' => $noShowAll, 'no_show_rate' => $this->pct($noShowAll, $totalAll - $cancelledAll)],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* OPD                                                                 */
    /* ------------------------------------------------------------------ */

    private function reportOpdDoctorLoad(array $f): array
    {
        $query = OpdVisit::whereDate('visit_date', '>=', $f['from'])->whereDate('visit_date', '<=', $f['to'])->with(['doctor.department']);
        if ($f['doctor_id']) {
            $query->where('doctor_id', $f['doctor_id']);
        }
        $visits = $query->get();
        if ($f['department_id']) {
            $visits = $visits->filter(fn ($v) => $v->doctor?->department_id === $f['department_id']);
        }

        $rows = [];
        foreach ($visits->groupBy('doctor_id') as $doctorVisits) {
            $doctor = $doctorVisits->first()->doctor;
            $completed = $doctorVisits->where('status', 'completed');
            $minutes = $completed->filter(fn ($v) => $v->started_at && $v->completed_at)
                ->map(fn ($v) => $v->started_at->diffInMinutes($v->completed_at));
            $rows[] = [
                'doctor' => $doctor?->name ?? 'Unknown',
                'department' => $doctor?->department?->name ?? '—',
                'visits' => $doctorVisits->count(),
                'completed' => $completed->count(),
                'in_progress' => $doctorVisits->whereIn('status', ['waiting', 'in_consultation'])->count(),
                'cancelled' => $doctorVisits->where('status', 'cancelled')->count(),
                'avg_consult_min' => $minutes->isNotEmpty() ? number_format($minutes->avg(), 1) : '—',
            ];
        }
        usort($rows, fn ($a, $b) => $b['visits'] <=> $a['visits']);

        return [
            ['doctor' => 'Doctor', 'department' => 'Department', 'visits' => 'Visits (Tokens)', 'completed' => 'Completed', 'in_progress' => 'Waiting / In Consultation', 'cancelled' => 'Cancelled', 'avg_consult_min' => 'Avg Consult (min)'],
            $rows,
            ['visits' => array_sum(array_column($rows, 'visits')), 'completed' => array_sum(array_column($rows, 'completed')), 'in_progress' => array_sum(array_column($rows, 'in_progress')), 'cancelled' => array_sum(array_column($rows, 'cancelled'))],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* IPD                                                                 */
    /* ------------------------------------------------------------------ */

    private function reportIpdAdmissions(array $f): array
    {
        [$from, $to] = $this->range($f);
        $rows = [];
        foreach (Ward::active()->orderBy('name')->get() as $ward) {
            $admissions = Admission::where('ward_id', $ward->id)->whereBetween('admitted_at', [$from, $to])->count();
            $discharged = Admission::where('ward_id', $ward->id)
                ->whereBetween('discharged_at', [$from, $to])
                ->whereIn('status', Admission::OUTCOMES)->get(['admitted_at', 'discharged_at']);
            $current = Admission::where('ward_id', $ward->id)->whereIn('status', Admission::ACTIVE_STATUSES)->count();
            $los = $discharged->map(fn ($a) => $a->admitted_at->diffInHours($a->discharged_at) / 24);
            $rows[] = [
                'ward' => $ward->name,
                'admissions' => $admissions,
                'discharges' => $discharged->count(),
                'currently_admitted' => $current,
                'avg_los_days' => $los->isNotEmpty() ? number_format($los->avg(), 1) : '—',
            ];
        }

        return [
            ['ward' => 'Ward', 'admissions' => 'Admissions', 'discharges' => 'Discharges', 'currently_admitted' => 'Currently Admitted', 'avg_los_days' => 'Avg Length of Stay (days)'],
            $rows,
            ['admissions' => array_sum(array_column($rows, 'admissions')), 'discharges' => array_sum(array_column($rows, 'discharges')), 'currently_admitted' => array_sum(array_column($rows, 'currently_admitted'))],
        ];
    }

    private function reportIpdBedOccupancy(array $f): array
    {
        $rows = [];
        foreach (Ward::active()->orderBy('name')->get() as $ward) {
            $beds = Bed::where('ward_id', $ward->id)->where('is_active', true)->get(['status']);
            $total = $beds->count();
            $occupied = $beds->where('status', 'occupied')->count();
            $rows[] = [
                'ward' => $ward->name,
                'total_beds' => $total,
                'occupied' => $occupied,
                'available' => $beds->where('status', 'available')->count(),
                'reserved' => $beds->where('status', 'reserved')->count(),
                'cleaning' => $beds->where('status', 'cleaning')->count(),
                'maintenance' => $beds->where('status', 'maintenance')->count(),
                'occupancy' => $this->pct($occupied, $total),
            ];
        }

        $totalBeds = array_sum(array_column($rows, 'total_beds'));
        $occupiedAll = array_sum(array_column($rows, 'occupied'));

        return [
            ['ward' => 'Ward', 'total_beds' => 'Total Beds', 'occupied' => 'Occupied', 'available' => 'Available', 'reserved' => 'Reserved', 'cleaning' => 'Cleaning', 'maintenance' => 'Maintenance', 'occupancy' => 'Occupancy %'],
            $rows,
            ['total_beds' => $totalBeds, 'occupied' => $occupiedAll, 'available' => array_sum(array_column($rows, 'available')), 'reserved' => array_sum(array_column($rows, 'reserved')), 'cleaning' => array_sum(array_column($rows, 'cleaning')), 'maintenance' => array_sum(array_column($rows, 'maintenance')), 'occupancy' => $this->pct($occupiedAll, $totalBeds)],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Pharmacy                                                            */
    /* ------------------------------------------------------------------ */

    private function reportPharmacySales(array $f): array
    {
        [$from, $to] = $this->range($f);
        $bills = PharmacyBill::whereBetween('created_at', [$from, $to])
            ->whereNotIn('status', ['cancelled', 'void'])
            ->get(['created_at', 'total_paisa'])
            ->groupBy(fn ($b) => $b->created_at->toDateString());

        $rows = [];
        $totalPaisa = 0;
        foreach ($this->days($f) as $day) {
            $dayBills = $bills->get($day->toDateString(), collect());
            $dayTotal = (int) $dayBills->sum('total_paisa');
            $totalPaisa += $dayTotal;
            $rows[] = ['date' => $day->format('d-m-Y'), 'bills' => $dayBills->count(), 'sales' => Money::pkr($dayTotal)];
        }

        return [
            ['date' => 'Date', 'bills' => 'Bills', 'sales' => 'Sales'],
            $rows,
            ['bills' => array_sum(array_column($rows, 'bills')), 'sales' => Money::pkr($totalPaisa)],
        ];
    }

    private function reportPharmacyLowStock(array $f): array
    {
        $rows = Medicine::active()->with('batches')->orderBy('name')->get()
            ->filter(fn ($m) => $m->isLowStock())
            ->map(fn ($m) => [
                'medicine' => $m->name.($m->strength ? ' '.$m->strength : ''),
                'generic' => $m->generic_name ?? '—',
                'stock' => $m->stockQuantity(),
                'reorder_level' => (int) $m->reorder_level,
                'shortfall' => max(0, (int) $m->reorder_level - $m->stockQuantity()),
            ])
            ->sortBy('stock')->values()->all();

        return [
            ['medicine' => 'Medicine', 'generic' => 'Generic', 'stock' => 'Stock on Hand', 'reorder_level' => 'Reorder Level', 'shortfall' => 'Shortfall'],
            $rows,
            ['stock' => array_sum(array_column($rows, 'stock')), 'shortfall' => array_sum(array_column($rows, 'shortfall'))],
        ];
    }

    private function reportPharmacyExpiring(array $f): array
    {
        $batches = MedicineBatch::with('medicine')
            ->where('status', 'active')->where('quantity', '>', 0)
            ->whereDate('expiry_date', '>=', now()->toDateString())->whereDate('expiry_date', '<=', now()->addDays(90)->toDateString())
            ->orderBy('expiry_date')->get();

        $rows = $batches->map(fn ($b) => [
            'medicine' => $b->medicine?->name ?? '—',
            'batch' => $b->batch_number,
            'expiry' => Carbon::parse($b->expiry_date)->format('d-m-Y'),
            'days_left' => (int) now()->startOfDay()->diffInDays(Carbon::parse($b->expiry_date)->startOfDay()),
            'quantity' => (int) $b->quantity,
        ])->all();

        return [
            ['medicine' => 'Medicine', 'batch' => 'Batch', 'expiry' => 'Expiry Date', 'days_left' => 'Days Left', 'quantity' => 'Quantity'],
            $rows,
            ['quantity' => array_sum(array_column($rows, 'quantity'))],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Lab / Radiology / OT                                                */
    /* ------------------------------------------------------------------ */

    private function reportLabVolumes(array $f): array
    {
        [$from, $to] = $this->range($f);
        $items = LabOrderItem::with('test')
            ->whereHas('order', fn ($q) => $q->whereBetween('ordered_at', [$from, $to]))
            ->get();

        $rows = [];
        foreach ($items->groupBy('lab_test_id') as $testItems) {
            $verified = $testItems->where('status', 'verified');
            $turnaround = $verified->filter(fn ($i) => $i->verified_at && ($i->sample_collected_at || $i->order))
                ->map(fn ($i) => ($i->sample_collected_at ?? $i->order->ordered_at)->diffInMinutes($i->verified_at) / 60);
            $rows[] = [
                'test' => $testItems->first()->test?->name ?? '—',
                'items' => $testItems->count(),
                'verified' => $verified->count(),
                'pending_verification' => $testItems->where('status', 'result_entered')->count(),
                'awaiting_sample' => $testItems->where('status', 'ordered')->count(),
                'avg_turnaround_hrs' => $turnaround->isNotEmpty() ? number_format($turnaround->avg(), 1) : '—',
            ];
        }
        usort($rows, fn ($a, $b) => $b['items'] <=> $a['items']);

        return [
            ['test' => 'Test', 'items' => 'Items Ordered', 'verified' => 'Verified', 'pending_verification' => 'Pending Verification', 'awaiting_sample' => 'Awaiting Sample', 'avg_turnaround_hrs' => 'Avg Turnaround (hrs)'],
            $rows,
            ['items' => array_sum(array_column($rows, 'items')), 'verified' => array_sum(array_column($rows, 'verified')), 'pending_verification' => array_sum(array_column($rows, 'pending_verification')), 'awaiting_sample' => array_sum(array_column($rows, 'awaiting_sample'))],
        ];
    }

    private function reportRadiologyVolumes(array $f): array
    {
        [$from, $to] = $this->range($f);
        $studies = RadiologyStudy::with('investigation')->whereBetween('created_at', [$from, $to])->get();

        $rows = [];
        foreach ($studies->groupBy('radiology_investigation_id') as $group) {
            $rows[] = [
                'investigation' => $group->first()->investigation?->name ?? '—',
                'studies' => $group->count(),
                'verified' => $group->where('status', 'verified')->count(),
                'pending_reports' => $group->whereIn('status', ['performed', 'report_writing'])->count(),
                'scheduled' => $group->whereIn('status', ['requested', 'scheduled'])->count(),
                'cancelled' => $group->where('status', 'cancelled')->count(),
            ];
        }
        usort($rows, fn ($a, $b) => $b['studies'] <=> $a['studies']);

        return [
            ['investigation' => 'Investigation', 'studies' => 'Studies', 'verified' => 'Verified', 'pending_reports' => 'Pending Reports', 'scheduled' => 'Requested / Scheduled', 'cancelled' => 'Cancelled'],
            $rows,
            ['studies' => array_sum(array_column($rows, 'studies')), 'verified' => array_sum(array_column($rows, 'verified')), 'pending_reports' => array_sum(array_column($rows, 'pending_reports')), 'scheduled' => array_sum(array_column($rows, 'scheduled')), 'cancelled' => array_sum(array_column($rows, 'cancelled'))],
        ];
    }

    private function reportOtUtilization(array $f): array
    {
        [$from, $to] = $this->range($f);
        $daysInRange = max(1, Carbon::parse($f['from'])->diffInDays(Carbon::parse($f['to'])) + 1);
        $availableMinutes = $daysInRange * 720; // 12 working hours per day

        $rows = [];
        foreach (OperationTheatre::orderBy('name')->get() as $theatre) {
            $surgeries = Surgery::where('operation_theatre_id', $theatre->id)
                ->whereBetween('scheduled_at', [$from, $to])->get();
            $completed = $surgeries->where('status', 'completed');
            $minutesUsed = (int) $completed->sum(fn ($s) => ($s->started_at && $s->ended_at)
                ? $s->started_at->diffInMinutes($s->ended_at)
                : (int) $s->expected_minutes);
            $rows[] = [
                'theatre' => $theatre->name,
                'surgeries' => $surgeries->whereNotIn('status', ['cancelled', 'postponed'])->count(),
                'completed' => $completed->count(),
                'cancelled' => $surgeries->whereIn('status', ['cancelled', 'postponed'])->count(),
                'minutes_used' => $minutesUsed,
                'utilization' => $this->pct(min($minutesUsed, $availableMinutes), $availableMinutes),
            ];
        }

        return [
            ['theatre' => 'Theatre', 'surgeries' => 'Surgeries', 'completed' => 'Completed', 'cancelled' => 'Cancelled / Postponed', 'minutes_used' => 'Minutes Used', 'utilization' => 'Utilization %'],
            $rows,
            ['surgeries' => array_sum(array_column($rows, 'surgeries')), 'completed' => array_sum(array_column($rows, 'completed')), 'cancelled' => array_sum(array_column($rows, 'cancelled')), 'minutes_used' => array_sum(array_column($rows, 'minutes_used'))],
        ];
    }

    private function reportOtBySurgeon(array $f): array
    {
        [$from, $to] = $this->range($f);
        $query = Surgery::with('surgeon')->whereBetween('scheduled_at', [$from, $to]);
        if ($f['doctor_id']) {
            $query->where('surgeon_id', $f['doctor_id']);
        }

        $rows = [];
        foreach ($query->get()->groupBy('surgeon_id') as $group) {
            $rows[] = [
                'surgeon' => $group->first()->surgeon?->name ?? '—',
                'surgeries' => $group->count(),
                'completed' => $group->where('status', 'completed')->count(),
                'emergency' => $group->where('type', 'emergency')->count(),
                'cancelled' => $group->whereIn('status', ['cancelled', 'postponed'])->count(),
            ];
        }
        usort($rows, fn ($a, $b) => $b['surgeries'] <=> $a['surgeries']);

        return [
            ['surgeon' => 'Surgeon', 'surgeries' => 'Surgeries', 'completed' => 'Completed', 'emergency' => 'Emergency', 'cancelled' => 'Cancelled / Postponed'],
            $rows,
            ['surgeries' => array_sum(array_column($rows, 'surgeries')), 'completed' => array_sum(array_column($rows, 'completed')), 'emergency' => array_sum(array_column($rows, 'emergency')), 'cancelled' => array_sum(array_column($rows, 'cancelled'))],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Emergency / Ambulance / Insurance                                   */
    /* ------------------------------------------------------------------ */

    private function reportEmergencyTriage(array $f): array
    {
        [$from, $to] = $this->range($f);
        $visits = EmergencyVisit::whereBetween('arrived_at', [$from, $to])->get();

        $rows = [];
        foreach (EmergencyVisit::TRIAGE as $key => $label) {
            $group = $visits->where('triage_level', $key);
            $rows[] = [
                'triage' => $label,
                'visits' => $group->count(),
                'admitted' => $group->where('status', 'admitted')->count(),
                'sent_to_opd' => $group->where('status', 'sent_to_opd')->count(),
                'discharged' => $group->where('status', 'discharged')->count(),
                'transferred_out' => $group->where('status', 'transferred_out')->count(),
                'deceased' => $group->where('status', 'deceased')->count(),
                'still_active' => $group->whereIn('status', EmergencyVisit::ACTIVE_STATUSES)->count(),
            ];
        }

        $totals = [];
        foreach (['visits', 'admitted', 'sent_to_opd', 'discharged', 'transferred_out', 'deceased', 'still_active'] as $key) {
            $totals[$key] = array_sum(array_column($rows, $key));
        }

        return [
            ['triage' => 'Triage Level', 'visits' => 'Visits', 'admitted' => 'Admitted to IPD', 'sent_to_opd' => 'Sent to OPD', 'discharged' => 'Discharged', 'transferred_out' => 'Transferred Out', 'deceased' => 'Deceased', 'still_active' => 'Still in ER'],
            $rows,
            $totals,
        ];
    }

    private function reportAmbulanceTrips(array $f): array
    {
        [$from, $to] = $this->range($f);
        $trips = AmbulanceTrip::with('ambulance')->whereBetween('call_at', [$from, $to])->get();

        $rows = [];
        $totalCharge = 0;
        foreach ($trips->groupBy(fn ($t) => $t->ambulance_id ?? 0) as $group) {
            $response = $group->filter(fn ($t) => $t->call_at && $t->pickup_at)
                ->map(fn ($t) => $t->call_at->diffInMinutes($t->pickup_at));
            $tripTime = $group->filter(fn ($t) => $t->call_at && $t->completed_at)
                ->map(fn ($t) => $t->call_at->diffInMinutes($t->completed_at));
            $charge = (int) $group->sum('charge_paisa');
            $totalCharge += $charge;
            $rows[] = [
                'ambulance' => $group->first()->ambulance
                    ? trim(($group->first()->ambulance->code ?? '').' '.($group->first()->ambulance->plate_number ?? ''))
                    : 'Unassigned',
                'trips' => $group->count(),
                'completed' => $group->where('status', 'completed')->count(),
                'cancelled' => $group->where('status', 'cancelled')->count(),
                'avg_response_min' => $response->isNotEmpty() ? number_format($response->avg(), 1) : '—',
                'avg_trip_min' => $tripTime->isNotEmpty() ? number_format($tripTime->avg(), 1) : '—',
                'charges' => Money::pkr($charge),
            ];
        }
        usort($rows, fn ($a, $b) => $b['trips'] <=> $a['trips']);

        return [
            ['ambulance' => 'Ambulance', 'trips' => 'Trips', 'completed' => 'Completed', 'cancelled' => 'Cancelled', 'avg_response_min' => 'Avg Response (min)', 'avg_trip_min' => 'Avg Trip (min)', 'charges' => 'Charges'],
            $rows,
            ['trips' => array_sum(array_column($rows, 'trips')), 'completed' => array_sum(array_column($rows, 'completed')), 'cancelled' => array_sum(array_column($rows, 'cancelled')), 'charges' => Money::pkr($totalCharge)],
        ];
    }

    private function reportInsuranceClaims(array $f): array
    {
        [$from, $to] = $this->range($f);
        $claims = InsuranceClaim::whereBetween('created_at', [$from, $to])->get();
        $asOf = Carbon::parse($f['to'])->endOfDay();

        $rows = [];
        $claimedTotal = $approvedTotal = $paidTotal = $outstandingTotal = 0;
        foreach (InsuranceClaim::STATUSES as $key => $label) {
            $group = $claims->where('status', $key);
            $claimed = (int) $group->sum('claimed_paisa');
            $approved = (int) $group->sum('approved_paisa');
            $paid = (int) $group->sum('paid_paisa');
            $outstanding = $key === 'approved' ? max(0, $approved - $paid) : 0;
            $claimedTotal += $claimed;
            $approvedTotal += $approved;
            $paidTotal += $paid;
            $outstandingTotal += $outstanding;

            $aging = ['a0_30' => 0, 'a31_60' => 0, 'a61_90' => 0, 'a90p' => 0];
            foreach ($group as $claim) {
                $since = $claim->submitted_at ?? $claim->created_at;
                $age = max(0, $since->diffInDays($asOf));
                $aging[$age <= 30 ? 'a0_30' : ($age <= 60 ? 'a31_60' : ($age <= 90 ? 'a61_90' : 'a90p'))]++;
            }

            $rows[] = [
                'status' => $label,
                'claims' => $group->count(),
                'claimed' => Money::pkr($claimed),
                'approved' => Money::pkr($approved),
                'paid' => Money::pkr($paid),
                'outstanding' => Money::pkr($outstanding),
                'aging_0_30' => $aging['a0_30'],
                'aging_31_60' => $aging['a31_60'],
                'aging_61_90' => $aging['a61_90'],
                'aging_90_plus' => $aging['a90p'],
            ];
        }

        return [
            ['status' => 'Claim Status', 'claims' => 'Claims', 'claimed' => 'Claimed', 'approved' => 'Approved', 'paid' => 'Paid', 'outstanding' => 'Approved Unpaid', 'aging_0_30' => '0–30d', 'aging_31_60' => '31–60d', 'aging_61_90' => '61–90d', 'aging_90_plus' => '90+d'],
            $rows,
            ['claims' => array_sum(array_column($rows, 'claims')), 'claimed' => Money::pkr($claimedTotal), 'approved' => Money::pkr($approvedTotal), 'paid' => Money::pkr($paidTotal), 'outstanding' => Money::pkr($outstandingTotal), 'aging_0_30' => array_sum(array_column($rows, 'aging_0_30')), 'aging_31_60' => array_sum(array_column($rows, 'aging_31_60')), 'aging_61_90' => array_sum(array_column($rows, 'aging_61_90')), 'aging_90_plus' => array_sum(array_column($rows, 'aging_90_plus'))],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Financial                                                           */
    /* ------------------------------------------------------------------ */

    private function reportFinancialCollectionCashier(array $f): array
    {
        $payments = BillingPayment::with('receiver')
            ->whereDate('payment_date', '>=', $f['from'])->whereDate('payment_date', '<=', $f['to'])->get();

        $rows = [];
        $totalPaisa = 0;
        foreach ($payments->groupBy('received_by') as $group) {
            $collected = (int) $group->sum('amount_paisa');
            $totalPaisa += $collected;
            $rows[] = [
                'cashier' => $group->first()->receiver?->name ?? 'Unknown',
                'receipts' => $group->count(),
                'collected' => Money::pkr($collected),
                '_paisa' => $collected,
            ];
        }
        usort($rows, fn ($a, $b) => $b['_paisa'] <=> $a['_paisa']);
        foreach ($rows as &$row) {
            unset($row['_paisa']);
        }

        return [
            ['cashier' => 'Cashier', 'receipts' => 'Receipts', 'collected' => 'Collected'],
            $rows,
            ['receipts' => array_sum(array_column($rows, 'receipts')), 'collected' => Money::pkr($totalPaisa)],
        ];
    }

    private function reportFinancialCollectionMethod(array $f): array
    {
        $payments = BillingPayment::whereDate('payment_date', '>=', $f['from'])->whereDate('payment_date', '<=', $f['to'])->get();

        $rows = [];
        $totalPaisa = 0;
        foreach (BillingPayment::METHODS as $key => $label) {
            $group = $payments->where('method', $key);
            $collected = (int) $group->sum('amount_paisa');
            $totalPaisa += $collected;
            $rows[] = ['method' => $label, 'receipts' => $group->count(), 'collected' => Money::pkr($collected)];
        }

        return [
            ['method' => 'Payment Method', 'receipts' => 'Receipts', 'collected' => 'Collected'],
            $rows,
            ['receipts' => array_sum(array_column($rows, 'receipts')), 'collected' => Money::pkr($totalPaisa)],
        ];
    }

    private function reportFinancialDepartmentRevenue(array $f): array
    {
        $charges = BillingCharge::with(['doctor.department', 'invoice'])
            ->whereHas('invoice', fn ($q) => $q->where('status', '!=', 'void')
                ->whereDate('invoice_date', '>=', $f['from'])->whereDate('invoice_date', '<=', $f['to']))
            ->get();

        $grouped = [];
        foreach ($charges as $charge) {
            $dept = $charge->doctor?->department;
            $key = $dept?->id ?? 0;
            if ($f['department_id'] && $key !== $f['department_id']) {
                continue;
            }
            $grouped[$key] ??= ['department' => $dept?->name ?? 'General / Other', 'charges' => 0, 'invoices' => [], 'paisa' => 0];
            $grouped[$key]['charges']++;
            $grouped[$key]['invoices'][$charge->billing_invoice_id] = true;
            $grouped[$key]['paisa'] += (int) $charge->amount_paisa;
        }

        $rows = [];
        $totalPaisa = 0;
        foreach ($grouped as $group) {
            $totalPaisa += $group['paisa'];
            $rows[] = [
                'department' => $group['department'],
                'invoices' => count($group['invoices']),
                'charges' => $group['charges'],
                'revenue' => Money::pkr($group['paisa']),
                '_paisa' => $group['paisa'],
            ];
        }
        usort($rows, fn ($a, $b) => $b['_paisa'] <=> $a['_paisa']);
        foreach ($rows as &$row) {
            unset($row['_paisa']);
        }

        return [
            ['department' => 'Department', 'invoices' => 'Invoices', 'charges' => 'Charges', 'revenue' => 'Revenue (Billed)'],
            $rows,
            ['invoices' => array_sum(array_column($rows, 'invoices')), 'charges' => array_sum(array_column($rows, 'charges')), 'revenue' => Money::pkr($totalPaisa)],
        ];
    }

    private function reportFinancialOutstandingAging(array $f): array
    {
        $asOf = Carbon::parse($f['to'])->endOfDay();
        $invoices = BillingInvoice::outstanding()
            ->whereDate('invoice_date', '<=', $f['to'])->get();

        $buckets = [
            '0–30 days' => ['invoices' => 0, 'invoiced' => 0, 'collected' => 0, 'outstanding' => 0],
            '31–60 days' => ['invoices' => 0, 'invoiced' => 0, 'collected' => 0, 'outstanding' => 0],
            '61–90 days' => ['invoices' => 0, 'invoiced' => 0, 'collected' => 0, 'outstanding' => 0],
            '90+ days' => ['invoices' => 0, 'invoiced' => 0, 'collected' => 0, 'outstanding' => 0],
        ];
        foreach ($invoices as $invoice) {
            $age = max(0, Carbon::parse($invoice->invoice_date)->diffInDays($asOf));
            $bucket = $age <= 30 ? '0–30 days' : ($age <= 60 ? '31–60 days' : ($age <= 90 ? '61–90 days' : '90+ days'));
            $buckets[$bucket]['invoices']++;
            $buckets[$bucket]['invoiced'] += (int) $invoice->total_paisa;
            $buckets[$bucket]['collected'] += $invoice->netCollectedPaisa();
            $buckets[$bucket]['outstanding'] += $invoice->balancePaisa();
        }

        $rows = [];
        $totals = ['invoices' => 0, 'invoiced' => 0, 'collected' => 0, 'outstanding' => 0];
        foreach ($buckets as $label => $bucket) {
            $rows[] = [
                'aging' => $label,
                'invoices' => $bucket['invoices'],
                'invoiced' => Money::pkr($bucket['invoiced']),
                'collected' => Money::pkr($bucket['collected']),
                'outstanding' => Money::pkr($bucket['outstanding']),
            ];
            foreach ($totals as $key => $value) {
                $totals[$key] += $bucket[$key];
            }
        }

        return [
            ['aging' => 'Aging Bucket', 'invoices' => 'Invoices', 'invoiced' => 'Invoiced', 'collected' => 'Collected (Net)', 'outstanding' => 'Outstanding'],
            $rows,
            ['invoices' => $totals['invoices'], 'invoiced' => Money::pkr($totals['invoiced']), 'collected' => Money::pkr($totals['collected']), 'outstanding' => Money::pkr($totals['outstanding'])],
        ];
    }

    private function reportFinancialDoctorPerformance(array $f): array
    {
        $invoiceQuery = BillingInvoice::with('doctor')->where('status', '!=', 'void')
            ->whereDate('invoice_date', '>=', $f['from'])->whereDate('invoice_date', '<=', $f['to']);
        if ($f['doctor_id']) {
            $invoiceQuery->where('doctor_id', $f['doctor_id']);
        }
        $invoices = $invoiceQuery->get();

        $payments = BillingPayment::with('invoice')
            ->whereDate('payment_date', '>=', $f['from'])->whereDate('payment_date', '<=', $f['to'])->get()
            ->groupBy(fn ($p) => $p->invoice?->doctor_id ?? 0);

        $rows = [];
        $invoicedTotal = $collectedTotal = $outstandingTotal = 0;
        foreach ($invoices->groupBy(fn ($i) => $i->doctor_id ?? 0) as $doctorId => $group) {
            $invoiced = (int) $group->sum('total_paisa');
            $collected = (int) ($payments->get($doctorId)?->sum('amount_paisa') ?? 0);
            $outstanding = (int) $group->sum(fn ($i) => $i->balancePaisa());
            $invoicedTotal += $invoiced;
            $collectedTotal += $collected;
            $outstandingTotal += $outstanding;
            $rows[] = [
                'doctor' => $group->first()->doctor?->name ?? 'No Doctor / General',
                'invoices' => $group->count(),
                'invoiced' => Money::pkr($invoiced),
                'collected' => Money::pkr($collected),
                'outstanding' => Money::pkr($outstanding),
                '_collected' => $collected,
            ];
        }
        usort($rows, fn ($a, $b) => $b['_collected'] <=> $a['_collected']);
        foreach ($rows as &$row) {
            unset($row['_collected']);
        }

        return [
            ['doctor' => 'Doctor', 'invoices' => 'Invoices', 'invoiced' => 'Invoiced', 'collected' => 'Collected in Period', 'outstanding' => 'Outstanding on These Invoices'],
            $rows,
            ['invoices' => array_sum(array_column($rows, 'invoices')), 'invoiced' => Money::pkr($invoicedTotal), 'collected' => Money::pkr($collectedTotal), 'outstanding' => Money::pkr($outstandingTotal)],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* HR                                                                  */
    /* ------------------------------------------------------------------ */

    private function reportHrAttendance(array $f): array
    {
        $records = HrAttendance::with('employee')
            ->whereDate('date', '>=', $f['from'])->whereDate('date', '<=', $f['to'])->get();

        $rows = [];
        foreach ($records->groupBy('employee_id') as $group) {
            $rows[] = [
                'employee' => $group->first()->employee?->name ?? '—',
                'present' => $group->where('status', 'present')->count(),
                'late' => $group->where('status', 'late')->count(),
                'half_day' => $group->where('status', 'half_day')->count(),
                'absent' => $group->where('status', 'absent')->count(),
                'on_leave' => $group->where('status', 'on_leave')->count(),
                'total_days' => $group->count(),
            ];
        }
        usort($rows, fn ($a, $b) => strcmp($a['employee'], $b['employee']));

        $totals = [];
        foreach (['present', 'late', 'half_day', 'absent', 'on_leave', 'total_days'] as $key) {
            $totals[$key] = array_sum(array_column($rows, $key));
        }

        return [
            ['employee' => 'Employee', 'present' => 'Present', 'late' => 'Late', 'half_day' => 'Half Day', 'absent' => 'Absent', 'on_leave' => 'On Leave', 'total_days' => 'Days Marked'],
            $rows,
            $totals,
        ];
    }

    private function reportHrLeave(array $f): array
    {
        $requests = HrLeaveRequest::with('employee')
            ->whereDate('from_date', '<=', $f['to'])->whereDate('to_date', '>=', $f['from'])->get();

        $rows = [];
        foreach ($requests->groupBy('employee_id') as $group) {
            $rows[] = [
                'employee' => $group->first()->employee?->name ?? '—',
                'requests' => $group->count(),
                'approved' => $group->where('status', 'approved')->count(),
                'pending' => $group->where('status', 'pending')->count(),
                'rejected' => $group->where('status', 'rejected')->count(),
                'approved_days' => (int) $group->where('status', 'approved')->sum('days'),
            ];
        }
        usort($rows, fn ($a, $b) => strcmp($a['employee'], $b['employee']));

        return [
            ['employee' => 'Employee', 'requests' => 'Requests', 'approved' => 'Approved', 'pending' => 'Pending', 'rejected' => 'Rejected', 'approved_days' => 'Approved Days'],
            $rows,
            ['requests' => array_sum(array_column($rows, 'requests')), 'approved' => array_sum(array_column($rows, 'approved')), 'pending' => array_sum(array_column($rows, 'pending')), 'rejected' => array_sum(array_column($rows, 'rejected')), 'approved_days' => array_sum(array_column($rows, 'approved_days'))],
        ];
    }

    private function reportHrPayroll(array $f): array
    {
        $payrolls = HrPayroll::withCount('payslips')
            ->whereDate('period_start', '<=', $f['to'])->whereDate('period_end', '>=', $f['from'])
            ->orderBy('period_start')->get();

        $rows = [];
        $gross = $deductions = $net = 0;
        foreach ($payrolls as $payroll) {
            $gross += (int) $payroll->total_gross_paisa;
            $deductions += (int) $payroll->total_deductions_paisa;
            $net += (int) $payroll->total_net_paisa;
            $rows[] = [
                'period' => Carbon::create($payroll->year, $payroll->month, 1)->format('F Y'),
                'status' => ucfirst((string) $payroll->status),
                'payslips' => (int) $payroll->payslips_count,
                'gross' => Money::pkr((int) $payroll->total_gross_paisa),
                'deductions' => Money::pkr((int) $payroll->total_deductions_paisa),
                'net' => Money::pkr((int) $payroll->total_net_paisa),
            ];
        }

        return [
            ['period' => 'Payroll Period', 'status' => 'Status', 'payslips' => 'Payslips', 'gross' => 'Gross', 'deductions' => 'Deductions', 'net' => 'Net Pay'],
            $rows,
            ['payslips' => array_sum(array_column($rows, 'payslips')), 'gross' => Money::pkr($gross), 'deductions' => Money::pkr($deductions), 'net' => Money::pkr($net)],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Analytics                                                           */
    /* ------------------------------------------------------------------ */

    /** KPI cards + Chart.js datasets (server-computed, local Chart.js). */
    public function analytics(): array
    {
        $from30 = now()->subDays(29)->startOfDay();
        $days30 = collect(range(29, 0))->map(fn ($i) => now()->subDays($i)->startOfDay());
        $labels30 = $days30->map(fn ($d) => $d->format('d M'))->all();

        $revenuePaisa30 = Schema::hasTable('billing_payments')
            ? (int) BillingPayment::whereDate('payment_date', '>=', $from30->toDateString())->whereDate('payment_date', '<=', now()->toDateString())->sum('amount_paisa') : 0;
        $collectionToday = Schema::hasTable('billing_payments')
            ? (int) BillingPayment::whereDate('payment_date', now()->toDateString())->sum('amount_paisa') : 0;
        $registrations30 = Schema::hasTable('patients') ? Patient::where('created_at', '>=', $from30)->count() : 0;
        $appointmentsToday = Schema::hasTable('appointments')
            ? Appointment::forDate(now())->where('status', '!=', 'cancelled')->count() : 0;
        $admissions30 = Schema::hasTable('admissions') ? Admission::where('admitted_at', '>=', $from30)->count() : 0;
        $labPending = Schema::hasTable('lab_order_items') ? LabOrderItem::where('status', 'result_entered')->count() : 0;
        $outstanding = Schema::hasTable('billing_invoices')
            ? (int) BillingInvoice::outstanding()->get()->sum(fn ($i) => $i->balancePaisa()) : 0;

        $totalBeds = Schema::hasTable('beds') ? Bed::where('is_active', true)->count() : 0;
        $occupiedBeds = Schema::hasTable('beds') ? Bed::where('is_active', true)->where('status', 'occupied')->count() : 0;

        $kpis = [
            ['label' => 'Collection (30 days)', 'value' => Money::pkr($revenuePaisa30), 'icon' => 'banknote', 'tone' => 'teal', 'hint' => 'Payments received'],
            ['label' => 'Collection Today', 'value' => Money::pkr($collectionToday), 'icon' => 'wallet', 'tone' => 'teal', 'hint' => now()->format('d-m-Y')],
            ['label' => 'Outstanding (Baqaya)', 'value' => Money::pkr($outstanding), 'icon' => 'file-clock', 'tone' => 'red', 'hint' => 'Unpaid balances'],
            ['label' => 'New Patients (30 days)', 'value' => number_format($registrations30), 'icon' => 'users', 'tone' => 'blue', 'hint' => 'Registrations'],
            ['label' => 'Appointments Today', 'value' => number_format($appointmentsToday), 'icon' => 'calendar-days', 'tone' => 'blue', 'hint' => 'Excluding cancelled'],
            ['label' => 'Admissions (30 days)', 'value' => number_format($admissions30), 'icon' => 'bed-double', 'tone' => 'blue', 'hint' => 'IPD admissions'],
            ['label' => 'Bed Occupancy', 'value' => $this->pct($occupiedBeds, $totalBeds), 'icon' => 'bed', 'tone' => 'amber', 'hint' => $occupiedBeds.' of '.$totalBeds.' beds'],
            ['label' => 'Lab Pending Verification', 'value' => number_format($labPending), 'icon' => 'flask-conical', 'tone' => 'amber', 'hint' => 'Awaiting Pathologist'],
        ];

        // Revenue trend (Rs per day, 30d)
        $revenueByDay = Schema::hasTable('billing_payments')
            ? BillingPayment::whereDate('payment_date', '>=', $from30->toDateString())->whereDate('payment_date', '<=', now()->toDateString())
                ->get(['payment_date', 'amount_paisa'])
                ->groupBy(fn ($p) => Carbon::parse($p->payment_date)->toDateString())
                ->map(fn ($g) => (int) round($g->sum('amount_paisa') / 100)) : collect();
        $revenueData = $days30->map(fn ($d) => (int) ($revenueByDay[$d->toDateString()] ?? 0))->all();

        // Registrations trend (30d)
        $regByDay = Schema::hasTable('patients')
            ? Patient::where('created_at', '>=', $from30)->get(['created_at'])
                ->groupBy(fn ($p) => $p->created_at->toDateString())->map->count() : collect();
        $regData = $days30->map(fn ($d) => (int) ($regByDay[$d->toDateString()] ?? 0))->all();

        // Appointment status mix (30d)
        $statusKeys = array_keys(Appointment::STATUSES);
        $statusCounts = Schema::hasTable('appointments')
            ? Appointment::whereDate('date', '>=', $from30->toDateString())->whereDate('date', '<=', now()->toDateString())
                ->get(['status'])->countBy('status') : collect();
        $statusData = array_map(fn ($k) => (int) ($statusCounts[$k] ?? 0), $statusKeys);

        // Department load (appointments per department, 30d, top 8)
        $deptLoad = Schema::hasTable('appointments')
            ? Appointment::whereDate('date', '>=', $from30->toDateString())->whereDate('date', '<=', now()->toDateString())
                ->with('department')->get()->groupBy(fn ($a) => $a->department?->name ?? '—')
                ->map->count()->sortDesc()->take(8) : collect();

        // Bed occupancy per ward
        $wardLabels = [];
        $wardData = [];
        if (Schema::hasTable('wards')) {
            foreach (Ward::active()->orderBy('name')->get() as $ward) {
                $beds = Bed::where('ward_id', $ward->id)->where('is_active', true);
                $total = (clone $beds)->count();
                $occupied = (clone $beds)->where('status', 'occupied')->count();
                $wardLabels[] = $ward->name;
                $wardData[] = $total > 0 ? round($occupied / $total * 100, 1) : 0;
            }
        }

        // Collection by method (30d)
        $methodCounts = Schema::hasTable('billing_payments')
            ? BillingPayment::whereDate('payment_date', '>=', $from30->toDateString())->whereDate('payment_date', '<=', now()->toDateString())
                ->get(['method', 'amount_paisa'])->groupBy('method')
                ->map(fn ($g) => (int) round($g->sum('amount_paisa') / 100)) : collect();
        $methodLabels = [];
        $methodData = [];
        foreach (BillingPayment::METHODS as $key => $label) {
            $methodLabels[] = $label;
            $methodData[] = (int) ($methodCounts[$key] ?? 0);
        }

        $line = fn (string $label, array $data, string $color, string $fill) => json_encode([
            'type' => 'line',
            'data' => ['labels' => $labels30, 'datasets' => [['label' => $label, 'data' => $data, 'borderColor' => $color, 'backgroundColor' => $fill, 'fill' => true, 'tension' => 0.4]]],
            'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['ticks' => ['maxTicksLimit' => 10]], 'y' => ['beginAtZero' => true]]],
        ]);

        $charts = [
            'revenue_trend' => $line('Collection (Rs)', $revenueData, '#0d9488', 'rgba(13,148,136,0.12)'),
            'revenue_trend_empty' => array_sum($revenueData) === 0,
            'registrations_trend' => json_encode([
                'type' => 'bar',
                'data' => ['labels' => $labels30, 'datasets' => [['label' => 'Registrations', 'data' => $regData, 'backgroundColor' => '#0F2A4A', 'borderRadius' => 4]]],
                'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['ticks' => ['maxTicksLimit' => 10]], 'y' => ['ticks' => ['stepSize' => 1], 'beginAtZero' => true]]],
            ]),
            'registrations_trend_empty' => array_sum($regData) === 0,
            'appointment_status' => json_encode([
                'type' => 'doughnut',
                'data' => ['labels' => array_values(Appointment::STATUSES), 'datasets' => [['data' => $statusData, 'backgroundColor' => ['#0F2A4A', '#0D9488', '#f59e0b', '#10b981', '#ef4444', '#94a3b8']]]],
                'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['position' => 'bottom']]],
            ]),
            'appointment_status_empty' => array_sum($statusData) === 0,
            'department_load' => json_encode([
                'type' => 'bar',
                'data' => ['labels' => $deptLoad->keys()->all(), 'datasets' => [['label' => 'Appointments', 'data' => $deptLoad->values()->all(), 'backgroundColor' => '#0d9488', 'borderRadius' => 6]]],
                'options' => ['indexAxis' => 'y', 'responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['ticks' => ['stepSize' => 1], 'beginAtZero' => true]]],
            ]),
            'department_load_empty' => $deptLoad->isEmpty(),
            'bed_occupancy' => json_encode([
                'type' => 'bar',
                'data' => ['labels' => $wardLabels, 'datasets' => [['label' => 'Occupancy %', 'data' => $wardData, 'backgroundColor' => '#0F2A4A', 'borderRadius' => 6]]],
                'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['min' => 0, 'max' => 100, 'beginAtZero' => true]]],
            ]),
            'bed_occupancy_empty' => $wardLabels === [],
            'collection_method' => json_encode([
                'type' => 'doughnut',
                'data' => ['labels' => $methodLabels, 'datasets' => [['data' => $methodData, 'backgroundColor' => ['#0D9488', '#0F2A4A', '#f59e0b', '#10b981', '#94a3b8']]]],
                'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['position' => 'bottom']]],
            ]),
            'collection_method_empty' => array_sum($methodData) === 0,
        ];

        return ['kpis' => $kpis, 'charts' => $charts];
    }
}
