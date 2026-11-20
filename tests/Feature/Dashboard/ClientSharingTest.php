<?php

use App\Models\Document;
use App\Models\Folder;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

// what a client sees of a project: only what the team shares with the client,
// plus their own uploads. covers documents, folders and the access controls.

beforeEach(function () {
    Storage::fake(mediaPrivateDisk());

    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create();
    $this->member->assignRole('member');

    $this->client = User::factory()->create();
    $this->client->assignRole('guest');

    $this->project = Project::factory()->create();
    $this->project->users()->sync([$this->member->id, $this->client->id]);

    $this->docs = "/dashboard/projects/{$this->project->uuid}/documents";
});

function upload(): UploadedFile
{
    return UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf');
}

// ---------------------------------------------------------------------------
// creating
// ---------------------------------------------------------------------------

test('a team upload is team only unless the uploader shows it to the client', function () {
    $this->actingAs($this->member)->post($this->docs, ['type' => 'file', 'title' => 'Internal', 'file' => upload()]);
    $this->actingAs($this->member)->post($this->docs, ['type' => 'file', 'title' => 'For the client', 'file' => upload(), 'client' => 'read']);

    $internal = Document::where('title', 'Internal')->first();
    $shared = Document::where('title', 'For the client')->first();

    expect($internal->generalAccess())->toBe(['team' => 'write', 'client' => 'none']);
    expect($shared->generalAccess())->toBe(['team' => 'write', 'client' => 'read']);

    $this->actingAs($this->client)->get("/dashboard/documents/{$internal->uuid}")->assertForbidden();
    $this->actingAs($this->client)->get("/dashboard/documents/{$shared->uuid}")->assertOk();
    expect($shared->canEdit($this->client))->toBeFalse();
});

test('a client upload is always visible to the team and never to other clients', function () {
    $otherClient = User::factory()->create();
    $otherClient->assignRole('guest');
    $this->project->users()->attach($otherClient->id);

    // a crafted request cannot hide the upload from the team
    $this->actingAs($this->client)->post($this->docs, ['type' => 'file', 'title' => 'Logo', 'file' => upload(), 'client' => 'write']);

    $logo = Document::where('title', 'Logo')->first();

    expect($logo->generalAccess())->toBe(['team' => 'write', 'client' => 'none']);
    expect($logo->canView($this->member))->toBeTrue();
    expect($logo->canView($this->client))->toBeTrue();
    expect($logo->canView($otherClient))->toBeFalse();
});

// ---------------------------------------------------------------------------
// changing access
// ---------------------------------------------------------------------------

test('the creator shows a document to the client and hides it again', function () {
    $document = Document::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id]);
    $url = "/dashboard/documents/{$document->uuid}/access";

    $this->actingAs($this->member)->post($url, ['team' => 'write', 'client' => 'read'])->assertRedirect();
    expect($document->fresh()->canView($this->client))->toBeTrue();

    $this->actingAs($this->member)->post($url, ['team' => 'read', 'client' => 'none'])->assertRedirect();
    expect($document->fresh()->canView($this->client))->toBeFalse();
    expect($document->fresh()->canEdit($this->member))->toBeTrue(); // the creator keeps full access
});

test('a client cannot change access or add per-person exceptions, even on their own upload', function () {
    $own = Document::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->client->id]);

    $this->actingAs($this->client)
        ->post("/dashboard/documents/{$own->uuid}/access", ['team' => 'none', 'client' => 'write'])
        ->assertForbidden();

    $this->actingAs($this->client)
        ->post("/dashboard/documents/{$own->uuid}/invites", ['user_id' => $this->member->id, 'permission' => 'none'])
        ->assertForbidden();

    expect($own->fresh()->canView($this->member))->toBeTrue();
});

test('access rejects unknown levels', function () {
    $document = Document::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/documents/{$document->uuid}/access", ['team' => 'owner', 'client' => 'everyone'])
        ->assertSessionHasErrors(['team', 'client']);
});

test('the document page tells the team who the client is and what they may do', function () {
    $document = Document::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id, 'type' => 'file']);

    $this->actingAs($this->member)
        ->get("/dashboard/documents/{$document->uuid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('document.access', ['team' => 'write', 'client' => 'none'])
            ->where('document.can.change_access', true)
            ->where('projectClients.0.id', $this->client->id)
            ->has('projectClients', 1));
});

// ---------------------------------------------------------------------------
// folders
// ---------------------------------------------------------------------------

test('a client only sees the folders on the path to something of theirs', function () {
    $internal = Folder::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id, 'name' => 'Pricing strategy']);
    $deliverables = Folder::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id, 'name' => 'Deliverables']);
    $final = Folder::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id, 'name' => 'Final', 'parent_id' => $deliverables->id]);
    $mine = Folder::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->client->id, 'name' => 'From the client']);

    Document::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id, 'folder_id' => $internal->id]);
    Document::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id, 'folder_id' => $final->id, 'guest_read' => true]);

    expect(Folder::idsVisibleToClient($this->client))->toEqualCanonicalizing([$deliverables->id, $final->id, $mine->id]);

    $this->actingAs($this->client)
        ->get($this->docs)
        ->assertInertia(fn (Assert $page) => $page->where('folders', fn ($folders) => collect($folders)->pluck('name')->sort()->values()->all() === ['Deliverables', 'From the client']));

    $this->actingAs($this->client)->get("{$this->docs}?folder={$internal->uuid}")->assertNotFound();

    // the team keeps seeing every folder
    $this->actingAs($this->member)
        ->get($this->docs)
        ->assertInertia(fn (Assert $page) => $page->has('folders', 3));
});

test('a client cannot file a document or a folder inside a hidden folder', function () {
    $internal = Folder::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id]);

    $this->actingAs($this->client)
        ->post($this->docs, ['type' => 'file', 'title' => 'x', 'file' => upload(), 'folder' => $internal->uuid])
        ->assertSessionHasErrors('folder');

    $this->actingAs($this->client)
        ->post("/dashboard/projects/{$this->project->uuid}/folders", ['name' => 'x', 'parent' => $internal->uuid])
        ->assertSessionHasErrors('parent');
});

// ---------------------------------------------------------------------------
// custom roles
// ---------------------------------------------------------------------------

test('a custom client role sees the client side and a custom team role the team side', function () {
    Role::create(['name' => 'client-viewer', 'is_client' => true, 'feature_permissions' => [], 'project_permissions' => ['documents.view']]);
    Role::create(['name' => 'designer', 'feature_permissions' => [], 'project_permissions' => ['documents.view']]);

    $viewer = User::factory()->create();
    $viewer->assignRole('client-viewer');
    $designer = User::factory()->create();
    $designer->assignRole('designer');
    $this->project->users()->attach([$viewer->id, $designer->id]);

    $teamOnly = Document::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id]);

    expect($viewer->isClient())->toBeTrue();
    expect($teamOnly->canView($viewer))->toBeFalse();
    expect($teamOnly->canView($designer))->toBeTrue();
});

test('a client role never opens the administration, whatever is stored', function () {
    $role = Role::create(['name' => 'sneaky', 'is_client' => true, 'feature_permissions' => ['admin.users', 'vault.use']]);

    expect($role->featurePermissions())->toBe(['vault.use']);
});
