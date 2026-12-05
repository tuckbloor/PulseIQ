<?php

namespace App\Policies;

use App\Models\AssetService;
use App\Models\User;

class QualityAssetPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->quality_role, User::QUALITY_ROLES, true);
    }

    public function manage(User $user): bool
    {
        return $user->quality_role === 'manager';
    }

    public function completeService(User $user, AssetService $service): bool
    {
        return $this->viewAny($user) && $user->id === $service->assignee_id;
    }
}
