<?php

namespace App\Policies;

use App\Models\CapaAction;
use App\Models\Nonconformance;
use App\Models\User;

class NonconformancePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->quality_role, User::QUALITY_ROLES, true);
    }

    public function manage(User $user): bool
    {
        return $user->quality_role === 'manager';
    }

    public function completeAction(User $user, CapaAction $action): bool
    {
        return $this->viewAny($user) && $user->id === $action->assignee_id;
    }

    public function verify(User $user, Nonconformance $nonconformance): bool
    {
        return in_array($user->quality_role, ['manager', 'reviewer'], true) && $user->id === $nonconformance->verifier_id;
    }
}
