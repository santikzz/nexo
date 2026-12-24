<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\FormTemplate;
use App\Models\User;

// templates are shared: everyone who holds forms.use writes and sends them
class FormTemplatePolicy
{
    public function create(User $user): bool
    {
        return $user->allows(Permission::FormsUse);
    }

    public function update(User $user, FormTemplate $template): bool
    {
        return $user->allows(Permission::FormsUse);
    }

    public function delete(User $user, FormTemplate $template): bool
    {
        return $user->allows(Permission::FormsUse);
    }
}
