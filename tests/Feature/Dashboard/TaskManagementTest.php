<?php

use App\Enums\TaskStatus;
use App\Jobs\ArchiveCompletedTasks;
use App\Jobs\CreateRecurringTasks;
use App\Mail\NoticeEmail;
use App\Models\Project;
use App\Models\Settings;
use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create();
    $this->member->assignRole('member');

    $this->guest = User::factory()->create();
    $this->guest->assignRole('guest');

    $this->projectA = Project::factory()->create(['name' => 'App Dev 1']);
    $this->projectB = Project::factory()->create(['name' => 'App Dev 2']);

    $this->projectA->users()->sync([$this->member->id, $this->guest->id]);
});

// ---------------------------------------------------------------------------
// access control
// ---------------------------------------------------------------------------

test('guests are redirected to login', function () {
    $this->get("/dashboard/projects/{$this->projectA->uuid}/tasks")->assertRedirect('/login');
});

test('members can view tasks of an assigned project', function () {
    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->projectA->uuid}/tasks")
        ->assertOk();
});

test('members cannot view tasks of an unassigned project', function () {
    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->projectB->uuid}/tasks")
        ->assertForbidden();
});

test('guest users cannot view tasks at all', function () {
    $this->actingAs($this->guest)
        ->get("/dashboard/projects/{$this->projectA->uuid}/tasks")
        ->assertForbidden();
});

test('admins can view tasks of any project', function () {
    $this->actingAs($this->admin)
        ->get("/dashboard/projects/{$this->projectB->uuid}/tasks")
        ->assertOk();
});

// ---------------------------------------------------------------------------
// create
// ---------------------------------------------------------------------------

test('assigned members can create a task', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks", [
            'title' => 'First task',
            'status' => 'todo',
            'priority' => 'high',
            'assigned_to' => $this->member->id,
        ])
        ->assertRedirect();

    $task = Task::where('title', 'First task')->first();
    expect($task)->not->toBeNull();
    expect($task->project_id)->toBe($this->projectA->id);
    expect($task->created_by)->toBe($this->member->id);
});

test('a task description is sanitized on create and on update', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks", [
            'title' => 'Payload',
            'description' => '<p>Hi</p><img src=x onerror="alert(1)">',
            'status' => 'todo',
            'priority' => 'medium',
        ])
        ->assertRedirect();

    $task = Task::where('title', 'Payload')->sole();
    expect($task->description)->toContain('Hi')->not->toContain('onerror');

    $this->actingAs($this->member)
        ->put("/dashboard/projects/{$this->projectA->uuid}/tasks/{$task->uuid}", [
            'title' => 'Payload',
            'description' => '<a href="javascript:alert(1)">x</a>',
            'status' => 'todo',
            'priority' => 'medium',
        ])
        ->assertRedirect();

    expect($task->fresh()->description)->not->toContain('javascript:');
});

test('a new task lands at the top of its column and pushes the rest down', function () {
    $existing = Task::factory()->create([
        'project_id' => $this->projectA->id,
        'status' => 'todo',
        'position' => 0,
    ]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks", [
            'title' => 'Newest',
            'status' => 'todo',
            'priority' => 'medium',
            'assigned_to' => $this->member->id,
        ])
        ->assertRedirect();

    expect(Task::where('title', 'Newest')->first()->position)->toBe(0);
    expect($existing->fresh()->position)->toBe(1);
});

test('members cannot create tasks in an unassigned project', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectB->uuid}/tasks", [
            'title' => 'Nope',
            'status' => 'todo',
            'priority' => 'low',
        ])
        ->assertForbidden();
});

test('store validates fields and enum values', function () {
    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks", [
            'title' => '',
            'status' => 'unknown',
            'priority' => 'critical',
        ])
        ->assertSessionHasErrors(['title', 'status', 'priority']);
});

test('assignee must belong to the project', function () {
    $outsider = User::factory()->create();
    $outsider->assignRole('member');

    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks", [
            'title' => 'Bad assignee',
            'status' => 'todo',
            'priority' => 'low',
            'assigned_to' => $outsider->id,
        ])
        ->assertSessionHasErrors('assigned_to');
});

test('a task receives a 6-digit ref on creation', function () {
    $task = Task::factory()->create(['project_id' => $this->projectA->id]);

    expect($task->ref)->toMatch('/^\d{6}$/');
    expect((int) $task->ref)->toBeGreaterThanOrEqual(100000);
});

