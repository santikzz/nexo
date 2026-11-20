<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\ProjectPermission;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;

/**
 * Documents come in two kinds. Project documents follow the per-document role
 * matrix (admins and the creator always full; assigned members/guests gated by
 * member_/guest_ read+write) plus optional per-user overrides (none/read/write)
 * on the document_user pivot. Personal documents (no project) are private to
 * their creator, who can invite specific users to read or write - admins are
 * NOT included.
 *
 * View/edit resolve through Document::accessFor. Authoring a project document
 * needs project access; anyone may create a personal one. Deleting, changing
 * the matrix, or managing shares is creator-only (plus admins, for project
 * documents). Note: the global "super" role bypasses every policy via
 * Gate::before (AppServiceProvider), including the personal-document exclusion.
 */
class DocumentPolicy
{
    // listing a project's documents only needs project access; the per-document
    // matrix is applied by the accessibleBy scope on the query itself.
    public function viewAny(User $user, Project $project): bool
    {
        return $project->allows($user, ProjectPermission::DocumentsView);
    }

    public function view(User $user, Document $document): bool
    {
        return $document->canView($user);
    }

    // project document (project given) → any user assigned to the project may author.
    // personal document (no project) → any authenticated user may create their own.
    public function create(User $user, ?Project $project = null): bool
    {
        if ($project === null) {
            return true;
        }

        return $project->allows($user, ProjectPermission::DocumentsCreate);
    }

    public function update(User $user, Document $document): bool
    {
        return $document->canEdit($user);
    }

    public function delete(User $user, Document $document): bool
    {
        return $this->manage($user, $document);
    }

    public function restore(User $user, Document $document): bool
    {
        return $this->manage($user, $document);
    }

    public function forceDelete(User $user, Document $document): bool
    {
        return $this->manage($user, $document);
    }

    // moving between folders is organizational: personal documents follow their
    // owner (folders are theirs); project documents anyone with write access.
    public function move(User $user, Document $document): bool
    {
        if ($document->isPersonal()) {
            return $document->created_by === $user->id;
        }

        return $document->canEdit($user);
    }

    // duplicating creates a copy in the same place. personal documents only
    // duplicate for their creator - the copy would land in the owner's private
    // space. project documents: viewing already implies project membership (or
    // admin), which is all authoring requires, so view access is sufficient.
    // resolved through accessFor so eager-loaded lists stay query-free.
    public function duplicate(User $user, Document $document): bool
    {
        if ($document->isPersonal()) {
            return $document->created_by === $user->id;
        }

        // the copy is a new document owned by the user, so creating must be allowed too
        return $document->canView($user) && $document->project->allows($user, ProjectPermission::DocumentsCreate);
    }

    // managing the visibility matrix (project) or the document itself: the creator
    // always; admins too, but only for project documents. personal documents are
    // deliberately excluded from the admin bypass - an admin can never see, manage
    // or delete another user's personal document.
    public function manage(User $user, Document $document): bool
    {
        if ($document->created_by === $user->id) {
            return true;
        }

        return ! $document->isPersonal() && $user->allows(Permission::AdminProjects);
    }

    // per-user shares: invites on personal documents (creator only), access
    // overrides on project documents (same as changeAccess).
    public function invite(User $user, Document $document): bool
    {
        if ($document->isPersonal()) {
            return $document->created_by === $user->id;
        }

        return $this->changeAccess($user, $document);
    }

    // general access of a project document (team / client). clients never change
    // it: their uploads always stay visible to the team.
    public function changeAccess(User $user, Document $document): bool
    {
        return ! $document->isPersonal() && ! $user->isClient() && $this->manage($user, $document);
    }
}
