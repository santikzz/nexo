<?php

use App\Enums\DocumentPermission;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use App\Support\DocumentPresenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

    $this->outsider = User::factory()->create();
    $this->outsider->assignRole('member');

    $this->project = Project::factory()->create();
    $this->project->users()->sync([$this->member->id, $this->guest->id]);
});

// ---------------------------------------------------------------------------
// the access resolver
// ---------------------------------------------------------------------------

test('accessFor resolves personal documents: creator, grants, outsiders', function () {
    $doc = Document::factory()->personal()->create(['created_by' => $this->member->id]);
    $doc->invitees()->attach($this->guest->id, ['permission' => 'read']);
    $doc->invitees()->attach($this->admin->id, ['permission' => 'write']);

    expect($doc->accessFor($this->member))->toBe(DocumentPermission::Write);
    expect($doc->accessFor($this->guest))->toBe(DocumentPermission::Read);
    expect($doc->accessFor($this->admin))->toBe(DocumentPermission::Write);
    expect($doc->accessFor($this->outsider))->toBeNull();
});

test('accessFor resolves project documents: override beats matrix, matrix is the default', function () {
    $doc = Document::factory()->create([
        'project_id' => $this->project->id,
        'created_by' => $this->admin->id,
        'member_read' => true,
        'member_write' => false,
        'guest_read' => false,
        'guest_write' => false,
    ]);

    // matrix defaults
    expect($doc->accessFor($this->member))->toBe(DocumentPermission::Read);
    expect($doc->accessFor($this->guest))->toBeNull();
    expect($doc->accessFor($this->outsider))->toBeNull();

    // overrides: hide from the member, grant write to the guest
    $doc->invitees()->attach($this->member->id, ['permission' => 'none']);
    $doc->invitees()->attach($this->guest->id, ['permission' => 'write']);
    $doc->refresh();

    expect($doc->accessFor($this->member))->toBeNull();
    expect($doc->accessFor($this->guest))->toBe(DocumentPermission::Write);

    // admins and the creator are never affected by overrides
    expect($doc->accessFor($this->admin))->toBe(DocumentPermission::Write);
});

test('write implies read on the tier matrix', function () {
    $doc = Document::factory()->create([
        'project_id' => $this->project->id,
        'created_by' => $this->admin->id,
        'member_read' => false,
        'member_write' => true,
    ]);

    expect($doc->accessFor($this->member))->toBe(DocumentPermission::Write);
    $this->actingAs($this->member)->get("/dashboard/documents/{$doc->uuid}")->assertRedirect();
});

test('a hidden override removes the document from listings and direct access', function () {
    $doc = Document::factory()->create([
        'project_id' => $this->project->id,
        'created_by' => $this->admin->id,
        'title' => 'Hidden from one',
        'guest_read' => true,
    ]);
    $doc->invitees()->attach($this->member->id, ['permission' => 'none']);

    $this->actingAs($this->member)->get("/dashboard/documents/{$doc->uuid}")->assertForbidden();

    expect(Document::accessibleBy($this->member)->pluck('id'))->not->toContain($doc->id);
    expect(Document::accessibleBy($this->guest)->pluck('id'))->toContain($doc->id);
});

// ---------------------------------------------------------------------------
// scope / resolver parity
// ---------------------------------------------------------------------------

test('accessibleBy matches canView for every user and document combination', function () {
    $personalOwn = Document::factory()->personal()->create(['created_by' => $this->member->id]);
    $personalShared = Document::factory()->personal()->create(['created_by' => $this->admin->id]);
    $personalShared->invitees()->attach($this->member->id, ['permission' => 'read']);
    Document::factory()->personal()->create(['created_by' => $this->outsider->id]);

    foreach ([[true, true], [true, false], [false, false]] as [$read, $write]) {
        Document::factory()->create([
            'project_id' => $this->project->id,
            'created_by' => $this->admin->id,
            'member_read' => $read, 'member_write' => $write,
            'guest_read' => $write, 'guest_write' => false,
        ]);
    }

    $overridden = Document::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->admin->id]);
    $overridden->invitees()->attach($this->member->id, ['permission' => 'none']);
    $overridden->invitees()->attach($this->guest->id, ['permission' => 'write']);

    foreach ([$this->admin, $this->member, $this->guest, $this->outsider] as $user) {
        $fromScope = Document::accessibleBy($user)->pluck('id')->sort()->values()->all();
        $fromResolver = Document::all()->filter(fn (Document $doc) => $doc->canView($user))->pluck('id')->sort()->values()->all();

        expect($fromScope)->toBe($fromResolver);
    }
});

test('the presenter runs without extra queries on an eager-loaded list', function () {
    Document::factory()->count(3)->create(['project_id' => $this->project->id, 'created_by' => $this->admin->id]);
    $personal = Document::factory()->personal()->create(['created_by' => $this->member->id]);
    $personal->invitees()->attach($this->guest->id, ['permission' => 'read']);

    $documents = Document::query()
        ->with(['creator', 'folder:id,uuid,name', 'project:id,uuid,name,color', 'project.users:users.id', 'invitees'])
        ->get();

    // warm the per-user caches (spatie roles, gate) so only per-document
    // queries are counted - those are the n+1 this test guards against.
    DocumentPresenter::make($documents->first(), $this->member);

    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    foreach ($documents as $document) {
        DocumentPresenter::make($document, $this->member);
    }

    expect($queries)->toBe(0);
});

// ---------------------------------------------------------------------------
// share endpoints
// ---------------------------------------------------------------------------

test('project document overrides are restricted to project members', function () {
    $doc = Document::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->admin->id]);

    $this->actingAs($this->admin)
        ->post("/dashboard/documents/{$doc->uuid}/invites", ['user_id' => $this->outsider->id, 'permission' => 'read'])
        ->assertSessionHasErrors('user_id');

    $this->actingAs($this->admin)
        ->post("/dashboard/documents/{$doc->uuid}/invites", ['user_id' => $this->member->id, 'permission' => 'none'])
        ->assertRedirect();

    expect($doc->invitees()->whereKey($this->member->id)->first()->pivot->permission)->toBe('none');
});

test('only managers can set project overrides; personal docs reject the none permission', function () {
    $doc = Document::factory()->create(['project_id' => $this->project->id, 'created_by' => $this->admin->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/documents/{$doc->uuid}/invites", ['user_id' => $this->guest->id, 'permission' => 'read'])
        ->assertForbidden();

    $personal = Document::factory()->personal()->create(['created_by' => $this->member->id]);

    $this->actingAs($this->member)
        ->post("/dashboard/documents/{$personal->uuid}/invites", ['user_id' => $this->guest->id, 'permission' => 'none'])
        ->assertSessionHasErrors('permission');
});

// ---------------------------------------------------------------------------
// the admin / personal-document asymmetry
// ---------------------------------------------------------------------------

test('admins can never view, manage or delete another user\'s personal document', function () {
    $doc = Document::factory()->personal()->create(['created_by' => $this->member->id]);

    $this->actingAs($this->admin)->get("/dashboard/documents/{$doc->uuid}")->assertForbidden();
    $this->actingAs($this->admin)->post("/dashboard/documents/{$doc->uuid}/public", ['is_public' => true])->assertForbidden();
    $this->actingAs($this->admin)->delete("/dashboard/documents/{$doc->uuid}")->assertForbidden();

    expect($doc->refresh()->trashed())->toBeFalse();
});
