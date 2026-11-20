<?php

use App\Models\Document;
use App\Models\Folder;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake(mediaPrivateDisk());

    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create();
    $this->member->assignRole('member');

    $this->guest = User::factory()->create();
    $this->guest->assignRole('guest');

    $this->projectA = Project::factory()->create(['name' => 'Folders A']);
    $this->projectB = Project::factory()->create(['name' => 'Folders B']);

    $this->projectA->users()->sync([$this->member->id, $this->guest->id]);
});

function folderUrl(Folder $folder, string $suffix = ''): string
{
    return "/dashboard/folders/{$folder->uuid}{$suffix}";
}

// ---------------------------------------------------------------------------
// creating folders
// ---------------------------------------------------------------------------

test('any user can create a personal folder and sees it at their global root', function () {
    $this->actingAs($this->member)
        ->post('/dashboard/folders', ['name' => 'My notes'])
        ->assertRedirect();

    $folder = Folder::where('name', 'My notes')->first();
    expect($folder->project_id)->toBeNull();
    expect($folder->created_by)->toBe($this->member->id);

    $this->actingAs($this->member)->get('/dashboard/documents')
        ->assertInertia(fn (Assert $page) => $page->where('folders.0.name', 'My notes'));
});

test('assigned users can create a project folder, unassigned users cannot', function () {
    $this->actingAs($this->guest)
        ->post("/dashboard/projects/{$this->projectA->uuid}/folders", ['name' => 'Specs'])
        ->assertRedirect();

    expect(Folder::where('name', 'Specs')->first()->project_id)->toBe($this->projectA->id);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectB->uuid}/folders", ['name' => 'Nope'])
        ->assertForbidden();
});

test('a subfolder is created under its parent', function () {
    $parent = Folder::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->member->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/folders", ['name' => 'Child', 'parent' => $parent->uuid])
        ->assertRedirect();

    expect(Folder::where('name', 'Child')->first()->parent_id)->toBe($parent->id);
});

test('a cross-scope parent folder is rejected', function () {
    $personal = Folder::factory()->personal()->create(['created_by' => $this->member->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/folders", ['name' => 'x', 'parent' => $personal->uuid])
        ->assertSessionHasErrors('parent');

    $projectFolder = Folder::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->member->id]);

    $this->actingAs($this->member)
        ->post('/dashboard/folders', ['name' => 'x', 'parent' => $projectFolder->uuid])
        ->assertSessionHasErrors('parent');
});

// ---------------------------------------------------------------------------
// renaming, moving, deleting
// ---------------------------------------------------------------------------

test('only the creator or an admin may manage a project folder', function () {
    $folder = Folder::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->guest->id]);

    $this->actingAs($this->member)->put(folderUrl($folder), ['name' => 'Taken'])->assertForbidden();
    $this->actingAs($this->guest)->put(folderUrl($folder), ['name' => 'Renamed'])->assertRedirect();
    $this->actingAs($this->admin)->put(folderUrl($folder), ['name' => 'Admin renamed'])->assertRedirect();

    expect($folder->refresh()->name)->toBe('Admin renamed');
});

test('admins cannot manage another user\'s personal folder', function () {
    $folder = Folder::factory()->personal()->create(['created_by' => $this->member->id]);

    $this->actingAs($this->admin)->put(folderUrl($folder), ['name' => 'x'])->assertForbidden();
    $this->actingAs($this->admin)->delete(folderUrl($folder))->assertForbidden();
});

test('a folder cannot be moved into itself or its own subtree', function () {
    $parent = Folder::factory()->personal()->create(['created_by' => $this->member->id]);
    $child = Folder::factory()->personal()->create(['created_by' => $this->member->id, 'parent_id' => $parent->id]);

    $this->actingAs($this->member)
        ->put(folderUrl($parent), ['parent' => $parent->uuid])
        ->assertSessionHasErrors('parent');

    $this->actingAs($this->member)
        ->put(folderUrl($parent), ['parent' => $child->uuid])
        ->assertSessionHasErrors('parent');
});

test('the nesting depth cap is enforced', function () {
    $folder = Folder::factory()->personal()->create(['created_by' => $this->member->id]);

    for ($i = 0; $i < Folder::MAX_DEPTH - 1; $i++) {
        $folder = Folder::factory()->personal()->create(['created_by' => $this->member->id, 'parent_id' => $folder->id]);
    }

    $this->actingAs($this->member)
        ->post('/dashboard/folders', ['name' => 'Too deep', 'parent' => $folder->uuid])
        ->assertSessionHasErrors('parent');
});

test('deleting a folder trashes its whole subtree', function () {
    $parent = Folder::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->member->id]);
    $child = Folder::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->member->id, 'parent_id' => $parent->id]);
    $doc = Document::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->member->id, 'folder_id' => $child->id]);

    $this->actingAs($this->member)->delete(folderUrl($parent))->assertRedirect();

    expect($parent->refresh()->trashed())->toBeTrue();
    expect($child->refresh()->trashed())->toBeTrue();
    expect($doc->refresh()->trashed())->toBeTrue();
});

// ---------------------------------------------------------------------------
// browsing
// ---------------------------------------------------------------------------

