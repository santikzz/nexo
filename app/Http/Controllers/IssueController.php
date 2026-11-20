<?php

namespace App\Http\Controllers;

use App\Enums\IssueCommentType;
use App\Enums\IssueStatus;
use App\Enums\Permission;
use App\Enums\ProjectPermission as P;
use App\Enums\TaskPriority;
use App\Models\Issue;
use App\Models\IssueComment;
use App\Models\Project;
use App\Models\Tag;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Issues are client-facing tickets bound to a project. Project permissions
 * decide who sees (issues.view), reports (issues.create), triages
 * (issues.triage) and reads internal notes (issues.internal); per-issue
 * actions go through IssuePolicy. Every change is recorded on the issue's
 * timeline (IssueComment rows), and the reporter closes the loop by confirming
 * or rejecting a resolution.
 */
class IssueController extends Controller
{
    public function index(Request $request, Project $project)
    {
        $this->authorizeProject($project, P::IssuesView);
        $user = $request->user();
        $internal = $project->allows($user, P::IssuesInternal);

        $issues = $project->issues()
            ->with(['assignee', 'reporter', 'tags', 'comments.user'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (Issue $issue) => $this->present($issue, $user, $internal));

        return Inertia::render('dashboard/projects/issues/index', [
            'project' => ['uuid' => $project->uuid, 'name' => $project->name],
            'issues' => $issues,
            'statuses' => IssueStatus::values(),
            'priorities' => TaskPriority::values(),
            'assignableUsers' => $this->assignableUsers($project),
            'tags' => Tag::orderBy('name')->get(['id', 'name', 'color']),
            'can' => [
                'create' => $project->allows($user, P::IssuesCreate),
                'triage' => $project->allows($user, P::IssuesTriage),
                'internal' => $internal,
            ],
        ]);
    }

    public function store(Request $request, Project $project)
    {
        $this->authorizeProject($project, P::IssuesCreate);

        $validated = $this->validateData($request, $project);
        $tagIds = $validated['tag_ids'] ?? [];
        unset($validated['tag_ids']);

        // reporters without triage cannot set triage fields; force sane defaults.
        if (! $project->allows($request->user(), P::IssuesTriage)) {
            $validated['status'] = IssueStatus::Open->value;
            $validated['assigned_to'] = null;
        }

        $issue = $project->issues()->create([
            ...$validated,
            'created_by' => $request->user()->id,
        ]);
        $issue->tags()->sync($tagIds);

        return back()->with('success', 'issue.created');
    }

    public function update(Request $request, Project $project, Issue $issue)
    {
        $this->authorize('update', $issue);
        $user = $request->user();

        $validated = $this->validateData($request, $project);
        $tagIds = $validated['tag_ids'] ?? [];
        unset($validated['tag_ids']);

        // only staff may change triage fields; keep the issue's current values otherwise.
        if (! $user->can('triage', $issue)) {
            unset($validated['status'], $validated['assigned_to']);
        }

        DB::transaction(function () use ($issue, $validated, $tagIds, $user) {
            $before = $issue->only(['status', 'priority', 'assigned_to']);

            $issue->update($validated);
            $issue->tags()->sync($tagIds);

            $issue->recordChanges($before, $user);
        });

        return back()->with('success', 'issue.updated');
    }

    public function destroy(Project $project, Issue $issue)
    {
        $this->authorize('delete', $issue);

        $issue->delete();

        return back()->with('success', 'issue.deleted');
    }

    // the reporter confirms a resolution (closes the issue) or rejects it with
    // a reason (back to in progress). only the reporter of a resolved issue.
    public function review(Request $request, Project $project, Issue $issue)
    {
        $this->authorize('review', $issue);
        $user = $request->user();

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['confirm', 'reject'])],
            'reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:'.RichText::MAX_LENGTH],
        ]);

        $reason = RichText::sanitize($validated['reason'] ?? null);
        abort_if($validated['decision'] === 'reject' && RichText::isBlank($reason), 422, 'The reason is empty.');

        DB::transaction(function () use ($issue, $validated, $reason, $user) {
            $before = $issue->only(['status', 'priority', 'assigned_to']);

            if ($validated['decision'] === 'confirm') {
                $issue->update(['status' => IssueStatus::Closed]);
                $issue->recordChanges($before, $user);

                return;
            }

            $issue->postComment($user, IssueCommentType::Message, $reason);
            $issue->update(['status' => IssueStatus::InProgress]);
            $issue->recordChanges($before, $user);
        });

        return back()->with('success', 'issue.updated');
    }

    public function storeComment(Request $request, Project $project, Issue $issue)
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:'.RichText::MAX_LENGTH],
            'type' => ['nullable', Rule::in([IssueCommentType::Message->value, IssueCommentType::Note->value])],
        ]);

        $type = IssueCommentType::from($validated['type'] ?? IssueCommentType::Message->value);
        $this->authorize($type === IssueCommentType::Note ? 'note' : 'comment', $issue);

        $body = RichText::sanitize($validated['body']);
        abort_if(RichText::isBlank($body), 422, 'The comment is empty.');

        $issue->postComment($request->user(), $type, $body);

        return back()->with('success', 'comment.created');
    }

    public function destroyComment(Request $request, Project $project, Issue $issue, IssueComment $comment)
    {
        $this->authorize('view', $issue);

        // only the author or an admin may remove a post; system events stay
        abort_unless($comment->type->isPost(), 403);
        abort_unless(
            $comment->user_id === $request->user()->id || $request->user()->allows(Permission::AdminProjects),
            403,
        );

        $comment->delete();

        return back()->with('success', 'comment.deleted');
    }

    // ------------------------------------------------------------------------------

    private function authorizeProject(Project $project, P $permission): void
    {
        abort_unless($project->allows(request()->user(), $permission), 403);
    }

    // users who can triage are the ones an issue can be assigned to
    private function assignableUsers(Project $project): array
    {
        return $project->users()
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user) => $user->canInProject($project, P::IssuesTriage))
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar' => $user->avatar,
                'role' => $user->roleName(),
            ])
            ->values()
            ->all();
    }

    private function validateData(Request $request, Project $project): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:'.RichText::MAX_LENGTH],
            'status' => ['required', Rule::in(IssueStatus::values())],
            'priority' => ['required', Rule::in(TaskPriority::values())],
            'assigned_to' => [
                'nullable',
                Rule::exists('project_user', 'user_id')->where('project_id', $project->id),
            ],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
        ]);

        $validated['description'] = RichText::sanitize($validated['description'] ?? null);

        return $validated;
    }

    private function present(Issue $issue, User $viewer, bool $internal): array
    {
        $comments = $issue->comments
            ->when(! $internal, fn ($c) => $c->where('is_internal', false))
            ->sortBy('created_at')
            ->values();

        return [
            'id' => $issue->id,
            'uuid' => $issue->uuid,
            'ref' => $issue->ref,
            'title' => $issue->title,
            'description' => $issue->description,
            'status' => $issue->status->value,
            'priority' => $issue->priority->value,
            'resolved_at' => $issue->resolved_at,
            'comments_count' => $comments->filter(fn (IssueComment $c) => $c->type->isPost())->count(),
            'assignee' => $issue->assignee ? [
                'id' => $issue->assignee->id,
                'name' => $issue->assignee->name,
                'avatar' => $issue->assignee->avatar,
            ] : null,
            'reporter' => $issue->reporter ? [
                'id' => $issue->reporter->id,
                'name' => $issue->reporter->name,
                'avatar' => $issue->reporter->avatar,
            ] : null,
            'tags' => $issue->tags->map(fn (Tag $tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
                'color' => $tag->color,
            ]),
            'comments' => $comments->map(fn (IssueComment $comment) => [
                'uuid' => $comment->uuid,
                'type' => $comment->type->value,
                'is_internal' => $comment->is_internal,
                'body' => $comment->body,
                'meta' => $comment->meta,
                'created_at' => $comment->created_at,
                'user' => $comment->user ? [
                    'id' => $comment->user->id,
                    'name' => $comment->user->name,
                    'avatar' => $comment->user->avatar,
                ] : null,
            ]),
            'can' => [
                'review' => $viewer->can('review', $issue),
                'modify' => $viewer->can('update', $issue),
                'comment' => $viewer->can('comment', $issue),
            ],
            'created_at' => $issue->created_at,
        ];
    }
}
