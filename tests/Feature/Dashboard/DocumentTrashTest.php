<?php

use App\Models\Document;
use App\Models\Folder;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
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

    $this->project = Project::factory()->create();
    $this->project->users()->sync([$this->member->id]);
});

// ---------------------------------------------------------------------------
// soft delete behavior
// ---------------------------------------------------------------------------

test('deleting a document moves it to the trash and out of listings and bindings', function () {
    $doc = Document::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id, 'title' => 'Trashed doc']);

    $this->actingAs($this->member)->delete("/dashboard/documents/{$doc->uuid}")->assertRedirect();

    expect($doc->refresh()->trashed())->toBeTrue();

    $this->actingAs($this->member)->get("/dashboard/documents/{$doc->uuid}")->assertNotFound();

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->project->uuid}/documents")
        ->assertInertia(fn (Assert $page) => $page->count('documents.data', 0));

    $this->actingAs($this->member)
        ->get('/dashboard/documents/trash')
        ->assertInertia(fn (Assert $page) => $page->where('documents.0.title', 'Trashed doc'));
});

test('media survives the trash and is purged only on permanent delete', function () {
    $this->actingAs($this->member)->post('/dashboard/documents', [
        'type' => 'file',
        'title' => 'keep.txt',
        'file' => UploadedFile::fake()->createWithContent('keep.txt', 'body'),
    ]);

    $doc = Document::where('title', 'keep.txt')->first();
    $path = $doc->getRawOriginal('file_path');
    Storage::disk(mediaPrivateDisk())->assertExists($path);

    $this->actingAs($this->member)->delete("/dashboard/documents/{$doc->uuid}");
    Storage::disk(mediaPrivateDisk())->assertExists($path);

    $this->actingAs($this->member)->delete("/dashboard/documents/{$doc->uuid}/force")->assertRedirect();
    Storage::disk(mediaPrivateDisk())->assertMissing($path);
    expect(Document::withTrashed()->find($doc->id))->toBeNull();
});

test('trashed documents disappear from search results', function () {
    $doc = Document::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id, 'title' => 'Findable']);

    $this->actingAs($this->member)
        ->get('/dashboard/documents?search=findable')
        ->assertInertia(fn (Assert $page) => $page->count('documents.data', 1));

    $doc->delete();

    $this->actingAs($this->member)
        ->get('/dashboard/documents?search=findable')
        ->assertInertia(fn (Assert $page) => $page->count('documents.data', 0));
});

// ---------------------------------------------------------------------------
// restore and permissions
// ---------------------------------------------------------------------------

test('restore follows the manage rule: creator yes, admin only on project items', function () {
    $projectDoc = Document::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id]);
    $personalDoc = Document::factory()->personal()->create(['created_by' => $this->member->id]);
    $projectDoc->delete();
    $personalDoc->delete();

    $this->actingAs($this->admin)->post("/dashboard/documents/{$projectDoc->uuid}/restore")->assertRedirect();
    expect($projectDoc->refresh()->trashed())->toBeFalse();

    $this->actingAs($this->admin)->post("/dashboard/documents/{$personalDoc->uuid}/restore")->assertForbidden();

    $this->actingAs($this->member)->post("/dashboard/documents/{$personalDoc->uuid}/restore")->assertRedirect();
    expect($personalDoc->refresh()->trashed())->toBeFalse();
});

test('the trash listing only shows items the viewer may manage, top-level only', function () {
    $mine = Document::factory()->personal()->create(['created_by' => $this->member->id, 'title' => 'Mine']);
    $foreign = Document::factory()->personal()->create(['created_by' => $this->admin->id, 'title' => 'Foreign personal']);
    $mine->delete();
    $foreign->delete();

    $parent = Folder::factory()->personal()->create(['created_by' => $this->member->id, 'name' => 'Trashed parent']);
    $child = Folder::factory()->personal()->create(['created_by' => $this->member->id, 'parent_id' => $parent->id, 'name' => 'Trashed child']);
    Folder::whereIn('id', [$parent->id, $child->id])->delete();

    $this->actingAs($this->member)
        ->get('/dashboard/documents/trash')
        ->assertInertia(fn (Assert $page) => $page
            ->count('documents', 1)
            ->where('documents.0.title', 'Mine')
            ->count('folders', 1)
            ->where('folders.0.name', 'Trashed parent'));
});

