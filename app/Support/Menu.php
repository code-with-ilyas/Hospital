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
                ['label' => 'Patients', 'icon' => 'users', 'route' => 'module.patients', 'permission' => 'patients.view', 'phase' => 2],
                ['label' => 'Appointments', 'icon' => 'calendar-days', 'route' => 'module.appointments', 'permission' => 'appointments.view', 'phase' => 2],
                ['label' => 'Doctors', 'icon' => 'stethoscope', 'route' => 'doctors.index', 'permission' => 'doctors.view'],
                ['label' => 'Departments', 'icon' => 'building-2', 'route' => 'departments.index', 'permission' => 'departments.view'],
            ],
            'Clinical' => [
                ['label' => 'OPD', 'icon' => 'clipboard-list', 'route' => 'module.opd', 'permission' => 'opd.view', 'phase' => 2],
                ['label' => 'IPD / Admissions', 'icon' => 'bed-double', 'route' => 'module.ipd', 'permission' => 'ipd.view', 'phase' => 3],
                ['label' => 'Wards & Beds', 'icon' => 'bed', 'route' => 'module.wards', 'permission' => 'wards.view', 'phase' => 3],
                ['label' => 'Emergency', 'icon' => 'siren', 'route' => 'module.emergency', 'permission' => 'emergency.view', 'phase' => 3],
                ['label' => 'Pharmacy', 'icon' => 'pill', 'route' => 'module.pharmacy', 'permission' => 'pharmacy.view', 'phase' => 4],
                ['label' => 'Laboratory', 'icon' => 'flask-conical', 'route' => 'module.lab', 'permission' => 'lab.view', 'phase' => 4],
                ['label' => 'Radiology', 'icon' => 'scan', 'route' => 'module.radiology', 'permission' => 'radiology.view', 'phase' => 4],
                ['label' => 'Operation Theatre', 'icon' => 'scissors', 'route' => 'module.ot', 'permission' => 'ot.view', 'phase' => 4],
            ],
            'Operations' => [
                ['label' => 'Billing & Accounts', 'icon' => 'receipt', 'route' => 'module.billing', 'permission' => 'billing.view', 'phase' => 5],
                ['label' => 'HR & Staff', 'icon' => 'briefcase', 'route' => 'module.hr', 'permission' => 'hr.view', 'phase' => 5],
                ['label' => 'Inventory', 'icon' => 'package', 'route' => 'module.inventory', 'permission' => 'inventory.view', 'phase' => 5],
                ['label' => 'Ambulance', 'icon' => 'ambulance', 'route' => 'module.ambulance', 'permission' => 'ambulance.view', 'phase' => 6],
                ['label' => 'Insurance', 'icon' => 'shield-check', 'route' => 'module.insurance', 'permission' => 'insurance.view', 'phase' => 6],
                ['label' => 'Reports & Analytics', 'icon' => 'bar-chart-3', 'route' => 'module.reports', 'permission' => 'reports.view', 'phase' => 7],
            ],
            'Admin' => [
                ['label' => 'Users', 'icon' => 'user-cog', 'route' => 'users.index', 'permission' => 'users.view'],
                ['label' => 'Roles & Permissions', 'icon' => 'key-round', 'route' => 'roles.index', 'permission' => 'roles.view'],
                ['label' => 'Notifications', 'icon' => 'bell', 'route' => 'notifications.index', 'permission' => 'notifications.view'],
                ['label' => 'Audit Logs', 'icon' => 'scroll-text', 'route' => 'audit.index', 'permission' => 'audit.view'],
                ['label' => 'Settings', 'icon' => 'settings', 'route' => 'settings.index', 'permission' => 'settings.view'],
            ],
        ];
    }

    /** Placeholder module metadata: key => [title, phase, description, icon] */
    public static function modules(): array
    {
        return [
            'patients' => ['Patients', 2, 'Patient registration with MR numbers, profiles, medical history, documents and printable registration cards.', 'users'],
            'appointments' => ['Appointments', 2, 'Doctor appointments with time slots, availability, waiting list and double-booking protection.', 'calendar-days'],
            'opd' => ['OPD', 2, 'Outpatient workflow: tokens, doctor queue, consultation, diagnosis, prescriptions and OPD billing.', 'clipboard-list'],
            'ipd' => ['IPD / Admissions', 3, 'Admissions, progress notes, treatment plans, transfers and discharge summaries with final billing.', 'bed-double'],
            'wards' => ['Wards & Beds', 3, 'Ward, room and bed management with live availability, occupancy and cleaning status.', 'bed'],
            'emergency' => ['Emergency', 3, 'Emergency registration, triage, vitals, treatment notes and emergency billing.', 'siren'],
            'pharmacy' => ['Pharmacy', 4, 'Medicine inventory by batch and expiry, prescription dispensing, sales, returns and low-stock alerts.', 'pill'],
            'lab' => ['Laboratory', 4, 'Test orders, sample tracking, result entry and verification, and PDF lab reports.', 'flask-conical'],
            'radiology' => ['Radiology', 4, 'X-Ray, Ultrasound, CT and MRI requests, radiologist reporting and PDF reports.', 'scan'],
            'ot' => ['Operation Theatre', 4, 'Theatre scheduling, surgical teams, pre/post-operative notes and OT billing.', 'scissors'],
            'billing' => ['Billing & Accounts', 5, 'OPD/IPD/pharmacy/lab billing, advances, partial payments, refunds, receipts and financial reports.', 'receipt'],
            'hr' => ['HR & Staff', 5, 'Employee records, attendance, shifts, leave, payroll and salary slips.', 'briefcase'],
            'inventory' => ['Inventory & Procurement', 5, 'Medical equipment, supplies, purchase orders, goods receiving and stock valuation.', 'package'],
            'ambulance' => ['Ambulance', 6, 'Ambulance fleet, drivers, dispatch records, trip history and charges.', 'ambulance'],
            'insurance' => ['Insurance', 6, 'Insurance companies, patient policies, claims and outstanding claim reports.', 'shield-check'],
            'reports' => ['Reports & Analytics', 7, 'Department-wise reports with date filters, PDF/Excel export and print.', 'bar-chart-3'],
        ];
    }
}
