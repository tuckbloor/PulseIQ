<?php

namespace App\Policies;

use App\Models\QualityRisk;
use App\Models\RiskMitigation;
use App\Models\User;

class QualityRiskPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->quality_role, User::QUALITY_ROLES, true);
    }

    public function manage(User $user, QualityRisk $risk): bool
    {
        return $user->quality_role === 'manager' || ($this->viewAny($user) && $user->id === $risk->owner_id);
    }

    public function completeMitigation(User $user, RiskMitigation $mitigation): bool
    {
        return $this->viewAny($user) && $user->id === $mitigation->assignee_id;
    }

    public function accept(User $user): bool
    {
        return $user->quality_role === 'manager';
    }
}
