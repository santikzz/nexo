<?php

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskNotification;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);

    $this->actor = User::factory()->create();
    $this->actor->assignRole('member');

    $this->other = User::factory()->create();
    $this->other->assignRole('member');

    $this->project = Project::factory()->create();
    $this->project->users()->sync([$this->actor->id, $this->other->id]);
});

// ---------------------------------------------------------------------------
// assigned
// ---------------------------------------------------------------------------

test('assigning a task notifies the assignee', function () {
    Notification::fake();

    $this->actingAs($this->actor);

    Task::factory()->create([
        'project_id' => $this->project->id,
        'assigned_to' => $this->other->id,
        'created_by' => $this->actor->id,
    ]);

    Notification::assertSentTo($this->other, TaskNotification::class, fn ($n) => $n->toArray($this->other)['event'] === 'assigned');
});

test('self-assigning a task notifies nobody', function () {
    Notification::fake();

    $this->actingAs($this->actor);

    Task::factory()->create([
        'project_id' => $this->project->id,
        'assigned_to' => $this->actor->id,
        'created_by' => $this->actor->id,
    ]);

    Notification::assertNothingSent();
});

test('creating a task for yourself from the form notifies nobody', function () {
    Notification::fake();

    // the task form posts the assignee id as a string
    $this->actingAs($this->actor)
        ->post("/dashboard/projects/{$this->project->uuid}/tasks", [
            'title' => 'My own task',
            'status' => 'todo',
            'priority' => 'medium',
            'assigned_to' => (string) $this->actor->id,
        ])
        ->assertRedirect();

    Notification::assertNothingSent();
});

test('reassigning an existing task notifies the new assignee', function () {
    Notification::fake();

    $this->actingAs($this->actor);

    $task = Task::factory()->create([
        'project_id' => $this->project->id,
        'assigned_to' => null,
        'created_by' => $this->actor->id,
    ]);

    $task->update(['assigned_to' => $this->other->id]);

    Notification::assertSentTo($this->other, TaskNotification::class);
});

// ---------------------------------------------------------------------------
// completed
// ---------------------------------------------------------------------------

test('completing a task notifies its creator', function () {
    Notification::fake();

    $this->actingAs($this->actor);

    $task = Task::factory()->create([
        'project_id' => $this->project->id,
        'created_by' => $this->other->id,
    ]);

    $task->update(['status' => TaskStatus::Done->value]);

    Notification::assertSentTo($this->other, TaskNotification::class, fn ($n) => $n->toArray($this->other)['event'] === 'completed');
});

test('completing your own task notifies nobody', function () {
    Notification::fake();

    $this->actingAs($this->actor);

    $task = Task::factory()->create([
        'project_id' => $this->project->id,
        'created_by' => $this->actor->id,
    ]);

    $task->update(['status' => TaskStatus::Done->value]);

    Notification::assertNothingSent();
});

// ---------------------------------------------------------------------------
// payload
// ---------------------------------------------------------------------------

test('the payload carries the event, task and actor', function () {
    $task = Task::factory()->create([
        'project_id' => $this->project->id,
        'title' => 'Ship the thing',
        'created_by' => $this->other->id,
    ]);

    $data = (new TaskNotification($task, 'completed', $this->actor))->toArray($this->other);

    expect($data['component'])->toBe('task-notification')
        ->and($data['event'])->toBe('completed')
        ->and($data['title'])->toBe('Ship the thing')
        ->and($data['project'])->toBe($this->project->name)
        ->and($data['actor'])->toBe($this->actor->name);
});
