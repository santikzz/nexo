<?php

namespace App\Notifications;

use App\Models\Task;
use App\Models\User;

// activity feed events for tasks. `event` distinguishes what happened:
// 'assigned' (a task was assigned to the recipient) or 'completed' (a task the
// recipient created was finished). the matching frontend component branches on it.
class TaskNotification extends BaseNotification
{
    public function __construct(
        private Task $task,
        private string $event,
        private ?User $actor = null,
    ) {}

    public function component(): string
    {
        return 'task-notification';
    }

    protected function kind(): ?string
    {
        return 'tasks';
    }

    protected function payload(): array
    {
        $this->task->loadMissing('project');

        return [
            'event' => $this->event,
            'ref' => $this->task->ref,
            'title' => $this->task->title,
            'project' => $this->task->project->name,
            'project_color' => $this->task->project->color,
            'actor' => $this->actor?->name,
            'avatar' => $this->actor?->avatar,
            'url' => route('projects.tasks.index', $this->task->project).'?task='.$this->task->uuid,
        ];
    }

    public function toTelegram(): string
    {
        $data = $this->payload();
        $heading = $this->event === 'completed' ? 'Tarea terminada' : 'Tarea asignada';

        return "{$heading}: {$data['title']}\n{$data['project']}\n{$data['url']}";
    }
}
