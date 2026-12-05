<?php

namespace App\Policies;

use App\Models\User;

class QualityCustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->quality_role === 'manager';
    }
}
