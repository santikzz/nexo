<?php

namespace App\Policies;

use App\Models\Todo;
use App\Models\User;

/**
 * Todos are strictly private: only the owner sees or manages them, admins included.
 */
class TodoPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Todo $todo): bool
    {
        return $this->owns($user, $todo);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Todo $todo): bool
    {
        return $this->owns($user, $todo);
    }

    public function delete(User $user, Todo $todo): bool
    {
        return $this->owns($user, $todo);
    }

    private function owns(User $user, Todo $todo): bool
    {
        return $todo->user_id === $user->id;
    }
}
