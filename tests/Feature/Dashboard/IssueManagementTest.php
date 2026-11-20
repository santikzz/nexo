<?php

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Tag;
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

    $this->projectA = Project::factory()->create(['name' => 'App Dev 1']);
    $this->projectB = Project::factory()->create(['name' => 'App Dev 2']);

    $this->projectA->users()->sync([$this->member->id, $this->guest->id]);
});

// ---------------------------------------------------------------------------
// access control
// ---------------------------------------------------------------------------

test('unauthenticated requests are redirected to login', function () {
    $this->get("/dashboard/projects/{$this->projectA->uuid}/issues")->assertRedirect('/login');
});

test('guests can view issues of an assigned project', function () {
    $this->actingAs($this->guest)
        ->get("/dashboard/projects/{$this->projectA->uuid}/issues")
        ->assertOk();
});

test('members can view issues of an assigned project', function () {
    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->projectA->uuid}/issues")
        ->assertOk();
});

test('users cannot view issues of a project they are not assigned to', function () {
    $this->actingAs($this->guest)
        ->get("/dashboard/projects/{$this->projectB->uuid}/issues")
        ->assertForbidden();

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->projectB->uuid}/issues")
        ->assertForbidden();
});

test('admins can view issues of any project', function () {
    $this->actingAs($this->admin)
        ->get("/dashboard/projects/{$this->projectB->uuid}/issues")
        ->assertOk();
});

// ---------------------------------------------------------------------------
// create
// ---------------------------------------------------------------------------

test('a guest can report an issue', function () {
    $this->actingAs($this->guest)
        ->post("/dashboard/projects/{$this->projectA->uuid}/issues", [
            'title' => 'Login button broken',
            'description' => 'It does nothing.',
            'status' => 'open',
            'priority' => 'high',
        ])
        ->assertRedirect();

    $issue = Issue::where('title', 'Login button broken')->first();
    expect($issue)->not->toBeNull();
    expect($issue->project_id)->toBe($this->projectA->id);
    expect($issue->created_by)->toBe($this->guest->id);
    expect($issue->status)->toBe(IssueStatus::Open);
});

test('a guest cannot set triage fields when reporting', function () {
    $this->actingAs($this->guest)
        ->post("/dashboard/projects/{$this->projectA->uuid}/issues", [
            'title' => 'Forced open',
            'status' => 'resolved',
            'priority' => 'medium',
            'assigned_to' => $this->member->id,
        ])
        ->assertRedirect();

    $issue = Issue::where('title', 'Forced open')->first();
    expect($issue->status)->toBe(IssueStatus::Open);
    expect($issue->assigned_to)->toBeNull();
});

test('staff can create an issue with triage fields', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/issues", [
            'title' => 'Triaged issue',
            'status' => 'in_progress',
            'priority' => 'urgent',
            'assigned_to' => $this->member->id,
        ])
        ->assertRedirect();

    $issue = Issue::where('title', 'Triaged issue')->first();
    expect($issue->status)->toBe(IssueStatus::InProgress);
    expect($issue->assigned_to)->toBe($this->member->id);
});

test('issue tags can be attached on create', function () {
    $tag = Tag::factory()->create();

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/issues", [
            'title' => 'Tagged',
            'status' => 'open',
            'priority' => 'low',
            'tag_ids' => [$tag->id],
        ])
        ->assertRedirect();

    expect(Issue::where('title', 'Tagged')->first()->tags)->toHaveCount(1);
});

// ---------------------------------------------------------------------------
// validation
// ---------------------------------------------------------------------------

test('title is required', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/issues", [
            'status' => 'open',
            'priority' => 'low',
        ])
        ->assertSessionHasErrors('title');
});

test('an invalid status is rejected', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/issues", [
            'title' => 'Bad status',
            'status' => 'nope',
            'priority' => 'low',
        ])
        ->assertSessionHasErrors('status');
});

// ---------------------------------------------------------------------------
// update / triage
// ---------------------------------------------------------------------------

test('staff can triage an issue', function () {
    $issue = Issue::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->guest->id,
    ]);

    $this->actingAs($this->member)
        ->put("/dashboard/projects/{$this->projectA->uuid}/issues/{$issue->uuid}", [
            'title' => $issue->title,
            'status' => 'resolved',
            'priority' => 'high',
            'assigned_to' => $this->member->id,
        ])
        ->assertRedirect();

    $issue->refresh();
    expect($issue->status)->toBe(IssueStatus::Resolved);
    expect($issue->assigned_to)->toBe($this->member->id);
    expect($issue->resolved_at)->not->toBeNull();
});

test('resolved_at clears when an issue leaves resolved', function () {
    $issue = Issue::factory()->create([
        'project_id' => $this->projectA->id,
        'status' => IssueStatus::Resolved->value,
        'resolved_at' => now(),
    ]);

    $this->actingAs($this->admin)
        ->put("/dashboard/projects/{$this->projectA->uuid}/issues/{$issue->uuid}", [
            'title' => $issue->title,
            'status' => 'open',
            'priority' => $issue->priority->value,
        ])
        ->assertRedirect();

    expect($issue->refresh()->resolved_at)->toBeNull();
});

