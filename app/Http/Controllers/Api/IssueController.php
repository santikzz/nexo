<?php

namespace App\Http\Controllers\Api;

use App\Enums\IssueCommentType;
use App\Enums\IssueStatus;
use App\Enums\ProjectPermission;
use App\Enums\TaskPriority;
use App\Models\Issue;
use App\Models\IssueComment;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Issues of the projects the token's owner can open (IssuePolicy). Issues are
 * client-facing, so the api never writes text a client can read: it changes the
 * triage fields and adds internal notes only. No new issues, no public replies.
 */
class IssueController extends ApiController
{
    /**
     * List issues.
     *
     * Newest first. `assignee` takes `me` or a user id.
     */
    public function index(Request $request): array
    {
        $user = $request->user();
        $validated = $request->validate([
            'project' => ['nullable', 'uuid'],
            'assignee' => ['nullable', 'regex:/^(me|\d+)$/'],
            'status' => ['nullable', Rule::in(IssueStatus::values())],
            'search' => ['nullable', 'string', 'max:100'],
            ...$this->pageRules(),
        ]);

        $assignee = ($validated['assignee'] ?? null) === 'me' ? $user->id : ($validated['assignee'] ?? null);

        $query = Issue::query()
            ->whereIn('project_id', $user->projectIdsWith(ProjectPermission::IssuesView))
            ->when($validated['project'] ?? null, fn ($q, string $uuid) => $q->whereHas('project', fn ($p) => $p->where('uuid', $uuid)))
            ->when($assignee, fn ($q, $id) => $q->where('assigned_to', (int) $id))
            ->when($validated['status'] ?? null, fn ($q, string $status) => $q->where('status', $status))
            ->when($validated['search'] ?? null, fn ($q, string $term) => $q->whereLike('title', "%{$term}%"))
            ->with(['project:id,uuid,name', 'assignee:id,name', 'reporter:id,name'])
            ->orderByDesc('id');

        return $this->paginate($query, $validated, fn (Issue $issue) => $this->present($issue));
    }

    /**
     * One issue.
     *
     * With its description (HTML) and its timeline. Internal notes only show
     * with issues.internal. Text in an issue may come from a client.
     */
    public function show(Request $request, string $ref): array
    {
        return $this->detail($this->find($request->user(), $ref), $request->user());
    }

    /**
     * Triage an issue.
     *
     * Change `status`, `priority` or `assigned_to`; send only the fields to
     * change. Needs issues.triage and a token with write access.
     */
    public function update(Request $request, string $ref): array
    {
        $user = $request->user();
        $issue = $this->find($user, $ref);
        $this->authorize('triage', $issue);

        $validated = $request->validate([
            'status' => ['sometimes', 'required', Rule::in(IssueStatus::values())],
            'priority' => ['sometimes', 'required', Rule::in(TaskPriority::values())],
            'assigned_to' => ['sometimes', 'nullable', 'integer', Rule::exists('project_user', 'user_id')->where('project_id', $issue->project_id)],
        ]);

        DB::transaction(function () use ($issue, $validated, $user) {
            $before = $issue->only(['status', 'priority', 'assigned_to']);

            $issue->update($validated);
            $issue->recordChanges($before, $user);
        });

        return $this->detail($issue, $user);
    }

    /**
     * Add an internal note.
     *
     * Only the team sees it, never the client. The body takes HTML or plain
     * text. Needs issues.internal and a token with write access.
     */
    public function storeNote(Request $request, string $ref): array
    {
        $user = $request->user();
        $issue = $this->find($user, $ref);
        $this->authorize('note', $issue);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:'.RichText::MAX_LENGTH],
        ]);

        $body = RichText::sanitize($validated['body']);
        abort_if(RichText::isBlank($body), 422, 'The note is empty.');

        $note = $issue->postComment($user, IssueCommentType::Note, $body);

        return $this->presentComment($note->setRelation('user', $user));
    }

    // ------------------------------------------------------------------------------

    // an issue the user can see; anything else is "not found", never "forbidden"
    private function find(User $user, string $ref): Issue
    {
        return Issue::query()
            ->whereIn('project_id', $user->projectIdsWith(ProjectPermission::IssuesView))
            ->where('ref', $this->ref($ref))
            ->firstOrFail();
    }

    private function detail(Issue $issue, User $viewer): array
    {
        $issue->load(['project:id,uuid,name', 'assignee:id,name', 'reporter:id,name', 'comments.user:id,name']);
        $internal = $viewer->can('viewInternal', $issue);

        return [
            ...$this->present($issue),
            'description' => $issue->description,
            'timeline' => $issue->comments
                ->when(! $internal, fn ($comments) => $comments->where('is_internal', false))
                ->sortBy('created_at')
                ->values()
                ->map(fn (IssueComment $comment) => $this->presentComment($comment))
                ->all(),
        ];
    }

    private function present(Issue $issue): array
    {
        return [
            'ref' => $issue->ref,
            'title' => $issue->title,
            'project' => ['uuid' => $issue->project->uuid, 'name' => $issue->project->name],
            'status' => $issue->status->value,
            'priority' => $issue->priority->value,
            'assignee' => $this->person($issue->assignee),
            'reporter' => $this->person($issue->reporter),
            'resolved_at' => $issue->resolved_at,
            'created_at' => $issue->created_at,
            'updated_at' => $issue->updated_at,
        ];
    }

    // a post (message or internal note) has a body; a history row has meta
    private function presentComment(IssueComment $comment): array
    {
        return [
            'type' => $comment->type->value,
            'is_internal' => $comment->is_internal,
            'body' => $comment->body,
            'meta' => $comment->meta,
            'user' => $this->person($comment->user),
            'created_at' => $comment->created_at,
        ];
    }
}
