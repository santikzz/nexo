<?php

use App\Enums\DocumentType;
use App\Models\Document;
use App\Models\Folder;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    // documents live on the private disk; faking it lets presenters build signed urls.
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

    $this->projectA = Project::factory()->create(['name' => 'Docs A']);
    $this->projectB = Project::factory()->create(['name' => 'Docs B']);

    $this->projectA->users()->sync([$this->member->id, $this->guest->id]);
});

// a project's documents collection url (index + create).
function projectDocsUrl(Project $project): string
{
    return "/dashboard/projects/{$project->uuid}/documents";
}

// a single document's top-level url (works for project and personal documents).
function docUrl(Document $document, string $suffix = ''): string
{
    return "/dashboard/documents/{$document->uuid}{$suffix}";
}

// ---------------------------------------------------------------------------
// project documents - access & listing
// ---------------------------------------------------------------------------

test('unauthenticated requests are redirected to login', function () {
    $this->get(projectDocsUrl($this->projectA))->assertRedirect('/login');
});

test('assigned members and guests can list a project\'s documents', function () {
    $this->actingAs($this->member)->get(projectDocsUrl($this->projectA))->assertOk();
    $this->actingAs($this->guest)->get(projectDocsUrl($this->projectA))->assertOk();
});

test('admins can list documents of any project', function () {
    $this->actingAs($this->admin)->get(projectDocsUrl($this->projectB))->assertOk();
});

test('users cannot list documents of a project they are not assigned to', function () {
    $this->actingAs($this->member)->get(projectDocsUrl($this->projectB))->assertForbidden();
    $this->actingAs($this->guest)->get(projectDocsUrl($this->projectB))->assertForbidden();
});

// ---------------------------------------------------------------------------
// project documents - create & defaults
// ---------------------------------------------------------------------------

test('any assigned user can create a project document', function () {
    foreach ([$this->admin, $this->member, $this->guest] as $i => $user) {
        $this->actingAs($user)
            ->post(projectDocsUrl($this->projectA), ['type' => 'rich', 'title' => "Doc {$i}", 'content' => []])
            ->assertRedirect();
    }

    $document = Document::where('title', 'Doc 2')->first();
    expect($document->created_by)->toBe($this->guest->id);
    expect($document->type)->toBe(DocumentType::Rich);
    expect($document->project_id)->toBe($this->projectA->id);
});

test('a user cannot create a document in a project they are not assigned to', function () {
    $this->actingAs($this->guest)
        ->post(projectDocsUrl($this->projectB), ['type' => 'rich', 'title' => 'x', 'content' => []])
        ->assertForbidden();
});

test('members can read and write project documents by default', function () {
    $document = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
    ]);

    // writers open straight into the editor (redirected from the read view).
    $this->actingAs($this->member)->get(docUrl($document))->assertRedirect(docUrl($document, '/edit'));
    $this->actingAs($this->member)
        ->post(docUrl($document), ['title' => 'Edited by member', 'content' => []])
        ->assertRedirect();

    expect($document->refresh()->title)->toBe('Edited by member');
});

test('guests cannot read project documents by default', function () {
    $document = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
    ]);

    $this->actingAs($this->guest)->get(docUrl($document))->assertForbidden();
});

// ---------------------------------------------------------------------------
// project documents - visibility matrix
// ---------------------------------------------------------------------------

test('a guest can view a project document only when shared with guests', function () {
    $shared = Document::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->admin->id, 'guest_read' => true]);
    $hidden = Document::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->admin->id, 'guest_read' => false]);

    $this->actingAs($this->guest)->get(docUrl($shared))->assertOk();
    $this->actingAs($this->guest)->get(docUrl($hidden))->assertForbidden();
});

test('admins and the creator can always view a fully private project document', function () {
    $document = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->guest->id,
        'member_read' => false,
        'member_write' => false,
        'guest_read' => false,
        'guest_write' => false,
    ]);

    // both have edit rights here, so the read view redirects them into the editor.
    $this->actingAs($this->admin)->get(docUrl($document))->assertRedirect(docUrl($document, '/edit'));
    $this->actingAs($this->guest)->get(docUrl($document))->assertRedirect(docUrl($document, '/edit'));
    $this->actingAs($this->member)->get(docUrl($document))->assertForbidden();
});

