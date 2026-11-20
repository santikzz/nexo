<?php

namespace App\Observers;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Notifications\TaskNotification;

// fires the task activity-feed notifications. the actor (whoever performed the
// action) is taken from the authenticated user and never notified about their own
// action; background/console changes have no actor so they notify silently.
class TaskObserver
{
    public function created(Task $task): void
    {
        $this->notifyAssignee($task);
    }

    public function updated(Task $task): void
    {
        if ($task->wasChanged('assigned_to')) {
            $this->notifyAssignee($task);
        }

        if ($task->wasChanged('status') && $task->status === TaskStatus::Done) {
            $this->notifyCompleted($task);
        }
    }

    private function notifyAssignee(Task $task): void
    {
        $actor = auth()->user();

        if (! $task->assigned_to || $task->assigned_to === $actor?->id) {
            return;
        }

        $task->assignee?->notify(new TaskNotification($task, 'assigned', $actor));
    }

    private function notifyCompleted(Task $task): void
    {
        $actor = auth()->user();

        if (! $task->created_by || $task->created_by === $actor?->id) {
            return;
        }

        $task->creator?->notify(new TaskNotification($task, 'completed', $actor));
    }
}
