<?php

namespace App\Policies;

use App\Enums\IssueStatus;
use App\Enums\ProjectPermission as P;
use App\Models\Issue;
use App\Models\User;

/**
 * Issues are client-facing tickets. issues.view opens the thread and allows
 * public comments; issues.triage changes status, priority, assignee and tags;
 * issues.internal reads and writes internal notes. A reporter may still edit
 * or delete their own issue while it is open, and only the reporter confirms
 * or rejects a resolution. Project-level access for index/store lives in the
 * controller via the same permissions.
 */
class IssuePolicy
{
    public function view(User $user, Issue $issue): bool
    {
        return $this->allows($user, $issue, P::IssuesView);
    }

    // nobody comments on a closed issue
    public function comment(User $user, Issue $issue): bool
    {
        return $issue->status !== IssueStatus::Closed && $this->view($user, $issue);
    }

    // internal notes: hidden from everyone without issues.internal
    public function note(User $user, Issue $issue): bool
    {
        return $this->allows($user, $issue, P::IssuesInternal) && $this->comment($user, $issue);
    }

    public function viewInternal(User $user, Issue $issue): bool
    {
        return $this->allows($user, $issue, P::IssuesInternal);
    }

    // staff triage anything; the reporter may tweak their own issue while open.
    public function update(User $user, Issue $issue): bool
    {
        return $this->triage($user, $issue) || $this->isOpenReporter($user, $issue);
    }

    public function delete(User $user, Issue $issue): bool
    {
        return $this->triage($user, $issue) || $this->isOpenReporter($user, $issue);
    }

    public function triage(User $user, Issue $issue): bool
    {
        return $this->allows($user, $issue, P::IssuesTriage);
    }

    // only the reporter confirms or rejects a resolution
    public function review(User $user, Issue $issue): bool
    {
        return $issue->created_by === $user->id
            && $issue->status === IssueStatus::Resolved
            && $this->view($user, $issue);
    }

    private function allows(User $user, Issue $issue, P $permission): bool
    {
        return $user->canInProject($issue->project_id, $permission);
    }

    private function isOpenReporter(User $user, Issue $issue): bool
    {
        return $issue->created_by === $user->id && $issue->status === IssueStatus::Open;
    }
}
