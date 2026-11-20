<?php

namespace App\Notifications;

use App\Models\IssueComment;
use App\Support\RichText;

// a new message or internal note on an issue the recipient follows
class IssueCommentNotification extends BaseNotification
{
    public function __construct(private IssueComment $comment) {}

    public function component(): string
    {
        return 'issue-comment-notification';
    }

    protected function kind(): ?string
    {
        return 'issue_comments';
    }

    protected function payload(): array
    {
        $issue = $this->comment->issue;

        return [
            'title' => $issue->title,
            'ref' => $issue->ref,
            'project' => $issue->project->name,
            'excerpt' => RichText::excerpt($this->comment->body),
            'is_internal' => $this->comment->is_internal,
            'author' => $this->comment->user?->name,
            'avatar' => $this->comment->user?->avatar,
            'url' => route('projects.issues.index', $issue->project).'?issue='.$issue->uuid,
        ];
    }

    // the heading only: the reply itself stays in the app
    public function toTelegram(): string
    {
        $data = $this->payload();
        $heading = $data['is_internal'] ? 'Nota interna' : 'Respuesta nueva';

        return "{$heading} en {$data['ref']}: {$data['title']}\n{$data['project']}\n{$data['url']}";
    }
}
