<?php

use App\Mcp\Servers\NexoServer;
use App\Mcp\Tools\AddIssueNote;
use App\Mcp\Tools\CreateTask;
use App\Mcp\Tools\GetContext;
use App\Mcp\Tools\GetTask;
use App\Mcp\Tools\ListTasks;
use App\Mcp\Tools\LogTime;
use App\Mcp\Tools\TriageIssue;
use App\Mcp\Tools\UpdateTask;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->member = User::factory()->create();
    $this->member->assignRole('member');

    $this->project = Project::factory()->create();
    $this->project->users()->sync([$this->member->id]);
    $this->other = Project::factory()->create();
});

// the user as sanctum hands it to a tool: with the token of the request
function withAbilities(User $user, array $abilities): User
{
    return $user->withAccessToken($user->createToken('agent', $abilities)->accessToken);
}

test('a read-only token sees only the read tools', function () {
    NexoServer::actingAs(withAbilities($this->member, ['read']))
        ->tools()
        ->assertRegistered([GetContext::class, ListTasks::class, GetTask::class])
        ->assertNotRegistered([CreateTask::class, UpdateTask::class, LogTime::class, TriageIssue::class, AddIssueNote::class]);

    NexoServer::actingAs(withAbilities($this->member, ['read', 'write']))
        ->tools()
        ->assertRegistered([CreateTask::class, AddIssueNote::class]);
});

test('a write tool refuses to run for a read-only token', function () {
    NexoServer::actingAs(withAbilities($this->member, ['read']))
        ->tool(CreateTask::class, ['project' => $this->project->uuid, 'title' => 'Nope'])
        ->assertHasErrors();

    expect(Task::count())->toBe(0);
});

test('get_context returns the person and their projects', function () {
    NexoServer::actingAs(withAbilities($this->member, ['read']))
        ->tool(GetContext::class)
        ->assertOk()
        ->assertStructuredContentPath('user.id', $this->member->id)
        ->assertStructuredContentPath('projects.0.uuid', $this->project->uuid);
});

test('a tool runs the same access checks as the rest api', function () {
    $task = Task::factory()->create(['project_id' => $this->other->id, 'title' => 'Secret']);

    NexoServer::actingAs(withAbilities($this->member, ['read']))
        ->tool(GetTask::class, ['ref' => $task->ref])
        ->assertHasErrors(['Not found, or you do not have access to it.'])
        ->assertDontSee('Secret');
});

test('create_task creates a task and reports validation errors', function () {
    $server = NexoServer::actingAs(withAbilities($this->member, ['read', 'write']));

    $server->tool(CreateTask::class, ['project' => $this->project->uuid, 'title' => 'From Claude', 'priority' => 'high'])
        ->assertOk()
        ->assertStructuredContentPath('title', 'From Claude');

    $server->tool(CreateTask::class, ['project' => $this->project->uuid, 'priority' => 'whenever'])->assertHasErrors();

    expect(Task::sole())->title->toBe('From Claude')->created_by->toBe($this->member->id);
});

test('log_time and add_issue_note write as the person', function () {
    $task = Task::factory()->create(['project_id' => $this->project->id]);
    $issue = Issue::factory()->create(['project_id' => $this->project->id]);
    $server = NexoServer::actingAs(withAbilities($this->member, ['read', 'write']));

    $server->tool(LogTime::class, ['ref' => $task->ref, 'minutes' => 45])->assertOk();
    $server->tool(AddIssueNote::class, ['ref' => $issue->ref, 'body' => 'Looks like a cache bug'])->assertOk();

    expect($task->timeEntries()->sole())->minutes->toBe(45)->user_id->toBe($this->member->id);
    expect($issue->comments()->sole())->is_internal->toBeTrue();
});

test('the mcp endpoint answers a client with a valid token', function () {
    $token = $this->member->createToken('agent', ['read'])->plainTextToken;

    $this->withToken($token)
        ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Accept' => 'application/json, text/event-stream'])
        ->assertOk()
        ->assertJsonFragment(['name' => 'get_context'])
        ->assertJsonMissing(['name' => 'create_task']);
});

test('the mcp endpoint refuses a client of a client', function () {
    $guest = User::factory()->create();
    $guest->assignRole('guest');
    $token = $guest->createToken('agent', ['read'])->plainTextToken;

    $this->withToken($token)
        ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertForbidden();
});
