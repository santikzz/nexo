<?php

namespace App\Observers;

use App\Enums\ProjectPermission;
use App\Models\Issue;
use App\Models\User;
use App\Notifications\IssueNotification;
use Illuminate\Support\Facades\Notification;

class IssueObserver
{
    public function created(Issue $issue): void
    {
        $issue->loadMissing(['project', 'reporter']);

        // notify every project member who can see issues, except whoever opened it
        $recipients = $issue->project->users()
            ->where('users.id', '!=', $issue->created_by)
            ->get()
            ->filter(fn (User $user) => $user->canInProject($issue->project_id, ProjectPermission::IssuesView));

        Notification::send($recipients, new IssueNotification($issue));
    }
}
