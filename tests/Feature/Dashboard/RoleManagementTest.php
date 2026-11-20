<?php

use App\Enums\Permission;
use App\Models\Project;
use App\Models\Role;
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
});

function rolePayload(array $overrides = []): array
{
    return [
        'name' => 'Treasurer',
        'color' => '#2385c2',
        'is_client' => false,
        'feature_permissions' => ['admin.invoices', 'documents.use'],
        'project_permissions' => [],
        ...$overrides,
    ];
}

// ---------------------------------------------------------------------------
// access
// ---------------------------------------------------------------------------

test('guests are redirected and people without admin.roles are refused', function () {
    $this->get('/dashboard/admin/roles')->assertRedirect('/login');
    $this->actingAs($this->member)->get('/dashboard/admin/roles')->assertForbidden();
    $this->actingAs($this->member)->post('/dashboard/admin/roles', rolePayload())->assertForbidden();
});

test('the roles page lists every role with its holders and abilities', function () {
    $this->actingAs($this->admin)
        ->get('/dashboard/admin/roles')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/admin/roles/index')
            ->has('roles', 3)
            ->where('roles.0.name', 'admin')
            ->where('roles.0.can.update', false)
            ->where('roles.1.name', 'guest')
            ->where('roles.1.is_client', true)
            ->where('roles.2.users_count', 1));
});

// ---------------------------------------------------------------------------
// create / update / delete
// ---------------------------------------------------------------------------

test('an admin creates a role and a user holding it gets its bundle', function () {
    $this->actingAs($this->admin)->post('/dashboard/admin/roles', rolePayload())->assertRedirect('/dashboard/admin/roles');

    $role = Role::firstWhere('name', 'Treasurer');
    expect($role->featurePermissions())->toBe(['documents.use', 'admin.invoices']);
    expect($role->color)->toBe('#2385c2');

    $this->member->assignRole('Treasurer');
    expect($this->member->fresh()->allows(Permission::AdminInvoices))->toBeTrue();
});

test('role validation rejects bad names, colors and unknown permissions', function () {
    $this->actingAs($this->admin)
        ->post('/dashboard/admin/roles', rolePayload([
            'name' => '',
            'color' => 'blue',
            'feature_permissions' => ['nope'],
            'project_permissions' => ['tasks.fly'],
        ]))
        ->assertSessionHasErrors(['name', 'color', 'feature_permissions.0', 'project_permissions.0']);

    $this->actingAs($this->admin)
        ->post('/dashboard/admin/roles', rolePayload(['name' => 'member']))
        ->assertSessionHasErrors('name');
});

test('a client role cannot open the administration', function () {
    $this->actingAs($this->admin)
        ->post('/dashboard/admin/roles', rolePayload(['name' => 'Client lead', 'is_client' => true]))
        ->assertSessionHasErrors('feature_permissions');

    expect(Role::where('name', 'Client lead')->exists())->toBeFalse();
});

test('editing a role changes what its holders can do right away', function () {
    $role = Role::create(['name' => 'helper', 'feature_permissions' => ['todo.use'], 'project_permissions' => ['tasks.view']]);
    $project = Project::factory()->create();
    $holder = User::factory()->create();
    $holder->assignRole('helper');
    $project->users()->attach($holder->id);

    expect($holder->projectPermissions($project))->toBe(['tasks.view']); // warms the cache

    $this->actingAs($this->admin)
        ->put("/dashboard/admin/roles/{$role->id}", rolePayload(['name' => 'helper', 'feature_permissions' => ['todo.use'], 'project_permissions' => ['tasks.view', 'tasks.manage']]))
        ->assertRedirect('/dashboard/admin/roles');

    expect($holder->fresh()->projectPermissions($project))->toBe(['tasks.view', 'tasks.manage']);
});

