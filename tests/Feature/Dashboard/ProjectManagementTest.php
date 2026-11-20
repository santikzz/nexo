<?php

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

    $this->assigned = Project::factory()->create(['name' => 'App Dev 1']);
    $this->unassigned = Project::factory()->create(['name' => 'App Dev 2']);

    $this->assigned->users()->sync([$this->member->id, $this->guest->id]);
});

// ---------------------------------------------------------------------------
// access control
// ---------------------------------------------------------------------------

test('guests are redirected to login', function () {
    $this->get('/dashboard/projects')->assertRedirect('/login');
});

test('admins see every project', function () {
    $this->actingAs($this->admin)
        ->get('/dashboard/projects')
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/projects/index')
            ->has('projects.data', 2));
});

test('members only see projects they are assigned to', function () {
    $this->actingAs($this->member)
        ->get('/dashboard/projects')
        ->assertInertia(fn (Assert $page) => $page->has('projects.data', 1));
});

test('guests only see projects they are assigned to', function () {
    $this->actingAs($this->guest)
        ->get('/dashboard/projects')
        ->assertInertia(fn (Assert $page) => $page->has('projects.data', 1));
});

test('members can view an assigned project but not an unassigned one', function () {
    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->assigned->uuid}")
        ->assertOk();

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->unassigned->uuid}")
        ->assertForbidden();
});

test('admins can list every project in the manage tab', function () {
    $this->actingAs($this->admin)
        ->get('/dashboard/admin/projects')
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/admin/projects')
            ->has('projects.data', 2));
});

test('non-admins cannot access the manage tab', function () {
    $this->actingAs($this->member)->get('/dashboard/admin/projects')->assertForbidden();
});

test('non-admins cannot manage projects', function () {
    $this->actingAs($this->member)->get('/dashboard/projects/create')->assertForbidden();
    $this->actingAs($this->member)->post('/dashboard/projects', [])->assertForbidden();
    $this->actingAs($this->member)->get("/dashboard/projects/{$this->assigned->uuid}/edit")->assertForbidden();
    $this->actingAs($this->member)->post("/dashboard/projects/{$this->assigned->uuid}", [])->assertForbidden();
    $this->actingAs($this->member)->delete("/dashboard/projects/{$this->assigned->uuid}")->assertForbidden();
});

// ---------------------------------------------------------------------------
// create
// ---------------------------------------------------------------------------

test('admins can create a project and assign members', function () {
    $this->actingAs($this->admin)
        ->post('/dashboard/projects', [
            'name' => 'App Dev 3',
            'description' => 'Third project',
            'status' => 'active',
            'color' => '#3b82f6',
            'currency' => 'USD',
            'user_ids' => [$this->member->id],
        ])
        ->assertRedirect('/dashboard/projects');

    $project = Project::where('name', 'App Dev 3')->first();
    expect($project)->not->toBeNull();
    expect($project->users->pluck('id')->all())->toContain($this->member->id, $this->admin->id);
});

test('admins are always attached as members of a project', function () {
    $this->actingAs($this->admin)
        ->post('/dashboard/projects', [
            'name' => 'Admin auto-member',
            'status' => 'active',
            'color' => '#3b82f6',
            'currency' => 'USD',
            'user_ids' => [$this->member->id],
        ])
        ->assertRedirect('/dashboard/projects');

    $project = Project::where('name', 'Admin auto-member')->first();
    expect($project->users->pluck('id')->all())->toContain($this->admin->id);
});

test('store validates required fields and status', function () {
    $this->actingAs($this->admin)
        ->post('/dashboard/projects', [
            'name' => '',
            'status' => 'unknown',
        ])
        ->assertSessionHasErrors(['name', 'status']);
});

test('store rejects an invalid brand color', function () {
    $this->actingAs($this->admin)
        ->post('/dashboard/projects', [
            'name' => 'Bad Color',
            'status' => 'active',
            'color' => 'blue',
            'currency' => 'USD',
        ])
        ->assertSessionHasErrors('color');
});

test('admins can upload a project logo', function () {
    Storage::fake(mediaDisk());

    $this->actingAs($this->admin)
        ->post('/dashboard/projects', [
            'name' => 'With Logo',
            'status' => 'active',
            'color' => '#3b82f6',
            'currency' => 'USD',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])
        ->assertRedirect('/dashboard/projects');

    $project = Project::where('name', 'With Logo')->first();
    expect($project->getRawOriginal('logo_path'))->not->toBeNull();
    Storage::disk(mediaDisk())->assertExists($project->getRawOriginal('logo_path'));
});

