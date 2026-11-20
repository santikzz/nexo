<?php

namespace App\Support;

use App\Enums\IssueStatus;
use App\Enums\ProjectPermission;
use App\Enums\TaskStatus;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Per-user sidebar data shared on every Inertia request. The nav tree and its
 * attention counts run several aggregate queries, so they are cached per user
 * with a short ttl and busted whenever the underlying structure changes.
 *
 * Counts (pending tasks / open issues) are allowed to lag up to the ttl; they
 * are badges, not authoritative numbers. The project list is busted explicitly
 * on writes that change which projects a user sees, their order, or the
 * permissions they hold in them (Project::forgetAccess).
 */
class NavCache
{
    private const TTL = 60;

    public static function projects(User $user): array
    {
        return Cache::remember(self::projectsKey($user->id), self::TTL, fn () => self::buildProjects($user));
    }

    public static function counts(User $user): array
    {
        return Cache::remember(self::countsKey($user->id), self::TTL, fn () => [
            'issues' => Issue::query()
                ->whereIn('project_id', $user->projectIdsWith(ProjectPermission::IssuesView))
                ->where('status', IssueStatus::Open)
                ->count(),
        ]);
    }

    // drop a single user's nav caches (called when their access/order changes).
    public static function forget(int $userId): void
    {
        Cache::forget(self::projectsKey($userId));
        Cache::forget(self::countsKey($userId));
    }

    private static function buildProjects(User $user): array
    {
        return Project::query()
            ->accessibleBy($user)
            ->leftJoin('project_user', function ($join) use ($user) {
                $join->on('project_user.project_id', '=', 'projects.id')
                    ->where('project_user.user_id', '=', $user->id);
            })
            ->orderByRaw('project_user.position is null')
            ->orderBy('project_user.position')
            ->orderBy('projects.name')
            ->select('projects.id', 'projects.uuid', 'projects.name', 'projects.color', 'projects.logo_path', 'project_user.archived')
            ->withCount([
                'tasks as pending_tasks_count' => fn ($q) => $q->whereNotIn('status', [TaskStatus::Done->value, TaskStatus::Backlog->value]),
                'issues as open_issues_count' => fn ($q) => $q->where('status', IssueStatus::Open),
            ])
            ->get()
            ->map(fn (Project $project) => [
                'uuid' => $project->uuid,
                'name' => $project->name,
                'color' => $project->color,
                'logo' => $project->logo_path,
                'pendingTasks' => $project->pending_tasks_count,
                'openIssues' => $project->open_issues_count,
                'archived' => (bool) $project->archived,
                // what the viewer may open inside this project; drives the sub-links
                'permissions' => $user->projectPermissions($project->id),
            ])
            ->all();
    }

    private static function projectsKey(int $userId): string
    {
        return "nav.projects.{$userId}";
    }

    private static function countsKey(int $userId): string
    {
        return "nav.counts.{$userId}";
    }
}
