<?php

use App\Models\Document;
use App\Models\Folder;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// personal folders shared per person, Google Drive style: the level (read or
// write) reaches every folder and document inside, and revoking closes it again.

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->owner = User::factory()->create();
    $this->owner->assignRole('member');
    $this->friend = User::factory()->create();
    $this->friend->assignRole('member');
    $this->stranger = User::factory()->create();
    $this->stranger->assignRole('member');

    $this->folder = Folder::factory()->create(['project_id' => null, 'created_by' => $this->owner->id, 'name' => 'Contracts']);
    $this->inner = Folder::factory()->create(['project_id' => null, 'created_by' => $this->owner->id, 'parent_id' => $this->folder->id, 'name' => '2027']);
    $this->doc = Document::factory()->create(['project_id' => null, 'created_by' => $this->owner->id, 'folder_id' => $this->inner->id, 'title' => 'Lease']);
});

function shareFolder(Folder $folder, User $with, string $permission = 'read')
{
    return test()->actingAs($folder->creator)
        ->post("/dashboard/folders/{$folder->uuid}/shares", ['user_id' => $with->id, 'permission' => $permission]);
}

test('a folder share reaches the documents inside, read only', function () {
    shareFolder($this->folder, $this->friend)->assertRedirect();

    expect($this->doc->fresh()->canView($this->friend))->toBeTrue();
    expect($this->doc->fresh()->canEdit($this->friend))->toBeFalse();
    expect($this->doc->fresh()->canView($this->stranger))->toBeFalse();

    // the SQL scope agrees with the resolver
    expect(Document::accessibleBy($this->friend)->pluck('id')->all())->toBe([$this->doc->id]);
});

test('write on a folder lets the person edit and add documents inside it', function () {
    shareFolder($this->folder, $this->friend, 'write');

    expect($this->doc->fresh()->canEdit($this->friend))->toBeTrue();

    $this->actingAs($this->friend)
        ->post('/dashboard/documents', ['type' => 'rich', 'title' => 'Addendum', 'content' => [], 'folder' => $this->inner->uuid])
        ->assertRedirect();

    // the owner keeps full access to what lands in their folder
    $addendum = Document::firstWhere('title', 'Addendum');
    expect($addendum->canEdit($this->owner))->toBeTrue();
});

test('a reader cannot file documents in a shared folder', function () {
    shareFolder($this->folder, $this->friend, 'read');

    $this->actingAs($this->friend)
        ->post('/dashboard/documents', ['type' => 'rich', 'title' => 'Nope', 'content' => [], 'folder' => $this->inner->uuid])
        ->assertSessionHasErrors('folder');
});

test('revoking a folder share closes everything inside it', function () {
    shareFolder($this->folder, $this->friend);
    expect($this->doc->fresh()->canView($this->friend))->toBeTrue();

    $this->actingAs($this->owner)
        ->delete("/dashboard/folders/{$this->folder->uuid}/shares/{$this->friend->id}")
        ->assertRedirect();

    expect($this->doc->fresh()->canView($this->friend))->toBeFalse();
});

test('the shared folder shows at the top of the recipient documents page', function () {
    shareFolder($this->inner, $this->friend);

    $this->actingAs($this->friend)
        ->get('/dashboard/documents')
        ->assertInertia(fn (Assert $page) => $page
            ->where('folders', fn ($folders) => collect($folders)->pluck('name')->all() === ['2027'])
            ->where('folders.0.shared_with_me', true));
});

test('only the owner shares a folder, and only personal folders are shared', function () {
    shareFolder($this->folder, $this->friend, 'write');

    $this->actingAs($this->friend)
        ->post("/dashboard/folders/{$this->folder->uuid}/shares", ['user_id' => $this->stranger->id, 'permission' => 'read'])
        ->assertForbidden();

    $project = Project::factory()->create();
    $project->users()->attach($this->owner->id);
    $projectFolder = Folder::factory()->create(['project_id' => $project->id, 'created_by' => $this->owner->id]);

    $this->actingAs($this->owner)
        ->post("/dashboard/folders/{$projectFolder->uuid}/shares", ['user_id' => $this->friend->id, 'permission' => 'read'])
        ->assertForbidden();
});

test('a client cannot pick someone outside their projects to share with', function () {
    $client = User::factory()->create();
    $client->assignRole('guest');
    $clientFolder = Folder::factory()->create(['project_id' => null, 'created_by' => $client->id]);

    $this->actingAs($client)
        ->post("/dashboard/folders/{$clientFolder->uuid}/shares", ['user_id' => $this->friend->id, 'permission' => 'read'])
        ->assertSessionHasErrors('user_id');
});

test('admins never see someone else private folder', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    expect(Folder::accessibleBy($admin)->pluck('id')->all())->toBe([]);
    expect($this->doc->fresh()->canView($admin))->toBeFalse();
});
