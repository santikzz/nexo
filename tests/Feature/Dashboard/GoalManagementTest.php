<?php

use App\Models\Goal;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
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

    $this->project = Project::factory()->create();
    $this->otherProject = Project::factory()->create();
    $this->project->users()->sync([$this->member->id, $this->guest->id]);
});

function validGoalData(array $overrides = []): array
{
    return [
        'name' => 'Grow Instagram reach',
        'description' => 'August content goal',
        'platform' => 'instagram',
        'metric' => 'reach',
        'unit' => 'number',
        'initial_value' => 1000,
        'target_value' => 2000,
        'starts_at' => '2026-08-01',
        'due_at' => '2026-08-31',
        'status' => 'active',
        ...$overrides,
    ];
}

test('unauthenticated users are redirected to login', function () {
    $this->get("/dashboard/projects/{$this->project->uuid}/goals")->assertRedirect('/login');
});

test('assigned members and admins can view goals', function () {
    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->project->uuid}/goals")
        ->assertOk();

    $this->actingAs($this->admin)
        ->get("/dashboard/projects/{$this->otherProject->uuid}/goals")
        ->assertOk();
});

test('unassigned members and guests cannot view goals', function () {
    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->otherProject->uuid}/goals")
        ->assertForbidden();

    $this->actingAs($this->guest)
        ->get("/dashboard/projects/{$this->project->uuid}/goals")
        ->assertForbidden();
});

test('a member can create an independent goal without tasks', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/goals", validGoalData([
            'assigned_to' => $this->member->id,
        ]))
        ->assertRedirect();

    $goal = Goal::where('name', 'Grow Instagram reach')->firstOrFail();
    expect($goal->project_id)->toBe($this->project->id)
        ->and($goal->tasks)->toHaveCount(0)
        ->and((float) $goal->current_value)->toBe(1000.0)
        ->and($goal->created_by)->toBe($this->member->id);
});

test('a goal can optionally link tasks from the same project', function () {
    $tasks = Task::factory()->count(2)->create(['project_id' => $this->project->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/goals", validGoalData([
            'task_ids' => $tasks->pluck('id')->all(),
        ]))
        ->assertRedirect();

    expect(Goal::firstOrFail()->tasks)->toHaveCount(2);
});

test('goal validation rejects invalid ranges and enums', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/goals", validGoalData([
            'platform' => 'myspace',
            'metric' => 'unknown',
            'unit' => 'bananas',
            'target_value' => 1000,
            'due_at' => '2026-07-01',
        ]))
        ->assertSessionHasErrors(['platform', 'metric', 'unit', 'target_value', 'due_at']);
});

test('custom metrics require a name', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/goals", validGoalData([
            'metric' => 'custom',
            'custom_metric' => null,
        ]))
        ->assertSessionHasErrors('custom_metric');
});

test('assignee and linked tasks must belong to the project', function () {
    $outsider = User::factory()->create();
    $outsider->assignRole('member');
    $foreignTask = Task::factory()->create(['project_id' => $this->otherProject->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/goals", validGoalData([
            'assigned_to' => $outsider->id,
            'task_ids' => [$foreignTask->id],
        ]))
        ->assertSessionHasErrors(['assigned_to', 'task_ids.0']);
});

test('a member can update a goal and remove every linked task', function () {
    $goal = Goal::factory()->create(['project_id' => $this->project->id]);
    $task = Task::factory()->create(['project_id' => $this->project->id]);
    $goal->tasks()->attach($task);

    $this->actingAs($this->member)
        ->put("/dashboard/projects/{$this->project->uuid}/goals/{$goal->uuid}", validGoalData([
            'name' => 'Updated goal',
            'task_ids' => [],
        ]))
        ->assertRedirect();

    expect($goal->fresh()->name)->toBe('Updated goal')
        ->and($goal->fresh()->tasks)->toHaveCount(0);
});

test('recording progress creates history and updates current value', function () {
    $goal = Goal::factory()->create(['project_id' => $this->project->id, 'current_value' => 1000]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/goals/{$goal->uuid}/measurements", [
            'value' => 1450,
            'note' => 'After the first campaign',
        ])
        ->assertRedirect();

    $measurement = $goal->measurements()->firstOrFail();
    expect((float) $goal->fresh()->current_value)->toBe(1450.0)
        ->and((float) $measurement->value)->toBe(1450.0)
        ->and($measurement->recorded_by)->toBe($this->member->id);
});

test('scope bindings prevent using a goal through another project', function () {
    $goal = Goal::factory()->create(['project_id' => $this->otherProject->id]);

    $this->actingAs($this->admin)
        ->put("/dashboard/projects/{$this->project->uuid}/goals/{$goal->uuid}", validGoalData())
        ->assertNotFound();
});

test('deleting a goal removes measurements but not linked tasks', function () {
    $goal = Goal::factory()->create(['project_id' => $this->project->id]);
    $task = Task::factory()->create(['project_id' => $this->project->id]);
    $goal->tasks()->attach($task);
    $goal->measurements()->create(['value' => 1200, 'recorded_at' => now()]);

    $this->actingAs($this->member)
        ->delete("/dashboard/projects/{$this->project->uuid}/goals/{$goal->uuid}")
        ->assertRedirect();

    $this->assertDatabaseMissing('goals', ['id' => $goal->id]);
    $this->assertDatabaseMissing('goal_measurements', ['goal_id' => $goal->id]);
    $this->assertDatabaseHas('tasks', ['id' => $task->id]);
});
