<?php

use App\Enums\Permission;
use App\Enums\ProjectPermission;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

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
});

// ---------------------------------------------------------------------------
// role defaults
// ---------------------------------------------------------------------------

test('role defaults give members everything and guests the client subset', function () {
    expect($this->member->projectPermissions($this->project))->toBe(ProjectPermission::values());
    expect($this->guest->projectPermissions($this->project))->toBe(ProjectPermission::defaultsFor('guest'));

    expect($this->guest->canInProject($this->project, ProjectPermission::IssuesCreate))->toBeTrue();
    expect($this->guest->canInProject($this->project, ProjectPermission::TasksView))->toBeFalse();
    expect($this->guest->canInProject($this->project, ProjectPermission::IssuesInternal))->toBeFalse();

    expect($this->guest->allows(Permission::VaultUse))->toBeTrue();
    expect($this->guest->allows(Permission::TimesheetView))->toBeFalse();
    expect($this->member->allows(Permission::TimesheetView))->toBeTrue();
});

test('admins hold every permission everywhere', function () {
    $other = Project::factory()->create();

    expect($this->admin->projectPermissions($other))->toBe(ProjectPermission::values());
    expect($this->admin->featurePermissions())->toBe(Permission::values());
});

test('a user outside a project holds nothing in it', function () {
    $other = Project::factory()->create();

    expect($this->member->projectPermissions($other))->toBe([]);
    expect($this->member->projectIdsWith(ProjectPermission::TasksView))->toBe([$this->project->id]);
});

// ---------------------------------------------------------------------------
// sidebar
// ---------------------------------------------------------------------------

test('guests see their projects in the sidebar with only the sections they may open', function () {
    $this->actingAs($this->guest)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->has('navProjects', 1)
            ->where('navProjects.0.uuid', $this->project->uuid)
            ->where('navProjects.0.permissions', ProjectPermission::defaultsFor('guest'))
            ->where('auth.user.permissions', Permission::defaultsFor('guest')));
});

test('the dashboard home hides task widgets from users without task access', function () {
    $this->actingAs($this->guest)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.tasks', false)
            ->where('can.calendar', false));

    $this->actingAs($this->member)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('can.tasks', true));
});

// ---------------------------------------------------------------------------
// feature gates
// ---------------------------------------------------------------------------

test('feature routes are closed to users without the permission', function () {
    $this->actingAs($this->guest)->get('/dashboard/timesheet')->assertForbidden();
    $this->actingAs($this->guest)->get('/dashboard/calendar')->assertForbidden();
    $this->actingAs($this->guest)->get('/dashboard/prompts')->assertForbidden();
    $this->actingAs($this->guest)->get('/dashboard/todo')->assertForbidden();

    // the client-facing features stay open
    $this->actingAs($this->guest)->get('/dashboard/documents')->assertOk();
    $this->actingAs($this->guest)->get('/dashboard/issues')->assertOk();
});

test('an admin can grant a feature to one user beyond the role defaults', function () {
    $this->actingAs($this->admin)
        ->put("/dashboard/users/{$this->guest->uuid}/permissions", [
            'permissions' => [Permission::CalendarUse->value],
        ])
        ->assertRedirect();

    $this->guest->refresh();
    expect($this->guest->permissions)->toBe([Permission::CalendarUse->value]);
    expect($this->guest->allows(Permission::CalendarUse))->toBeTrue();
    expect($this->guest->allows(Permission::VaultUse))->toBeFalse();

    $this->actingAs($this->guest)->get('/dashboard/calendar')->assertOk();
    $this->actingAs($this->guest)->get('/dashboard/vault')->assertForbidden();
});

test('a null override restores the role defaults', function () {
    $this->guest->update(['permissions' => []]);

    $this->actingAs($this->admin)
        ->put("/dashboard/users/{$this->guest->uuid}/permissions", ['permissions' => null])
        ->assertRedirect();

    expect($this->guest->refresh()->permissions)->toBeNull();
    expect($this->guest->allows(Permission::VaultUse))->toBeTrue();
});