test('a guest reporter can edit their own open issue but not triage it', function () {
    $issue = Issue::factory()->create([
        'project_id' => $this->projectA->id,
        'status' => IssueStatus::Open->value,
        'created_by' => $this->guest->id,
    ]);

    $this->actingAs($this->guest)
        ->put("/dashboard/projects/{$this->projectA->uuid}/issues/{$issue->uuid}", [
            'title' => 'Updated title',
            'status' => 'resolved',
            'priority' => 'urgent',
            'assigned_to' => $this->member->id,
        ])
        ->assertRedirect();

    $issue->refresh();
    expect($issue->title)->toBe('Updated title');
    expect($issue->priority->value)->toBe('urgent');
    // triage fields ignored for the guest reporter
    expect($issue->status)->toBe(IssueStatus::Open);
    expect($issue->assigned_to)->toBeNull();
});

test('a guest cannot edit an issue once it is no longer open', function () {
    $issue = Issue::factory()->create([
        'project_id' => $this->projectA->id,
        'status' => IssueStatus::InProgress->value,
        'created_by' => $this->guest->id,
    ]);

    $this->actingAs($this->guest)
        ->put("/dashboard/projects/{$this->projectA->uuid}/issues/{$issue->uuid}", [
            'title' => 'Nope',
            'status' => 'in_progress',
            'priority' => 'low',
        ])
        ->assertForbidden();
});

test('a guest cannot edit an issue reported by someone else', function () {
    $issue = Issue::factory()->create([
        'project_id' => $this->projectA->id,
        'status' => IssueStatus::Open->value,
        'created_by' => $this->admin->id,
    ]);

    $this->actingAs($this->guest)
        ->put("/dashboard/projects/{$this->projectA->uuid}/issues/{$issue->uuid}", [
            'title' => 'Nope',
            'status' => 'open',
            'priority' => 'low',
        ])
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// delete
// ---------------------------------------------------------------------------

test('a guest reporter can delete their own open issue', function () {
    $issue = Issue::factory()->create([
        'project_id' => $this->projectA->id,
        'status' => IssueStatus::Open->value,
        'created_by' => $this->guest->id,
    ]);

    $this->actingAs($this->guest)
        ->delete("/dashboard/projects/{$this->projectA->uuid}/issues/{$issue->uuid}")
        ->assertRedirect();

    expect(Issue::find($issue->id))->toBeNull();
});

test('a guest cannot delete an open issue once it is in progress', function () {
    $issue = Issue::factory()->create([
        'project_id' => $this->projectA->id,
        'status' => IssueStatus::InProgress->value,
        'created_by' => $this->guest->id,
    ]);

    $this->actingAs($this->guest)
        ->delete("/dashboard/projects/{$this->projectA->uuid}/issues/{$issue->uuid}")
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// comments
// ---------------------------------------------------------------------------

test('anyone with access can comment on an issue', function () {
    $issue = Issue::factory()->create(['project_id' => $this->projectA->id]);

    $this->actingAs($this->guest)
        ->post("/dashboard/projects/{$this->projectA->uuid}/issues/{$issue->uuid}/comments", [
            'body' => 'Any update on this?',
        ])
        ->assertRedirect();

    expect($issue->comments()->count())->toBe(1);
    expect($issue->comments()->first()->user_id)->toBe($this->guest->id);
});

test('a user without access cannot comment', function () {
    $issue = Issue::factory()->create(['project_id' => $this->projectB->id]);

    $this->actingAs($this->guest)
        ->post("/dashboard/projects/{$this->projectB->uuid}/issues/{$issue->uuid}/comments", [
            'body' => 'sneaky',
        ])
        ->assertForbidden();
});

test('only the author or an admin can delete a comment', function () {
    $issue = Issue::factory()->create(['project_id' => $this->projectA->id]);
    $comment = $issue->comments()->create([
        'body' => 'guest comment',
        'user_id' => $this->guest->id,
    ]);

    // a different member cannot delete it
    $this->actingAs($this->member)
        ->delete("/dashboard/projects/{$this->projectA->uuid}/issues/{$issue->uuid}/comments/{$comment->uuid}")
        ->assertForbidden();

    // the author can
    $this->actingAs($this->guest)
        ->delete("/dashboard/projects/{$this->projectA->uuid}/issues/{$issue->uuid}/comments/{$comment->uuid}")
        ->assertRedirect();

    expect($issue->comments()->count())->toBe(0);
});

// ---------------------------------------------------------------------------
// overview
// ---------------------------------------------------------------------------

test('the global issues overview only shows accessible projects', function () {
    Issue::factory()->create(['project_id' => $this->projectA->id, 'title' => 'Visible']);
    Issue::factory()->create(['project_id' => $this->projectB->id, 'title' => 'Hidden']);

    $this->actingAs($this->guest)
        ->get('/dashboard/issues')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('dashboard/issues/index')
            ->has('issues', 1)
            ->where('issues.0.title', 'Visible'));
});
