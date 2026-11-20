<?php

use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Notifications\IssueNotification;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);

    $this->member = User::factory()->create();
    $this->member->assignRole('member');

    $this->other = User::factory()->create();
    $this->other->assignRole('member');

    $this->project = Project::factory()->create();
    $this->project->users()->sync([$this->member->id, $this->other->id]);
});

function reportIssue($test): void
{
    $test->actingAs($test->member)
        ->post("/dashboard/projects/{$test->project->uuid}/issues", [
            'title' => 'Login button broken',
            'description' => 'It does nothing.',
            'status' => 'open',
            'priority' => 'high',
        ])
        ->assertRedirect();
}

// ---------------------------------------------------------------------------
// in-app notifications via the issue observer
// ---------------------------------------------------------------------------

test('creating an issue notifies the other project members', function () {
    Notification::fake();

    reportIssue($this);

    Notification::assertSentTo($this->other, IssueNotification::class);
});

test('the reporter is not notified about their own issue', function () {
    Notification::fake();

    reportIssue($this);

    Notification::assertNotSentTo($this->member, IssueNotification::class);
});

test('users outside the project are not notified', function () {
    Notification::fake();
    $outsider = User::factory()->create();

    reportIssue($this);

    Notification::assertNotSentTo($outsider, IssueNotification::class);
});

test('the notification payload carries the creator, project, title and clamped description', function () {
    Notification::fake();

    $issue = Issue::create([
        'project_id' => $this->project->id,
        'title' => 'Broken page',
        'description' => '<p>Some <strong>html</strong> description</p>',
        'status' => 'open',
        'priority' => 'high',
        'created_by' => $this->member->id,
    ]);

    $data = (new IssueNotification($issue))->toArray($this->other);

    expect($data['component'])->toBe('issue-notification')
        ->and($data['title'])->toBe('Broken page')
        ->and($data['project'])->toBe($this->project->name)
        ->and($data['created_by'])->toBe($this->member->name)
        ->and($data['description'])->toBe('Some html description');
});