test('a null override cannot hand back features the actor does not hold', function () {
    $people = Role::create(['name' => 'people', 'feature_permissions' => [Permission::AdminUsers->value, Permission::TodoUse->value]]);
    $delegate = User::factory()->create();
    $delegate->assignRole($people);

    // a member whose roles grant more features than the delegate holds
    $this->member->update(['permissions' => [Permission::TodoUse->value]]);

    $this->actingAs($delegate)
        ->put("/dashboard/users/{$this->member->uuid}/permissions", ['permissions' => null])
        ->assertForbidden();

    expect($this->member->refresh()->permissions)->toBe([Permission::TodoUse->value]);
});

test('nobody changes their own feature access', function () {
    $people = Role::create(['name' => 'people', 'feature_permissions' => [Permission::AdminUsers->value]]);
    $delegate = User::factory()->create(['permissions' => []]);
    $delegate->assignRole($people);

    $this->actingAs($delegate)
        ->put("/dashboard/users/{$delegate->uuid}/permissions", ['permissions' => null])
        ->assertStatus(422);

    expect($delegate->refresh()->permissions)->toBe([]);
});

test('feature overrides reject unknown permissions and admin targets', function () {
    $this->actingAs($this->admin)
        ->put("/dashboard/users/{$this->guest->uuid}/permissions", ['permissions' => ['nope.nope']])
        ->assertSessionHasErrors('permissions.0');

    $this->actingAs($this->admin)
        ->put("/dashboard/users/{$this->admin->uuid}/permissions", ['permissions' => []])
        ->assertStatus(422);
});

test('only admins change feature permissions', function () {
    $this->actingAs($this->member)
        ->put("/dashboard/users/{$this->guest->uuid}/permissions", ['permissions' => []])
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// project permission overrides
// ---------------------------------------------------------------------------

test('an admin can open tasks to a guest in one project', function () {
    $url = "/dashboard/projects/{$this->project->uuid}/tasks";
    $this->actingAs($this->guest)->get($url)->assertForbidden();

    $this->actingAs($this->admin)
        ->put("/dashboard/projects/{$this->project->uuid}/members/{$this->guest->uuid}/permissions", [
            'permissions' => [...ProjectPermission::defaultsFor('guest'), ProjectPermission::TasksView->value],
        ])
        ->assertRedirect();

    $this->actingAs($this->guest)
        ->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

    // view only: writing is still refused
    $this->actingAs($this->guest)
        ->post($url, ['title' => 'Nope', 'status' => 'todo', 'priority' => 'low'])
        ->assertForbidden();

    $task = Task::factory()->create(['project_id' => $this->project->id]);
    $this->actingAs($this->guest)->get("{$url}/{$task->uuid}/children")->assertOk();
    $this->actingAs($this->guest)->delete("{$url}/{$task->uuid}")->assertForbidden();
});

test('an admin can take issues away from a member in one project', function () {
    $this->actingAs($this->admin)
        ->put("/dashboard/projects/{$this->project->uuid}/members/{$this->member->uuid}/permissions", [
            'permissions' => [ProjectPermission::TasksView->value, ProjectPermission::TasksManage->value],
        ])
        ->assertRedirect();

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->project->uuid}/issues")
        ->assertForbidden();

    // the global overview and the sidebar badge follow the same rule
    Issue::factory()->create(['project_id' => $this->project->id]);
    $this->actingAs($this->member)
        ->get('/dashboard/issues')
        ->assertInertia(fn (Assert $page) => $page->has('issues', 0));

    // tasks keep working
    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->project->uuid}/tasks")
        ->assertOk();
});

test('a project override does not leak into other projects', function () {
    $other = Project::factory()->create();
    $other->users()->sync([$this->guest->id]);

    $this->project->setMemberPermissions($this->guest, ProjectPermission::values());

    expect($this->guest->canInProject($this->project, ProjectPermission::TasksManage))->toBeTrue();
    expect($this->guest->canInProject($other, ProjectPermission::TasksManage))->toBeFalse();
});

