<?php

namespace App\Services;

use App\Models\ManualTimeEntry;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\Carbon;

/**
 * Computes a user's worked-time aggregate for a month. Shared by the live
 * timesheet view and the monthly snapshot job. $projectIds null = every project
 * (admin / snapshot); an array limits counting to those projects (member scoping).
 * $includeManual folds in task-less entries — on for the admin/snapshot view and
 * for a user looking at their own row (they have no project, so scoping can't
 * decide it).
 */
class TimesheetCalculator
{
    public function summary(User $user, Carbon $month, ?array $projectIds = null, bool $includeManual = false): array
    {
        [$start, $end] = $this->range($month);

        $entries = TimeEntry::where('user_id', $user->id)
            ->whereBetween('spent_on', [$start, $end])
            ->when($projectIds !== null, fn ($q) => $q->whereHas('task', fn ($t) => $t->whereIn('project_id', $projectIds)))
            ->get(['task_id', 'minutes']);

        $estimatedHours = (float) Task::whereIn('id', $entries->pluck('task_id')->unique())->sum('estimated_hours');

        $manualMinutes = $includeManual ? $this->manualQuery($user, $start, $end)->sum('minutes') : 0;

        return [
            'estimated_hours' => $estimatedHours,
            'actual_minutes' => (int) $entries->sum('minutes') + (int) $manualMinutes,
        ];
    }

    /**
     * Per-task and per-project breakdown for the month, in the shape stored in a
     * snapshot's `details` column. Minutes are kept raw; hours are derived on read.
     */
    public function detail(User $user, Carbon $month, ?array $projectIds = null, bool $includeManual = false): array
    {
        [$start, $end] = $this->range($month);

        $worked = TimeEntry::where('user_id', $user->id)
            ->whereBetween('spent_on', [$start, $end])
            ->selectRaw('task_id, sum(minutes) as minutes')
            ->groupBy('task_id')
            ->pluck('minutes', 'task_id');

        $tasks = Task::with('project')
            ->whereIn('id', $worked->keys())
            ->when($projectIds !== null, fn ($q) => $q->whereIn('project_id', $projectIds))
            ->orderByDesc('id')
            ->get()
            ->map(fn (Task $task) => [
                'uuid' => $task->uuid,
                'ref' => $task->ref,
                'title' => $task->title,
                'status' => $task->status->value,
                'project_uuid' => $task->project->uuid,
                'project_name' => $task->project->name,
                'estimated_hours' => $task->estimated_hours !== null ? (float) $task->estimated_hours : null,
                'actual_minutes' => (int) $worked[$task->id],
            ]);

        $projects = $tasks
            ->groupBy('project_uuid')
            ->map(fn ($group) => [
                'uuid' => $group->first()['project_uuid'],
                'name' => $group->first()['project_name'],
                'estimated_hours' => (float) $group->sum('estimated_hours'),
                'actual_minutes' => (int) $group->sum('actual_minutes'),
            ])
            ->sortBy('name')
            ->values();

        $manual = $includeManual
            ? $this->manualQuery($user, $start, $end)
                ->orderByDesc('spent_on')
                ->get()
                ->map(fn (ManualTimeEntry $entry) => [
                    'uuid' => $entry->uuid,
                    'description' => $entry->description,
                    'spent_on' => $entry->spent_on->toDateString(),
                    'actual_minutes' => (int) $entry->minutes,
                ])
                ->all()
            : [];

        return [
            'tasks' => $tasks->values()->all(),
            'projects' => $projects->all(),
            'manual' => $manual,
        ];
    }

    private function manualQuery(User $user, string $start, string $end)
    {
        return ManualTimeEntry::where('user_id', $user->id)
            ->whereBetween('spent_on', [$start, $end]);
    }

    private function range(Carbon $month): array
    {
        return [
            $month->copy()->startOfMonth()->toDateString(),
            $month->copy()->endOfMonth()->toDateString(),
        ];
    }
}