test('the project index scopes documents and folders to the current folder', function () {
    $folder = Folder::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->member->id, 'name' => 'Inside']);
    $sub = Folder::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->member->id, 'parent_id' => $folder->id, 'name' => 'Sub']);
    $inside = Document::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->member->id, 'folder_id' => $folder->id, 'title' => 'Inside doc']);
    $outside = Document::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->member->id, 'title' => 'Root doc']);

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->projectA->uuid}/documents?folder={$folder->uuid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('currentFolder.uuid', $folder->uuid)
            ->where('breadcrumb.0.name', 'Inside')
            ->where('folders.0.name', 'Sub')
            ->where('documents.data.0.title', 'Inside doc')
            ->count('documents.data', 1));

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->projectA->uuid}/documents")
        ->assertInertia(fn (Assert $page) => $page
            ->where('documents.data.0.title', 'Root doc')
            ->count('documents.data', 1));
});

test('a folder of another project 404s on the project index', function () {
    $foreign = Folder::factory()->create(['project_id' => $this->projectB->id, 'created_by' => $this->admin->id]);

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->projectA->uuid}/documents?folder={$foreign->uuid}")
        ->assertNotFound();
});

test('another user\'s personal folder is invisible and 404s at the global root', function () {
    $foreign = Folder::factory()->personal()->create(['created_by' => $this->admin->id]);

    $this->actingAs($this->member)->get('/dashboard/documents')
        ->assertInertia(fn (Assert $page) => $page->count('folders', 0));

    $this->actingAs($this->member)
        ->get("/dashboard/documents?folder={$foreign->uuid}")
        ->assertNotFound();
});

test('a personal document shared with me surfaces at my global root even when the owner filed it', function () {
    $folder = Folder::factory()->personal()->create(['created_by' => $this->admin->id]);
    $doc = Document::factory()->personal()->create(['created_by' => $this->admin->id, 'folder_id' => $folder->id, 'title' => 'Shared note']);
    $doc->invitees()->attach($this->member->id, ['permission' => 'read']);

    $this->actingAs($this->member)->get('/dashboard/documents')
        ->assertInertia(fn (Assert $page) => $page->where('documents.data.0.title', 'Shared note'));

    // the owner sees it inside the folder, not at their root
    $this->actingAs($this->admin)->get('/dashboard/documents')
        ->assertInertia(fn (Assert $page) => $page->count('documents.data', 0));
});

test('searching ignores folder scoping', function () {
    $folder = Folder::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->member->id]);
    Document::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->member->id, 'folder_id' => $folder->id, 'title' => 'Hidden gem']);

    $this->actingAs($this->member)
        ->get('/dashboard/documents?search=gem')
        ->assertInertia(fn (Assert $page) => $page->where('documents.data.0.title', 'Hidden gem'));
});

// ---------------------------------------------------------------------------
// filing documents
// ---------------------------------------------------------------------------

test('a document can be created inside a folder of the same scope', function () {
    $folder = Folder::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->member->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/documents", [
            'type' => 'rich', 'title' => 'Filed', 'content' => [], 'folder' => $folder->uuid,
        ])
        ->assertRedirect();

    expect(Document::where('title', 'Filed')->first()->folder_id)->toBe($folder->id);
});

test('a scope-mismatched folder is rejected on create', function () {
    $personal = Folder::factory()->personal()->create(['created_by' => $this->member->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->projectA->uuid}/documents", [
            'type' => 'rich', 'title' => 'x', 'content' => [], 'folder' => $personal->uuid,
        ])
        ->assertSessionHasErrors('folder');
});

test('moving a personal document is creator-only, even for write invitees', function () {
    $doc = Document::factory()->personal()->create(['created_by' => $this->member->id]);
    $folder = Folder::factory()->personal()->create(['created_by' => $this->member->id]);
    $doc->invitees()->attach($this->guest->id, ['permission' => 'write']);

    $this->actingAs($this->guest)
        ->post("/dashboard/documents/{$doc->uuid}/move", ['folder' => null])
        ->assertForbidden();

    $this->actingAs($this->member)
        ->post("/dashboard/documents/{$doc->uuid}/move", ['folder' => $folder->uuid])
        ->assertRedirect();

    expect($doc->refresh()->folder_id)->toBe($folder->id);
});

test('moving a project document requires write access and a same-scope target', function () {
    $doc = Document::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->admin->id, 'member_write' => false]);
    $folder = Folder::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->admin->id]);
    $foreign = Folder::factory()->create(['project_id' => $this->projectB->id, 'created_by' => $this->admin->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/documents/{$doc->uuid}/move", ['folder' => $folder->uuid])
        ->assertForbidden();

    $doc->update(['member_write' => true]);

    $this->actingAs($this->member)
        ->post("/dashboard/documents/{$doc->uuid}/move", ['folder' => $foreign->uuid])
        ->assertSessionHasErrors('folder');

    $this->actingAs($this->member)
        ->post("/dashboard/documents/{$doc->uuid}/move", ['folder' => $folder->uuid])
        ->assertRedirect();

    expect($doc->refresh()->folder_id)->toBe($folder->id);
});
