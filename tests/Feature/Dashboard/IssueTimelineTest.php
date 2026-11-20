<?php

use App\Enums\IssueCommentType;
use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Notifications\IssueCommentNotification;
use Illuminate\Support\Facades\Notification;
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

    $this->guest = User::factory()->create();
    $this->guest->assignRole('guest');

    $this->project = Project::factory()->create();
    $this->project->users()->sync([$this->member->id, $this->guest->id]);

    $this->issue = Issue::factory()->create([
        'project_id' => $this->project->id,
        'created_by' => $this->guest->id,
        'assigned_to' => $this->member->id,
    ]);
});

function issueUrl($test, string $suffix = ''): string
{
    return "/dashboard/projects/{$test->project->uuid}/issues/{$test->issue->uuid}{$suffix}";
}

// ---------------------------------------------------------------------------
// internal notes
// ---------------------------------------------------------------------------

test('staff can write an internal note that the reporter never sees', function () {
    $this->actingAs($this->member)
        ->post(issueUrl($this, '/comments'), ['body' => '<p>Root cause: cache</p>', 'type' => 'note'])
        ->assertRedirect();

    $note = $this->issue->comments()->first();
    expect($note->type)->toBe(IssueCommentType::Note);
    expect($note->is_internal)->toBeTrue();

    $this->actingAs($this->guest)
        ->get("/dashboard/projects/{$this->project->uuid}/issues")
        ->assertInertia(fn (Assert $page) => $page
            ->where('issues.0.comments', [])
            ->where('issues.0.comments_count', 0)
            ->where('can.internal', false));

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->project->uuid}/issues")
        ->assertInertia(fn (Assert $page) => $page
            ->has('issues.0.comments', 1)
            ->where('issues.0.comments.0.is_internal', true)
            ->where('can.internal', true));
});

test('a guest cannot write an internal note', function () {
    $this->actingAs($this->guest)
        ->post(issueUrl($this, '/comments'), ['body' => '<p>sneaky</p>', 'type' => 'note'])
        ->assertForbidden();
});

test('comment html is sanitized on save', function () {
    $this->actingAs($this->guest)
        ->post(issueUrl($this, '/comments'), [
            'body' => '<p onclick="x()">Hi <script>alert(1)</script><a href="javascript:evil()">link</a><img src="https://ok.test/a.png"></p>',
        ])
        ->assertRedirect();

    $body = $this->issue->comments()->first()->body;
    expect($body)->not->toContain('script')
        ->not->toContain('onclick')
        ->not->toContain('javascript:')
        ->toContain('<img src="https://ok.test/a.png"')
        ->toContain('Hi');
});

test('issue descriptions are sanitized too', function () {
    $this->actingAs($this->guest)
        ->post("/dashboard/projects/{$this->project->uuid}/issues", [
            'title' => 'XSS',
            'description' => '<p>ok</p><script>alert(1)</script>',
            'status' => 'open',
            'priority' => 'low',
        ])
        ->assertRedirect();

    expect(Issue::where('title', 'XSS')->first()->description)->toBe('<p>ok</p>');
});

test('an empty comment is rejected', function () {
    $this->actingAs($this->guest)
        ->post(issueUrl($this, '/comments'), ['body' => '<p>   </p>'])
        ->assertStatus(422);
});

