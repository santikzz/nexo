<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

/**
 * Users are managed through admin.users. A user can always view/update their
 * own record. Managing someone else also needs every permission that person
 * holds, so a delegated admin can never take over a stronger account. Nobody
 * deletes their own account here.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->allows(Permission::AdminUsers);
    }

    public function view(User $user, User $model): bool
    {
        return $user->id === $model->id || $user->allows(Permission::AdminUsers);
    }

    public function create(User $user): bool
    {
        return $user->allows(Permission::AdminUsers);
    }

    public function update(User $user, User $model): bool
    {
        return $user->id === $model->id || $this->manages($user, $model);
    }

    public function delete(User $user, User $model): bool
    {
        return $user->id !== $model->id && $this->manages($user, $model);
    }

    // approving or rejecting a pending registration
    public function approve(User $user, User $model): bool
    {
        return $this->manages($user, $model);
    }

    // clearing the second factor of a locked-out person; one's own goes through the settings, with the password
    public function resetTwoFactor(User $user, User $model): bool
    {
        return $user->id !== $model->id && $this->manages($user, $model);
    }

    private function manages(User $user, User $model): bool
    {
        return $user->allows(Permission::AdminUsers) && $user->canGrant($model->featurePermissions());
    }
}
