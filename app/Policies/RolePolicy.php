<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;

/**
 * Roles are managed through admin.roles. The super admin role is locked. A role
 * can only be changed by someone who holds its whole bundle, and never by
 * someone who holds the role themselves (no self-escalation, no locking
 * yourself out). Built-in roles can be tuned but never deleted.
 */
class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->allows(Permission::AdminRoles);
    }

    public function create(User $user): bool
    {
        return $user->allows(Permission::AdminRoles);
    }

    public function update(User $user, Role $role): bool
    {
        return $user->allows(Permission::AdminRoles)
            && ! $role->isSuper()
            && $user->canGrantRole($role)
            && ($user->isAdmin() || ! $user->hasRole($role));
    }

    public function delete(User $user, Role $role): bool
    {
        return ! $role->isBuiltIn() && $this->update($user, $role);
    }
}
