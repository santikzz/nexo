<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskColumn;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create();
    $this->member->assignRole('member');

    $this->project = Project::factory()->create();
    $this->project->users()->sync([$this->member->id]);
});

function boardColumn(Project $project, string $status): TaskColumn
{
    return $project->taskColumns()->where('status', $status)->firstOrFail();
}

// ---------------------------------------------------------------------------
// defaults and task sync
// ---------------------------------------------------------------------------

test('a new project starts with one unnamed column per status, in order', function () {
    expect($this->project->taskColumns->map(fn (TaskColumn $c) => [$c->name, $c->status->value])->all())->toBe([
        [null, 'backlog'],
        [null, 'todo'],
        [null, 'in_progress'],
        [null, 'testing'],
        [null, 'done'],
    ]);
});

test('a task saved with only a status joins the first column of that status', function () {
    $task = Task::factory()->create(['project_id' => $this->project->id, 'status' => 'in_progress']);

    expect($task->column_id)->toBe(boardColumn($this->project, 'in_progress')->id);
});

test('a task moved to a column takes its status, and a done column completes it', function () {
    $task = Task::factory()->create(['project_id' => $this->project->id, 'status' => 'todo']);

    $task->update(['column_id' => boardColumn($this->project, 'done')->id]);

    expect($task->fresh()->status->value)->toBe('done')
        ->and($task->fresh()->completed_at)->not->toBeNull();
});

test('a status with no column of its own falls back to the first column', function () {
    boardColumn($this->project, 'testing')->delete();

    $task = Task::factory()->create(['project_id' => $this->project->id, 'status' => 'testing']);

    expect($task->column_id)->toBe(boardColumn($this->project, 'backlog')->id)
        ->and($task->status->value)->toBe('backlog');
});

test('the board gets the project columns and each task its column', function () {
    Task::factory()->create(['project_id' => $this->project->id, 'status' => 'todo']);

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->project->uuid}/tasks")
        ->assertInertia(fn (Assert $page) => $page
            ->has('columns', 5)
            ->where('columns.1.status', 'todo')
            ->where('tasks.0.column_id', boardColumn($this->project, 'todo')->id)
            ->where('canEditColumns', false));
});

test('creating a task in a column puts it at the top of that column', function () {
    $doing = boardColumn($this->project, 'in_progress');
    $old = Task::factory()->create(['project_id' => $this->project->id, 'column_id' => $doing->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/tasks", [
            'title' => 'New card',
            'column_id' => $doing->id,
            'priority' => 'medium',
        ])
        ->assertSessionHasNoErrors();

    $task = Task::where('title', 'New card')->first();
    expect($task->column_id)->toBe($doing->id)
        ->and($task->status->value)->toBe('in_progress')
        ->and($task->position)->toBe(0)
        ->and($old->fresh()->position)->toBeGreaterThan($task->position);
});

test('a task cannot be put in a column of another project', function () {
    $foreign = boardColumn(Project::factory()->create(), 'todo');

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/tasks", [
            'title' => 'Sneaky',
            'column_id' => $foreign->id,
            'priority' => 'medium',
        ])
        ->assertSessionHasErrors('column_id');
});

test('dragging into a column sets its status; reordering inside done keeps the completion date', function () {
    $done = boardColumn($this->project, 'done');
    $finished = Task::factory()->create(['project_id' => $this->project->id, 'column_id' => $done->id]);
    $finished->forceFill(['completed_at' => now()->subWeek()])->save();
    $moving = Task::factory()->create(['project_id' => $this->project->id, 'status' => 'todo']);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/tasks/reorder", [
            'column_id' => $done->id,
            'task_ids' => [$moving->uuid, $finished->uuid],
        ])
        ->assertRedirect();

    expect($moving->fresh()->column_id)->toBe($done->id)
        ->and($moving->fresh()->status->value)->toBe('done')
        ->and($moving->fresh()->completed_at)->not->toBeNull()
        ->and($moving->fresh()->position)->toBe(0)
        ->and($finished->fresh()->position)->toBe(1)
        ->and($finished->fresh()->completed_at->isSameDay(now()->subWeek()))->toBeTrue();
});

// ---------------------------------------------------------------------------
// editing columns
// ---------------------------------------------------------------------------

test('only whoever edits the project can change its columns', function () {
    $todo = boardColumn($this->project, 'todo');
    $base = "/dashboard/projects/{$this->project->uuid}/columns";

    $this->actingAs($this->member)->post($base, ['name' => 'Review', 'status' => 'testing'])->assertForbidden();
    $this->actingAs($this->member)->put("{$base}/{$todo->id}", ['name' => 'Ready', 'status' => 'todo'])->assertForbidden();
    $this->actingAs($this->member)->post("{$base}/reorder", ['column_ids' => [$todo->id]])->assertForbidden();
    $this->actingAs($this->member)->delete("{$base}/{$todo->id}")->assertForbidden();

    expect($this->project->taskColumns()->count())->toBe(5);
});

