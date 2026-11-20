<?php

namespace App\Http\Controllers;

use App\Enums\IssueStatus;
use App\Enums\Permission;
use App\Enums\ProjectPermission;
use App\Enums\TaskStatus;
use App\Models\CalendarEvent;
use App\Models\Document;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;

/**
 * The dashboard home: a personal summary scoped to the projects the viewer can
 * access. Stats and the recent-tasks list never leak work from projects the user
 * isn't a member of (admins see everything via Project::accessibleBy).
 */
class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $taskProjectIds = $user->projectIdsWith(ProjectPermission::TasksView);
        $issueProjectIds = $user->projectIdsWith(ProjectPermission::IssuesView);

        $pendingTasks = fn () => Task::query()
            ->whereIn('project_id', $taskProjectIds)
            ->where('assigned_to', $user->id)
            ->where('is_archived', false)
            ->whereNotIn('status', [TaskStatus::Done->value, TaskStatus::Backlog->value]);

        $openIssues = fn () => Issue::query()
            ->whereIn('project_id', $issueProjectIds)
            ->whereNotIn('status', [IssueStatus::Resolved->value, IssueStatus::Closed->value]);

        return Inertia::render('dashboard', [
            // which widgets make sense for this viewer
            'can' => [
                'tasks' => $taskProjectIds !== [],
                'calendar' => $user->allows(Permission::CalendarUse),
                'timesheet' => $user->allows(Permission::TimesheetView),
            ],
            // cheap aggregate counts; rendered with the page shell.
            'stats' => fn () => [
                'pending_tasks' => $pendingTasks()->count(),
                'pending_estimated_hours' => (float) $pendingTasks()->sum('estimated_hours'),
                'open_issues' => $openIssues()->count(),
                'worked_minutes_month' => $this->workedMinutesThisMonth($user->id),
            ],

            // heavy list/widget data streamed in after the shell paints (one grouped
            // follow-up request); the client shows skeletons via <Deferred>.
            'recentTasks' => Inertia::defer(fn () => $this->recentTasks($pendingTasks()), 'widgets'),
            'recentIssues' => Inertia::defer(fn () => $this->recentIssues($openIssues()), 'widgets'),
            'upcomingEvents' => Inertia::defer(fn () => $this->upcomingEvents($user->id), 'widgets'),
            'projectHours' => Inertia::defer(fn () => $this->projectHours($user->id, collect($taskProjectIds)), 'widgets'),
            'recentDocuments' => Inertia::defer(fn () => $this->recentDocuments($user), 'widgets'),
            'recentActivity' => Inertia::defer(fn () => $this->recentActivity($user), 'widgets'),
        ]);
    }

    private function recentTasks(Builder $query): Collection
    {
        return $query
            ->with('project:id,uuid,name,color')
            ->withSum('timeEntries as actual_minutes', 'minutes')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Task $task) => [
                'uuid' => $task->uuid,
                'ref' => $task->ref,
                'title' => $task->title,
                'status' => $task->status->value,
                'priority' => $task->priority->value,
                'estimated_hours' => $task->estimated_hours !== null ? (float) $task->estimated_hours : null,
                'actual_minutes' => (int) ($task->actual_minutes ?? 0),
                'project' => [
                    'uuid' => $task->project->uuid,
                    'name' => $task->project->name,
                    'color' => $task->project->color,
                ],
                'created_at' => $task->created_at,
            ]);
    }

    private function recentIssues(Builder $query): Collection
    {
        return $query
            ->with('project:id,uuid,name,color')
            ->withCount('comments')
            ->orderByDesc('created_at')
            ->limit(8)
            ->get()
            ->map(fn (Issue $issue) => [
                'uuid' => $issue->uuid,
                'ref' => $issue->ref,
                'title' => $issue->title,
                'status' => $issue->status->value,
                'priority' => $issue->priority->value,
                'comments_count' => (int) $issue->comments_count,
                'project' => [
                    'uuid' => $issue->project->uuid,
                    'name' => $issue->project->name,
                    'color' => $issue->project->color,
                ],
                'created_at' => $issue->created_at,
            ]);
    }

    /**
     * Per-project estimated hours (all tasks) against the minutes the viewer
     * personally logged, across the projects they can access. Sorted by the
     * viewer's worked time, busiest first.
     */
    private function projectHours(int $userId, Collection $projectIds): Collection
    {
        return Project::query()
            ->whereIn('id', $projectIds)
            ->withSum('tasks as estimated_hours', 'estimated_hours')
            ->withSum(['timeEntries as worked_minutes' => fn ($q) => $q->where('user_id', $userId)], 'minutes')
            ->get()
            ->map(fn (Project $project) => [
                'uuid' => $project->uuid,
                'name' => $project->name,
                'color' => $project->color,
                'estimated_hours' => (float) ($project->estimated_hours ?? 0),
                'worked_minutes' => (int) ($project->worked_minutes ?? 0),
            ])
            ->sortByDesc('worked_minutes')
            ->values();
    }

    /**
     * Event occurrences starting within the next 72 hours (the widest range the
     * dashboard table offers). The client filters this down to the chosen window.
     */
    private function upcomingEvents(int $userId): Collection
    {
        $start = Carbon::now()->utc();
        $end = $start->copy()->addHours(72);

        return CalendarEvent::where('user_id', $userId)
            ->where('starts_at', '<=', $end)
            ->where(fn ($q) => $q->whereNotNull('rrule')->orWhere('ends_at', '>=', $start))
            ->get()
            ->flatMap(fn (CalendarEvent $event) => $event
                ->occurrencesBetween($start, $end)
                ->filter(fn (array $o) => $o['starts_at']->betweenIncluded($start, $end))
                ->map(fn (array $o) => [
                    'uuid' => $event->uuid,
                    'title' => $event->title,
                    'starts_at' => $event->is_all_day ? $o['starts_at']->toDateString() : $o['starts_at']->toIso8601String(),
                    'ends_at' => $event->is_all_day ? $o['ends_at']->toDateString() : $o['ends_at']->toIso8601String(),
                    'is_all_day' => $event->is_all_day,
                    'color' => $event->color,
                    'is_recurring' => $event->isRecurring(),
                ]))
            ->sortBy('starts_at')
            ->values();
    }

    /**
     * The viewer's most recently touched documents (personal + project ones the
     * visibility rules expose), newest first. Soft-deleted documents are excluded
     * by the model's global scope.
     */
    private function recentDocuments(User $user): Collection
    {
        return Document::query()
            ->accessibleBy($user)
            ->with('project:id,uuid,name,color')
            ->orderByDesc('updated_at')
            ->limit(6)
            ->get()
            ->map(fn (Document $document) => [
                'uuid' => $document->uuid,
                'title' => $document->title,
                'type' => $document->type->value,
                'project' => $document->project ? [
                    'name' => $document->project->name,
                    'color' => $document->project->color,
                ] : null,
                'updated_at' => $document->updated_at,
            ]);
    }

    // recent notifications, surfaced on the home page as a personal activity feed.
    private function recentActivity(User $user): Collection
    {
        return $user->notifications()
            ->limit(10)
            ->get()
            ->map(fn (DatabaseNotification $notification) => [
                'id' => $notification->id,
                'data' => $notification->data,
                'read_at' => $notification->read_at,
                'created_at' => $notification->created_at,
                'created_at_ago' => $notification->created_at->diffForHumans(),
            ]);
    }

    private function workedMinutesThisMonth(int $userId): int
    {
        $now = Carbon::now();

        return (int) TimeEntry::where('user_id', $userId)
            ->whereBetween('spent_on', [
                $now->copy()->startOfMonth()->toDateString(),
                $now->copy()->endOfMonth()->toDateString(),
            ])
            ->sum('minutes');
    }

    public function changelog()
    {
        return Inertia::render('changelog');
    }

    public function help()
    {
        return Inertia::render('help');
    }
}