test('project overrides are admin-only and target real members', function () {
    $outsider = User::factory()->create();
    $outsider->assignRole('member');

    $this->actingAs($this->member)
        ->put("/dashboard/projects/{$this->project->uuid}/members/{$this->guest->uuid}/permissions", ['permissions' => []])
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->put("/dashboard/projects/{$this->project->uuid}/members/{$outsider->uuid}/permissions", ['permissions' => []])
        ->assertNotFound();

    $this->actingAs($this->admin)
        ->put("/dashboard/projects/{$this->project->uuid}/members/{$this->guest->uuid}/permissions", ['permissions' => ['bogus']])
        ->assertSessionHasErrors('permissions.0');
});

test('resyncing members keeps an existing override', function () {
    $this->project->setMemberPermissions($this->guest, [ProjectPermission::IssuesView->value]);

    $this->project->syncUsers([$this->member->id, $this->guest->id]);

    expect($this->guest->fresh()->projectPermissions($this->project))->toBe([ProjectPermission::IssuesView->value]);
});

test('the project edit page exposes each member effective permissions', function () {
    $this->project->setMemberPermissions($this->guest, [ProjectPermission::IssuesView->value]);

    $this->actingAs($this->admin)
        ->get("/dashboard/projects/{$this->project->uuid}/edit")
        ->assertInertia(fn (Assert $page) => $page
            ->has('permissionCatalog', count(ProjectPermission::values()))
            ->where('project.users', fn ($users) => collect($users)
                ->firstWhere('id', $this->guest->id)['permissions'] === [ProjectPermission::IssuesView->value]));
});

// ---------------------------------------------------------------------------
// documents follow the project permission
// ---------------------------------------------------------------------------

