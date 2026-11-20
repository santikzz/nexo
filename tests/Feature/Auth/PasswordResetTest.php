<?php

use App\Mail\PasswordChangedEmail;
use App\Mail\PasswordResetEmail;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    Mail::fake();
});

// ---------------------------------------------------------------------------
// forgot password: request a link
// ---------------------------------------------------------------------------

test('the forgot password page renders', function () {
    $this->get('/forgot-password')->assertOk();
});

test('a registered email gets a reset link', function () {
    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email])
        ->assertRedirect()
        ->assertSessionHas('success', 'auth:reset_link_sent');

    Mail::assertQueued(PasswordResetEmail::class, fn (PasswordResetEmail $mail) => $mail->hasTo($user->email)
        && Password::tokenExists($user, $mail->token));
});

test('the email match ignores case', function () {
    $user = User::factory()->create(['email' => 'jane@example.com']);

    $this->post('/forgot-password', ['email' => 'Jane@Example.com']);

    Mail::assertQueued(PasswordResetEmail::class, fn (PasswordResetEmail $mail) => $mail->hasTo($user->email));
});

test('an unknown email gets the same answer and no email', function () {
    $this->post('/forgot-password', ['email' => 'nobody@example.com'])
        ->assertRedirect()
        ->assertSessionHas('success', 'auth:reset_link_sent');

    Mail::assertNothingQueued();
});

test('a google account gets no reset link', function () {
    $user = User::factory()->create(['provider' => 'google', 'provider_id' => '123']);

    $this->post('/forgot-password', ['email' => $user->email])
        ->assertSessionHas('success', 'auth:reset_link_sent');

    Mail::assertNothingQueued();
});

test('the forgot password form validates the email', function () {
    $this->post('/forgot-password', ['email' => 'not-an-email'])->assertSessionHasErrors('email');
    $this->post('/forgot-password', ['email' => str_repeat('a', 250).'@example.com'])->assertSessionHasErrors('email');
});

test('the forgot password route is throttled', function () {
    foreach (range(1, 6) as $attempt) {
        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertRedirect();
    }

    $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertTooManyRequests();
});

// ---------------------------------------------------------------------------
// reset password: use the link
// ---------------------------------------------------------------------------

test('the reset page renders with the token and email', function () {
    $this->get('/reset-password/abc123?email=jane@example.com')
        ->assertInertia(fn ($page) => $page
            ->component('auth/reset-password')
            ->where('token', 'abc123')
            ->where('email', 'jane@example.com'));
});

test('a valid token sets the new password and sends a confirmation', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertRedirect('/login')->assertSessionHas('success', 'auth:password_reset_done');

    expect(Hash::check('new-password-123', $user->fresh()->password))->toBeTrue();
    expect(Password::tokenExists($user, $token))->toBeFalse();
    Mail::assertQueued(PasswordChangedEmail::class, fn (PasswordChangedEmail $mail) => $mail->hasTo($user->email));
    $this->assertGuest();
});

test('a link for a mixed case email resets the password', function () {
    $user = User::factory()->create(['email' => 'Jane@Example.com']);
    $token = Password::createToken($user);

    $this->post('/reset-password', [
        'token' => $token,
        'email' => 'Jane@Example.com',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertRedirect('/login');

    expect(Hash::check('new-password-123', $user->fresh()->password))->toBeTrue();
});

test('a token works only once', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);
    $data = ['token' => $token, 'email' => $user->email, 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'];

    $this->post('/reset-password', $data)->assertRedirect('/login');
    $this->post('/reset-password', [...$data, 'password' => 'other-password-1', 'password_confirmation' => 'other-password-1'])
        ->assertSessionHas('error', 'auth:reset_link_invalid');

    expect(Hash::check('new-password-123', $user->fresh()->password))->toBeTrue();
});

test('a wrong or expired token does not change the password', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);
    $data = ['email' => $user->email, 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'];

    $this->post('/reset-password', [...$data, 'token' => 'wrong-token'])
        ->assertSessionHas('error', 'auth:reset_link_invalid');

    $this->travel(31)->minutes();
    $this->post('/reset-password', [...$data, 'token' => $token])
        ->assertSessionHas('error', 'auth:reset_link_invalid');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
    Mail::assertNotQueued(PasswordChangedEmail::class);
});

test('a token of one user does not reset another user', function () {
    $owner = User::factory()->create();
    $victim = User::factory()->create();
    $token = Password::createToken($owner);

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $victim->email,
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertSessionHas('error', 'auth:reset_link_invalid');

    expect(Hash::check('password', $victim->fresh()->password))->toBeTrue();
});

test('the emails render the reset link and the expiry', function () {
    $user = User::factory()->create(['email' => 'jane@example.com']);

    expect((new PasswordResetEmail($user, 'tok123'))->render())
        ->toContain('/reset-password/tok123?email=jane%40example.com')
        ->toContain('30 minutes');
    expect((new PasswordChangedEmail($user))->render())->toContain('/forgot-password');
});

test('the reset form validates the new password', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'new-password-123',
        'password_confirmation' => 'something-else',
    ])->assertSessionHasErrors('password');

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'short',
        'password_confirmation' => 'short',
    ])->assertSessionHasErrors('password');

    expect(Password::tokenExists($user, $token))->toBeTrue();
});