// ---------------------------------------------------------------------------
// update
// ---------------------------------------------------------------------------

test('admins can update a project and resync members', function () {
    $edit = "/dashboard/projects/{$this->assigned->uuid}/edit";

    $this->actingAs($this->admin)
        ->from($edit)
        ->post("/dashboard/projects/{$this->assigned->uuid}", [
            'name' => 'Renamed',
            'status' => 'archived',
            'color' => '#10b981',
            'currency' => 'EUR',
            'user_ids' => [$this->guest->id],
        ])
        ->assertRedirect($edit);

    $this->assigned->refresh();
    expect($this->assigned->name)->toBe('Renamed');
    expect($this->assigned->status->value)->toBe('archived');
    expect($this->assigned->color)->toBe('#10b981');
    expect($this->assigned->users->pluck('id')->all())->toContain($this->guest->id, $this->admin->id);
});

// ---------------------------------------------------------------------------
// sidebar order (per-user)
// ---------------------------------------------------------------------------

test('a user can reorder their own sidebar projects', function () {
    $this->unassigned->users()->syncWithoutDetaching([$this->member->id]);

    $this->actingAs($this->member)
        ->post('/dashboard/projects/reorder', [
            'project_uuids' => [$this->unassigned->uuid, $this->assigned->uuid],
        ])
        ->assertRedirect();

    expect($this->member->projects()->find($this->unassigned->id)->pivot->position)->toBe(0);
    expect($this->member->projects()->find($this->assigned->id)->pivot->position)->toBe(1);
});

test('reorder only affects the acting user', function () {
    $this->unassigned->users()->syncWithoutDetaching([$this->member->id]);

    $this->actingAs($this->member)
        ->post('/dashboard/projects/reorder', [
            'project_uuids' => [$this->unassigned->uuid, $this->assigned->uuid],
        ]);

    // guest keeps the default position on the project they share with the member
    expect($this->guest->projects()->find($this->assigned->id)->pivot->position)->toBe(0);
});

test('reorder ignores projects the user cannot access', function () {
    $this->actingAs($this->member)
        ->post('/dashboard/projects/reorder', [
            'project_uuids' => [$this->unassigned->uuid],
        ])
        ->assertRedirect();

    expect($this->member->projects()->where('project_id', $this->unassigned->id)->exists())->toBeFalse();
});

test('guests cannot reorder projects', function () {
    $this->post('/dashboard/projects/reorder', ['project_uuids' => []])->assertRedirect('/login');
});

// ---------------------------------------------------------------------------
// archive (per-user sidebar visibility)
// ---------------------------------------------------------------------------

test('a member can archive an assigned project', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->assigned->uuid}/archive", ['archived' => true])
        ->assertRedirect();

    expect((bool) $this->member->projects()->find($this->assigned->id)->pivot->archived)->toBeTrue();
});

test('an admin can archive a project without an existing pivot row', function () {
    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->unassigned->uuid}/archive", ['archived' => true])
        ->assertRedirect();

    expect((bool) $this->admin->projects()->find($this->unassigned->id)->pivot->archived)->toBeTrue();
});

test('archiving only affects the acting user', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->assigned->uuid}/archive", ['archived' => true]);

    expect((bool) $this->guest->projects()->find($this->assigned->id)->pivot->archived)->toBeFalse();
});

test('a member cannot archive a project they cannot access', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->unassigned->uuid}/archive", ['archived' => true])
        ->assertForbidden();
});

test('guests cannot archive projects', function () {
    $this->post("/dashboard/projects/{$this->assigned->uuid}/archive", ['archived' => true])
        ->assertRedirect('/login');
});

// ---------------------------------------------------------------------------
// delete
// ---------------------------------------------------------------------------

test('admins can delete a project', function () {
    $this->actingAs($this->admin)
        ->delete("/dashboard/projects/{$this->assigned->uuid}")
        ->assertRedirect();

    expect(Project::find($this->assigned->id))->toBeNull();
});

