<?php

namespace App\Policies;

use App\Enums\ProjectPermission;
use App\Models\Goal;
use App\Models\User;

class GoalPolicy
{
    public function view(User $user, Goal $goal): bool
    {
        return $goal->project->allows($user, ProjectPermission::GoalsView);
    }

    public function update(User $user, Goal $goal): bool
    {
        return $goal->project->allows($user, ProjectPermission::GoalsManage);
    }

    public function delete(User $user, Goal $goal): bool
    {
        return $goal->project->allows($user, ProjectPermission::GoalsManage);
    }
}