test('built-in roles keep their name and client flag, and cannot be deleted', function () {
    $guest = Role::firstWhere('name', 'guest');

    $this->actingAs($this->admin)
        ->put("/dashboard/admin/roles/{$guest->id}", rolePayload(['name' => 'renamed', 'is_client' => false, 'feature_permissions' => ['vault.use']]))
        ->assertRedirect();

    $guest->refresh();
    expect($guest->name)->toBe('guest');
    expect($guest->isClient())->toBeTrue();
    expect($guest->featurePermissions())->toBe(['vault.use']);

    $this->actingAs($this->admin)->delete("/dashboard/admin/roles/{$guest->id}")->assertForbidden();
});

test('the super admin role is locked', function () {
    $admin = Role::firstWhere('name', 'admin');

    $this->actingAs($this->admin)->get("/dashboard/admin/roles/{$admin->id}/edit")->assertForbidden();
    $this->actingAs($this->admin)->put("/dashboard/admin/roles/{$admin->id}", rolePayload(['name' => 'admin']))->assertForbidden();
    $this->actingAs($this->admin)->delete("/dashboard/admin/roles/{$admin->id}")->assertForbidden();
});

test('deleting a custom role takes it away from its holders', function () {
    $role = Role::create(['name' => 'temp', 'feature_permissions' => ['todo.use']]);
    $this->member->assignRole('temp');

    $this->actingAs($this->admin)->delete("/dashboard/admin/roles/{$role->id}")->assertRedirect('/dashboard/admin/roles');

    expect(Role::find($role->id))->toBeNull();
    expect($this->member->fresh()->getRoleNames()->all())->toBe(['member']);
});

// ---------------------------------------------------------------------------
// anti-escalation
// ---------------------------------------------------------------------------

test('a roles manager cannot create a role stronger than themselves', function () {
    Role::create(['name' => 'role-manager', 'feature_permissions' => ['admin.roles', 'documents.use'], 'project_permissions' => ['tasks.view']]);
    $manager = User::factory()->create();
    $manager->assignRole('role-manager');

    // admin.invoices is not theirs to give
    $this->actingAs($manager)->post('/dashboard/admin/roles', rolePayload())->assertForbidden();

    // nor a project ability they do not hold
    $this->actingAs($manager)
        ->post('/dashboard/admin/roles', rolePayload(['feature_permissions' => ['documents.use'], 'project_permissions' => ['tasks.manage']]))
        ->assertForbidden();

    // within their own bundle it works
    $this->actingAs($manager)
        ->post('/dashboard/admin/roles', rolePayload(['name' => 'reader', 'feature_permissions' => ['documents.use'], 'project_permissions' => ['tasks.view']]))
        ->assertRedirect();
    expect(Role::where('name', 'reader')->exists())->toBeTrue();
});

test('nobody edits a role they hold', function () {
    $role = Role::create(['name' => 'role-manager', 'feature_permissions' => ['admin.roles']]);
    $manager = User::factory()->create();
    $manager->assignRole('role-manager');

    $this->actingAs($manager)
        ->put("/dashboard/admin/roles/{$role->id}", rolePayload(['name' => 'role-manager', 'feature_permissions' => ['admin.roles']]))
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// several roles per user
// ---------------------------------------------------------------------------

test('an admin gives one user several roles and they add up', function () {
    Role::create(['name' => 'treasurer', 'feature_permissions' => ['admin.invoices']]);

    $this->actingAs($this->admin)
        ->post("/dashboard/users/{$this->member->uuid}", [
            'name' => $this->member->name,
            'email' => $this->member->email,
            'roles' => ['member', 'treasurer'],
        ])
        ->assertRedirect('/dashboard/admin/users');

    $member = $this->member->fresh();
    expect($member->getRoleNames()->sort()->values()->all())->toBe(['member', 'treasurer']);
    expect($member->allows(Permission::AdminInvoices))->toBeTrue();
    expect($member->allows(Permission::TodoUse))->toBeTrue();
});

test('a user can be left without roles and then opens nothing', function () {
    $this->actingAs($this->admin)
        ->post("/dashboard/users/{$this->member->uuid}", [
            'name' => $this->member->name,
            'email' => $this->member->email,
            'roles' => [],
        ])
        ->assertRedirect();

    expect($this->member->fresh()->featurePermissions())->toBe([]);
});