test('nobody comments on a closed issue', function () {
    $this->issue->update(['status' => IssueStatus::Closed]);

    $this->actingAs($this->member)
        ->post(issueUrl($this, '/comments'), ['body' => '<p>late</p>'])
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// history rows
// ---------------------------------------------------------------------------

test('triage changes are recorded on the timeline', function () {
    $this->actingAs($this->member)
        ->put(issueUrl($this), [
            'title' => $this->issue->title,
            'status' => 'in_progress',
            'priority' => 'urgent',
            'assigned_to' => null,
        ])
        ->assertRedirect();

    $events = $this->issue->comments()->orderBy('id')->get();
    expect($events->pluck('type')->map->value->all())->toBe(['status_changed', 'priority_changed', 'assigned']);
    expect($events[0]->meta)->toBe(['from' => 'open', 'to' => 'in_progress']);
    expect($events[2]->meta)->toBe(['to' => null]);
    expect($events[0]->user_id)->toBe($this->member->id);
});

test('history rows cannot be deleted', function () {
    $event = $this->issue->comments()->create(['type' => IssueCommentType::StatusChanged, 'meta' => ['from' => 'open', 'to' => 'closed']]);

    $this->actingAs($this->admin)
        ->delete(issueUrl($this, "/comments/{$event->uuid}"))
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// resolution review
// ---------------------------------------------------------------------------

test('the reporter confirms a resolution and the issue closes', function () {
    $this->issue->update(['status' => IssueStatus::Resolved]);

    $this->actingAs($this->guest)
        ->post(issueUrl($this, '/review'), ['decision' => 'confirm'])
        ->assertRedirect();

    expect($this->issue->refresh()->status)->toBe(IssueStatus::Closed);
    expect($this->issue->comments()->where('type', 'status_changed')->exists())->toBeTrue();
});

test('the reporter rejects a resolution with a reason and the issue reopens', function () {
    $this->issue->update(['status' => IssueStatus::Resolved]);

    $this->actingAs($this->guest)
        ->post(issueUrl($this, '/review'), ['decision' => 'reject', 'reason' => '<p>Still broken on Safari</p>'])
        ->assertRedirect();

    $this->issue->refresh();
    expect($this->issue->status)->toBe(IssueStatus::InProgress);
    expect($this->issue->comments()->where('type', 'message')->first()->body)->toBe('<p>Still broken on Safari</p>');
});

test('rejecting needs a reason', function () {
    $this->issue->update(['status' => IssueStatus::Resolved]);

    $this->actingAs($this->guest)
        ->post(issueUrl($this, '/review'), ['decision' => 'reject'])
        ->assertSessionHasErrors('reason');
});

test('a rejected resolution reason is sanitized, and markup alone is not a reason', function () {
    $this->issue->update(['status' => IssueStatus::Resolved]);

    $this->actingAs($this->guest)
        ->post(issueUrl($this, '/review'), ['decision' => 'reject', 'reason' => '<img src=x onerror="alert(1)"><p>Broken</p>'])
        ->assertRedirect();

    $body = $this->issue->comments()->where('type', 'message')->sole()->body;
    expect($body)->toContain('Broken')->not->toContain('onerror');

    $this->issue->refresh()->update(['status' => IssueStatus::Resolved]);

    $this->actingAs($this->guest)
        ->post(issueUrl($this, '/review'), ['decision' => 'reject', 'reason' => '<script>alert(1)</script>'])
        ->assertStatus(422);
});

test('only the reporter of a resolved issue can review it', function () {
    $this->actingAs($this->guest)
        ->post(issueUrl($this, '/review'), ['decision' => 'confirm'])
        ->assertForbidden();

    $this->issue->update(['status' => IssueStatus::Resolved]);

    $this->actingAs($this->member)
        ->post(issueUrl($this, '/review'), ['decision' => 'confirm'])
        ->assertForbidden();

    $this->actingAs($this->guest)
        ->get("/dashboard/projects/{$this->project->uuid}/issues")
        ->assertInertia(fn (Assert $page) => $page->where('issues.0.can.review', true));
});

// ---------------------------------------------------------------------------
// notifications
// ---------------------------------------------------------------------------

test('a public reply notifies the reporter and the assignee but not the author', function () {
    Notification::fake();

    $this->actingAs($this->member)
        ->post(issueUrl($this, '/comments'), ['body' => '<p>Looking into it</p>'])
        ->assertRedirect();

    Notification::assertSentTo($this->guest, IssueCommentNotification::class);
    Notification::assertNotSentTo($this->member, IssueCommentNotification::class);
});

test('an internal note never notifies the reporter', function () {
    Notification::fake();

    $this->actingAs($this->admin)
        ->post(issueUrl($this, '/comments'), ['body' => '<p>internal</p>', 'type' => 'note'])
        ->assertRedirect();

    Notification::assertNotSentTo($this->guest, IssueCommentNotification::class);
    Notification::assertSentTo($this->member, IssueCommentNotification::class);
});
