<?php

use App\Models\Document;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

// recentTasks/recentIssues/upcomingEvents/projectHours are deferred props: absent
// on the initial render and resolved by a partial reload. this helper issues that
// follow-up request (which returns json) and returns the requested prop value.
function deferred(User $user, string $prop)
{
    $version = test()->actingAs($user)->get('/dashboard')
        ->assertOk()
        ->viewData('page')['version'];

    $response = test()->actingAs($user)->get('/dashboard', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $version,
        'X-Inertia-Partial-Component' => 'dashboard',
        'X-Inertia-Partial-Data' => $prop,
    ])->assertOk();

    return $response->json('props.'.$prop);
}

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create();
    $this->member->assignRole('member');

    $this->projectA = Project::factory()->create();
    $this->projectB = Project::factory()->create();
    $this->projectA->users()->sync([$this->member->id]);
});

test('guests are redirected to login', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

test('an authenticated user can view the dashboard home', function () {
    $this->actingAs($this->member)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('dashboard')
            ->has('stats')
        );

    expect(deferred($this->member, 'recentTasks'))->toBeArray();
});

test('pending tasks count only assigned, unarchived, not-done, not-backlog tasks', function () {
    Task::factory()->create(['project_id' => $this->projectA->id, 'assigned_to' => $this->member->id, 'status' => 'todo']);
    Task::factory()->create(['project_id' => $this->projectA->id, 'assigned_to' => $this->member->id, 'status' => 'in_progress']);
    Task::factory()->create(['project_id' => $this->projectA->id, 'assigned_to' => $this->member->id, 'status' => 'done']);
    Task::factory()->create(['project_id' => $this->projectA->id, 'assigned_to' => $this->member->id, 'status' => 'backlog']);
    Task::factory()->create(['project_id' => $this->projectA->id, 'assigned_to' => $this->member->id, 'status' => 'todo', 'is_archived' => true]);
    Task::factory()->create(['project_id' => $this->projectA->id, 'assigned_to' => $this->admin->id, 'status' => 'todo']);

    $this->actingAs($this->member)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('stats.pending_tasks', 2));
});

test('a member never sees tasks from projects they cannot access', function () {
    $foreign = Task::factory()->create(['project_id' => $this->projectB->id, 'assigned_to' => $this->member->id, 'status' => 'todo']);

    $this->actingAs($this->member)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('stats.pending_tasks', 0));

    expect(deferred($this->member, 'recentTasks'))->toBe([]);
});

test('worked hours this month sum only the current month entries', function () {
    $task = Task::factory()->create(['project_id' => $this->projectA->id, 'assigned_to' => $this->member->id]);

    TimeEntry::factory()->create(['task_id' => $task->id, 'user_id' => $this->member->id, 'minutes' => 120, 'spent_on' => now()->toDateString()]);
    TimeEntry::factory()->create(['task_id' => $task->id, 'user_id' => $this->member->id, 'minutes' => 90, 'spent_on' => now()->toDateString()]);
    TimeEntry::factory()->create(['task_id' => $task->id, 'user_id' => $this->member->id, 'minutes' => 300, 'spent_on' => now()->subMonthNoOverflow()->toDateString()]);

    $this->actingAs($this->member)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('stats.worked_minutes_month', 210));
});

test('recent tasks show all pending tasks ordered newest first', function () {
    foreach (range(1, 10) as $i) {
        Task::factory()->create([
            'project_id' => $this->projectA->id,
            'assigned_to' => $this->member->id,
            'status' => 'todo',
            'created_at' => now()->subDays($i),
        ]);
    }

    $tasks = deferred($this->member, 'recentTasks');

    expect($tasks)->toHaveCount(10);
    expect($tasks[0]['created_at'])->toBeGreaterThanOrEqual($tasks[1]['created_at']);
});

test('recent documents only include documents the viewer can access', function () {
    $mine = Document::factory()->personal()->create(['created_by' => $this->member->id, 'title' => 'My notes']);
    Document::factory()->create(['project_id' => $this->projectB->id, 'title' => 'Foreign doc']);

    $documents = deferred($this->member, 'recentDocuments');

    expect(collect($documents)->pluck('uuid'))->toContain($mine->uuid)->toHaveCount(1);
});

test('recent activity returns the viewers notifications', function () {
    $this->member->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => 'App\\Notifications\\Generic',
        'data' => ['component' => 'default', 'message' => 'hello'],
    ]);

    $activity = deferred($this->member, 'recentActivity');

    expect($activity)->toHaveCount(1);
    expect($activity[0]['data']['message'])->toBe('hello');
});

test('pending estimated hours sums the shown tasks estimates', function () {
    Task::factory()->create(['project_id' => $this->projectA->id, 'assigned_to' => $this->member->id, 'status' => 'todo', 'estimated_hours' => 2.5]);
    Task::factory()->create(['project_id' => $this->projectA->id, 'assigned_to' => $this->member->id, 'status' => 'todo', 'estimated_hours' => 1.5]);
    Task::factory()->create(['project_id' => $this->projectA->id, 'assigned_to' => $this->member->id, 'status' => 'todo', 'estimated_hours' => null]);
    Task::factory()->create(['project_id' => $this->projectA->id, 'assigned_to' => $this->member->id, 'status' => 'done', 'estimated_hours' => 10]);

    $this->actingAs($this->member)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('stats.pending_estimated_hours', 4));
});
