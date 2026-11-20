<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProjectPermission;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Tasks of the projects the token's owner can open: tasks.view to read,
 * tasks.manage to create, change and log time (TaskPolicy). No delete.
 */
class TaskController extends ApiController
{
    /**
     * List tasks.
     *
     * Newest first. Archived tasks are left out unless `include_archived` is true.
     * `assignee` takes `me` or a user id.
     */
    public function index(Request $request): array
    {
        $user = $request->user();
        $validated = $request->validate([
            'project' => ['nullable', 'uuid'],
            'assignee' => ['nullable', 'regex:/^(me|\d+)$/'],
            'status' => ['nullable', Rule::in(TaskStatus::values())],
            'search' => ['nullable', 'string', 'max:100'],
            'include_archived' => ['boolean'],
            ...$this->pageRules(),
        ]);

        $assignee = ($validated['assignee'] ?? null) === 'me' ? $user->id : ($validated['assignee'] ?? null);

        $query = Task::query()
            ->whereIn('project_id', $user->projectIdsWith(ProjectPermission::TasksView))
            ->when($validated['project'] ?? null, fn ($q, string $uuid) => $q->whereHas('project', fn ($p) => $p->where('uuid', $uuid)))
            ->when($assignee, fn ($q, $id) => $q->where('assigned_to', (int) $id))
            ->when($validated['status'] ?? null, fn ($q, string $status) => $q->where('status', $status))
            ->when($validated['search'] ?? null, fn ($q, string $term) => $q->whereLike('title', "%{$term}%"))
            ->when(! ($validated['include_archived'] ?? false), fn ($q) => $q->where('is_archived', false))
            ->with(['project:id,uuid,name', 'assignee:id,name', 'column:id,name'])
            ->orderByDesc('id');

        return $this->paginate($query, $validated, fn (Task $task) => $this->present($task));
    }

    /**
     * One task.
     *
     * With its description (HTML) and the time logged on it.
     */
    public function show(Request $request, string $ref): array
    {
        return $this->detail($this->find($request->user(), $ref));
    }

    /**
     * Create a task.
     *
     * Needs tasks.manage in the project and a token with write access. The
     * task goes to `column_id`, or to the first column of `status` (default
     * `todo`). The description takes HTML or plain text.
     */
    public function store(Request $request): array
    {
        $user = $request->user();
        $validated = $request->validate([
            'project' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:'.RichText::MAX_LENGTH],
            'column_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(TaskStatus::values())],
            'priority' => ['nullable', Rule::in(TaskPriority::values())],
            'assigned_to' => ['nullable', 'integer'],
            'planned_starts_at' => ['nullable', 'date', 'required_with:planned_ends_at'],
            'planned_ends_at' => ['nullable', 'date', 'after_or_equal:planned_starts_at'],
            'is_all_day' => ['boolean'],
        ]);

        $project = Project::query()->accessibleBy($user)->where('uuid', $validated['project'])->firstOrFail();
        abort_unless($project->allows($user, ProjectPermission::TasksManage), 403, 'You cannot create tasks in this project.');

        // the column and the assignee must belong to this project
        $request->validate([
            'column_id' => ['nullable', Rule::exists('task_columns', 'id')->where('project_id', $project->id)],
            'assigned_to' => ['nullable', Rule::exists('project_user', 'user_id')->where('project_id', $project->id)],
        ]);
        unset($validated['project']);

        $task = $project->tasks()->create([
            ...$validated,
            'description' => RichText::sanitize($validated['description'] ?? null),
            'status' => $validated['status'] ?? TaskStatus::Todo->value,
            'priority' => $validated['priority'] ?? TaskPriority::Medium->value,
            'created_by' => $user->id,
        ]);

        return $this->detail($task);
    }

    /**
     * Change a task.
     *
     * Send only the fields to change. Moving to `column_id` sets the status
     * of that column; a `status` alone moves the task to the first column of
     * that status. Needs tasks.manage and a token with write access.
     */
    public function update(Request $request, string $ref): array
    {
        $task = $this->find($request->user(), $ref);
        $this->authorize('update', $task);

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:'.RichText::MAX_LENGTH],
            'column_id' => ['sometimes', 'required', 'integer', Rule::exists('task_columns', 'id')->where('project_id', $task->project_id)],
            'status' => ['sometimes', 'required', Rule::in(TaskStatus::values())],
            'priority' => ['sometimes', 'required', Rule::in(TaskPriority::values())],
            'assigned_to' => ['sometimes', 'nullable', 'integer', Rule::exists('project_user', 'user_id')->where('project_id', $task->project_id)],
            'planned_starts_at' => ['sometimes', 'nullable', 'date'],
            'planned_ends_at' => ['sometimes', 'nullable', 'date'],
            'is_all_day' => ['sometimes', 'boolean'],
            'is_archived' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('description', $validated)) {
            $validated['description'] = RichText::sanitize($validated['description']);
        }

        $task->update($validated);

        return $this->detail($task);
    }

    /**
     * Log time on a task.
     *
     * Minutes worked by the token's owner on `spent_on` (default today). Needs
     * tasks.manage and a token with write access.
     */
    public function storeTime(Request $request, string $ref): array
    {
        $user = $request->user();
        $task = $this->find($user, $ref);
        $this->authorize('update', $task);

        $validated = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'spent_on' => ['nullable', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $entry = $task->timeEntries()->create([
            ...$validated,
            'spent_on' => $validated['spent_on'] ?? now($user->timezone ?: config('app.timezone'))->toDateString(),
            'user_id' => $user->id,
        ]);

        return $this->presentTime($entry->setRelation('user', $user));
    }

    // ------------------------------------------------------------------------------

    // a task the user can see; anything else is "not found", never "forbidden"
    private function find(User $user, string $ref): Task
    {
        return Task::query()
            ->whereIn('project_id', $user->projectIdsWith(ProjectPermission::TasksView))
            ->where('ref', $this->ref($ref))
            ->firstOrFail();
    }

    private function detail(Task $task): array
    {
        $task->load(['project:id,uuid,name', 'assignee:id,name', 'creator:id,name', 'column:id,name', 'timeEntries.user'])
            ->loadSum('timeEntries as actual_minutes', 'minutes');

        return [
            ...$this->present($task),
            'description' => $task->description,
            'creator' => $this->person($task->creator),
            'actual_minutes' => (int) ($task->actual_minutes ?? 0),
            'time_entries' => $task->timeEntries
                ->sortByDesc('spent_on')
                ->values()
                ->map(fn (TimeEntry $entry) => $this->presentTime($entry))
                ->all(),
        ];
    }

    private function present(Task $task): array
    {
        return [
            'ref' => $task->ref,
            'title' => $task->title,
            'project' => ['uuid' => $task->project->uuid, 'name' => $task->project->name],
            'status' => $task->status->value,
            'column' => $task->column ? ['id' => $task->column->id, 'name' => $task->column->name] : null,
            'priority' => $task->priority->value,
            'assignee' => $this->person($task->assignee),
            'planned_starts_at' => $task->planned_starts_at,
            'planned_ends_at' => $task->planned_ends_at,
            'is_all_day' => $task->is_all_day,
            'is_archived' => $task->is_archived,
            'completed_at' => $task->completed_at,
            'created_at' => $task->created_at,
            'updated_at' => $task->updated_at,
        ];
    }

    private function presentTime(TimeEntry $entry): array
    {
        return [
            'minutes' => $entry->minutes,
            'spent_on' => $entry->spent_on->toDateString(),
            'note' => $entry->note,
            'user' => $this->person($entry->user),
        ];
    }
}
