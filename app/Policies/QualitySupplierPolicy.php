<?php

namespace App\Policies;

use App\Models\User;

class QualitySupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->quality_role, User::QUALITY_ROLES, true);
    }

    public function manage(User $user): bool
    {
        return $user->quality_role === 'manager';
    }
}