test('admins can create a task with hours and tags', function () {
    $tag = Tag::factory()->create();

    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks", [
            'title' => 'Billable work',
            'status' => 'todo',
            'priority' => 'medium',
            'estimated_hours' => 5,
            'tag_ids' => [$tag->id],
        ])
        ->assertRedirect();

    $task = Task::where('title', 'Billable work')->first();
    expect((float) $task->estimated_hours)->toBe(5.0);
    expect($task->tags)->toHaveCount(1);
});

test('a task can be created with a planned date range', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks", [
            'title' => 'Scheduled work',
            'status' => 'todo',
            'priority' => 'medium',
            'planned_starts_at' => '2026-08-03 10:00:00',
            'planned_ends_at' => '2026-08-03 12:00:00',
            'is_all_day' => false,
        ])
        ->assertRedirect();

    $task = Task::where('title', 'Scheduled work')->first();
    expect($task->planned_starts_at->toDateTimeString())->toBe('2026-08-03 10:00:00');
    expect($task->planned_ends_at->toDateTimeString())->toBe('2026-08-03 12:00:00');
});

test('a task can be created without any planned date', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks", [
            'title' => 'Unscheduled work',
            'status' => 'todo',
            'priority' => 'medium',
        ])
        ->assertRedirect();

    $task = Task::where('title', 'Unscheduled work')->first();
    expect($task->planned_starts_at)->toBeNull();
    expect($task->planned_ends_at)->toBeNull();
});

test('planned end date cannot be before the planned start date', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks", [
            'title' => 'Bad range',
            'status' => 'todo',
            'priority' => 'medium',
            'planned_starts_at' => '2026-08-03 12:00:00',
            'planned_ends_at' => '2026-08-03 10:00:00',
        ])
        ->assertSessionHasErrors('planned_ends_at');
});

test('planned end date requires a planned start date', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks", [
            'title' => 'End without start',
            'status' => 'todo',
            'priority' => 'medium',
            'planned_ends_at' => '2026-08-03 10:00:00',
        ])
        ->assertSessionHasErrors('planned_starts_at');
});

test('members can set the estimated time on create', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks", [
            'title' => 'Estimate on create',
            'status' => 'todo',
            'priority' => 'low',
            'estimated_hours' => 8,
        ])
        ->assertRedirect();

    $task = Task::where('title', 'Estimate on create')->first();
    expect((float) $task->estimated_hours)->toBe(8.0);
});

test('members cannot change the estimated time on update', function () {
    $task = Task::factory()->create(['project_id' => $this->projectA->id, 'estimated_hours' => 4]);

    $this->actingAs($this->member)
        ->put("/dashboard/projects/{$this->projectA->uuid}/tasks/{$task->uuid}", [
            'title' => $task->title,
            'status' => $task->status->value,
            'priority' => $task->priority->value,
            'estimated_hours' => 99,
        ])
        ->assertRedirect();

    expect((float) $task->fresh()->estimated_hours)->toBe(4.0);
});

test('admins can change the estimated time on update', function () {
    $task = Task::factory()->create(['project_id' => $this->projectA->id, 'estimated_hours' => 4]);

    $this->actingAs($this->admin)
        ->put("/dashboard/projects/{$this->projectA->uuid}/tasks/{$task->uuid}", [
            'title' => $task->title,
            'status' => $task->status->value,
            'priority' => $task->priority->value,
            'estimated_hours' => 12,
        ])
        ->assertRedirect();

    expect((float) $task->fresh()->estimated_hours)->toBe(12.0);
});

// ---------------------------------------------------------------------------
// delete
// ---------------------------------------------------------------------------

test('admins can delete a task', function () {
    $task = Task::factory()->create(['project_id' => $this->projectA->id]);

    $this->actingAs($this->admin)
        ->delete("/dashboard/projects/{$this->projectA->uuid}/tasks/{$task->uuid}")
        ->assertRedirect();

    expect(Task::find($task->id))->toBeNull();
});

test('members of another project cannot delete a task', function () {
    $task = Task::factory()->create(['project_id' => $this->projectB->id]);

    $this->actingAs($this->member)
        ->delete("/dashboard/projects/{$this->projectB->uuid}/tasks/{$task->uuid}")
        ->assertForbidden();

    expect(Task::find($task->id))->not->toBeNull();
});

// ---------------------------------------------------------------------------
// reorder (kanban drag & drop)
// ---------------------------------------------------------------------------

