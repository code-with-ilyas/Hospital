<?php

namespace App\Policies;

use App\Models\Patient;
use App\Models\User;

class PatientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('patients.view');
    }

    public function view(User $user, Patient $patient): bool
    {
        return $user->can('patients.view');
    }

    public function create(User $user): bool
    {
        return $user->can('patients.create');
    }

    public function update(User $user, Patient $patient): bool
    {
        return $user->can('patients.update');
    }

    /** Deleting a patient record is restricted to hospital leadership. */
    public function delete(User $user, Patient $patient): bool
    {
        return $user->can('patients.delete')
            && $user->hasAnyRole(['Super Admin', 'Hospital Administrator']);
    }

    /** Private patient documents follow the same rule as viewing the patient. */
    public function viewDocuments(User $user, Patient $patient): bool
    {
        return $user->can('patients.view');
    }

    public function manageDocuments(User $user, Patient $patient): bool
    {
        return $user->can('patients.update');
    }
}
