<?php

use App\Models\Tag;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create();
    $this->member->assignRole('member');
});

// ---------------------------------------------------------------------------
// access control
// ---------------------------------------------------------------------------

test('guests are redirected to login', function () {
    $this->get('/dashboard/admin/tags')->assertRedirect('/login');
});

test('non-admins cannot manage tags', function () {
    $tag = Tag::factory()->create();

    $this->actingAs($this->member)->get('/dashboard/admin/tags')->assertForbidden();
    $this->actingAs($this->member)->post('/dashboard/tags', [])->assertForbidden();
    $this->actingAs($this->member)->put("/dashboard/tags/{$tag->uuid}", [])->assertForbidden();
    $this->actingAs($this->member)->delete("/dashboard/tags/{$tag->uuid}")->assertForbidden();
});

test('admins can list tags', function () {
    $this->actingAs($this->admin)->get('/dashboard/admin/tags')->assertOk();
});

// ---------------------------------------------------------------------------
// create / update / delete
// ---------------------------------------------------------------------------

test('admins can create a tag', function () {
    $this->actingAs($this->admin)
        ->post('/dashboard/tags', ['name' => 'Frontend', 'color' => '#3b82f6'])
        ->assertRedirect();

    $tag = Tag::where('name', 'Frontend')->first();
    expect($tag)->not->toBeNull();
    expect($tag->color)->toBe('#3b82f6');
});

test('store validates name and hex color', function () {
    $this->actingAs($this->admin)
        ->post('/dashboard/tags', ['name' => '', 'color' => 'red'])
        ->assertSessionHasErrors(['name', 'color']);
});

test('store rejects a duplicate name', function () {
    Tag::factory()->create(['name' => 'Backend']);

    $this->actingAs($this->admin)
        ->post('/dashboard/tags', ['name' => 'Backend', 'color' => '#22c55e'])
        ->assertSessionHasErrors('name');
});

test('admins can update a tag', function () {
    $tag = Tag::factory()->create(['name' => 'Old', 'color' => '#000000']);

    $this->actingAs($this->admin)
        ->put("/dashboard/tags/{$tag->uuid}", ['name' => 'New', 'color' => '#ffffff'])
        ->assertRedirect();

    $tag->refresh();
    expect($tag->name)->toBe('New');
    expect($tag->color)->toBe('#ffffff');
});

test('admins can delete a tag', function () {
    $tag = Tag::factory()->create();

    $this->actingAs($this->admin)
        ->delete("/dashboard/tags/{$tag->uuid}")
        ->assertRedirect();

    expect(Tag::find($tag->id))->toBeNull();
});