test('reordering sets status and position from the given order', function () {
    $a = Task::factory()->create(['project_id' => $this->projectA->id, 'status' => 'todo']);
    $b = Task::factory()->create(['project_id' => $this->projectA->id, 'status' => 'todo']);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks/reorder", [
            'status' => 'in_progress',
            'task_ids' => [$b->uuid, $a->uuid],
        ])
        ->assertRedirect();

    expect($b->fresh()->status->value)->toBe('in_progress');
    expect($b->fresh()->position)->toBe(0);
    expect($a->fresh()->status->value)->toBe('in_progress');
    expect($a->fresh()->position)->toBe(1);
});

test('reorder is forbidden on an unassigned project', function () {
    $task = Task::factory()->create(['project_id' => $this->projectB->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectB->uuid}/tasks/reorder", [
            'status' => 'done',
            'task_ids' => [$task->uuid],
        ])
        ->assertForbidden();
});

test('reorder rejects tasks from another project', function () {
    $foreign = Task::factory()->create(['project_id' => $this->projectB->id]);

    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks/reorder", [
            'status' => 'todo',
            'task_ids' => [$foreign->uuid],
        ])
        ->assertSessionHasErrors('task_ids.0');
});

// ---------------------------------------------------------------------------
// archived visibility on the index
// ---------------------------------------------------------------------------

test('archived tasks are hidden by default and shown with show_archived', function () {
    Task::factory()->create(['project_id' => $this->projectA->id, 'title' => 'Active']);
    Task::factory()->create(['project_id' => $this->projectA->id, 'title' => 'Archived', 'is_archived' => true]);

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->projectA->uuid}/tasks")
        ->assertInertia(fn ($page) => $page->has('tasks', 1)->where('tasks.0.title', 'Active'));

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->projectA->uuid}/tasks?show_archived=1")
        ->assertInertia(fn ($page) => $page->has('tasks', 2));
});

// ---------------------------------------------------------------------------
// completed_at + archiving
// ---------------------------------------------------------------------------

test('completed_at is stamped when a task becomes done and cleared when it leaves', function () {
    $task = Task::factory()->create(['project_id' => $this->projectA->id, 'status' => 'todo']);
    expect($task->completed_at)->toBeNull();

    $task->update(['status' => TaskStatus::Done]);
    expect($task->fresh()->completed_at)->not->toBeNull();

    $task->update(['status' => TaskStatus::Todo]);
    expect($task->fresh()->completed_at)->toBeNull();
});

test('reorder into done stamps completed_at', function () {
    $task = Task::factory()->create(['project_id' => $this->projectA->id, 'status' => 'todo']);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks/reorder", [
            'status' => 'done',
            'task_ids' => [$task->uuid],
        ])
        ->assertRedirect();

    expect($task->fresh()->completed_at)->not->toBeNull();
});

test('the archive job archives done tasks completed past the threshold', function () {
    Settings::set('auto_archive_tasks_after', 30, 'integer');

    // saveQuietly bypasses the saving hook so the back-dated completed_at survives
    $old = Task::factory()->create(['project_id' => $this->projectA->id, 'status' => TaskStatus::Done]);
    $old->forceFill(['completed_at' => now()->subDays(31)])->saveQuietly();

    $recent = Task::factory()->create(['project_id' => $this->projectA->id, 'status' => TaskStatus::Done]);
    $recent->forceFill(['completed_at' => now()->subDays(10)])->saveQuietly();

    $open = Task::factory()->create(['project_id' => $this->projectA->id, 'status' => TaskStatus::Todo]);

    (new ArchiveCompletedTasks)->handle();

    expect($old->fresh()->is_archived)->toBeTrue();
    expect($recent->fresh()->is_archived)->toBeFalse();
    expect($open->fresh()->is_archived)->toBeFalse();
});

// ---------------------------------------------------------------------------
// recurring tasks
// ---------------------------------------------------------------------------

test('creating a recurring task computes the next spawn date', function () {
    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks", [
            'title' => 'Weekly report',
            'status' => 'todo',
            'priority' => 'medium',
            'is_recurring' => true,
            'recurrence_mode' => 'interval',
            'recurrence_interval' => 1,
            'recurrence_unit' => 'weeks',
        ])
        ->assertRedirect();

    $task = Task::where('title', 'Weekly report')->first();
    expect($task->is_recurring)->toBeTrue();
    expect($task->recurrence_next_at->toDateString())->toBe(now()->addWeek()->toDateString());
});