test('a member without write access cannot update a project document', function () {
    $document = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
        'member_write' => false,
    ]);

    $this->actingAs($this->member)
        ->post(docUrl($document), ['title' => 'Nope', 'content' => []])
        ->assertForbidden();
});

test('only an admin or the creator may change the general access', function () {
    $document = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
        'member_write' => true,
        'guest_read' => false,
    ]);

    // a content save never touches the sharing flags.
    $this->actingAs($this->member)
        ->post(docUrl($document), ['title' => $document->title, 'content' => [], 'guest_read' => true])
        ->assertRedirect();
    expect($document->refresh()->guest_read)->toBeFalse();

    // a member with write access still cannot change who sees it.
    $this->actingAs($this->member)
        ->post(docUrl($document, '/access'), ['team' => 'write', 'client' => 'read'])
        ->assertForbidden();

    // an admin can.
    $this->actingAs($this->admin)
        ->post(docUrl($document, '/access'), ['team' => 'write', 'client' => 'read'])
        ->assertRedirect();
    expect($document->refresh()->guest_read)->toBeTrue();
});

// ---------------------------------------------------------------------------
// project documents - delete
// ---------------------------------------------------------------------------

test('the creator can delete their own project document', function () {
    $document = Document::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->guest->id]);

    $this->actingAs($this->guest)->delete(docUrl($document))->assertRedirect();
    expect(Document::find($document->id))->toBeNull();
});

test('a non-creator member cannot delete a project document even with write access', function () {
    $document = Document::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->admin->id, 'member_write' => true]);

    $this->actingAs($this->member)->delete(docUrl($document))->assertForbidden();
    expect(Document::find($document->id))->not->toBeNull();
});

test('an admin can delete any project document', function () {
    $document = Document::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->guest->id]);

    $this->actingAs($this->admin)->delete(docUrl($document))->assertRedirect();
    expect(Document::find($document->id))->toBeNull();
});

// ---------------------------------------------------------------------------
// validation
// ---------------------------------------------------------------------------

test('a document requires a title', function () {
    $this->actingAs($this->member)
        ->post(projectDocsUrl($this->projectA), ['type' => 'rich', 'content' => []])
        ->assertSessionHasErrors('title');
});

test('an invalid document type is rejected', function () {
    $this->actingAs($this->member)
        ->post(projectDocsUrl($this->projectA), ['type' => 'video', 'title' => 'x'])
        ->assertSessionHasErrors('type');
});

test('a file document requires an uploaded file', function () {
    $this->actingAs($this->member)
        ->post(projectDocsUrl($this->projectA), ['type' => 'file', 'title' => 'x'])
        ->assertSessionHasErrors('file');
});

// ---------------------------------------------------------------------------
// media
// ---------------------------------------------------------------------------

test('uploading a file document stores the file on the private disk and saves the raw path', function () {
    $this->actingAs($this->member)->post(projectDocsUrl($this->projectA), [
        'type' => 'file',
        'title' => 'Spec',
        'file' => UploadedFile::fake()->create('spec.pdf', 100, 'application/pdf'),
    ])->assertRedirect();

    $document = Document::where('title', 'Spec')->first();
    $path = $document->getRawOriginal('file_path');

    expect($document->type)->toBe(DocumentType::File);
    expect($document->file_name)->toBe('spec.pdf');
    expect($path)->not->toBeNull();
    Storage::disk(mediaPrivateDisk())->assertExists($path);
});

test('a file document can be downloaded by a user with access', function () {
    $this->actingAs($this->member)->post(projectDocsUrl($this->projectA), [
        'type' => 'file',
        'title' => 'Spec',
        'file' => UploadedFile::fake()->create('spec.pdf', 100, 'application/pdf'),
    ]);

    $document = Document::where('title', 'Spec')->first();

    $this->actingAs($this->member)
        ->get(docUrl($document, '/download'))
        ->assertOk()
        ->assertDownload('spec.pdf');
});

test('a file document is served through signed urls, never a public one', function () {
    $document = Document::factory()->file()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
    ]);

    $this->actingAs($this->member)
        ->get(docUrl($document))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            // faked disk signs with ?expiration=, real local/cloud disks with signature/expires.
            ->where('document.preview_url', fn ($url) => str_contains($url, 'expiration='))
            ->where('document.download_url', fn ($url) => str_contains($url, 'expiration='))
            ->missing('document.file_url')
        );
});

// ---------------------------------------------------------------------------
// personal documents (no project)
// ---------------------------------------------------------------------------

