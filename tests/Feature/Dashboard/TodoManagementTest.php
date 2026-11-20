<?php

use App\Models\Todo;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);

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
    $this->get('/dashboard/todo')->assertRedirect('/login');
});

test('the index lists only the viewer own todos', function () {
    $mine = Todo::factory()->for($this->owner, 'owner')->create();
    Todo::factory()->for($this->other, 'owner')->create();

    $this->actingAs($this->owner)
        ->get('/dashboard/todo')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('todos', 1)
            ->where('todos.0.uuid', $mine->uuid)
        );
});

test('admins do not see other users todos', function () {
    Todo::factory()->for($this->owner, 'owner')->create();

    $this->actingAs($this->admin)
        ->get('/dashboard/todo')
        ->assertInertia(fn ($page) => $page->has('todos', 0));
});

// ---------------------------------------------------------------------------
// create
// ---------------------------------------------------------------------------

test('a user can create a todo owned by themselves and gets it back as json', function () {
    $this->actingAs($this->owner)
        ->postJson('/dashboard/todo', ['title' => 'Buy milk'])
        ->assertCreated()
        ->assertJsonPath('title', 'Buy milk')
        ->assertJsonPath('is_done', false);

    $todo = Todo::where('title', 'Buy milk')->first();
    expect($todo)->not->toBeNull();
    expect($todo->user_id)->toBe($this->owner->id);
    expect($todo->is_done)->toBeFalse();
});

test('store validates the title', function () {
    $this->actingAs($this->owner)
        ->postJson('/dashboard/todo', ['title' => ''])
        ->assertJsonValidationErrors('title');
});

// ---------------------------------------------------------------------------
// update / delete
// ---------------------------------------------------------------------------

test('the owner can complete a todo without sending the title', function () {
    $todo = Todo::factory()->for($this->owner, 'owner')->create(['title' => 'Keep me']);

    $this->actingAs($this->owner)
        ->putJson("/dashboard/todo/{$todo->uuid}", ['is_done' => true])
        ->assertOk()
        ->assertJsonPath('is_done', true);

    $todo->refresh();
    expect($todo->is_done)->toBeTrue();
    expect($todo->title)->toBe('Keep me');
});

test('the owner can rename a todo', function () {
    $todo = Todo::factory()->for($this->owner, 'owner')->create();

    $this->actingAs($this->owner)
        ->putJson("/dashboard/todo/{$todo->uuid}", ['title' => 'Renamed'])
        ->assertOk();

    expect($todo->refresh()->title)->toBe('Renamed');
});

test('update rejects an empty title', function () {
    $todo = Todo::factory()->for($this->owner, 'owner')->create();

    $this->actingAs($this->owner)
        ->putJson("/dashboard/todo/{$todo->uuid}", ['title' => ''])
        ->assertJsonValidationErrors('title');
});

test('a non-owner cannot update or delete another user todo', function () {
    $todo = Todo::factory()->for($this->owner, 'owner')->create();

    $this->actingAs($this->other)
        ->putJson("/dashboard/todo/{$todo->uuid}", ['title' => 'Hax'])
        ->assertForbidden();

    $this->actingAs($this->other)
        ->deleteJson("/dashboard/todo/{$todo->uuid}")
        ->assertForbidden();

    expect(Todo::find($todo->id))->not->toBeNull();
});

test('an admin cannot touch another user todo', function () {
    $todo = Todo::factory()->for($this->owner, 'owner')->create();

    $this->actingAs($this->admin)
        ->deleteJson("/dashboard/todo/{$todo->uuid}")
        ->assertForbidden();
});

test('the owner can clear only their own completed todos', function () {
    $done = Todo::factory()->done()->for($this->owner, 'owner')->create();
    $openTodo = Todo::factory()->for($this->owner, 'owner')->create();
    $otherDone = Todo::factory()->done()->for($this->other, 'owner')->create();

    $this->actingAs($this->owner)
        ->deleteJson('/dashboard/todo/completed')
        ->assertNoContent();

    expect(Todo::find($done->id))->toBeNull();
    expect(Todo::find($openTodo->id))->not->toBeNull();
    expect(Todo::find($otherDone->id))->not->toBeNull();
});

test('the owner can delete their todo', function () {
    $todo = Todo::factory()->for($this->owner, 'owner')->create();

    $this->actingAs($this->owner)
        ->deleteJson("/dashboard/todo/{$todo->uuid}")
        ->assertNoContent();

    expect(Todo::find($todo->id))->toBeNull();
});
