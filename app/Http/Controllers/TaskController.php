<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\ProjectPermission;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Mail\NoticeEmail;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use App\Models\TaskColumn;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Tasks belong to a project. Project permissions decide access: tasks.view opens
 * the board read-only, tasks.manage creates, edits, moves and deletes. Project-level
 * checks go through Project::allows(); per-task actions go through TaskPolicy.
 */
class TaskController extends Controller
{
    public function index(Request $request, Project $project)
    {
        $this->authorizeProject($project, ProjectPermission::TasksView);

        $showArchived = $request->boolean('show_archived');

        $tasks = $project->tasks()
            ->when(! $showArchived, fn ($q) => $q->where('is_archived', false))
            ->with(['assignee', 'creator', 'tags', 'column', 'timeEntries.user'])
            ->withSum('timeEntries as actual_minutes', 'minutes')
            ->orderBy('position')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Task $task) => $this->present($task));

        // active recurring parents (archived included); each carries a live child count
        $recurringTasks = $project->tasks()
            ->where('is_recurring', true)
            ->with(['assignee', 'creator', 'tags', 'column'])
            ->withCount('recurringChildren')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Task $task) => [
                ...$this->present($task),
                'recurring_children_count' => (int) $task->recurring_children_count,
            ]);

        $canManage = $project->allows($request->user(), ProjectPermission::TasksManage);

        return Inertia::render('dashboard/projects/tasks/index', [
            'project' => ['uuid' => $project->uuid, 'name' => $project->name],
            // 'tasks'        => Inertia::defer(fn() => $tasks ),
            'tasks' => $tasks,
            'recurringTasks' => $recurringTasks,
            'columns' => $project->taskColumns->map->present(),
            'priorities' => TaskPriority::values(),
            'assignableUsers' => $this->assignableUsers($project),
            'tags' => Tag::orderBy('name')->get(['id', 'name', 'color']),
            'showArchived' => $showArchived,
            'canManage' => $canManage,
            // who "notify client" emails: project members outside the team
            'clients' => $canManage
                ? $project->clientsOutside(ProjectPermission::TasksManage)->map(fn (User $client) => ['id' => $client->id, 'name' => $client->name])
                : [],
            'canEditColumns' => $request->user()->can('update', $project),
        ]);
    }

    /**
     * List the occurrences spawned by a recurring parent task, for the detail view.
     */
    public function recurringChildren(Project $project, Task $task)
    {
        $this->authorize('view', $task);

        $children = $task->recurringChildren()
            ->with(['assignee', 'tags', 'column'])
            ->withSum('timeEntries as actual_minutes', 'minutes')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Task $child) => $this->present($child));

        return response()->json(['children' => $children]);
    }

    /**
     * Turn off recurrence for a task without deleting it. The model's saving hook
     * clears the schedule fields; spawned occurrences are left untouched.
     */
    public function disableRecurrence(Project $project, Task $task)
    {
        $this->authorize('update', $task);

        $task->update(['is_recurring' => false]);

        return back()->with('success', 'task.recurrence_disabled');
    }

    public function store(Request $request, Project $project)
    {
        $this->authorizeProject($project);

        $validated = $this->validateData($request, $project);
        $tagIds = $validated['tag_ids'] ?? [];
        unset($validated['tag_ids']);
        $validated['column_id'] = $this->resolveColumn($project, $validated)?->id;

        // new cards land at the top of their column; push the rest down
        $project->tasks()
            ->where('column_id', $validated['column_id'])
            ->increment('position');

        $task = $project->tasks()->create([
            ...$validated,
            'position' => 0,
            'created_by' => $request->user()->id,
        ]);
        $task->tags()->sync($tagIds);

        return back()->with('success', 'task.created');
    }

    public function show(Project $project, Task $task)
    {
        $this->authorize('view', $task);

        $task->load('assignee', 'creator', 'tags', 'column', 'timeEntries.user')
            ->loadSum('timeEntries as actual_minutes', 'minutes');

        return Inertia::render('dashboard/projects/tasks/show', [
            'project' => ['uuid' => $project->uuid, 'name' => $project->name],
            'task' => $this->present($task),
        ]);
    }

    public function update(Request $request, Project $project, Task $task)
    {
        $this->authorize('update', $task);

        $validated = $this->validateData($request, $project);
        $tagIds = $validated['tag_ids'] ?? [];
        unset($validated['tag_ids']);

        // anyone can set the estimate on create, but only admin.projects can change it after
        if (! $request->user()->allows(Permission::AdminProjects)) {
            unset($validated['estimated_hours']);
        }

        $task->update($validated);
        $task->tags()->sync($tagIds);

        return back()->with('success', 'task.updated');
    }

    public function destroy(Request $request, Project $project, Task $task)
    {
        $this->authorize('delete', $task);

        // for a recurring parent, optionally remove every occurrence it spawned
        if ($request->boolean('with_children')) {
            $task->recurringChildren()->each(fn (Task $child) => $child->delete());
        }

        $task->delete();

        return back()->with('success', 'task.deleted');
    }

    /**
     * Delete several tasks at once. A recurring parent takes its spawned
     * occurrences with it, mirroring single-task delete.
     */
    public function bulkDestroy(Request $request, Project $project)
    {
        $this->authorizeProject($project);

        $tasks = $this->resolveBulkTasks($request, $project);

        $tasks->each(function (Task $task) {
            $task->recurringChildren()->each(fn (Task $child) => $child->delete());
            $task->delete();
        });

        return back()->with('success', 'task.deleted');
    }

    /**
     * Archive several tasks at once instead of deleting them.
     */
    public function bulkArchive(Request $request, Project $project)
    {
        $this->authorizeProject($project);

        $this->resolveBulkTasks($request, $project)
            ->each(fn (Task $task) => $task->update(['is_archived' => true]));

        return back()->with('success', 'task.archived');
    }

    /**
     * Validate a list of task uuids scoped to the project and return the matching
     * tasks. Shared by the bulk delete/archive actions.
     */
    private function resolveBulkTasks(Request $request, Project $project)
    {
        $validated = $request->validate([
            'task_ids' => ['required', 'array', 'min:1'],
            'task_ids.*' => ['string', Rule::exists('tasks', 'uuid')->where('project_id', $project->id)],
        ]);

        return $project->tasks()->whereIn('uuid', $validated['task_ids'])->get();
    }

    /**
     * Persist a kanban column's order after a drag. Receives the target column
     * (or a status, for older clients) and the ordered task uuids; sets each
     * task's column, status and position.
     */
    /**
     * Email the project's clients that some work is ready for them to check.
     */
    public function notifyClients(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeProject($project);

        $data = $request->validate(['message' => ['required', 'string', 'max:2000']]);

        $clients = $project->clientsOutside(ProjectPermission::TasksManage);
        if ($clients->isEmpty()) {
            return back()->with('error', 'tasks.client_none');
        }

        foreach ($clients as $client) {
            Mail::to($client->email)->queue(new NoticeEmail('Novedades del proyecto', $project->name, $request->user()->name, $data['message']));
        }

        return back()->with('success', 'tasks.client_notified');
    }

    public function reorder(Request $request, Project $project)
    {
        $this->authorizeProject($project);

        $validated = $request->validate([
            'column_id' => ['nullable', 'integer', Rule::exists('task_columns', 'id')->where('project_id', $project->id)],
            'status' => ['required_without:column_id', Rule::in(TaskStatus::values())],
            'task_ids' => ['required', 'array'],
            'task_ids.*' => ['string', Rule::exists('tasks', 'uuid')->where('project_id', $project->id)],
        ]);

        $column = $this->resolveColumn($project, $validated);
        abort_unless($column, 422, 'The board has no columns.');

        // mass update bypasses model events, so stamp completed_at here, and only
        // for tasks that change status: a reorder inside Done keeps the date
        $project->tasks()
            ->whereIn('uuid', $validated['task_ids'])
            ->where('status', '!=', $column->status->value)
            ->update(['completed_at' => $column->status === TaskStatus::Done ? now() : null]);

        foreach ($validated['task_ids'] as $position => $uuid) {
            $project->tasks()->where('uuid', $uuid)->update([
                'column_id' => $column->id,
                'status' => $column->status->value,
                'position' => $position,
            ]);
        }

        return back()->with('success', 'task.reordered');
    }

    /**
     * Log a chunk of worked time (in minutes) against a task. Worked time is recorded
     * per day so a task's real time stays accurate across month boundaries; the task's
     * actual_minutes is the aggregate of these entries.
     */
    public function storeTime(Request $request, Project $project, Task $task)
    {
        $this->authorize('update', $task);

        $validated = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'spent_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $task->timeEntries()->create([
            ...$validated,
            'user_id' => $request->user()->id,
        ]);

        return back()->with('success', 'time.logged');
    }

    public function destroyTime(Request $request, Project $project, Task $task, TimeEntry $timeEntry)
    {
        $this->authorize('update', $task);

        // only the author or admin.timesheets may remove a logged entry
        abort_unless(
            $timeEntry->user_id === $request->user()->id || $request->user()->allows(Permission::AdminTimesheets),
            403,
        );

        $timeEntry->delete();

        return back()->with('success', 'time.deleted');
    }

    // ------------------------------------------------------------------------------

    // the column a request points at: column_id when given, else the first
    // column of the given status
    private function resolveColumn(Project $project, array $validated): ?TaskColumn
    {
        if (! empty($validated['column_id'])) {
            return $project->taskColumns()->find($validated['column_id']);
        }

        return TaskColumn::firstFor($project->id, TaskStatus::from($validated['status'] ?? TaskStatus::Todo->value));
    }

    private function authorizeProject(Project $project, ProjectPermission $permission = ProjectPermission::TasksManage): void
    {
        abort_unless($project->allows(request()->user(), $permission), 403);
    }

    private function assignableUsers(Project $project): array
    {
        return $project->users()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'member']))
            ->orderBy('name')
            ->get()
            ->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar' => $user->avatar,
                'role' => $user->getRoleNames()->first(),
            ])
            ->all();
    }

    private function validateData(Request $request, Project $project): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:50000'],
            // the column decides the status; status alone still works for older clients
            'column_id' => ['nullable', 'integer', Rule::exists('task_columns', 'id')->where('project_id', $project->id)],
            'status' => ['required_without:column_id', Rule::in(TaskStatus::values())],
            'priority' => ['required', Rule::in(TaskPriority::values())],
            'estimated_hours' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'planned_starts_at' => ['nullable', 'date', 'required_with:planned_ends_at'],
            'planned_ends_at' => ['nullable', 'date', 'after_or_equal:planned_starts_at'],
            'is_all_day' => ['boolean'],
            'is_archived' => ['boolean'],
            'is_recurring' => ['boolean'],
            'recurrence_mode' => ['exclude_unless:is_recurring,true', 'required', Rule::in(['interval', 'monthly_day'])],
            'recurrence_interval' => ['exclude_unless:recurrence_mode,interval', 'required', 'integer', 'min:1', 'max:365'],
            'recurrence_unit' => ['exclude_unless:recurrence_mode,interval', 'required', Rule::in(['days', 'weeks', 'months'])],
            'recurrence_day_of_month' => ['exclude_unless:recurrence_mode,monthly_day', 'required', 'integer', 'between:1,31'],
            'recurrence_limit' => ['exclude_unless:is_recurring,true', 'nullable', 'integer', 'min:1', 'max:1000'],
            'assigned_to' => [
                'nullable',
                Rule::exists('project_user', 'user_id')->where('project_id', $project->id),
            ],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
        ]);

        if (array_key_exists('description', $validated)) {
            $validated['description'] = RichText::sanitize($validated['description']);
        }

        return $validated;
    }

    private function present(Task $task): array
    {
        return [
            'id' => $task->id,
            'uuid' => $task->uuid,
            'ref' => $task->ref,
            'title' => $task->title,
            'description' => $task->description,
            'status' => $task->status->value,
            'column_id' => $task->column_id,
            'column_name' => $task->column?->name,
            'priority' => $task->priority->value,
            'position' => $task->position,
            'estimated_hours' => $task->estimated_hours,
            'planned_starts_at' => $task->planned_starts_at,
            'planned_ends_at' => $task->planned_ends_at,
            'is_all_day' => $task->is_all_day,
            'is_archived' => $task->is_archived,
            'is_recurring' => $task->is_recurring,
            'recurrence_mode' => $task->recurrence_mode,
            'recurrence_interval' => $task->recurrence_interval,
            'recurrence_unit' => $task->recurrence_unit,
            'recurrence_day_of_month' => $task->recurrence_day_of_month,
            'recurrence_limit' => $task->recurrence_limit,
            'recurrence_count' => $task->recurrence_count,
            'recurrence_next_at' => $task->recurrence_next_at,
            'completed_at' => $task->completed_at,
            'updated_at' => $task->updated_at,
            'actual_minutes' => (int) ($task->actual_minutes ?? 0),
            'assignee' => $task->assignee ? [
                'id' => $task->assignee->id,
                'name' => $task->assignee->name,
                'avatar' => $task->assignee->avatar,
            ] : null,
            'creator' => $task->creator ? [
                'id' => $task->creator->id,
                'name' => $task->creator->name,
                'avatar' => $task->creator->avatar,
            ] : null,
            'tags' => $task->tags->map(fn (Tag $tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
                'color' => $tag->color,
            ]),
            'time_entries' => $task->relationLoaded('timeEntries')
                ? $task->timeEntries
                    ->sortByDesc('spent_on')
                    ->values()
                    ->map(fn (TimeEntry $entry) => [
                        'uuid' => $entry->uuid,
                        'minutes' => $entry->minutes,
                        'spent_on' => $entry->spent_on->toDateString(),
                        'note' => $entry->note,
                        'user' => $entry->user ? [
                            'id' => $entry->user->id,
                            'name' => $entry->user->name,
                            'avatar' => $entry->user->avatar,
                        ] : null,
                    ])
                : [],
            'created_at' => $task->created_at,
        ];
    }
}