test('recurrence fields are required when recurring is enabled', function () {
    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks", [
            'title' => 'Broken recurrence',
            'status' => 'todo',
            'priority' => 'low',
            'is_recurring' => true,
            'recurrence_mode' => 'interval',
        ])
        ->assertSessionHasErrors(['recurrence_interval', 'recurrence_unit']);

    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks", [
            'title' => 'Broken monthly',
            'status' => 'todo',
            'priority' => 'low',
            'is_recurring' => true,
            'recurrence_mode' => 'monthly_day',
        ])
        ->assertSessionHasErrors(['recurrence_day_of_month']);
});

test('disabling recurrence clears the schedule fields', function () {
    $task = Task::factory()->create([
        'project_id' => $this->projectA->id,
        'is_recurring' => true,
        'recurrence_mode' => 'interval',
        'recurrence_interval' => 2,
        'recurrence_unit' => 'days',
    ]);
    expect($task->recurrence_next_at)->not->toBeNull();

    $task->update(['is_recurring' => false]);

    $task->refresh();
    expect($task->is_recurring)->toBeFalse();
    expect($task->recurrence_mode)->toBeNull();
    expect($task->recurrence_interval)->toBeNull();
    expect($task->recurrence_next_at)->toBeNull();
});

test('monthly day mode schedules the next occurrence of that day', function () {
    $task = Task::factory()->create([
        'project_id' => $this->projectA->id,
        'is_recurring' => true,
        'recurrence_mode' => 'monthly_day',
        'recurrence_day_of_month' => 1,
    ]);

    expect($task->recurrence_next_at->toDateString())
        ->toBe(now()->addMonthNoOverflow()->startOfMonth()->toDateString());
});

test('the recurring job spawns a fresh todo copy with tags', function () {
    $tag = Tag::factory()->create();

    $task = Task::factory()->create([
        'project_id' => $this->projectA->id,
        'status' => TaskStatus::Done,
        'priority' => 'high',
        'assigned_to' => $this->member->id,
        'is_recurring' => true,
        'recurrence_mode' => 'interval',
        'recurrence_interval' => 1,
        'recurrence_unit' => 'days',
    ]);
    $task->tags()->sync([$tag->id]);
    $task->forceFill(['recurrence_next_at' => now()->subHour()])->saveQuietly();

    (new CreateRecurringTasks)->handle();

    $copy = Task::where('recurring_parent_id', $task->id)->first();
    expect($copy)->not->toBeNull();
    expect($copy->status)->toBe(TaskStatus::Todo);
    expect($copy->priority->value)->toBe('high');
    expect($copy->assigned_to)->toBe($this->member->id);
    expect($copy->is_recurring)->toBeFalse();
    expect($copy->tags->pluck('id')->all())->toBe([$tag->id]);

    $task->refresh();
    expect($task->recurrence_count)->toBe(1);
    expect($task->recurrence_next_at->isFuture())->toBeTrue();
});

test('the recurring job shifts the planned date onto the new occurrence', function () {
    $task = Task::factory()->create([
        'project_id' => $this->projectA->id,
        'is_recurring' => true,
        'recurrence_mode' => 'interval',
        'recurrence_interval' => 1,
        'recurrence_unit' => 'weeks',
        'planned_starts_at' => now()->subWeek()->setTime(9, 30),
        'planned_ends_at' => now()->subWeek()->setTime(11, 0),
    ]);
    $dueAt = now()->subHour();
    $task->forceFill(['recurrence_next_at' => $dueAt])->saveQuietly();

    (new CreateRecurringTasks)->handle();

    $copy = Task::where('recurring_parent_id', $task->id)->first();
    expect($copy->planned_starts_at->toDateString())->toBe($dueAt->toDateString());
    expect($copy->planned_starts_at->format('H:i'))->toBe('09:30');
    expect($copy->planned_ends_at->format('H:i'))->toBe('11:00');
});

test('the recurring job skips tasks that are not due yet', function () {
    $task = Task::factory()->create([
        'project_id' => $this->projectA->id,
        'is_recurring' => true,
        'recurrence_mode' => 'interval',
        'recurrence_interval' => 7,
        'recurrence_unit' => 'days',
    ]);

    (new CreateRecurringTasks)->handle();

    expect(Task::where('recurring_parent_id', $task->id)->exists())->toBeFalse();
});

