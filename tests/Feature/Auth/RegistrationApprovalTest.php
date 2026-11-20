<?php

use App\Models\User;
use Illuminate\Support\Facades\Queue;

// ---------------------------------------------------------------------------
// registration leaves the account pending
// ---------------------------------------------------------------------------

test('registration creates a pending account and does not log the user in', function () {
    Queue::fake();

    $this->post('/register', [
        'name' => 'New User',
        'email' => 'newuser@gmail.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertRedirect('/login');

    $user = User::where('email', 'newuser@gmail.com')->first();
    expect($user)->not->toBeNull();
    expect($user->accepted_at)->toBeNull();
    $this->assertGuest();
});

// ---------------------------------------------------------------------------
// login is gated on approval
// ---------------------------------------------------------------------------

test('a pending user cannot log in', function () {
    $user = User::factory()->pending()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect('/login')->assertSessionHas('success', 'auth:account_pending');

    $this->assertGuest();
});

test('an approved user can log in', function () {
    $user = User::factory()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});
