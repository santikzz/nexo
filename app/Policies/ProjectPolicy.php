<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Project;
use App\Models\User;

/**
 * Admins manage every project. Members and guests can only view projects they
 * are assigned to; creating, editing, deleting and setting per-member
 * permissions is admin-only.
 */
class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Project $project): bool
    {
        return $project->hasMember($user);
    }

    public function create(User $user): bool
    {
        return $user->allows(Permission::AdminProjects);
    }

    public function update(User $user, Project $project): bool
    {
        return $user->allows(Permission::AdminProjects);
    }

    public function delete(User $user, Project $project): bool
    {
        return $user->allows(Permission::AdminProjects);
    }
}