test('a recurring task stops once the occurrence limit is reached', function () {
    $task = Task::factory()->create([
        'project_id' => $this->projectA->id,
        'is_recurring' => true,
        'recurrence_mode' => 'interval',
        'recurrence_interval' => 1,
        'recurrence_unit' => 'days',
        'recurrence_limit' => 1,
    ]);
    $task->forceFill(['recurrence_next_at' => now()->subHour()])->saveQuietly();

    (new CreateRecurringTasks)->handle();

    $task->refresh();
    expect(Task::where('recurring_parent_id', $task->id)->count())->toBe(1);
    expect($task->is_recurring)->toBeFalse();
    expect($task->recurrence_next_at)->toBeNull();

    // a second run must not spawn anything new
    (new CreateRecurringTasks)->handle();
    expect(Task::where('recurring_parent_id', $task->id)->count())->toBe(1);
});

test('the recurring index prop lists active recurring parents with a child count', function () {
    $parent = Task::factory()->create([
        'project_id' => $this->projectA->id,
        'is_recurring' => true,
        'recurrence_mode' => 'interval',
        'recurrence_interval' => 1,
        'recurrence_unit' => 'weeks',
    ]);
    Task::factory()->create(['project_id' => $this->projectA->id, 'recurring_parent_id' => $parent->id]);
    Task::factory()->create(['project_id' => $this->projectA->id, 'recurring_parent_id' => $parent->id]);

    // a plain task and a finished recurrence must not appear
    Task::factory()->create(['project_id' => $this->projectA->id]);

    $this->actingAs($this->admin)
        ->get("/dashboard/projects/{$this->projectA->uuid}/tasks")
        ->assertInertia(fn ($page) => $page
            ->has('recurringTasks', 1)
            ->where('recurringTasks.0.uuid', $parent->uuid)
            ->where('recurringTasks.0.recurring_children_count', 2));
});

test('the children endpoint returns the spawned occurrences', function () {
    $parent = Task::factory()->create([
        'project_id' => $this->projectA->id,
        'is_recurring' => true,
        'recurrence_mode' => 'interval',
        'recurrence_interval' => 1,
        'recurrence_unit' => 'days',
    ]);
    $child = Task::factory()->create(['project_id' => $this->projectA->id, 'recurring_parent_id' => $parent->id]);

    $this->actingAs($this->member)
        ->getJson("/dashboard/projects/{$this->projectA->uuid}/tasks/{$parent->uuid}/children")
        ->assertOk()
        ->assertJsonCount(1, 'children')
        ->assertJsonPath('children.0.uuid', $child->uuid);
});

test('disabling recurrence via the endpoint stops the task recurring', function () {
    $task = Task::factory()->create([
        'project_id' => $this->projectA->id,
        'is_recurring' => true,
        'recurrence_mode' => 'interval',
        'recurrence_interval' => 1,
        'recurrence_unit' => 'weeks',
    ]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks/{$task->uuid}/disable-recurrence")
        ->assertRedirect();

    $task->refresh();
    expect($task->is_recurring)->toBeFalse();
    expect($task->recurrence_next_at)->toBeNull();
});

test('deleting a recurring task with_children removes every occurrence', function () {
    $parent = Task::factory()->create([
        'project_id' => $this->projectA->id,
        'is_recurring' => true,
        'recurrence_mode' => 'interval',
        'recurrence_interval' => 1,
        'recurrence_unit' => 'days',
    ]);
    $childA = Task::factory()->create(['project_id' => $this->projectA->id, 'recurring_parent_id' => $parent->id]);
    $childB = Task::factory()->create(['project_id' => $this->projectA->id, 'recurring_parent_id' => $parent->id]);

    $this->actingAs($this->admin)
        ->delete("/dashboard/projects/{$this->projectA->uuid}/tasks/{$parent->uuid}", ['with_children' => true])
        ->assertRedirect();

    expect(Task::find($parent->id))->toBeNull();
    expect(Task::find($childA->id))->toBeNull();
    expect(Task::find($childB->id))->toBeNull();
});

test('deleting a recurring task without the flag keeps its children', function () {
    $parent = Task::factory()->create([
        'project_id' => $this->projectA->id,
        'is_recurring' => true,
        'recurrence_mode' => 'interval',
        'recurrence_interval' => 1,
        'recurrence_unit' => 'days',
    ]);
    $child = Task::factory()->create(['project_id' => $this->projectA->id, 'recurring_parent_id' => $parent->id]);

    $this->actingAs($this->admin)
        ->delete("/dashboard/projects/{$this->projectA->uuid}/tasks/{$parent->uuid}")
        ->assertRedirect();

    expect(Task::find($parent->id))->toBeNull();

    $child->refresh();
    expect($child)->not->toBeNull();
    expect($child->recurring_parent_id)->toBeNull();
});

// ---------------------------------------------------------------------------
// bulk delete / archive
// ---------------------------------------------------------------------------

test('bulk delete removes the selected tasks', function () {
    $a = Task::factory()->create(['project_id' => $this->projectA->id]);
    $b = Task::factory()->create(['project_id' => $this->projectA->id]);
    $keep = Task::factory()->create(['project_id' => $this->projectA->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks/bulk-delete", [
            'task_ids' => [$a->uuid, $b->uuid],
        ])
        ->assertRedirect();

    expect(Task::find($a->id))->toBeNull();
    expect(Task::find($b->id))->toBeNull();
    expect(Task::find($keep->id))->not->toBeNull();
});

test('bulk delete takes recurring occurrences with the parent', function () {
    $parent = Task::factory()->create([
        'project_id' => $this->projectA->id,
        'is_recurring' => true,
        'recurrence_mode' => 'interval',
        'recurrence_interval' => 1,
        'recurrence_unit' => 'days',
    ]);
    $child = Task::factory()->create(['project_id' => $this->projectA->id, 'recurring_parent_id' => $parent->id]);

    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks/bulk-delete", [
            'task_ids' => [$parent->uuid],
        ])
        ->assertRedirect();

    expect(Task::find($parent->id))->toBeNull();
    expect(Task::find($child->id))->toBeNull();
});

