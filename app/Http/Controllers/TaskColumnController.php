<?php

namespace App\Http\Controllers;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\TaskColumn;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The board columns of a project. Whoever may edit the project shapes its
 * board: add, rename, retype, reorder and delete columns. A column's status
 * is copied onto its tasks, so changing it (or deleting the column) moves
 * the tasks' status along.
 */
class TaskColumnController extends Controller
{
    private const MAX_COLUMNS = 12;

    public function store(Request $request, Project $project)
    {
        $this->authorize('update', $project);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'status' => ['required', Rule::in(TaskStatus::values())],
        ]);

        abort_if($project->taskColumns()->count() >= self::MAX_COLUMNS, 422, 'Too many columns.');

        $project->taskColumns()->create([
            ...$validated,
            'position' => (int) $project->taskColumns()->max('position') + 1,
        ]);

        return back()->with('success', 'column.created');
    }

    public function update(Request $request, Project $project, TaskColumn $column)
    {
        $this->authorize('update', $project);
        abort_unless($column->project_id === $project->id, 404);

        $validated = $request->validate([
            // empty brings back the translated status label
            'name' => ['nullable', 'string', 'max:40'],
            'status' => ['required', Rule::in(TaskStatus::values())],
        ]);

        $column->update(['name' => $validated['name'] ?: null, 'status' => $validated['status']]);
        $this->moveTasks($column, $column);

        return back()->with('success', 'column.updated');
    }

    public function reorder(Request $request, Project $project)
    {
        $this->authorize('update', $project);

        $validated = $request->validate([
            'column_ids' => ['required', 'array'],
            'column_ids.*' => ['integer', Rule::exists('task_columns', 'id')->where('project_id', $project->id)],
        ]);

        foreach (array_values(array_unique($validated['column_ids'])) as $position => $id) {
            $project->taskColumns()->whereKey($id)->update(['position' => $position]);
        }

        return back();
    }

    // the tasks of a deleted column go to the column the admin picks
    public function destroy(Request $request, Project $project, TaskColumn $column)
    {
        $this->authorize('update', $project);
        abort_unless($column->project_id === $project->id, 404);
        abort_if($project->taskColumns()->count() <= 1, 422, 'A board needs at least one column.');

        $hasTasks = $column->tasks()->exists();

        $validated = $request->validate([
            'move_to' => [
                Rule::requiredIf($hasTasks),
                'nullable',
                'integer',
                Rule::notIn([$column->id]),
                Rule::exists('task_columns', 'id')->where('project_id', $project->id),
            ],
        ]);

        if ($hasTasks) {
            $this->moveTasks($column, TaskColumn::query()->findOrFail($validated['move_to']));
        }

        $column->delete();

        return back()->with('success', 'column.deleted');
    }

    // put every task of $from into $to with $to's status. a mass update skips
    // the model events, so completed_at is stamped here for tasks that change status.
    private function moveTasks(TaskColumn $from, TaskColumn $to): void
    {
        $done = $to->status === TaskStatus::Done;

        $from->tasks()
            ->where('status', '!=', $to->status->value)
            ->update(['completed_at' => $done ? now() : null]);

        // moved cards go below the cards already in the target column
        $offset = $from->is($to) ? 0 : (int) $to->tasks()->max('position') + 1;

        $from->tasks()->increment('position', $offset, [
            'column_id' => $to->id,
            'status' => $to->status->value,
        ]);
    }
}