test('a member without documents.view no longer sees the project documents', function () {
    $this->project->setMemberPermissions($this->member, [ProjectPermission::TasksView->value]);

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->project->uuid}/documents")
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// roles as permission bundles
// ---------------------------------------------------------------------------

test('a user without a role holds nothing', function () {
    $nobody = User::factory()->create();

    expect($nobody->featurePermissions())->toBe([]);

    $this->actingAs($nobody)->get('/dashboard/documents')->assertForbidden();
    $this->actingAs($nobody)->get('/dashboard/timesheet')->assertForbidden();
});

test('members never hold admin permissions', function () {
    expect($this->member->featurePermissions())->toBe(Permission::featureValues());

    $this->actingAs($this->member)->get('/dashboard/admin/users')->assertForbidden();
    $this->actingAs($this->member)->get('/dashboard/admin/invoices')->assertForbidden();
});

test('custom roles grant their stored bundle and several roles add up', function () {
    Role::create(['name' => 'treasurer', 'feature_permissions' => [Permission::AdminInvoices->value]]);
    Role::create(['name' => 'client', 'feature_permissions' => [], 'project_permissions' => [ProjectPermission::IssuesView->value]]);

    $user = User::factory()->create();
    $user->assignRole('client', 'treasurer');
    $this->project->users()->attach($user->id);

    expect($user->featurePermissions())->toBe([Permission::AdminInvoices->value]);
    expect($user->projectPermissions($this->project))->toBe([ProjectPermission::IssuesView->value]);
    expect($user->allows(Permission::DocumentsUse))->toBeFalse();
});

test('a stored bundle drops values that are not in the catalog', function () {
    $role = Role::create(['name' => 'legacy', 'feature_permissions' => ['gone.away', Permission::TodoUse->value]]);

    expect($role->featurePermissions())->toBe([Permission::TodoUse->value]);
});

test('a delegated admin opens only their own module', function () {
    Role::create(['name' => 'treasurer', 'feature_permissions' => [Permission::AdminInvoices->value]]);

    $treasurer = User::factory()->create();
    $treasurer->assignRole('member', 'treasurer');

    $this->actingAs($treasurer)->get('/dashboard/admin/invoices')->assertOk();
    $this->actingAs($treasurer)->get("/dashboard/projects/{$this->project->uuid}/invoices")->assertOk();

    $this->actingAs($treasurer)->get('/dashboard/admin/users')->assertForbidden();
    $this->actingAs($treasurer)->get('/dashboard/admin/tags')->assertForbidden();
    $this->actingAs($treasurer)->get('/dashboard/admin/general')->assertForbidden();
    $this->actingAs($treasurer)->get('/dashboard/projects/create')->assertForbidden();
});

test('admin.projects reaches every project but not its finances', function () {
    Role::create(['name' => 'project-lead', 'feature_permissions' => [Permission::AdminProjects->value]]);

    $lead = User::factory()->create();
    $lead->assignRole('project-lead');
    $other = Project::factory()->create();

    expect($lead->projectPermissions($other))->toBe(ProjectPermission::values());

    $this->actingAs($lead)->get("/dashboard/projects/{$other->uuid}/edit")->assertOk();
    $this->actingAs($lead)->get("/dashboard/projects/{$other->uuid}/invoices")->assertForbidden();
});

test('the old super role no longer bypasses every check', function () {
    Role::create(['name' => 'super']);

    $user = User::factory()->create();
    $user->assignRole('super');

    $this->actingAs($user)->get('/dashboard/admin/users')->assertForbidden();
});

// ---------------------------------------------------------------------------
// anti-escalation
// ---------------------------------------------------------------------------

test('a delegated user admin cannot take over a stronger account', function () {
    Role::create(['name' => 'people', 'feature_permissions' => [Permission::AdminUsers->value]]);

    $people = User::factory()->create();
    $people->assignRole('member', 'people');

    $this->actingAs($people)
        ->get("/dashboard/users/{$this->member->uuid}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('roles', fn ($roles) => ! collect($roles)->contains('admin')));

    $this->actingAs($people)->get("/dashboard/users/{$this->admin->uuid}/edit")->assertForbidden();
    $this->actingAs($people)->delete("/dashboard/users/{$this->admin->uuid}")->assertForbidden();

    $this->actingAs($people)
        ->post("/dashboard/users/{$this->member->uuid}", [
            'name' => $this->member->name,
            'email' => $this->member->email,
            'roles' => ['admin'],
        ])
        ->assertSessionHasErrors('roles.0');

    expect($this->member->fresh()->isAdmin())->toBeFalse();
});

test('a delegated user admin cannot grant a feature they do not hold', function () {
    Role::create(['name' => 'people', 'feature_permissions' => [Permission::AdminUsers->value, Permission::DocumentsUse->value]]);
    Role::create(['name' => 'client', 'feature_permissions' => []]);

    $people = User::factory()->create();
    $people->assignRole('people');
    $client = User::factory()->create();
    $client->assignRole('client');

    $this->actingAs($people)
        ->put("/dashboard/users/{$client->uuid}/permissions", ['permissions' => [Permission::CalendarUse->value]])
        ->assertForbidden();

    $this->actingAs($people)
        ->put("/dashboard/users/{$client->uuid}/permissions", ['permissions' => [Permission::DocumentsUse->value]])
        ->assertRedirect();

    expect($client->fresh()->allows(Permission::DocumentsUse))->toBeTrue();
});

test('feature overrides never carry admin permissions', function () {
    $this->actingAs($this->admin)
        ->put("/dashboard/users/{$this->member->uuid}/permissions", ['permissions' => [Permission::AdminUsers->value]])
        ->assertSessionHasErrors('permissions.0');

    // a stale value in the column is ignored too
    $this->member->update(['permissions' => [Permission::AdminUsers->value]]);
    expect($this->member->fresh()->allows(Permission::AdminUsers))->toBeFalse();
});

test('nobody changes their own role', function () {
    $this->actingAs($this->admin)
        ->post("/dashboard/users/{$this->admin->uuid}", [
            'name' => $this->admin->name,
            'email' => $this->admin->email,
            'roles' => ['member'],
        ])
        ->assertStatus(422);

    expect($this->admin->fresh()->isAdmin())->toBeTrue();
});
