<?php

namespace App\Http\Controllers;

use App\Enums\GoalStatus;
use App\Enums\ProjectPermission;
use App\Models\Goal;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class GoalController extends Controller
{
    public const PLATFORMS = [
        'instagram',
        'tiktok',
        'linkedin',
        'youtube',
        'facebook',
        'website',
        'general',
        'other',
    ];

    public const METRICS = [
        'reach',
        'impressions',
        'followers',
        'interactions',
        'publications',
        'views',
        'clicks',
        'leads',
        'conversions',
        'sales',
        'custom',
    ];

    public const UNITS = ['number', 'percentage', 'currency'];

    public function index(Request $request, Project $project)
    {
        $this->authorizeProject($project, ProjectPermission::GoalsView);

        $query = $project->goals()
            ->with([
                'assignee:id,name,avatar',
                'tasks:id,uuid,ref,title,status',
                'measurements' => fn ($query) => $query
                    ->with('recorder:id,name,avatar')
                    ->orderByDesc('recorded_at'),
            ])
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'draft' THEN 1 WHEN 'paused' THEN 2 ELSE 3 END")
            ->orderBy('due_at');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('platform')) {
            $query->where('platform', $request->string('platform'));
        }
        if ($request->filled('assigned_to')) {
            $query->where('assigned_to', $request->integer('assigned_to'));
        }

        $goals = $query->get();

        return Inertia::render('dashboard/projects/goals/index', [
            'project' => [
                'uuid' => $project->uuid,
                'name' => $project->name,
                'currency' => $project->currency,
            ],
            'goals' => $goals->map(fn (Goal $goal) => $this->present($goal)),
            'summary' => [
                'active' => $goals->where('status', GoalStatus::Active)->count(),
                'achieved' => $goals->where('status', GoalStatus::Achieved)->count(),
                'overdue' => $goals->filter->isOverdue()->count(),
                'at_risk' => $goals->filter->isAtRisk()->count(),
            ],
            'statuses' => GoalStatus::values(),
            'platforms' => self::PLATFORMS,
            'metrics' => self::METRICS,
            'units' => self::UNITS,
            'assignableUsers' => $this->assignableUsers($project),
            'projectTasks' => $project->tasks()
                ->where('is_archived', false)
                ->orderByDesc('id')
                ->get(['id', 'uuid', 'ref', 'title', 'status'])
                ->map(fn (Task $task) => [
                    'id' => $task->id,
                    'uuid' => $task->uuid,
                    'ref' => $task->ref,
                    'title' => $task->title,
                    'status' => $task->status->value,
                ]),
            'filters' => $request->only(['status', 'platform', 'assigned_to']),
            'canManage' => $project->allows($request->user(), ProjectPermission::GoalsManage),
        ]);
    }

    public function store(Request $request, Project $project)
    {
        $this->authorizeProject($project);

        $validated = $this->validateData($request, $project);
        $taskIds = $validated['task_ids'] ?? [];
        unset($validated['task_ids']);

        DB::transaction(function () use ($project, $validated, $taskIds, $request) {
            $goal = $project->goals()->create([
                ...$validated,
                'current_value' => $validated['initial_value'],
                'created_by' => $request->user()->id,
            ]);
            $goal->tasks()->sync($taskIds);
        });

        return back()->with('success', 'goal.created');
    }

    public function update(Request $request, Project $project, Goal $goal)
    {
        $this->authorize('update', $goal);

        $validated = $this->validateData($request, $project, $goal);
        $taskIds = $validated['task_ids'] ?? [];
        unset($validated['task_ids']);

        DB::transaction(function () use ($goal, $validated, $taskIds) {
            $goal->update($validated);
            $goal->tasks()->sync($taskIds);
        });

        return back()->with('success', 'goal.updated');
    }

    public function destroy(Project $project, Goal $goal)
    {
        $this->authorize('delete', $goal);
        $goal->delete();

        return back()->with('success', 'goal.deleted');
    }

    private function authorizeProject(Project $project, ProjectPermission $permission = ProjectPermission::GoalsManage): void
    {
        abort_unless($project->allows(request()->user(), $permission), 403);
    }

    private function validateData(Request $request, Project $project, ?Goal $goal = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'platform' => ['nullable', Rule::in(self::PLATFORMS)],
            'metric' => ['required', Rule::in(self::METRICS)],
            'custom_metric' => ['nullable', 'required_if:metric,custom', 'string', 'max:100'],
            'unit' => ['required', Rule::in(self::UNITS)],
            'initial_value' => ['required', 'numeric', 'between:-99999999999999.99,99999999999999.99'],
            'target_value' => ['required', 'numeric', 'gt:initial_value', 'max:99999999999999.99'],
            'starts_at' => ['required', 'date'],
            'due_at' => ['required', 'date', 'after_or_equal:starts_at'],
            'status' => ['required', Rule::in(GoalStatus::values())],
            'assigned_to' => [
                'nullable',
                Rule::exists('project_user', 'user_id')->where('project_id', $project->id),
            ],
            'task_ids' => ['nullable', 'array'],
            'task_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('tasks', 'id')->where('project_id', $project->id),
            ],
        ]);
    }

    private function assignableUsers(Project $project): array
    {
        return $project->users()
            ->whereHas('roles', fn ($query) => $query->whereIn('name', ['admin', 'member']))
            ->orderBy('name')
            ->get()
            ->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar' => $user->avatar,
            ])
            ->all();
    }

    private function present(Goal $goal): array
    {
        return [
            'uuid' => $goal->uuid,
            'name' => $goal->name,
            'description' => $goal->description,
            'platform' => $goal->platform,
            'metric' => $goal->metric,
            'custom_metric' => $goal->custom_metric,
            'unit' => $goal->unit,
            'initial_value' => (float) $goal->initial_value,
            'target_value' => (float) $goal->target_value,
            'current_value' => (float) $goal->current_value,
            'starts_at' => $goal->starts_at->toDateString(),
            'due_at' => $goal->due_at->toDateString(),
            'status' => $goal->status->value,
            'result_progress' => $goal->resultProgress(),
            'execution_progress' => $goal->executionProgress(),
            'is_overdue' => $goal->isOverdue(),
            'is_at_risk' => $goal->isAtRisk(),
            'assignee' => $goal->assignee ? [
                'id' => $goal->assignee->id,
                'name' => $goal->assignee->name,
                'avatar' => $goal->assignee->avatar,
            ] : null,
            'tasks' => $goal->tasks->map(fn (Task $task) => [
                'id' => $task->id,
                'uuid' => $task->uuid,
                'ref' => $task->ref,
                'title' => $task->title,
                'status' => $task->status->value,
            ])->values(),
            'measurements' => $goal->measurements->map(fn ($measurement) => [
                'id' => $measurement->id,
                'value' => (float) $measurement->value,
                'note' => $measurement->note,
                'recorded_at' => $measurement->recorded_at,
                'recorder' => $measurement->recorder ? [
                    'id' => $measurement->recorder->id,
                    'name' => $measurement->recorder->name,
                    'avatar' => $measurement->recorder->avatar,
                ] : null,
            ])->values(),
        ];
    }
}
