<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class GlobalSearchService
{
    /** Search across Phase 1 entities; later phases add patients/appointments. */
    public function search(string $query, User $user): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return [];
        }

        $results = [];

        if ($user->can('patients.view') && Schema::hasTable('patients')) {
            $patients = Patient::search($query)->limit(5)->get();
            foreach ($patients as $patient) {
                $results[] = ['group' => 'Patients', 'title' => $patient->full_name, 'subtitle' => $patient->mr_number.' · '.$patient->phone, 'url' => route('patients.show', $patient), 'icon' => 'users'];
            }
        }

        if ($user->can('billing.view') && Schema::hasTable('billing_invoices')) {
            $invoices = \App\Models\BillingInvoice::visibleTo($user)->search($query)->with('patient')->limit(5)->get();
            foreach ($invoices as $invoice) {
                $results[] = ['group' => 'Billing', 'title' => $invoice->invoice_number.' — '.$invoice->patient->full_name, 'subtitle' => $invoice->statusLabel().' · Balance '.$invoice->balanceLabel(), 'url' => route('billing.show', $invoice), 'icon' => 'receipt'];
            }
        }

        if ($user->can('doctors.view')) {
            $doctors = Doctor::active()
                ->where(fn ($q) => $q->where('name', 'like', "%{$query}%")
                    ->orWhere('specialization', 'like', "%{$query}%"))
                ->limit(5)->get();
            foreach ($doctors as $doctor) {
                $results[] = ['group' => 'Doctors', 'title' => $doctor->name, 'subtitle' => $doctor->specialization, 'url' => route('doctors.show', $doctor), 'icon' => 'stethoscope'];
            }
        }

        if ($user->can('departments.view')) {
            $departments = Department::where('name', 'like', "%{$query}%")->limit(5)->get();
            foreach ($departments as $department) {
                $results[] = ['group' => 'Departments', 'title' => $department->name, 'subtitle' => 'Department', 'url' => route('departments.index'), 'icon' => 'building-2'];
            }
        }

        if ($user->can('users.view')) {
            $users = User::where(fn ($q) => $q->where('name', 'like', "%{$query}%")
                ->orWhere('email', 'like', "%{$query}%")
                ->orWhere('phone', 'like', "%{$query}%"))
                ->limit(5)->get();
            foreach ($users as $found) {
                $results[] = ['group' => 'Staff', 'title' => $found->name, 'subtitle' => $found->primaryRole().' · '.$found->email, 'url' => route('users.index'), 'icon' => 'user-cog'];
            }
        }

        return $results;
    }
}
