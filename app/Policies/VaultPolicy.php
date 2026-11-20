<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vault;

/**
 * Vaults are strictly private. Only members may view a vault, and members are the
 * only ones who can read its items (enforced through the DEK they hold). There is
 * deliberately no admin override - admins cannot read other users' secrets.
 *
 * Any authenticated user may create their own vaults. Editing the vault and
 * managing its membership is owner-only; non-owner members get read access via
 * their wrapped DEK but cannot reshare or delete.
 */
class VaultPolicy
{
    public function create(User $user): bool
    {
        return true;
    }

    public function view(User $user, Vault $vault): bool
    {
        return $vault->hasMember($user);
    }

    // editing name/description and managing members belongs to the owner.
    public function update(User $user, Vault $vault): bool
    {
        return $vault->isOwner($user);
    }

    public function delete(User $user, Vault $vault): bool
    {
        return $vault->isOwner($user);
    }

    // sharing requires unwrapping and resealing the DEK, which only the owner does.
    public function manageMembers(User $user, Vault $vault): bool
    {
        return $vault->isOwner($user);
    }
}
