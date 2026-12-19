<?php

namespace App\Support;

/**
 * Admin sidebar menu structure. Items with 'phase' > 1 link to professional
 * placeholder pages until their module ships; menu is permission-filtered.
 */
class Menu
{
    public static function groups(): array
    {
        return [
            'Main' => [
                ['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'route' => 'dashboard'],
                ['label' => 'Patients', 'icon' => 'users', 'route' => 'patients.index', 'permission' => 'patients.view'],
                ['label' => 'Appointments', 'icon' => 'calendar-days', 'route' => 'appointments.index', 'permission' => 'appointments.view'],
                ['label' => 'Doctors', 'icon' => 'stethoscope', 'route' => 'doctors.index', 'permission' => 'doctors.view'],
                ['label' => 'My Schedule', 'icon' => 'calendar-clock', 'route' => 'my-schedule', 'doctor_only' => true],
                ['label' => 'Departments', 'icon' => 'building-2', 'route' => 'departments.index', 'permission' => 'departments.view'],
            ],
            'Clinical' => [
                ['label' => 'OPD', 'icon' => 'clipboard-list', 'route' => 'opd.index', 'permission' => 'opd.view'],
                ['label' => 'Admissions (IPD)', 'icon' => 'bed-double', 'route' => 'admissions.index', 'permission' => 'ipd.view'],
                ['label' => 'Wards & Beds', 'icon' => 'bed', 'route' => 'wards.index', 'permission' => 'wards.view'],
                ['label' => 'Emergency', 'icon' => 'siren', 'route' => 'emergency.index', 'permission' => 'emergency.view'],
                ['label' => 'Nursing', 'icon' => 'heart-pulse', 'route' => 'nursing.ward', 'permission' => 'nursing.view'],
                ['label' => 'Pharmacy', 'icon' => 'pill', 'route' => 'pharmacy.index', 'permission' => 'pharmacy.view'],
                ['label' => 'Laboratory', 'icon' => 'flask-conical', 'route' => 'lab.index', 'permission' => 'lab.view'],
                ['label' => 'Radiology', 'icon' => 'scan', 'route' => 'radiology.index', 'permission' => 'radiology.view'],
                ['label' => 'Operation Theatre', 'icon' => 'scissors', 'route' => 'ot.index', 'permission' => 'ot.view'],
            ],
            'Operations' => [
                ['label' => 'Billing', 'icon' => 'receipt', 'route' => 'billing.index', 'permission' => 'billing.view'],
                ['label' => 'Accounts', 'icon' => 'banknote', 'route' => 'accounts.index', 'permission_any' => ['billing.collect', 'billing.manage']],
                ['label' => 'HR & Staff', 'icon' => 'briefcase', 'route' => 'hr.index', 'permission' => 'hr.view'],
                ['label' => 'Payroll', 'icon' => 'wallet', 'route' => 'hr.payroll.index', 'permission' => 'hr.payroll'],
                ['label' => 'My Payslips', 'icon' => 'receipt', 'route' => 'hr.my-payslips', 'doctor_only' => true],
                ['label' => 'Inventory', 'icon' => 'package', 'route' => 'inventory.index', 'permission' => 'inventory.view'],
                ['label' => 'Purchase Orders', 'icon' => 'clipboard-list', 'route' => 'inventory.purchase-orders.index', 'permission' => 'inventory.view'],
                ['label' => 'Ambulance', 'icon' => 'ambulance', 'route' => 'ambulance.index', 'permission' => 'ambulance.view'],
                ['label' => 'Insurance', 'icon' => 'shield-check', 'route' => 'insurance.index', 'permission' => 'insurance.view'],
                ['label' => 'Reports & Analytics', 'icon' => 'bar-chart-3', 'route' => 'reports.index', 'permission' => 'reports.view'],
            ],
            'Admin' => [
                ['label' => 'Users', 'icon' => 'user-cog', 'route' => 'users.index', 'permission' => 'users.view'],
                ['label' => 'Roles & Permissions', 'icon' => 'key-round', 'route' => 'roles.index', 'permission' => 'roles.view'],
                ['label' => 'Notifications', 'icon' => 'bell', 'route' => 'notifications.index', 'permission' => 'notifications.view'],
                ['label' => 'Notification Center', 'icon' => 'send', 'route' => 'notifications.center', 'permission' => 'notifications.view'],
                ['label' => 'Patient Portal', 'icon' => 'smartphone', 'route' => 'portal.login', 'permission' => 'notifications.view'],
                ['label' => 'Audit Logs', 'icon' => 'scroll-text', 'route' => 'audit.index', 'permission' => 'audit.view'],
                ['label' => 'Backups', 'icon' => 'hard-drive-download', 'route' => 'backups.index', 'permission' => 'backups.view'],
                ['label' => 'Settings', 'icon' => 'settings', 'route' => 'settings.index', 'permission' => 'settings.view'],
            ],
        ];
    }

    /** Placeholder module metadata: key => [title, phase, description, icon] */
    public static function modules(): array
    {
        return [
            // appointments + opd shipped in Phase 2B; ipd + wards shipped in
            // Phase 3A — real routes, no placeholders.
            'emergency' => ['Emergency', 3, 'Emergency registration, triage, vitals, treatment notes and emergency billing.', 'siren'],
            // pharmacy + lab shipped in Phase 4A, radiology + OT in Phase 4B
            // — real routes, no placeholders.
            // billing + accounts shipped in Phase 5A; hr/payroll + inventory
            // shipped in Phase 5B; ambulance + insurance shipped in Phase 6A;
            // reports shipped in Phase 7 — real routes, no placeholders.
        ];
    }
}
