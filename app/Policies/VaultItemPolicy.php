<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vault;
use App\Models\VaultItem;

/**
 * Items inherit their vault's access: any member of the vault may read and write
 * items inside it (they all hold the same DEK). Creating an item is gated on vault
 * membership too. There is no per-item ownership distinction beyond the vault.
 */
class VaultItemPolicy
{
    public function create(User $user, Vault $vault): bool
    {
        return $vault->hasMember($user);
    }

    public function view(User $user, VaultItem $item): bool
    {
        return $item->vault->hasMember($user);
    }

    public function update(User $user, VaultItem $item): bool
    {
        return $item->vault->hasMember($user);
    }

    public function delete(User $user, VaultItem $item): bool
    {
        return $item->vault->hasMember($user);
    }
}
