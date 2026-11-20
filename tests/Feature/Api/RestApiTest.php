<?php

use App\Enums\IssueCommentType;
use App\Enums\TaskStatus;
use App\Models\Document;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskColumn;
use App\Models\User;

// the sanctum guard keeps the first user it resolves for the rest of a test,
// so forget it whenever a test switches between the read and the write token
function withApiToken(string $token)
{
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->member = User::factory()->create();
    $this->member->assignRole('member');

    $this->guest = User::factory()->create();
    $this->guest->assignRole('guest');

    $this->project = Project::factory()->create(['name' => 'Alpha']);
    $this->project->users()->sync([$this->member->id, $this->guest->id]);

    // a project the member is not in
    $this->other = Project::factory()->create(['name' => 'Beta']);

    $this->read = $this->member->createToken('read', ['read'])->plainTextToken;
    $this->write = $this->member->createToken('write', ['read', 'write'])->plainTextToken;
});

// ---------------------------------------------------------------------------
// context
// ---------------------------------------------------------------------------

test('me lists only the projects the member can open', function () {
    withApiToken($this->read)
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonCount(1, 'projects')
        ->assertJsonPath('projects.0.uuid', $this->project->uuid)
        ->assertJsonMissingPath('user.password');
});

test('a project shows its columns and members, and another project is not found', function () {
    TaskColumn::create(['project_id' => $this->project->id, 'name' => 'Doing', 'status' => TaskStatus::InProgress, 'position' => 0]);

    withApiToken($this->read)
        ->getJson("/api/v1/projects/{$this->project->uuid}")
        ->assertOk()
        ->assertJsonFragment(['name' => 'Doing', 'status' => 'in_progress'])
        ->assertJsonCount(2, 'members');

    withApiToken($this->read)->getJson("/api/v1/projects/{$this->other->uuid}")->assertNotFound();
    withApiToken($this->read)->getJson('/api/v1/projects/not-a-uuid')->assertNotFound();
});

// ---------------------------------------------------------------------------
// tasks
// ---------------------------------------------------------------------------

test('tasks list only the projects the member can see, with filters', function () {
    $mine = Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Fix login', 'assigned_to' => $this->member->id]);
    Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Write docs']);
    Task::factory()->create(['project_id' => $this->other->id, 'title' => 'Secret']);

    withApiToken($this->read)
        ->getJson('/api/v1/tasks')
        ->assertOk()
        ->assertJsonPath('total', 2)
        ->assertJsonMissing(['title' => 'Secret']);

    withApiToken($this->read)
        ->getJson('/api/v1/tasks?assignee=me')
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.ref', $mine->ref);

    withApiToken($this->read)
        ->getJson('/api/v1/tasks?search=docs&per_page=1')
        ->assertJsonPath('data.0.title', 'Write docs')
        ->assertJsonPath('has_more', false);

    withApiToken($this->read)->getJson('/api/v1/tasks?status=nope&per_page=500')->assertUnprocessable()->assertJsonValidationErrors(['status', 'per_page']);
});

test('a task from another project is not found by its ref', function () {
    $task = Task::factory()->create(['project_id' => $this->other->id]);

    withApiToken($this->read)->getJson("/api/v1/tasks/{$task->ref}")->assertNotFound();
    withApiToken($this->write)->patchJson("/api/v1/tasks/{$task->ref}", ['title' => 'Mine now'])->assertNotFound();
    withApiToken($this->write)->postJson("/api/v1/tasks/{$task->ref}/time", ['minutes' => 30])->assertNotFound();

    expect($task->fresh()->title)->not->toBe('Mine now');
});

test('a member creates a task with a sanitized description', function () {
    withApiToken($this->write)
        ->postJson('/api/v1/tasks', [
            'project' => $this->project->uuid,
            'title' => 'From the agent',
            'description' => '<p>Hi</p><img src=x onerror="alert(1)">',
            'assigned_to' => $this->member->id,
        ])
        ->assertOk()
        ->assertJsonPath('title', 'From the agent')
        ->assertJsonPath('status', 'todo')
        ->assertJsonPath('priority', 'medium');

    $task = Task::where('title', 'From the agent')->sole();
    expect($task->created_by)->toBe($this->member->id);
    expect($task->description)->not->toContain('onerror');
});