test('an admin adds a column at the end of the board', function () {
    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->project->uuid}/columns", ['name' => 'Code review', 'status' => 'testing'])
        ->assertSessionHasNoErrors();

    $last = $this->project->taskColumns()->get()->last();
    expect($last->name)->toBe('Code review')
        ->and($last->status->value)->toBe('testing');
});

test('a new column needs a name and a known status', function () {
    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->project->uuid}/columns", ['name' => '', 'status' => 'shipped'])
        ->assertSessionHasErrors(['name', 'status']);
});

test('renaming a column, and an empty name brings back the status label', function () {
    $todo = boardColumn($this->project, 'todo');
    $url = "/dashboard/projects/{$this->project->uuid}/columns/{$todo->id}";

    $this->actingAs($this->admin)->put($url, ['name' => 'Ready', 'status' => 'todo'])->assertSessionHasNoErrors();
    expect($todo->fresh()->name)->toBe('Ready');

    $this->actingAs($this->admin)->put($url, ['name' => '', 'status' => 'todo'])->assertSessionHasNoErrors();
    expect($todo->fresh()->name)->toBeNull();
});

test('changing what a column counts as moves the status of its tasks', function () {
    $todo = boardColumn($this->project, 'todo');
    $task = Task::factory()->create(['project_id' => $this->project->id, 'column_id' => $todo->id]);

    $this->actingAs($this->admin)
        ->put("/dashboard/projects/{$this->project->uuid}/columns/{$todo->id}", ['name' => 'Shipped', 'status' => 'done'])
        ->assertSessionHasNoErrors();

    expect($task->fresh()->status->value)->toBe('done')
        ->and($task->fresh()->completed_at)->not->toBeNull()
        ->and($task->fresh()->column_id)->toBe($todo->id);
});

test('columns are reordered', function () {
    $ids = $this->project->taskColumns()->pluck('id')->reverse()->values()->all();

    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->project->uuid}/columns/reorder", ['column_ids' => $ids])
        ->assertRedirect();

    expect($this->project->taskColumns()->pluck('id')->all())->toBe($ids);
});

test('deleting a column with tasks needs a target, and its tasks move there', function () {
    $todo = boardColumn($this->project, 'todo');
    $doing = boardColumn($this->project, 'in_progress');
    $there = Task::factory()->create(['project_id' => $this->project->id, 'column_id' => $doing->id]);
    $moving = Task::factory()->create(['project_id' => $this->project->id, 'column_id' => $todo->id]);
    $url = "/dashboard/projects/{$this->project->uuid}/columns/{$todo->id}";

    $this->actingAs($this->admin)->delete($url)->assertSessionHasErrors('move_to');
    $this->actingAs($this->admin)->delete($url, ['move_to' => $todo->id])->assertSessionHasErrors('move_to');

    $this->actingAs($this->admin)->delete($url, ['move_to' => $doing->id])->assertSessionHasNoErrors();

    expect(TaskColumn::find($todo->id))->toBeNull()
        ->and($moving->fresh()->column_id)->toBe($doing->id)
        ->and($moving->fresh()->status->value)->toBe('in_progress')
        ->and($moving->fresh()->position)->toBeGreaterThan($there->fresh()->position);
});

test('an empty column is deleted without a target, but never the last one', function () {
    $columns = $this->project->taskColumns()->get();

    foreach ($columns->slice(1) as $column) {
        $this->actingAs($this->admin)
            ->delete("/dashboard/projects/{$this->project->uuid}/columns/{$column->id}")
            ->assertSessionHasNoErrors();
    }

    $this->actingAs($this->admin)
        ->delete("/dashboard/projects/{$this->project->uuid}/columns/{$columns->first()->id}")
        ->assertStatus(422);

    expect($this->project->taskColumns()->count())->toBe(1);
});

test('a column of another project is out of reach', function () {
    $foreign = boardColumn(Project::factory()->create(), 'todo');

    $this->actingAs($this->admin)
        ->put("/dashboard/projects/{$this->project->uuid}/columns/{$foreign->id}", ['name' => 'Hijack', 'status' => 'todo'])
        ->assertNotFound();

    expect($foreign->fresh()->name)->toBeNull();
});

test('the settings page lists the columns with their task counts', function () {
    Task::factory()->count(2)->create(['project_id' => $this->project->id, 'status' => 'todo']);

    $this->actingAs($this->admin)
        ->get("/dashboard/projects/{$this->project->uuid}/edit")
        ->assertInertia(fn (Assert $page) => $page
            ->has('columns', 5)
            ->where('columns.1.tasks_count', 2)
            ->has('taskStatuses', 5));
});