test('restoring a folder brings back its whole subtree', function () {
    $parent = Folder::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id]);
    $child = Folder::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id, 'parent_id' => $parent->id]);
    $doc = Document::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->member->id, 'folder_id' => $child->id]);

    $this->actingAs($this->member)->delete("/dashboard/folders/{$parent->uuid}");

    expect($doc->refresh()->trashed())->toBeTrue();

    $this->actingAs($this->member)->post("/dashboard/folders/{$parent->uuid}/restore")->assertRedirect();

    expect($parent->refresh()->trashed())->toBeFalse();
    expect($child->refresh()->trashed())->toBeFalse();
    expect($doc->refresh()->trashed())->toBeFalse();
});

test('restoring reattaches to the root when the parent folder is gone', function () {
    $parent = Folder::factory()->personal()->create(['created_by' => $this->member->id]);
    $child = Folder::factory()->personal()->create(['created_by' => $this->member->id, 'parent_id' => $parent->id]);
    $doc = Document::factory()->personal()->create(['created_by' => $this->member->id, 'folder_id' => $parent->id]);

    // trash the child and the document separately, then the parent
    $this->actingAs($this->member)->delete("/dashboard/folders/{$child->uuid}");
    $this->actingAs($this->member)->delete("/dashboard/documents/{$doc->uuid}");
    $this->actingAs($this->member)->delete("/dashboard/folders/{$parent->uuid}");

    // restoring the child while its parent is still trashed lands it at the root
    $this->actingAs($this->member)->post("/dashboard/folders/{$child->uuid}/restore")->assertRedirect();
    expect($child->refresh()->parent_id)->toBeNull();

    // restoring the document whose folder is still trashed lands it at the root
    $this->actingAs($this->member)->post("/dashboard/documents/{$doc->uuid}/restore")->assertRedirect();
    expect($doc->refresh()->folder_id)->toBeNull();
});

// ---------------------------------------------------------------------------
// emptying and purging
// ---------------------------------------------------------------------------

test('emptying the trash only purges the viewer\'s manageable items', function () {
    $mine = Document::factory()->personal()->create(['created_by' => $this->member->id]);
    $foreign = Document::factory()->personal()->create(['created_by' => $this->admin->id]);
    $mine->delete();
    $foreign->delete();

    $this->actingAs($this->member)->delete('/dashboard/documents/trash/empty')->assertRedirect();

    expect(Document::withTrashed()->find($mine->id))->toBeNull();
    expect(Document::withTrashed()->find($foreign->id))->not->toBeNull();
});

test('the purge command removes items past the retention window only', function () {
    $old = Document::factory()->personal()->create(['created_by' => $this->member->id]);
    $recent = Document::factory()->personal()->create(['created_by' => $this->member->id]);
    $oldFolder = Folder::factory()->personal()->create(['created_by' => $this->member->id]);

    $old->delete();
    $recent->delete();
    $oldFolder->delete();

    Document::withoutEvents(fn () => Document::withTrashed()->whereKey($old->id)->update(['deleted_at' => now()->subDays(8)]));
    Folder::withTrashed()->whereKey($oldFolder->id)->update(['deleted_at' => now()->subDays(8)]);

    Artisan::call('documents:purge-trash');

    expect(Document::withTrashed()->find($old->id))->toBeNull();
    expect(Document::withTrashed()->find($recent->id))->not->toBeNull();
    expect(Folder::withTrashed()->find($oldFolder->id))->toBeNull();
});