test('any authenticated user can create a personal document', function () {
    $this->actingAs($this->guest)
        ->post('/dashboard/documents', ['type' => 'rich', 'title' => 'My notes', 'content' => []])
        ->assertRedirect();

    $document = Document::where('title', 'My notes')->first();
    expect($document->project_id)->toBeNull();
    expect($document->created_by)->toBe($this->guest->id);
    expect($document->isPersonal())->toBeTrue();
});

test('a personal document is private to its creator, even from admins', function () {
    $document = Document::factory()->personal()->create(['created_by' => $this->guest->id]);

    // the creator opens straight into the editor; everyone else is locked out.
    $this->actingAs($this->guest)->get(docUrl($document))->assertRedirect(docUrl($document, '/edit'));
    $this->actingAs($this->admin)->get(docUrl($document))->assertForbidden();
    $this->actingAs($this->member)->get(docUrl($document))->assertForbidden();
});

test('an invited user can read a personal document but not edit it without write', function () {
    $document = Document::factory()->personal()->create(['created_by' => $this->guest->id]);
    $document->invitees()->attach($this->member->id, ['permission' => 'read']);

    $this->actingAs($this->member)->get(docUrl($document))->assertOk();
    $this->actingAs($this->member)
        ->post(docUrl($document), ['title' => 'Nope', 'content' => []])
        ->assertForbidden();
});

test('an invited user with write access can edit a personal document', function () {
    $document = Document::factory()->personal()->create(['created_by' => $this->guest->id]);
    $document->invitees()->attach($this->member->id, ['permission' => 'write']);

    $this->actingAs($this->member)
        ->post(docUrl($document), ['title' => 'Edited by invitee', 'content' => []])
        ->assertRedirect();

    expect($document->refresh()->title)->toBe('Edited by invitee');
});

test('only the creator can invite or uninvite users on a personal document', function () {
    $document = Document::factory()->personal()->create(['created_by' => $this->guest->id]);

    // a non-creator cannot invite
    $this->actingAs($this->member)
        ->post(docUrl($document, '/invites'), ['user_id' => $this->admin->id, 'permission' => 'read'])
        ->assertForbidden();

    // the creator can invite
    $this->actingAs($this->guest)
        ->post(docUrl($document, '/invites'), ['user_id' => $this->member->id, 'permission' => 'write'])
        ->assertRedirect();
    expect($document->invitees()->count())->toBe(1);

    // and uninvite
    $this->actingAs($this->guest)
        ->delete(docUrl($document, "/invites/{$this->member->id}"))
        ->assertRedirect();
    expect($document->fresh()->invitees()->count())->toBe(0);
});

test('project document shares are per-member overrides, managed by the creator only', function () {
    $other = User::factory()->create();
    $other->assignRole('member');
    $this->projectA->users()->attach($other->id);

    $document = Document::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->member->id]);

    // the creator may set an override on their project document
    $this->actingAs($this->member)
        ->post(docUrl($document, '/invites'), ['user_id' => $other->id, 'permission' => 'none'])
        ->assertRedirect();

    expect($document->invitees()->whereKey($other->id)->first()->pivot->permission)->toBe('none');

    // a non-manager cannot
    $this->actingAs($other)
        ->post(docUrl($document, '/invites'), ['user_id' => $this->guest->id, 'permission' => 'read'])
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// open in editor vs read view
// ---------------------------------------------------------------------------

test('a read-only viewer gets the document view, not the editor', function () {
    $document = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
        'guest_read' => true,
        'guest_write' => false,
    ]);

    $this->actingAs($this->guest)
        ->get(docUrl($document))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('dashboard/documents/show'));
});

// ---------------------------------------------------------------------------
// rename
// ---------------------------------------------------------------------------

test('a writer can rename a document without touching its content', function () {
    $document = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
        'content' => [['type' => 'paragraph']],
    ]);

    $this->actingAs($this->member)
        ->post(docUrl($document, '/rename'), ['title' => 'Renamed'])
        ->assertRedirect();

    $document->refresh();
    expect($document->title)->toBe('Renamed');
    expect($document->content)->toBe([['type' => 'paragraph']]);
});

test('a read-only viewer cannot rename a document', function () {
    $document = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
        'guest_read' => true,
        'guest_write' => false,
    ]);

    $this->actingAs($this->guest)
        ->post(docUrl($document, '/rename'), ['title' => 'Nope'])
        ->assertForbidden();
});