test('bulk archive marks the selected tasks archived', function () {
    $a = Task::factory()->create(['project_id' => $this->projectA->id]);
    $b = Task::factory()->create(['project_id' => $this->projectA->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks/bulk-archive", [
            'task_ids' => [$a->uuid, $b->uuid],
        ])
        ->assertRedirect();

    expect($a->fresh()->is_archived)->toBeTrue();
    expect($b->fresh()->is_archived)->toBeTrue();
});

test('bulk actions reject tasks from another project', function () {
    $foreign = Task::factory()->create(['project_id' => $this->projectB->id]);

    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks/bulk-delete", [
            'task_ids' => [$foreign->uuid],
        ])
        ->assertSessionHasErrors('task_ids.0');
});

test('bulk actions are forbidden on an unassigned project', function () {
    $task = Task::factory()->create(['project_id' => $this->projectB->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectB->uuid}/tasks/bulk-archive", [
            'task_ids' => [$task->uuid],
        ])
        ->assertForbidden();
});

test('the archive job is disabled when the threshold is zero', function () {
    Settings::set('auto_archive_tasks_after', 0, 'integer');

    $task = Task::factory()->create(['project_id' => $this->projectA->id, 'status' => TaskStatus::Done]);
    $task->forceFill(['completed_at' => now()->subDays(365)])->saveQuietly();

    (new ArchiveCompletedTasks)->handle();

    expect($task->fresh()->is_archived)->toBeFalse();
});

// ---------------------------------------------------------------------------
// notify client
// ---------------------------------------------------------------------------

test('the team emails the project clients about finished tasks', function () {
    Mail::fake();

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/tasks/notify-clients", ['message' => 'Ya está subida la tarea'])
        ->assertSessionHas('success', 'tasks.client_notified');

    Mail::assertQueued(NoticeEmail::class, 1);
    Mail::assertQueued(NoticeEmail::class, fn (NoticeEmail $mail) => $mail->hasTo($this->guest->email)
        && $mail->body === 'Ya está subida la tarea');

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->projectA->uuid}/tasks")
        ->assertInertia(fn ($page) => $page->where('clients', [['id' => $this->guest->id, 'name' => $this->guest->name]]));
});

test('notifying clients about tasks needs a message, a client and the manage permission', function () {
    Mail::fake();
    $url = "/dashboard/projects/{$this->projectA->uuid}/tasks/notify-clients";

    $this->actingAs($this->member)->post($url, ['message' => ''])->assertSessionHasErrors('message');
    $this->actingAs($this->guest)->post($url, ['message' => 'hola'])->assertForbidden();
    $this->actingAs($this->member)->post("/dashboard/projects/{$this->projectB->uuid}/tasks/notify-clients", ['message' => 'hola'])->assertForbidden();

    $this->projectA->users()->detach($this->guest->id);
    $this->actingAs($this->member)->post($url, ['message' => 'hola'])->assertSessionHas('error', 'tasks.client_none');

    Mail::assertNothingQueued();
});
