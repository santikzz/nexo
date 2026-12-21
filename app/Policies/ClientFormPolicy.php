<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ClientForm;
use App\Models\User;

/**
 * Sent forms belong to the team, not to one person: whoever holds forms.use works
 * with the ones that have no project and with those of their own projects. The
 * client never goes through here, they use the public link.
 */
class ClientFormPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->allows(Permission::FormsUse);
    }

    public function view(User $user, ClientForm $form): bool
    {
        return $user->allows(Permission::FormsUse)
            && ($form->project === null || $form->project->hasMember($user));
    }

    public function create(User $user): bool
    {
        return $user->allows(Permission::FormsUse);
    }

    public function update(User $user, ClientForm $form): bool
    {
        return $this->view($user, $form);
    }

    public function delete(User $user, ClientForm $form): bool
    {
        return $this->view($user, $form);
    }
}