test('deleting a project lands on the admin project list, never its own pages', function () {
    $this->actingAs($this->admin)
        ->from("/dashboard/projects/{$this->assigned->uuid}/edit")
        ->delete("/dashboard/projects/{$this->assigned->uuid}")
        ->assertRedirect('/dashboard/admin/projects');
});

// ---------------------------------------------------------------------------
// settings page: details, logo, members
// ---------------------------------------------------------------------------

test('saving the details without user_ids keeps the members', function () {
    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->assigned->uuid}", [
            'name' => 'Renamed',
            'status' => 'active',
            'color' => '#10b981',
            'currency' => 'USD',
        ])
        ->assertSessionHasNoErrors();

    expect($this->assigned->users()->pluck('users.id')->all())->toContain($this->member->id, $this->guest->id);
});

test('an empty logo field removes the logo', function () {
    Storage::fake(mediaDisk());
    $this->assigned->setLogo(UploadedFile::fake()->image('logo.png'));
    $this->assigned->save();
    $path = $this->assigned->getRawOriginal('logo_path');

    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->assigned->uuid}", [
            'name' => $this->assigned->name,
            'status' => 'active',
            'color' => '#10b981',
            'currency' => 'USD',
            'logo' => '',
        ])
        ->assertSessionHasNoErrors();

    expect($this->assigned->fresh()->getRawOriginal('logo_path'))->toBeNull();
    Storage::disk(mediaDisk())->assertMissing($path);
});

test('admins add members to a project', function () {
    $newcomer = User::factory()->create();
    $newcomer->assignRole('member');

    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->assigned->uuid}/members", ['user_ids' => [$newcomer->id]])
        ->assertSessionHasNoErrors();

    expect($this->assigned->users()->pluck('users.id')->all())->toContain($newcomer->id, $this->member->id, $this->guest->id);
});

test('only members and guests can be added', function () {
    $otherAdmin = User::factory()->create();
    $otherAdmin->assignRole('admin');
    $noRole = User::factory()->create();

    $this->actingAs($this->admin)
        ->post("/dashboard/projects/{$this->assigned->uuid}/members", ['user_ids' => [$noRole->id]])
        ->assertSessionHasErrors('user_ids.0');
});

test('admins remove a member, but never an admin', function () {
    $this->assigned->syncUsers([$this->member->id, $this->guest->id]);

    $this->actingAs($this->admin)
        ->delete("/dashboard/projects/{$this->assigned->uuid}/members/{$this->guest->uuid}")
        ->assertSessionHasNoErrors();

    expect($this->assigned->users()->pluck('users.id')->all())->not->toContain($this->guest->id)->toContain($this->member->id);

    $this->actingAs($this->admin)
        ->delete("/dashboard/projects/{$this->assigned->uuid}/members/{$this->admin->uuid}")
        ->assertStatus(422);

    $this->actingAs($this->admin)
        ->delete("/dashboard/projects/{$this->assigned->uuid}/members/{$this->guest->uuid}")
        ->assertNotFound();
});

test('non-admins cannot add or remove members', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->assigned->uuid}/members", ['user_ids' => [$this->guest->id]])
        ->assertForbidden();

    $this->actingAs($this->member)
        ->delete("/dashboard/projects/{$this->assigned->uuid}/members/{$this->guest->uuid}")
        ->assertForbidden();
});

test('the details page lists the members with their roles', function () {
    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->assigned->uuid}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/projects/show')
            ->has('project.members', 2)
            ->where('project.members.0.name', $this->member->name)
            ->where('project.members.0.roles.0.name', 'member')
            ->where('project.members.1.is_client', $this->guest->isClient())
            ->missing('project.members.0.permissions')
            ->missing('project.members.0.id')
            ->missing('assignableUsers')
            ->missing('permissionCatalog')
            ->where('canManage', false));
});

test('the details page gives admins the member access and the picker', function () {
    $outsider = User::factory()->create();
    $outsider->assignRole('member');

    $this->actingAs($this->admin)
        ->get("/dashboard/projects/{$this->assigned->uuid}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/projects/show')
            ->where('canManage', true)
            ->where('project.members.0.id', $this->member->id)
            ->where('project.members.0.locked', false)
            ->where('project.members.0.custom_permissions', null)
            ->has('project.members.0.permissions')
            ->where('assignableUsers', fn ($users) => collect($users)->pluck('id')->contains($outsider->id))
            ->has('permissionCatalog'));
});