test('creating a task checks the project and its members', function () {
    withApiToken($this->write)
        ->postJson('/api/v1/tasks', ['project' => $this->other->uuid, 'title' => 'Nope'])
        ->assertNotFound();

    $stranger = User::factory()->create();
    withApiToken($this->write)
        ->postJson('/api/v1/tasks', ['project' => $this->project->uuid, 'title' => 'Nope', 'assigned_to' => $stranger->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('assigned_to');

    expect(Task::count())->toBe(0);
});

test('a member without tasks.manage cannot create or change tasks', function () {
    $this->project->setMemberPermissions($this->member, ['tasks.view']);
    $task = Task::factory()->create(['project_id' => $this->project->id]);

    withApiToken($this->write)->postJson('/api/v1/tasks', ['project' => $this->project->uuid, 'title' => 'x'])->assertForbidden();
    withApiToken($this->write)->patchJson("/api/v1/tasks/{$task->ref}", ['title' => 'x'])->assertForbidden();
});

test('a member updates only the fields sent', function () {
    $task = Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Keep me', 'priority' => 'low']);

    withApiToken($this->write)
        ->patchJson("/api/v1/tasks/%23{$task->ref}", ['status' => 'done'])
        ->assertOk()
        ->assertJsonPath('title', 'Keep me')
        ->assertJsonPath('status', 'done');

    $task->refresh();
    expect($task->priority->value)->toBe('low');
    expect($task->completed_at)->not->toBeNull();
});

test('a member logs time on a task', function () {
    $task = Task::factory()->create(['project_id' => $this->project->id]);

    withApiToken($this->write)
        ->postJson("/api/v1/tasks/{$task->ref}/time", ['minutes' => 90, 'note' => 'review'])
        ->assertOk()
        ->assertJsonPath('minutes', 90);

    withApiToken($this->write)->postJson("/api/v1/tasks/{$task->ref}/time", ['minutes' => 0])->assertUnprocessable();
    withApiToken($this->write)->postJson("/api/v1/tasks/{$task->ref}/time", ['minutes' => 10, 'spent_on' => now()->addDay()->toDateString()])->assertUnprocessable();

    withApiToken($this->read)
        ->getJson('/api/v1/time')
        ->assertOk()
        ->assertJsonPath('total_minutes', 90)
        ->assertJsonPath('entries.0.task.ref', $task->ref);
});

// ---------------------------------------------------------------------------
// issues
// ---------------------------------------------------------------------------

test('internal notes only show to people with issues.internal', function () {
    $issue = Issue::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->guest->id]);
    $issue->comments()->create(['type' => IssueCommentType::Note, 'is_internal' => true, 'body' => 'team only', 'user_id' => $this->member->id]);

    withApiToken($this->read)
        ->getJson("/api/v1/issues/{$issue->ref}")
        ->assertOk()
        ->assertJsonPath('timeline.0.body', 'team only');

    $this->project->setMemberPermissions($this->member, ['issues.view']);

    withApiToken($this->read)
        ->getJson("/api/v1/issues/{$issue->ref}")
        ->assertOk()
        ->assertJsonCount(0, 'timeline');
});

test('an issue of another project is not found', function () {
    $issue = Issue::factory()->create(['project_id' => $this->other->id]);

    withApiToken($this->read)->getJson("/api/v1/issues/{$issue->ref}")->assertNotFound();
    withApiToken($this->write)->postJson("/api/v1/issues/{$issue->ref}/notes", ['body' => 'x'])->assertNotFound();
    withApiToken($this->read)->getJson('/api/v1/issues')->assertJsonPath('total', 0);
});

test('a member adds an internal note and the client never sees it', function () {
    $issue = Issue::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->guest->id]);

    withApiToken($this->write)
        ->postJson("/api/v1/issues/{$issue->ref}/notes", ['body' => 'Check the logs <script>x</script>'])
        ->assertOk()
        ->assertJsonPath('is_internal', true);

    $note = $issue->comments()->sole();
    expect($note->is_internal)->toBeTrue();
    expect($note->body)->not->toContain('<script>');
    expect($this->guest->notifications()->count())->toBe(0);

    withApiToken($this->write)->postJson("/api/v1/issues/{$issue->ref}/notes", ['body' => '<p></p>'])->assertUnprocessable();
});

test('a member triages an issue and the change lands on the timeline', function () {
    $issue = Issue::factory()->create(['project_id' => $this->project->id]);

    withApiToken($this->write)
        ->patchJson("/api/v1/issues/{$issue->ref}", ['status' => 'in_progress', 'assigned_to' => $this->member->id])
        ->assertOk()
        ->assertJsonPath('status', 'in_progress')
        ->assertJsonPath('assignee.id', $this->member->id);

    expect($issue->comments()->pluck('type')->map->value->all())->toContain('status_changed', 'assigned');
});

test('the api has no route to create an issue or reply to a client', function () {
    $issue = Issue::factory()->create(['project_id' => $this->project->id]);

    withApiToken($this->write)->postJson('/api/v1/issues', ['title' => 'x'])->assertMethodNotAllowed();
    withApiToken($this->write)->postJson("/api/v1/issues/{$issue->ref}/comments", ['body' => 'x'])->assertNotFound();
});

// ---------------------------------------------------------------------------
// documents
// ---------------------------------------------------------------------------

test('documents follow the general access and come back as text', function () {
    $content = [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Roadmap for the launch']]]];
    $visible = Document::factory()->create(['project_id' => $this->project->id, 'title' => 'Roadmap', 'content' => $content]);
    $hidden = Document::factory()->create(['project_id' => $this->other->id, 'title' => 'Hidden']);
    $private = Document::factory()->personal()->create(['title' => 'Diary']);

    withApiToken($this->read)
        ->getJson('/api/v1/documents?search=launch')
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.uuid', $visible->uuid);

    withApiToken($this->read)
        ->getJson("/api/v1/documents/{$visible->uuid}")
        ->assertOk()
        ->assertJsonPath('text', fn (string $text) => str_contains($text, 'Roadmap for the launch'));

    withApiToken($this->read)->getJson("/api/v1/documents/{$hidden->uuid}")->assertNotFound();
    withApiToken($this->read)->getJson("/api/v1/documents/{$private->uuid}")->assertNotFound();
});
