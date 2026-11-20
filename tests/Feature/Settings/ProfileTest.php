<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

test('guests are redirected to login', function () {
    $this->get('/settings/profile')->assertRedirect('/login');
    $this->post('/settings/profile', [])->assertRedirect('/login');
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/settings/profile', [
            'name' => 'New Name',
            'email' => 'new@example.com',
        ])
        ->assertRedirect('/settings/profile');

    $user->refresh();

    expect($user->name)->toBe('New Name')
        ->and($user->email)->toBe('new@example.com')
        ->and($user->email_verified_at)->toBeNull();
});

test('avatar upload stores the file and persists the raw path', function () {
    Storage::fake(mediaDisk());

    $user = User::factory()->create();

    $this->actingAs($user)->post('/settings/profile', [
        'name' => $user->name,
        'email' => $user->email,
        'avatar' => UploadedFile::fake()->image('avatar.png'),
    ])->assertRedirect('/settings/profile');

    $path = $user->refresh()->getRawOriginal('avatar');

    expect($path)->toStartWith("users/{$user->id}");
    Storage::disk(mediaDisk())->assertExists($path);
});

test('avatar must be an image', function () {
    Storage::fake(mediaDisk());

    $user = User::factory()->create();

    $this->actingAs($user)->post('/settings/profile', [
        'name' => $user->name,
        'email' => $user->email,
        'avatar' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
    ])->assertSessionHasErrors('avatar');
});

test('password can be updated from the profile page', function () {
    $user = User::factory()->create([
        'password' => Hash::make('current-password'),
    ]);

    $this->actingAs($user)
        ->put('/settings/password', [
            'current_password' => 'current-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertSessionHasNoErrors();

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('password update requires the correct current password', function () {
    $user = User::factory()->create([
        'password' => Hash::make('current-password'),
    ]);

    $this->actingAs($user)
        ->put('/settings/password', [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertSessionHasErrors('current_password');
});

test('the sidebar settings page needs a login', function () {
    $this->get('/settings/sidebar')->assertRedirect('/login');
});

test('a user can open the sidebar settings page', function () {
    $this->actingAs(User::factory()->create())
        ->get('/settings/sidebar')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('settings/sidebar'));
});
