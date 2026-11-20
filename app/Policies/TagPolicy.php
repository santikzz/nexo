<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Tag;
use App\Models\User;

/**
 * Tags are global and admin-managed only.
 */
class TagPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->allows(Permission::AdminTags);
    }

    public function create(User $user): bool
    {
        return $user->allows(Permission::AdminTags);
    }

    public function update(User $user, Tag $tag): bool
    {
        return $user->allows(Permission::AdminTags);
    }

    public function delete(User $user, Tag $tag): bool
    {
        return $user->allows(Permission::AdminTags);
    }
}
