<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\ProjectPermission;
use App\Models\Folder;
use App\Models\Project;
use App\Models\User;

/**
 * Folders are organizational, not a permission boundary. Personal folders are
 * visible to their creator and to the people they are shared with (shares
 * reach every folder and document inside); project folders to anyone assigned to the
 * project (admin.projects included), except clients, who only see the folders
 * on the path to something of theirs (Folder::idsVisibleToClient). Managing a folder (rename, move, trash, restore)
 * mirrors DocumentPolicy::manage: the creator always, admins only for project
 * folders - an admin never touches another user's personal folders.
 */
class FolderPolicy
{
    public function view(User $user, Folder $folder): bool
    {
        if ($folder->isPersonal()) {
            return array_key_exists($folder->id, Folder::personalAccess($user));
        }

        if (! $folder->project->allows($user, ProjectPermission::DocumentsView)) {
            return false;
        }

        return ! $user->isClient() || in_array($folder->id, Folder::idsVisibleToClient($user), true);
    }

    // project folder (project given) → any user assigned to the project.
    // personal folder (no project) → any authenticated user.
    public function create(User $user, ?Project $project = null): bool
    {
        if ($project === null) {
            return true;
        }

        return $project->allows($user, ProjectPermission::DocumentsCreate);
    }

    public function update(User $user, Folder $folder): bool
    {
        return $this->manage($user, $folder);
    }

    public function delete(User $user, Folder $folder): bool
    {
        return $this->manage($user, $folder);
    }

    public function restore(User $user, Folder $folder): bool
    {
        return $this->manage($user, $folder);
    }

    public function forceDelete(User $user, Folder $folder): bool
    {
        return $this->manage($user, $folder);
    }

    // sharing a personal folder (and everything inside it) is the owner's call;
    // project folders follow the project and are never shared per person.
    public function share(User $user, Folder $folder): bool
    {
        return $folder->isPersonal() && $folder->created_by === $user->id;
    }

    private function manage(User $user, Folder $folder): bool
    {
        if ($folder->created_by === $user->id) {
            return true;
        }

        return ! $folder->isPersonal() && $user->allows(Permission::AdminProjects);
    }
}
