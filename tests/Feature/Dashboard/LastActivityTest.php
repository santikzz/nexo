<?php

use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->member = User::factory()->create();
    $this->member->assignRole('member');

    $this->colleague = User::factory()->create();
    $this->colleague->assignRole('member');
});

test('a signed-in request records the last activity without touching updated_at', function () {
    $this->freezeSecond();
    $user = User::factory()->create(['updated_at' => now()->subDay()]);

    $this->actingAs($user)->get('/settings/profile')->assertOk();

    $user->refresh();
    expect($user->last_active_at->equalTo(now()))->toBeTrue()
        ->and($user->updated_at->equalTo(now()->subDay()))->toBeTrue();
});

test('the last activity is written at most once every ten minutes', function () {
    $this->freezeSecond();
    $this->member->forceFill(['last_active_at' => now()->subMinutes(9)])->save();

    $this->actingAs($this->member)->get('/settings/profile');
    expect($this->member->fresh()->last_active_at->equalTo(now()->subMinutes(9)))->toBeTrue();

    $this->travel(2)->minutes();
    $this->actingAs($this->member)->get('/settings/profile');
    expect($this->member->fresh()->last_active_at->equalTo(now()))->toBeTrue();
});

test('only the person and the administration see the last activity', function () {
    $this->member->forceFill(['last_active_at' => now()->subHours(2)])->save();

    expect($this->member->fresh()->toArray())->not->toHaveKey('last_active_at');

    $this->actingAs($this->colleague)
        ->get("/dashboard/people/{$this->member->uuid}")
        ->assertInertia(fn (Assert $page) => $page->where('person.last_active_at', null));

    $this->actingAs($this->admin)
        ->get("/dashboard/people/{$this->member->uuid}")
        ->assertInertia(fn (Assert $page) => $page->whereNot('person.last_active_at', null));

    $this->actingAs($this->admin)
        ->get('/dashboard/admin/users')
        ->assertInertia(fn (Assert $page) => $page->where(
            'users.data',
            fn ($users) => collect($users)->firstWhere('id', $this->member->id)['last_active_at'] !== null,
        ));

    $this->actingAs($this->admin)
        ->get("/dashboard/users/{$this->member->uuid}")
        ->assertInertia(fn (Assert $page) => $page->whereNot('user.last_active_at', null));
});
