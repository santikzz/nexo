<?php

use App\Models\AuditLog;
use App\Models\User;
use Laravel\Socialite\Contracts\Factory as SocialiteFactory;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;

function fakeGoogleUser(bool $emailVerified): void
{
    $socialiteUser = (new SocialiteUser)
        ->setRaw(['email_verified' => $emailVerified])
        ->map(['id' => 'google-1', 'name' => 'Gina Google', 'email' => 'gina@gmail.com']);

    $provider = Mockery::mock(GoogleProvider::class);
    $provider->shouldReceive('user')->andReturn($socialiteUser);
    $provider->shouldReceive('with')->andReturnSelf();
    $provider->shouldReceive('redirect')->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));
    app(SocialiteFactory::class)->extend('google', fn () => $provider);
}

test('a google sign up saves the email as verified', function () {
    fakeGoogleUser(emailVerified: true);

    $this->get('/auth/google/callback')->assertRedirect('/login')->assertSessionHas('success', 'auth:account_pending');

    $user = User::firstWhere('provider_id', 'google-1');
    expect($user->email_verified_at)->not->toBeNull();
    expect($user->accepted_at)->toBeNull();
    $this->assertGuest();
});

test('an older unverified google account is verified on its next sign in', function () {
    fakeGoogleUser(emailVerified: true);
    $user = User::factory()->unverified()->create(['email' => 'gina@gmail.com', 'provider' => 'google', 'provider_id' => 'google-1']);

    $this->get('/auth/google/callback')->assertRedirect(route('dashboard'));

    expect($user->fresh()->email_verified_at)->not->toBeNull();
    $this->assertAuthenticatedAs($user);
});

test('an email that google did not verify stays unverified', function () {
    fakeGoogleUser(emailVerified: false);

    $this->get('/auth/google/callback');

    expect(User::firstWhere('provider_id', 'google-1')->email_verified_at)->toBeNull();
});

test('guests cannot link or unlink a google account', function () {
    $this->get('/settings/google/link')->assertRedirect('/login');
    $this->delete('/settings/google')->assertRedirect('/login');
});

test('starting a link marks the session and goes to google', function () {
    fakeGoogleUser(emailVerified: true);

    $this->actingAs(User::factory()->create())
        ->get('/settings/google/link')
        ->assertRedirect('https://accounts.google.com/o/oauth2/auth')
        ->assertSessionHas('google_link', true);
});

test('an account that already has google is not sent to google again', function () {
    $user = User::factory()->create(['provider_id' => 'google-1']);

    $this->actingAs($user)->get('/settings/google/link')->assertRedirect('/settings/security')->assertSessionMissing('google_link');
});

test('a password account links google and signs in with it', function () {
    fakeGoogleUser(emailVerified: true);
    $user = User::factory()->create(['email' => 'work@example.com']);

    $this->actingAs($user)
        ->withSession(['google_link' => true])
        ->get('/auth/google/callback')
        ->assertRedirect('/settings/security')
        ->assertSessionHas('success', 'settings:security.google_linked');

    expect($user->fresh()->provider_id)->toBe('google-1');
    expect($user->fresh()->provider)->toBeNull();
    expect(AuditLog::firstWhere('action', 'user.google_linked')->subject_id)->toBe($user->id);

    $this->post('/logout');
    $this->get('/auth/google/callback')->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});

test('a linked account keeps its password sign in', function () {
    $user = User::factory()->create(['email' => 'work@example.com', 'provider_id' => 'google-1']);

    $this->post('/login', ['email' => 'work@example.com', 'password' => 'password'])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

test('a google account linked to another user cannot be linked again', function () {
    fakeGoogleUser(emailVerified: true);
    User::factory()->create(['provider_id' => 'google-1']);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['google_link' => true])
        ->get('/auth/google/callback')
        ->assertRedirect('/settings/security')
        ->assertSessionHas('error', 'settings:security.google_taken');

    expect($user->fresh()->provider_id)->toBeNull();
});

test('a linked google email does not verify another account email', function () {
    fakeGoogleUser(emailVerified: true);
    $user = User::factory()->unverified()->create(['email' => 'work@example.com', 'provider_id' => 'google-1']);

    $this->get('/auth/google/callback')->assertRedirect(route('dashboard'));

    expect($user->fresh()->email_verified_at)->toBeNull();
});

test('a password account unlinks google', function () {
    $user = User::factory()->create(['provider_id' => 'google-1']);

    $this->actingAs($user)
        ->from('/settings/security')
        ->delete('/settings/google')
        ->assertRedirect('/settings/security')
        ->assertSessionHas('success', 'settings:security.google_unlinked');

    expect($user->fresh()->provider_id)->toBeNull();
    expect(AuditLog::firstWhere('action', 'user.google_unlinked')->subject_id)->toBe($user->id);
});

test('a google-only account cannot unlink google', function () {
    $user = User::factory()->create(['provider' => 'google', 'provider_id' => 'google-1']);

    $this->actingAs($user)
        ->delete('/settings/google')
        ->assertSessionHas('error', 'settings:security.google_only');

    expect($user->fresh()->provider_id)->toBe('google-1');
});

test('the security page tells whether google is linked', function () {
    $user = User::factory()->create(['provider_id' => 'google-1']);

    $this->actingAs($user)
        ->get('/settings/security')
        ->assertInertia(fn ($page) => $page->where('google', ['linked' => true, 'only' => false]));
});
