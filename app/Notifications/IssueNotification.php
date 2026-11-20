<?php

namespace App\Notifications;

use App\Models\Issue;
use Illuminate\Support\Str;

// example concrete notification: a new issue was opened. copy this shape for new
// notification types -- declare the component slug and the payload the matching
// frontend component needs.
class IssueNotification extends BaseNotification
{
    public function __construct(private Issue $issue) {}

    public function component(): string
    {
        return 'issue-notification';
    }

    protected function kind(): ?string
    {
        return 'issues';
    }

    protected function payload(): array
    {
        return [
            'title' => $this->issue->title,
            'project' => $this->issue->project->name,
            'description' => Str::limit(trim(strip_tags((string) $this->issue->description)), 140) ?: null,
            'created_by' => $this->issue->reporter?->name,
            'avatar' => $this->issue->reporter?->avatar,
            'url' => route('projects.issues.index', $this->issue->project),
        ];
    }

    public function toTelegram(): string
    {
        $data = $this->payload();

        return "Incidencia nueva: {$data['title']}\n{$data['project']}\n{$data['url']}";
    }
}
