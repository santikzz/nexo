<?php

use App\Models\Document;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Prompt;
use App\Models\Task;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->admin = User::factory()->create(['accepted_at' => now()]);
    $this->admin->assignRole('admin');

    $this->user = User::factory()->create(['accepted_at' => now(), 'name' => 'Marta Viewer']);
    $this->user->assignRole('member');

    $this->other = User::factory()->create(['accepted_at' => now()]);
    $this->other->assignRole('member');

    $this->client = User::factory()->create(['accepted_at' => now()]);
    $this->client->assignRole('guest');

    $this->project = Project::factory()->create(['name' => 'Website']);
    $this->project->users()->sync([$this->user->id, $this->client->id]);
    $this->hidden = Project::factory()->create(['name' => 'Hidden']);
});

function searchAs(User $user, string $term): TestResponse
{
    return test()->actingAs($user)->getJson('/dashboard/search?q='.urlencode($term))->assertOk();
}

test('guests cannot search', function () {
    $this->getJson('/dashboard/search?q=hello')->assertUnauthorized();
});

test('short queries return empty result sets', function () {
    Document::factory()->personal()->create(['created_by' => $this->user->id, 'title' => 'Roadmap notes']);

    searchAs($this->user, 'a')->assertExactJson([
        'tasks' => [],
        'issues' => [],
        'documents' => [],
        'people' => [],
        'prompts' => [],
    ]);
});

test('a query that is not a string is rejected', function () {
    $this->actingAs($this->user)->getJson('/dashboard/search?q[]=roadmap')->assertUnprocessable();
});

test('search returns only documents the viewer can access', function () {
    $mine = Document::factory()->personal()->create(['created_by' => $this->user->id, 'title' => 'Quarterly roadmap']);
    Document::factory()->personal()->create(['created_by' => $this->other->id, 'title' => 'Quarterly roadmap secret']);

    $ids = collect(searchAs($this->user, 'roadmap')->json('documents'))->pluck('id');

    expect($ids)->toContain($mine->uuid)->toHaveCount(1);
});

test('document results include a highlighted snippet when the body matches', function () {
    $document = Document::factory()->personal()->create([
        'created_by' => $this->user->id,
        'title' => 'Untitled',
    ]);
    $document->search_text = 'The quarterly revenue report covers every region in detail.';
    $document->save();

    $result = collect(searchAs($this->user, 'quarterly')->json('documents'))->firstWhere('id', $document->uuid);

    expect($result['subtitle'])->toContain('quarterly')
        ->and($result['href'])->toBe("/dashboard/documents/{$document->uuid}");
});

test('search finds tasks by title and description in projects the viewer can see', function () {
    $byTitle = Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Deploy the landing page']);
    $byText = Task::factory()->create([
        'project_id' => $this->project->id,
        'title' => 'Fix footer',
        'description' => '<p>The <strong>landing</strong> links are broken.</p>',
    ]);
    Task::factory()->create(['project_id' => $this->hidden->id, 'title' => 'Landing secret']);

    $tasks = collect(searchAs($this->user, 'landing')->json('tasks'));

    expect($tasks->pluck('id')->all())->toEqualCanonicalizing([$byTitle->uuid, $byText->uuid]);

    $result = $tasks->firstWhere('id', $byText->uuid);
    expect($result['subtitle'])->toBe('The landing links are broken.')
        ->and($result['meta'])->toBe("#{$byText->ref} · Website")
        ->and($result['href'])->toBe("/dashboard/projects/{$this->project->uuid}/tasks?task={$byText->uuid}");
});

test('an archived task links to its own page', function () {
    $task = Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Old landing', 'is_archived' => true]);

    $result = collect(searchAs($this->user, 'landing')->json('tasks'))->firstWhere('id', $task->uuid);

    expect($result['href'])->toBe("/dashboard/projects/{$this->project->uuid}/tasks/{$task->uuid}");
});

test('a client without tasks.view finds no tasks', function () {
    Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Landing internal']);

    expect(searchAs($this->client, 'landing')->json('tasks'))->toBe([]);
});

test('search finds issues by title and ref in projects the viewer can see', function () {
    $issue = Issue::factory()->create(['project_id' => $this->project->id, 'title' => 'Checkout button missing']);
    Issue::factory()->create(['project_id' => $this->hidden->id, 'title' => 'Checkout secret']);

    expect(collect(searchAs($this->client, 'checkout')->json('issues'))->pluck('id')->all())->toBe([$issue->uuid])
        ->and(collect(searchAs($this->client, "#{$issue->ref}")->json('issues'))->pluck('id')->all())->toBe([$issue->uuid]);
});

test('people results follow the people directory', function () {
    User::factory()->create(['accepted_at' => now(), 'name' => 'Marta Stranger']);

    // a client sees only the people of their projects
    expect(collect(searchAs($this->client, 'marta')->json('people'))->pluck('id')->all())->toBe([$this->user->uuid]);
});

test('search returns only prompts the viewer can access', function () {
    $mine = Prompt::factory()->create(['user_id' => $this->user->id, 'title' => 'Cold email opener']);
    Prompt::factory()->create(['user_id' => $this->other->id, 'title' => 'Cold email private']);

    $ids = collect(searchAs($this->user, 'cold email')->json('prompts'))->pluck('id');

    expect($ids)->toContain($mine->uuid)->toHaveCount(1);
});

test('a shared prompt is searchable by the member', function () {
    $shared = Prompt::factory()->create(['user_id' => $this->other->id, 'title' => 'Shared brainstorm prompt']);
    $shared->members()->attach($this->user->id);

    expect(collect(searchAs($this->user, 'brainstorm')->json('prompts'))->pluck('id'))->toContain($shared->uuid);
});

test('prompts need prompts.use', function () {
    Prompt::factory()->create(['user_id' => $this->client->id, 'title' => 'Client brainstorm']);

    expect(searchAs($this->client, 'brainstorm')->json('prompts'))->toBe([]);
});

test('a down search engine falls back to a scoped like query', function () {
    $task = Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Landing copy']);
    Task::factory()->create(['project_id' => $this->hidden->id, 'title' => 'Landing secret']);

    config(['scout.driver' => 'meilisearch', 'scout.meilisearch.host' => 'http://127.0.0.1:1']);

    expect(collect(searchAs($this->user, 'LANDING')->json('tasks'))->pluck('id')->all())->toBe([$task->uuid]);
});
