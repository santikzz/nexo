<?php

use App\Models\Prompt;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->owner = User::factory()->create();
    $this->owner->assignRole('member');

    $this->other = User::factory()->create();
    $this->other->assignRole('member');
});

// ---------------------------------------------------------------------------
// access control
// ---------------------------------------------------------------------------

test('guests are redirected to login', function () {
    $this->get('/dashboard/prompts')->assertRedirect('/login');
});

test('any authenticated user can list prompts', function () {
    $this->actingAs($this->owner)->get('/dashboard/prompts')->assertOk();
});

test('the index lists only the viewer own prompts', function () {
    $mine = Prompt::factory()->for($this->owner, 'owner')->create();
    $theirs = Prompt::factory()->for($this->other, 'owner')->create();

    $this->actingAs($this->owner)
        ->get('/dashboard/prompts')
        ->assertInertia(fn ($page) => $page
            ->has('prompts.data', 1)
            ->where('prompts.data.0.uuid', $mine->uuid)
        );
});

test('prompts are private, even for admins', function () {
    Prompt::factory()->for($this->owner, 'owner')->create();
    Prompt::factory()->for($this->other, 'owner')->create();

    $this->actingAs($this->admin)
        ->get('/dashboard/prompts')
        ->assertInertia(fn ($page) => $page->has('prompts.data', 0));
});

// ---------------------------------------------------------------------------
// create
// ---------------------------------------------------------------------------

test('a user can create a prompt owned by themselves with tags persisted as an array', function () {
    $this->actingAs($this->owner)
        ->post('/dashboard/prompts', [
            'title' => 'Cold email',
            'description' => 'Reference: https://example.com/guide',
            'content' => 'Hello {{name}}',
            'tags' => ['marketing', 'email'],
            'is_context' => true,
        ])
        ->assertRedirect();

    $prompt = Prompt::where('title', 'Cold email')->first();
    expect($prompt)->not->toBeNull();
    expect($prompt->user_id)->toBe($this->owner->id);
    expect($prompt->description)->toBe('Reference: https://example.com/guide');
    expect($prompt->tags)->toBe(['marketing', 'email']);
    expect($prompt->is_context)->toBeTrue();
});

test('is_context defaults to false when omitted', function () {
    $this->actingAs($this->owner)
        ->post('/dashboard/prompts', ['title' => 'Plain', 'content' => 'Hi'])
        ->assertRedirect();

    expect(Prompt::where('title', 'Plain')->first()->is_context)->toBeFalse();
});

test('store validates required fields', function () {
    $this->actingAs($this->owner)
        ->post('/dashboard/prompts', ['title' => '', 'content' => ''])
        ->assertSessionHasErrors(['title', 'content']);
});

// ---------------------------------------------------------------------------
// show
// ---------------------------------------------------------------------------

test('the owner can view a prompt and gets only context prompts to inject', function () {
    $prompt = Prompt::factory()->for($this->owner, 'owner')->create();
    $reference = Prompt::factory()->context()->for($this->owner, 'owner')->create();
    Prompt::factory()->for($this->owner, 'owner')->create(); // not context, excluded

    $this->actingAs($this->owner)
        ->get("/dashboard/prompts/{$prompt->uuid}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('prompt.uuid', $prompt->uuid)
            ->has('injectablePrompts', 1)
            ->where('injectablePrompts.0.uuid', $reference->uuid)
        );
});

test('a non-owner cannot view another user prompt', function () {
    $prompt = Prompt::factory()->for($this->owner, 'owner')->create();

    $this->actingAs($this->other)
        ->get("/dashboard/prompts/{$prompt->uuid}")
        ->assertForbidden();
});

test('an admin cannot open another user prompt', function () {
    $prompt = Prompt::factory()->for($this->owner, 'owner')->create();

    $this->actingAs($this->admin)
        ->get("/dashboard/prompts/{$prompt->uuid}")
        ->assertForbidden();
});

test('a prompt shared to read can be used but not edited; shared to write can be edited', function () {
    $prompt = Prompt::factory()->for($this->owner, 'owner')->create(['title' => 'Original']);
    $payload = ['title' => 'Changed', 'content' => 'x'];

    $this->actingAs($this->owner)
        ->post("/dashboard/prompts/{$prompt->uuid}/members", ['user_id' => $this->other->id, 'permission' => 'read'])
        ->assertRedirect();

    $this->actingAs($this->other)->get("/dashboard/prompts/{$prompt->uuid}")->assertOk();
    $this->actingAs($this->other)->put("/dashboard/prompts/{$prompt->uuid}", $payload)->assertForbidden();

    $this->actingAs($this->owner)
        ->post("/dashboard/prompts/{$prompt->uuid}/members", ['user_id' => $this->other->id, 'permission' => 'write']);

    $this->actingAs($this->other)->put("/dashboard/prompts/{$prompt->uuid}", $payload)->assertRedirect();
    expect($prompt->fresh()->title)->toBe('Changed');

    // only the owner deletes or changes who has access
    $this->actingAs($this->other)->delete("/dashboard/prompts/{$prompt->uuid}")->assertForbidden();
    $this->actingAs($this->other)
        ->post("/dashboard/prompts/{$prompt->uuid}/members", ['user_id' => $this->admin->id])
        ->assertForbidden();

    // revoking closes it again
    $this->actingAs($this->owner)->delete("/dashboard/prompts/{$prompt->uuid}/members/{$this->other->id}");
    $this->actingAs($this->other)->get("/dashboard/prompts/{$prompt->uuid}")->assertForbidden();
});

// ---------------------------------------------------------------------------
// update / delete
// ---------------------------------------------------------------------------

test('the owner can update their prompt', function () {
    $prompt = Prompt::factory()->for($this->owner, 'owner')->create();

    $this->actingAs($this->owner)
        ->put("/dashboard/prompts/{$prompt->uuid}", [
            'title' => 'Renamed',
            'description' => 'Updated notes',
            'content' => 'New {{body}}',
            'tags' => ['draft'],
            'is_context' => true,
        ])
        ->assertRedirect();

    $prompt->refresh();
    expect($prompt->title)->toBe('Renamed');
    expect($prompt->description)->toBe('Updated notes');
    expect($prompt->tags)->toBe(['draft']);
    expect($prompt->is_context)->toBeTrue();
});

test('a non-owner cannot update or delete another user prompt', function () {
    $prompt = Prompt::factory()->for($this->owner, 'owner')->create();

    $this->actingAs($this->other)
        ->put("/dashboard/prompts/{$prompt->uuid}", ['title' => 'Hax', 'content' => 'x'])
        ->assertForbidden();

    $this->actingAs($this->other)
        ->delete("/dashboard/prompts/{$prompt->uuid}")
        ->assertForbidden();

    expect(Prompt::find($prompt->id))->not->toBeNull();
});

test('the owner can delete their prompt', function () {
    $prompt = Prompt::factory()->for($this->owner, 'owner')->create();

    $this->actingAs($this->owner)
        ->delete("/dashboard/prompts/{$prompt->uuid}")
        ->assertRedirect('/dashboard/prompts');

    expect(Prompt::find($prompt->id))->toBeNull();
});