test('rename requires a title', function () {
    $document = Document::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $this->member->id]);

    $this->actingAs($this->member)
        ->post(docUrl($document, '/rename'), ['title' => ''])
        ->assertSessionHasErrors('title');
});

// ---------------------------------------------------------------------------
// duplicate
// ---------------------------------------------------------------------------

test('a project member can duplicate a document they can view', function () {
    $document = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
        'content' => [['type' => 'paragraph']],
        'is_public' => true,
    ]);
    $document->invitees()->attach($this->guest->id, ['permission' => 'read']);

    $this->actingAs($this->member)
        ->post(docUrl($document, '/duplicate'))
        ->assertRedirect();

    $copy = Document::where('title', "{$document->title} (copy)")->first();
    expect($copy)->not->toBeNull();
    expect($copy->created_by)->toBe($this->member->id);
    expect($copy->project_id)->toBe($this->projectA->id);
    expect($copy->folder_id)->toBe($document->folder_id);
    expect($copy->content)->toBe([['type' => 'paragraph']]);
    // shares and the public flag are not copied
    expect($copy->is_public)->toBeFalse();
    expect($copy->invitees()->count())->toBe(0);
});

test('duplicating a file document copies the stored file', function () {
    $disk = Storage::disk(mediaPrivateDisk());
    $disk->put('projects/x/documents/y/original.pdf', 'pdf-bytes');

    $document = Document::factory()->file()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->member->id,
        'file_path' => 'projects/x/documents/y/original.pdf',
    ]);

    $this->actingAs($this->member)
        ->post(docUrl($document, '/duplicate'))
        ->assertRedirect();

    $copy = Document::where('title', "{$document->title} (copy)")->first();
    expect($copy->getRawOriginal('file_path'))->not->toBe('projects/x/documents/y/original.pdf');
    $disk->assertExists($copy->getRawOriginal('file_path'));
    expect($disk->get($copy->getRawOriginal('file_path')))->toBe('pdf-bytes');
    // the original is untouched
    $disk->assertExists('projects/x/documents/y/original.pdf');
});

test('a user cannot duplicate a project document they cannot view', function () {
    $document = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
        'guest_read' => false,
    ]);

    $this->actingAs($this->guest)
        ->post(docUrl($document, '/duplicate'))
        ->assertForbidden();
});

test('only the creator can duplicate a personal document', function () {
    $document = Document::factory()->personal()->create(['created_by' => $this->member->id]);
    $document->invitees()->attach($this->guest->id, ['permission' => 'read']);

    // an invited reader cannot - the copy would land in the owner's space
    $this->actingAs($this->guest)->post(docUrl($document, '/duplicate'))->assertForbidden();
    // admins are excluded from personal documents entirely
    $this->actingAs($this->admin)->post(docUrl($document, '/duplicate'))->assertForbidden();

    $this->actingAs($this->member)->post(docUrl($document, '/duplicate'))->assertRedirect();
    expect(Document::where('title', "{$document->title} (copy)")->exists())->toBeTrue();
});

// ---------------------------------------------------------------------------
// listing sort
// ---------------------------------------------------------------------------

test('documents list alphabetically by default and support owner sort', function () {
    $anna = User::factory()->create(['name' => 'Anna']);
    $zoe = User::factory()->create(['name' => 'Zoe']);

    // anna owns Zebra, zoe owns Alpha: title sort and owner sort disagree.
    Document::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $zoe->id, 'title' => 'Alpha']);
    Document::factory()->create(['project_id' => $this->projectA->id, 'created_by' => $anna->id, 'title' => 'Zebra']);

    $this->actingAs($this->admin)
        ->get(projectDocsUrl($this->projectA))
        ->assertInertia(fn ($page) => $page
            ->where('documents.data.0.title', 'Alpha')
            ->where('documents.data.1.title', 'Zebra'));

    $this->actingAs($this->admin)
        ->get(projectDocsUrl($this->projectA).'?sort=owner&direction=asc')
        ->assertInertia(fn ($page) => $page
            ->where('documents.data.0.title', 'Zebra')
            ->where('documents.data.1.title', 'Alpha'));
});

test('a file document is never redirected into the editor', function () {
    $document = Document::factory()->file()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
    ]);

    $this->actingAs($this->member)
        ->get(docUrl($document))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('dashboard/documents/show'));
});

