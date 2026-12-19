<?php

namespace App\Support;

/**
 * Single source of truth for roles, permissions and the role → permission matrix.
 */
class AccessControl
{
    /** module => actions */
    public static function modules(): array
    {
        return [
            'patients' => ['view', 'create', 'update', 'delete'],
            'appointments' => ['view', 'create', 'update', 'delete'],
            'doctors' => ['view', 'create', 'update', 'delete'],
            'departments' => ['view', 'create', 'update', 'delete'],
            'opd' => ['view', 'create', 'update'],
            'ipd' => ['view', 'create', 'update', 'delete', 'transfer', 'discharge'],
            'wards' => ['view', 'create', 'update', 'delete'],
            'emergency' => ['view', 'create', 'update', 'disposition'],
            'nursing' => ['view', 'record'],
            'orders' => ['view', 'create', 'update'],
            // Phase 4A: pharmacy.dispense / pharmacy.adjust are separate so
            // stock viewing (doctors) never implies dispensing; lab.verify is
            // Pathologist-only (Laboratory Technician collects + enters).
            'pharmacy' => ['view', 'create', 'update', 'delete', 'dispense', 'adjust'],
            'lab' => ['view', 'create', 'update', 'delete', 'collect', 'results', 'verify'],
            // Phase 4B: radiology.verify is Radiologist-only (the technician
            // performs + uploads, reception schedules); ot.schedule is the
            // OT Manager's, the surgeon records findings (ot.record) and
            // nurses tick the pre-op checklist (ot.checklist).
            'radiology' => ['view', 'create', 'update', 'delete', 'schedule', 'perform', 'report', 'verify'],
            'ot' => ['view', 'create', 'update', 'delete', 'schedule', 'checklist', 'record'],
            // Phase 5A: billing.collect takes payments, billing.manage runs
            // invoices/expenses/closings (accountant), billing.discount_approve
            // + billing.void are admin-only, billing.refund is accountant/admin.
            'billing' => ['view', 'create', 'update', 'delete', 'collect', 'manage', 'discount_approve', 'void', 'refund'],
            // Phase 5B: hr.salary_view (salary + bank details) is HR/Admin
            // only; hr.payroll_unlock is Admin-only; inventory.approve is
            // separate so store staff can receive/issue without approving.
            'hr' => ['view', 'create', 'update', 'delete', 'attendance', 'leave_approve', 'payroll', 'payroll_finalize', 'payroll_unlock', 'payroll_pay', 'salary_view', 'advance'],
            'inventory' => ['view', 'create', 'update', 'delete', 'approve', 'receive', 'issue', 'adjust'],
            // Phase 6A: ambulance.manage runs the fleet + rates + maintenance
            // fit; ambulance.dispatch takes calls and assigns; trip.update
            // moves a trip through its lifecycle. Insurance: claim.decide
            // (approve/reject) is Admin-only; claim.pay records company money.
            'ambulance' => ['view', 'manage', 'dispatch', 'trip.update'],
            'insurance' => ['view', 'manage', 'claim.decide', 'claim.pay'],
            'reports' => ['view', 'export'],
            // Phase 7: backups.restore is Super Admin / Hospital
            // Administrator only (see matrix); create/view stay admin-side.
            'backups' => ['view', 'create', 'restore'],
            'settings' => ['view', 'update'],
            'users' => ['view', 'create', 'update', 'delete'],
            'roles' => ['view', 'update'],
            'audit' => ['view'],
            // Phase 6B: notifications.templates is Admin-only; send/retry
            // belong to front-desk + billing roles (see matrix below).
            'notifications' => ['view', 'update', 'send', 'templates', 'retry'],
            'portal' => ['view'],
        ];
    }

    public static function permissions(): array
    {
        $permissions = [];
        foreach (static::modules() as $module => $actions) {
            foreach ($actions as $action) {
                $permissions[] = "{$module}.{$action}";
            }
        }

        return $permissions;
    }

