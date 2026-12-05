<?php

namespace App\Policies;

use App\Models\TrainingRecord;
use App\Models\User;

class TrainingRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->quality_role, User::QUALITY_ROLES, true);
    }

    public function assign(User $user): bool
    {
        return $user->quality_role === 'manager';
    }

    public function submit(User $user, TrainingRecord $training): bool
    {
        return $this->viewAny($user) && $user->id === $training->learner_id;
    }

    public function review(User $user, TrainingRecord $training): bool
    {
        return $this->assign($user) && $user->id !== $training->learner_id;
    }
}
