<?php

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Folder;
use App\Models\Project;
use App\Models\Prompt;
use App\Models\Role;
use App\Models\User;
use App\Models\Vault;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->admin = User::factory()->create(['name' => 'Ana Admin']);
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create(['name' => 'Mia Member']);
    $this->member->assignRole('member');
});

test('only admin.audit opens the audit log', function () {
    $this->get('/dashboard/admin/audit')->assertRedirect('/login');
    $this->actingAs($this->member)->get('/dashboard/admin/audit')->assertForbidden();
    $this->actingAs($this->admin)->get('/dashboard/admin/audit')->assertOk();
});

test('role and user changes are recorded with who, what and before / after', function () {
    $this->actingAs($this->admin)->post('/dashboard/admin/roles', [
        'name' => 'treasurer',
        'is_client' => false,
        'feature_permissions' => ['admin.invoices'],
        'project_permissions' => [],
    ]);

    $this->actingAs($this->admin)->post("/dashboard/users/{$this->member->uuid}", [
        'name' => $this->member->name,
        'email' => $this->member->email,
        'roles' => ['member', 'treasurer'],
    ]);

    $created = AuditLog::firstWhere('action', 'role.created');
    expect($created->actor_name)->toBe('Ana Admin');
    expect($created->subject_label)->toBe('treasurer');
    expect($created->changes['after'])->toBe(['admin.invoices']);

    $roles = AuditLog::firstWhere('action', 'user.roles_changed');
    expect($roles->subject_label)->toBe('Mia Member');
    expect($roles->changes)->toBe(['before' => ['member'], 'after' => ['member', 'treasurer']]);
});

test('project membership and access changes are recorded', function () {
    $project = Project::factory()->create(['name' => 'Website']);
    $this->actingAs($this->admin);
    $project->syncUsers([$this->member->id]);

    $document = Document::factory()->create(['project_id' => $project->id, 'created_by' => $this->admin->id, 'title' => 'Brief']);
    $this->post("/dashboard/documents/{$document->uuid}/access", ['team' => 'write', 'client' => 'read']);

    $members = AuditLog::firstWhere('action', 'project.members_changed');
    expect($members->subject_label)->toBe('Website');
    expect($members->changes['added'])->toContain('Mia Member');

    $access = AuditLog::firstWhere('action', 'document.access_changed');
    expect($access->subject_label)->toBe('Brief');
    expect($access->changes['after'])->toBe(['team' => 'write', 'client' => 'read']);
});

test('private content is recorded without its title', function () {
    $document = Document::factory()->create(['project_id' => null, 'created_by' => $this->member->id, 'title' => 'My salary']);
    $folder = Folder::factory()->create(['project_id' => null, 'created_by' => $this->member->id, 'name' => 'Medical']);
    $prompt = Prompt::factory()->for($this->member, 'owner')->create(['title' => 'Secret prompt']);
    $colleague = User::factory()->create();
    $colleague->assignRole('member');

    $this->actingAs($this->member);
    $this->post("/dashboard/documents/{$document->uuid}/invites", ['user_id' => $colleague->id, 'permission' => 'read']);
    $this->post("/dashboard/folders/{$folder->uuid}/shares", ['user_id' => $colleague->id, 'permission' => 'read']);
    $this->post("/dashboard/prompts/{$prompt->uuid}/members", ['user_id' => $colleague->id]);

    $labels = AuditLog::whereIn('action', ['document.shared', 'folder.shared', 'prompt.shared'])->pluck('subject_label');
    expect($labels)->toHaveCount(3);
    expect($labels->filter()->all())->toBe([]);
});

test('the audit page lists entries newest first and filters by category and name', function () {
    $this->actingAs($this->admin);
    AuditLog::record('role.created', null, 'designer');
    AuditLog::record('user.approved', $this->member, 'Mia Member');

    $this->get('/dashboard/admin/audit')
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/admin/audit')
            ->where('logs.data.0.action', 'user.approved')
            ->where('logs.data.1.action', 'role.created'));

    $this->get('/dashboard/admin/audit?category=role')
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.subject', 'designer'));

    $this->get('/dashboard/admin/audit?search=mia')
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.action', 'user.approved'));
});

test('deleting a user can hand their private content to someone else', function () {
    $heir = User::factory()->create(['name' => 'Hugo Heir']);
    $heir->assignRole('member');

    $document = Document::factory()->create(['project_id' => null, 'created_by' => $this->member->id]);
    $folder = Folder::factory()->create(['project_id' => null, 'created_by' => $this->member->id]);
    $prompt = Prompt::factory()->for($this->member, 'owner')->create();

    $kept = Vault::create(['owner_id' => $this->member->id, 'name' => 'Hosting']);
    $kept->members()->attach($this->member->id, ['wrapped_dek' => 'x', 'role' => 'owner']);
    $kept->members()->attach($heir->id, ['wrapped_dek' => 'y', 'role' => 'member']);
    $lost = Vault::create(['owner_id' => $this->member->id, 'name' => 'Hosting']);
    $lost->members()->attach($this->member->id, ['wrapped_dek' => 'x', 'role' => 'owner']);

    $this->actingAs($this->admin)
        ->delete("/dashboard/users/{$this->member->uuid}", ['transfer_to' => $heir->id])
        ->assertRedirect();

    expect(User::find($this->member->id))->toBeNull();
    expect($document->fresh()->created_by)->toBe($heir->id);
    expect($folder->fresh()->created_by)->toBe($heir->id);
    expect($prompt->fresh()->user_id)->toBe($heir->id);
    expect($document->fresh()->canEdit($heir))->toBeTrue();

    // a vault key can only go to someone who already holds it
    expect($kept->fresh()->owner_id)->toBe($heir->id);
    expect(Vault::find($lost->id))->toBeNull();

    expect(AuditLog::firstWhere('action', 'user.deleted')->changes)->toBe(['transferred_to' => 'Hugo Heir']);
});

test('the transfer target must be an accepted account other than the deleted one', function () {
    $this->actingAs($this->admin)
        ->delete("/dashboard/users/{$this->member->uuid}", ['transfer_to' => $this->member->id])
        ->assertSessionHasErrors('transfer_to');

    expect(User::find($this->member->id))->not->toBeNull();
});
