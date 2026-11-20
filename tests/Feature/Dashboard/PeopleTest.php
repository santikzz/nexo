<?php

use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Notifications\TaskNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->admin = User::factory()->create(['name' => 'Ana']);
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create(['name' => 'Bruno', 'price_per_hour' => 40, 'currency' => 'USD']);
    $this->member->assignRole('member');

    $this->colleague = User::factory()->create(['name' => 'Carla']);
    $this->colleague->assignRole('member');

    $this->client = User::factory()->create(['name' => 'Diego']);
    $this->client->assignRole('guest');

    $this->otherClient = User::factory()->create(['name' => 'Eva']);
    $this->otherClient->assignRole('guest');

    $this->project = Project::factory()->create();
    $this->project->users()->sync([$this->member->id, $this->client->id]);
});

// ---------------------------------------------------------------------------
// profile
// ---------------------------------------------------------------------------

test('the people directory page is gone', function () {
    $this->actingAs($this->member)->get('/dashboard/people')->assertNotFound();
});

test('a client only opens the profiles of the people of their projects', function () {
    $this->actingAs($this->client)->get("/dashboard/people/{$this->member->uuid}")->assertOk();
    $this->actingAs($this->client)->get("/dashboard/people/{$this->colleague->uuid}")->assertNotFound();
    $this->actingAs($this->client)->get("/dashboard/people/{$this->otherClient->uuid}")->assertNotFound();
});

test('a profile shows the public part to a colleague and hides the private part', function () {
    $this->member->update(['title' => 'Designer', 'bio' => 'Hi', 'timezone' => 'America/Argentina/Buenos_Aires']);

    $this->actingAs($this->colleague)
        ->get("/dashboard/people/{$this->member->uuid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/people/show')
            ->where('person.title', 'Designer')
            ->where('person.roles.0.name', 'member')
            ->where('person.email', null)
            ->where('person.projects', null)
            ->where('person.hours', null)
            ->where('person.billing', null));
});

test('you see your own hours and email, never your rate', function () {
    $task = Task::factory()->create(['project_id' => $this->project->id]);
    TimeEntry::factory()->create(['task_id' => $task->id, 'user_id' => $this->member->id, 'minutes' => 90, 'spent_on' => now()->toDateString()]);

    $this->actingAs($this->member)
        ->get("/dashboard/people/{$this->member->uuid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('person.email', $this->member->email)
            ->where('person.hours.worked', 1.5)
            ->where('person.billing', null)
            ->where('can.edit_profile', true));
});

test('the administration sees hours, rate and the billable amount', function () {
    $task = Task::factory()->create(['project_id' => $this->project->id]);
    TimeEntry::factory()->create(['task_id' => $task->id, 'user_id' => $this->member->id, 'minutes' => 120, 'spent_on' => now()->toDateString()]);

    $this->actingAs($this->admin)
        ->get("/dashboard/people/{$this->member->uuid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('person.hours.worked', 2)
            ->where('person.billing.rate', 40)
            ->where('person.billing.amount', 80)
            ->where('can.manage', true));
});

// ---------------------------------------------------------------------------
// settings
// ---------------------------------------------------------------------------

test('a person edits their public profile from settings', function () {
    $this->actingAs($this->member)
        ->post('/settings/profile', [
            'name' => 'Bruno',
            'email' => $this->member->email,
            'title' => 'Lead designer',
            'pronouns' => 'he/him',
            'bio' => 'Brand and product.',
            'timezone' => 'Europe/Madrid',
            'banner_color' => '#2385c2',
            'links' => ['https://example.com', ''],
        ])
        ->assertRedirect();

    $member = $this->member->fresh();
    expect($member->title)->toBe('Lead designer');
    expect($member->timezone)->toBe('Europe/Madrid');
    expect($member->links)->toBe(['https://example.com']);
});

test('a person uploads and removes their banner image', function () {
    Storage::fake(mediaDisk());
    $profile = ['name' => 'Bruno', 'email' => $this->member->email];

    $this->actingAs($this->member)
        ->post('/settings/profile', [...$profile, 'banner' => UploadedFile::fake()->image('banner.jpg', 1500, 500)])
        ->assertSessionHasNoErrors();

    $path = $this->member->fresh()->getRawOriginal('banner');
    expect($path)->toStartWith("users/{$this->member->id}/");
    Storage::disk(mediaDisk())->assertExists($path);

    // saving without the field keeps the banner, an empty value removes it
    $this->actingAs($this->member)->post('/settings/profile', $profile)->assertSessionHasNoErrors();
    expect($this->member->fresh()->getRawOriginal('banner'))->toBe($path);

    $this->actingAs($this->member)->post('/settings/profile', [...$profile, 'banner' => ''])->assertSessionHasNoErrors();
    expect($this->member->fresh()->getRawOriginal('banner'))->toBeNull();
    Storage::disk(mediaDisk())->assertMissing($path);
});

test('the profile shows the banner image', function () {
    $this->member->forceFill(['banner' => 'users/1/banner.jpg'])->save();

    $this->actingAs($this->colleague)
        ->get("/dashboard/people/{$this->member->uuid}")
        ->assertInertia(fn (Assert $page) => $page->where('person.banner', mediaUrl('users/1/banner.jpg')));
});

test('a banner must be an image', function () {
    Storage::fake(mediaDisk());

    $this->actingAs($this->member)
        ->post('/settings/profile', [
            'name' => 'Bruno',
            'email' => $this->member->email,
            'banner' => UploadedFile::fake()->create('banner.pdf', 10, 'application/pdf'),
        ])
        ->assertSessionHasErrors('banner');
});

test('profile settings reject bad values', function () {
    $this->actingAs($this->member)
        ->post('/settings/profile', [
            'name' => 'Bruno',
            'email' => $this->member->email,
            'timezone' => 'Mars/Olympus',
            'banner_color' => 'blue',
            'links' => ['javascript:alert(1)'],
        ])
        ->assertSessionHasErrors(['timezone', 'banner_color', 'links.0']);
});

test('the personal settings pages open for any signed-in user', function () {
    foreach (['profile', 'security', 'appearance', 'notifications'] as $page) {
        $this->actingAs($this->client)->get("/settings/{$page}")->assertOk();
    }
});

test('a muted kind of notification is not sent', function () {
    Notification::fake();

    $this->actingAs($this->member)
        ->patch('/dashboard/preferences', ['key' => 'muted_notifications', 'value' => ['tasks']])
        ->assertRedirect();

    $task = Task::factory()->create(['project_id' => $this->project->id]);
    $this->member->fresh()->notify(new TaskNotification($task, 'assigned'));
    $this->colleague->notify(new TaskNotification($task, 'assigned'));

    Notification::assertNotSentTo($this->member, TaskNotification::class);
    Notification::assertSentTo($this->colleague, TaskNotification::class);
});

test('only known notification kinds can be muted', function () {
    $this->actingAs($this->member)
        ->patch('/dashboard/preferences', ['key' => 'muted_notifications', 'value' => ['security_alerts']])
        ->assertSessionHasErrors('value.0');
});
