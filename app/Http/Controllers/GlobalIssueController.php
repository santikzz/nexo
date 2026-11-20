<?php

namespace App\Http\Controllers;

use App\Enums\IssueStatus;
use App\Enums\ProjectPermission;
use App\Models\Issue;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Cross-project issues overview, scoped to the projects the viewer can access
 * (admins see all). Read-only list; managing an issue happens on its project's
 * issues page.
 */
class GlobalIssueController extends Controller
{
    public function index(Request $request)
    {
        $projectIds = $request->user()->projectIdsWith(ProjectPermission::IssuesView);

        $issues = Issue::query()
            ->whereIn('project_id', $projectIds)
            ->with(['assignee', 'reporter', 'tags', 'project:id,uuid,name,color'])
            ->withCount('comments')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Issue $issue) => [
                'uuid' => $issue->uuid,
                'ref' => $issue->ref,
                'title' => $issue->title,
                'status' => $issue->status->value,
                'priority' => $issue->priority->value,
                'comments_count' => (int) $issue->comments_count,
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
                'tags' => $issue->tags->map(fn ($tag) => [
                    'id' => $tag->id,
                    'name' => $tag->name,
                    'color' => $tag->color,
                ]),
                'project' => [
                    'uuid' => $issue->project->uuid,
                    'name' => $issue->project->name,
                    'color' => $issue->project->color,
                ],
                'created_at' => $issue->created_at,
            ]);

        return Inertia::render('dashboard/issues/index', [
            'issues' => $issues,
            'statuses' => IssueStatus::values(),
        ]);
    }
}