    public static function roles(): array
    {
        return [
            'Super Admin',
            'Hospital Administrator',
            'Medical Director',
            'Doctor',
            'Consultant',
            'Nurse',
            'Receptionist',
            'Patient',
            'Pharmacist',
            'Laboratory Technician',
            'Pathologist',
            'Radiologist',
            'Radiology Technician',
            'Accountant',
            'Cashier',
            'HR Manager',
            'Inventory Manager',
            'Ward Manager',
            'Operation Theatre Manager',
            'Ambulance Staff',
            'Security Staff',
        ];
    }

    /** role => list of permission patterns ('module.*' or 'module.action') */
    public static function matrix(): array
    {
        // Phase 3A: doctors transfer + discharge (own patients — enforced in
        // the controller) and see the bed board.
        // Phase 4A: doctors view pharmacy stock (never dispense) and order
        // lab tests; lab results reach them only after Pathologist verify.
        // Phase 4B: doctors order radiology (verified reports only reach
        // them) and record surgery findings as the operating surgeon.
        $clinical = ['billing.view', 'patients.view', 'patients.update', 'appointments.view', 'opd.*', 'ipd.view', 'ipd.create', 'ipd.update', 'ipd.transfer', 'ipd.discharge', 'wards.view', 'emergency.view', 'emergency.create', 'emergency.update', 'emergency.disposition', 'nursing.view', 'orders.view', 'orders.create', 'orders.update', 'pharmacy.view', 'lab.view', 'lab.create', 'radiology.view', 'radiology.create', 'ot.view', 'ot.record', 'reports.view', 'notifications.view', 'notifications.update'];
        // Phase 5B: Admin holds full HR (incl. payroll unlock) + inventory.
        // Phase 6B: only Admin holds notifications.* — templates stay Admin-only.
        $admin = ['patients.*', 'appointments.*', 'doctors.*', 'departments.*', 'opd.*', 'ipd.*', 'wards.*', 'emergency.*', 'nursing.*', 'orders.*', 'pharmacy.view', 'lab.view', 'radiology.view', 'ot.view', 'billing.*', 'hr.*', 'inventory.*', 'ambulance.*', 'insurance.*', 'reports.*', 'backups.*', 'settings.view', 'settings.update', 'users.view', 'users.create', 'users.update', 'audit.view', 'notifications.*'];

        return [
            'Super Admin' => ['*'],
            'Hospital Administrator' => $admin,
            'Medical Director' => array_merge($clinical, ['doctors.view', 'departments.view', 'ipd.update', 'ot.view', 'reports.export', 'audit.view']),
            'Doctor' => $clinical,
            'Consultant' => array_merge($clinical, ['ipd.update', 'ot.view']),
            // Phase 2B: Nurse enters OPD vitals (opd.update); Receptionist runs
            // appointments + OPD registration/check-in (opd.view + opd.create).
            // Phase 4B: nurses tick the pre-op checklist (ot.checklist).
            'Nurse' => ['patients.view', 'patients.update', 'appointments.view', 'opd.view', 'opd.update', 'ipd.view', 'ipd.update', 'wards.view', 'emergency.view', 'emergency.create', 'emergency.update', 'nursing.view', 'nursing.record', 'orders.view', 'ot.view', 'ot.checklist', 'notifications.view', 'notifications.update'],
            // billing.update lets reception collect OPD payments at the desk (Phase 2B).
            // Phase 4B: reception books radiology slots (radiology.schedule).
            // Phase 6A: reception takes ambulance calls and dispatches, but
            // trip times/progress belong to Ambulance Staff (no trip.update).
            'Receptionist' => ['patients.view', 'patients.create', 'patients.update', 'appointments.*', 'opd.view', 'opd.create', 'doctors.view', 'departments.view', 'ipd.view', 'ipd.create', 'ipd.update', 'ipd.transfer', 'wards.view', 'emergency.view', 'emergency.create', 'emergency.update', 'billing.view', 'billing.create', 'billing.update', 'billing.collect', 'radiology.view', 'radiology.schedule', 'ambulance.view', 'ambulance.dispatch', 'notifications.view', 'notifications.update', 'notifications.send', 'notifications.retry'],
            'Patient' => ['portal.view'],
            'Pharmacist' => ['pharmacy.*', 'patients.view', 'opd.view', 'ipd.view', 'orders.view', 'billing.view', 'reports.view', 'reports.export', 'notifications.view', 'notifications.update'],
            // Technician collects + enters results but can NEVER verify —
            // lab.verify belongs to the Pathologist (Lab Incharge) only.
            'Laboratory Technician' => ['lab.view', 'lab.create', 'lab.update', 'lab.collect', 'lab.results', 'patients.view', 'reports.view', 'notifications.view', 'notifications.update'],
            'Pathologist' => ['lab.*', 'patients.view', 'reports.view', 'reports.export', 'notifications.view', 'notifications.update'],
            'Radiologist' => ['radiology.*', 'patients.view', 'reports.view', 'reports.export', 'notifications.view', 'notifications.update'],
            // Technician performs studies + uploads images but can NEVER
            // report or verify — radiology.report/verify are Radiologist-only.
            'Radiology Technician' => ['radiology.view', 'radiology.perform', 'patients.view', 'reports.view', 'notifications.view', 'notifications.update'],
            // Phase 6A: accountant runs insurance claims day to day and
            // records company payments; approve/reject stays Admin-only.
            'Accountant' => ['billing.view', 'billing.create', 'billing.update', 'billing.collect', 'billing.manage', 'billing.refund', 'insurance.view', 'insurance.manage', 'insurance.claim.pay', 'ambulance.view', 'reports.*', 'patients.view', 'notifications.view', 'notifications.update', 'notifications.send', 'notifications.retry'],
            // Phase 2B: Cashier sees the OPD queue to collect OPD payments.
            // Phase 6A: cashier can receive an insurance company payment.
            'Cashier' => ['billing.view', 'billing.create', 'billing.update', 'billing.collect', 'opd.view', 'appointments.view', 'patients.view', 'insurance.view', 'insurance.claim.pay', 'ambulance.view', 'notifications.view', 'notifications.update', 'notifications.send', 'notifications.retry'],
            // Phase 5B: HR Manager runs employees/attendance/leave/payroll
            // draft + finalize + pay, but payroll unlock stays Admin-only.
            'HR Manager' => ['hr.view', 'hr.create', 'hr.update', 'hr.delete', 'hr.attendance', 'hr.leave_approve', 'hr.payroll', 'hr.payroll_finalize', 'hr.payroll_pay', 'hr.salary_view', 'hr.advance', 'users.view', 'reports.view', 'reports.export', 'notifications.view', 'notifications.update'],
            'Inventory Manager' => ['inventory.*', 'pharmacy.view', 'reports.view', 'reports.export', 'notifications.view', 'notifications.update'],
            // Phase 3A: ward managers run wards/beds and admit + transfer;
            // ward delete stays admin-only, discharge stays doctor/admin.
            // Phase 5B: ward/OT managers can view general stock levels.
            'Ward Manager' => ['wards.view', 'wards.create', 'wards.update', 'ipd.view', 'ipd.create', 'ipd.update', 'ipd.transfer', 'patients.view', 'emergency.view', 'nursing.view', 'orders.view', 'inventory.view', 'notifications.view', 'notifications.update'],
            'Operation Theatre Manager' => ['ot.*', 'ipd.view', 'patients.view', 'inventory.view', 'notifications.view', 'notifications.update'],
            // Phase 6A: ambulance staff dispatch + run trips; fleet/rates and
            // the maintenance "fit" decision stay with Admin (ambulance.manage).
            'Ambulance Staff' => ['ambulance.view', 'ambulance.dispatch', 'ambulance.trip.update', 'emergency.view', 'patients.view', 'notifications.view', 'notifications.update', 'notifications.send', 'notifications.retry'],
            'Security Staff' => ['patients.view', 'appointments.view', 'notifications.view'],
        ];
    }

    /** Expand patterns into concrete permission names. */
    public static function expand(array $patterns): array
    {
        $all = static::permissions();
        if (in_array('*', $patterns, true)) {
            return $all;
        }

        $expanded = [];
        foreach ($patterns as $pattern) {
            if (str_ends_with($pattern, '.*')) {
                $module = substr($pattern, 0, -2);
                foreach ($all as $permission) {
                    if (str_starts_with($permission, $module.'.')) {
                        $expanded[] = $permission;
                    }
                }
            } elseif (in_array($pattern, $all, true)) {
                $expanded[] = $pattern;
            }
        }

        return array_values(array_unique($expanded));
    }
}