// ---------------------------------------------------------------------------
// public sharing
// ---------------------------------------------------------------------------

test('only a manager can toggle public sharing', function () {
    $document = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
        'member_write' => true,
    ]);

    // a writer who is not the creator cannot make it public.
    $this->actingAs($this->member)
        ->post(docUrl($document, '/public'), ['is_public' => true])
        ->assertForbidden();
    expect($document->refresh()->is_public)->toBeFalse();

    // an admin can.
    $this->actingAs($this->admin)
        ->post(docUrl($document, '/public'), ['is_public' => true])
        ->assertRedirect();
    expect($document->refresh()->is_public)->toBeTrue();
});

test('the public share page is accessible without auth when enabled', function () {
    $document = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
        'is_public' => true,
    ]);

    $this->get("/share/{$document->uuid}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('documents/public'));
});

test('the public share page 404s when sharing is off', function () {
    $document = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
        'is_public' => false,
    ]);

    $this->get("/share/{$document->uuid}")->assertNotFound();
});

// ---------------------------------------------------------------------------
// overview
// ---------------------------------------------------------------------------

test('the global overview shows only documents the user can access', function () {
    Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
        'title' => 'Project visible',
    ]);
    Document::factory()->create([
        'project_id' => $this->projectB->id,
        'created_by' => $this->admin->id,
        'title' => 'Project hidden',
    ]);

    Document::factory()->personal()->create(['created_by' => $this->member->id, 'title' => 'Mine']);
    $shared = Document::factory()->personal()->create(['created_by' => $this->guest->id, 'title' => 'Shared']);
    $shared->invitees()->attach($this->member->id, ['permission' => 'read']);
    Document::factory()->personal()->create(['created_by' => $this->guest->id, 'title' => 'Someone else private']);

    // member sees: the projectA doc (assigned + member_read), their own personal, the shared personal.
    $this->actingAs($this->member)
        ->get('/dashboard/documents')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('dashboard/documents/index')
            ->has('documents.data', 3));
});

// ---------------------------------------------------------------------------
// document tree side panel (editor / viewer)
// ---------------------------------------------------------------------------

test('the editor receives the project document tree with the active document flagged', function () {
    $folder = Folder::factory()->create(['project_id' => $this->projectA->id, 'name' => 'Specs']);

    $active = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->member->id,
        'folder_id' => $folder->id,
        'title' => 'Active doc',
    ]);
    Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->member->id,
        'title' => 'Root sibling',
    ]);

    $this->actingAs($this->member)
        ->get(docUrl($active, '/edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('dashboard/documents/edit')
            // root has the folder node + the root sibling document.
            ->has('tree', 2)
            ->where('tree.0.type', 'folder')
            ->where('tree.0.name', 'Specs')
            ->where('tree.0.children.0.uuid', $active->uuid)
            ->where('tree.0.children.0.is_active', true));
});

test('the document tree only lists documents the viewer can access', function () {
    $visible = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
        'guest_read' => true,
        'title' => 'Visible to guest',
    ]);
    Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->admin->id,
        'guest_read' => false,
        'guest_write' => false,
        'title' => 'Hidden from guest',
    ]);

    // a guest gets the read-only show page and a tree scoped to what they may see.
    $this->actingAs($this->guest)
        ->get(docUrl($visible))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('dashboard/documents/show')
            ->has('tree', 1)
            ->where('tree.0.uuid', $visible->uuid));
});

test('a personal document tree is scoped to the owner own documents', function () {
    $mine = Document::factory()->personal()->create([
        'created_by' => $this->member->id,
        'title' => 'My note',
    ]);
    Document::factory()->personal()->create([
        'created_by' => $this->guest->id,
        'title' => 'Someone else note',
    ]);

    $this->actingAs($this->member)
        ->get(docUrl($mine, '/edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('dashboard/documents/edit')
            ->has('tree', 1)
            ->where('tree.0.uuid', $mine->uuid));
});

test('duplicating a project document needs documents.create', function () {
    $document = Document::factory()->create([
        'project_id' => $this->projectA->id,
        'created_by' => $this->member->id,
        'guest_read' => true,
    ]);
    $this->projectA->setMemberPermissions($this->guest, ['documents.view']);

    $this->actingAs($this->guest)
        ->post(docUrl($document, '/duplicate'))
        ->assertForbidden();

    expect(Document::count())->toBe(1);
});
