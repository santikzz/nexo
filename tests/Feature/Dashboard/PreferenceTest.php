<?php

use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'user']);

    $this->user = User::factory()->create(['accepted_at' => now()]);
    $this->user->assignRole('user');
});

test('guests cannot update preferences', function () {
    $this->patch('/dashboard/preferences', ['key' => 'kanban_collapsed', 'value' => ['backlog']])
        ->assertRedirect('/login');
});

test('a user can persist a known preference', function () {
    $this->actingAs($this->user)
        ->patch('/dashboard/preferences', ['key' => 'kanban_collapsed', 'value' => ['backlog', 'done']])
        ->assertRedirect();

    expect($this->user->fresh()->preferences)->toBe(['kanban_collapsed' => ['backlog', 'done']]);
});

test('updating one preference leaves others untouched', function () {
    $this->user->update(['preferences' => ['other' => 'keep']]);

    $this->actingAs($this->user)
        ->patch('/dashboard/preferences', ['key' => 'kanban_collapsed', 'value' => ['todo']]);

    expect($this->user->fresh()->preferences)->toBe(['other' => 'keep', 'kanban_collapsed' => ['todo']]);
});

test('unknown preference keys are rejected', function () {
    $this->actingAs($this->user)
        ->patch('/dashboard/preferences', ['key' => 'evil', 'value' => ['x']])
        ->assertSessionHasErrors('key');
});

test('value must be an array of strings', function () {
    $this->actingAs($this->user)
        ->patch('/dashboard/preferences', ['key' => 'kanban_collapsed', 'value' => 'nope'])
        ->assertSessionHasErrors('value');
});

test('a user can save their sidebar links', function () {
    $sidebar = ['hidden' => ['vault', 'admin.users'], 'order' => ['issues', 'dashboard', 'timesheet']];

    $this->actingAs($this->user)
        ->patchJson('/dashboard/preferences', ['key' => 'sidebar', 'value' => $sidebar])
        ->assertRedirect();

    expect($this->user->fresh()->preferences['sidebar'])->toBe($sidebar);
});

test('a reset sidebar stores empty lists', function () {
    $this->actingAs($this->user)
        ->patchJson('/dashboard/preferences', ['key' => 'sidebar', 'value' => ['hidden' => [], 'order' => []]])
        ->assertRedirect();

    expect($this->user->fresh()->preferences['sidebar'])->toBe(['hidden' => [], 'order' => []]);
});

test('the sidebar value only takes valid link lists', function (array $value, string $error) {
    $this->actingAs($this->user)
        ->patchJson('/dashboard/preferences', ['key' => 'sidebar', 'value' => $value])
        ->assertJsonValidationErrors($error);

    expect($this->user->fresh()->preferences)->toBeNull();
})->with([
    'extra field' => [['hidden' => [], 'order' => [], 'evil' => ['x']], 'value'],
    'missing list' => [['hidden' => []], 'value.order'],
    'not a list' => [['hidden' => 'vault', 'order' => []], 'value.hidden'],
    'bad key' => [['hidden' => ['<script>'], 'order' => []], 'value.hidden.0'],
    'long key' => [['hidden' => [], 'order' => [str_repeat('a', 61)]], 'value.order.0'],
    'repeated key' => [['hidden' => [], 'order' => ['vault', 'vault']], 'value.order.0'],
    'too many keys' => [['hidden' => array_map(fn ($i) => "link{$i}", range(1, 51)), 'order' => []], 'value.hidden'],
]);
