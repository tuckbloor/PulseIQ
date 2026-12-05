<?php

namespace App\Policies;

use App\Models\QualityAudit;
use App\Models\User;

class QualityAuditPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->quality_role, User::QUALITY_ROLES, true);
    }

    public function schedule(User $user): bool
    {
        return $user->quality_role === 'manager';
    }

    public function conduct(User $user, QualityAudit $audit): bool
    {
        return $user->quality_role === 'manager' || ($user->quality_role === 'reviewer' && $audit->auditor_id === $user->id);
    }
}
