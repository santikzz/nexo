<?php

namespace App\Policies;

use App\Enums\ProjectPermission;
use App\Models\Task;
use App\Models\User;

/**
 * Tasks follow the project permissions: tasks.view to see them, tasks.manage
 * to create, edit and delete. Project-level checks for index/store live in
 * the controller through the same permissions.
 */
class TaskPolicy
{
    public function view(User $user, Task $task): bool
    {
        return $task->project->allows($user, ProjectPermission::TasksView);
    }

    public function update(User $user, Task $task): bool
    {
        return $task->project->allows($user, ProjectPermission::TasksManage);
    }

    public function delete(User $user, Task $task): bool
    {
        return $task->project->allows($user, ProjectPermission::TasksManage);
    }
}
