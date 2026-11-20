<?php

use App\Mail\TwoFactorCodeEmail;
use App\Models\User;
use App\Services\Passkeys;
use App\Services\TwoFactor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Passkey;
use Laravel\Socialite\Contracts\Factory as SocialiteFactory;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use ParagonIE\ConstantTime\Base64UrlSafe;
use PragmaRX\Google2FA\Google2FA;

function userWithTotp(array $attributes = []): User
{
    return User::factory()->create([
        'two_factor_secret' => app(Google2FA::class)->generateSecretKey(),
        'two_factor_confirmed_at' => now(),
        'two_factor_recovery_codes' => ['aaaaaaaaaa-bbbbbbbbbb', 'cccccccccc-dddddddddd'],
        ...$attributes,
    ]);
}

function totpCode(User $user): string
{
    return app(Google2FA::class)->getCurrentOtp($user->two_factor_secret);
}

function passkeyFor(User $user): Passkey
{
    return $user->passkeys()->create(['name' => 'YubiKey', 'credential_id' => Base64UrlSafe::encodeUnpadded('cred-'.$user->id), 'credential' => []]);
}

// a credential with the right shape; the ceremony itself is mocked on App\Services\Passkeys
function credentialPayload(): array
{
    return ['credential' => ['id' => 'abc', 'rawId' => 'abc', 'type' => 'public-key', 'response' => ['clientDataJSON' => 'x']]];
}

// ---------------------------------------------------------------------------
// the password login stops at the challenge
// ---------------------------------------------------------------------------

test('a user without a second factor signs in as before', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

test('a user with a second factor gets no session before the challenge', function () {
    $user = userWithTotp();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/two-factor-challenge')
        ->assertCookieMissing('remember_web_'.sha1('Illuminate\Auth\SessionGuard'));

    $this->assertGuest();
    $this->get('/two-factor-challenge')->assertOk();
});

test('the password is checked on the account that signs in, not on an email twin', function () {
    // the email column is case-sensitive on pgsql and sqlite, so a twin row can exist
    $victim = User::factory()->create(['email' => 'victim@example.com', 'password' => 'victim-secret']);
    User::factory()->create(['email' => 'Victim@example.com', 'password' => 'twin-secret']);

    $this->post('/login', ['email' => 'Victim@example.com', 'password' => 'twin-secret'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->post('/login', ['email' => 'Victim@example.com', 'password' => 'victim-secret'])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($victim);
});

test('a wrong password never reaches the challenge', function () {
    $user = userWithTotp();

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');

    $this->get('/two-factor-challenge')->assertRedirect('/login');
});

test('the challenge page without a pending login goes to the login', function () {
    $this->get('/two-factor-challenge')->assertRedirect('/login');
    $this->post('/two-factor-challenge', ['method' => 'totp', 'code' => '123456'])->assertRedirect('/login');
});

test('an expired pending login goes back to the login', function () {
    $user = userWithTotp();
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->travel(TwoFactor::MINUTES + 1)->minutes();

    $this->post('/two-factor-challenge', ['method' => 'totp', 'code' => totpCode($user)])->assertRedirect('/login');
    $this->assertGuest();
});

// ---------------------------------------------------------------------------
// the codes
// ---------------------------------------------------------------------------

test('a code from the authenticator app signs in and remembers the browser', function () {
    $user = userWithTotp();
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->post('/two-factor-challenge', ['method' => 'totp', 'code' => totpCode($user)])
        ->assertRedirect(route('dashboard'))
        ->assertCookie('remember_web_'.sha1('Illuminate\Auth\SessionGuard'));

    $this->assertAuthenticatedAs($user);
});

test('a wrong code keeps the guest out', function () {
    $user = userWithTotp();
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->from('/two-factor-challenge')
        ->post('/two-factor-challenge', ['method' => 'totp', 'code' => '000000'])
        ->assertRedirect('/two-factor-challenge')
        ->assertSessionHasErrors(['code' => 'auth:two_factor.invalid_code']);

    $this->assertGuest();
});

test('a code from the app works only once', function () {
    $user = userWithTotp();
    $code = totpCode($user);

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['method' => 'totp', 'code' => $code]);
    $this->post('/logout');

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['method' => 'totp', 'code' => $code])->assertSessionHasErrors('code');

    $this->assertGuest();
});

test('a method the user did not turn on is refused', function () {
    $user = userWithTotp();
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->post('/two-factor-challenge', ['method' => 'email', 'code' => '123456'])->assertSessionHasErrors('method');
    $this->post('/two-factor-challenge', ['method' => 'passkey', 'code' => '123456'])->assertSessionHasErrors('method');
});

test('five wrong codes lock the pending login for a minute', function () {
    $user = userWithTotp();
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    foreach (range(1, 5) as $attempt) {
        $this->post('/two-factor-challenge', ['method' => 'totp', 'code' => '000000']);
    }

    $this->post('/two-factor-challenge', ['method' => 'totp', 'code' => totpCode($user)])
        ->assertSessionHasErrors(['code' => 'auth:two_factor.throttled']);

    $this->assertGuest();
});

test('a recovery code signs in and is spent', function () {
    $user = userWithTotp();
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->post('/two-factor-challenge', ['method' => 'recovery', 'code' => 'aaaaaaaaaa-bbbbbbbbbb'])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->two_factor_recovery_codes)->toBe(['cccccccccc-dddddddddd']);

    $this->post('/logout');
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['method' => 'recovery', 'code' => 'aaaaaaaaaa-bbbbbbbbbb'])->assertSessionHasErrors('code');
    $this->assertGuest();
});

// ---------------------------------------------------------------------------
// the email code
// ---------------------------------------------------------------------------

test('an email-only user gets the code when the challenge opens', function () {
    Mail::fake();
    $user = User::factory()->create(['two_factor_email_enabled_at' => now(), 'two_factor_recovery_codes' => ['x-y']]);
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->get('/two-factor-challenge')->assertOk();
    $this->get('/two-factor-challenge')->assertOk();

    Mail::assertQueued(TwoFactorCodeEmail::class, fn (TwoFactorCodeEmail $mail) => $mail->hasTo($user->email));
    Mail::assertQueuedCount(1);
});

test('the email code signs in once', function () {
    Mail::fake();
    $user = User::factory()->create(['two_factor_email_enabled_at' => now()]);
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->post('/two-factor-challenge/email')->assertSessionHas('success', 'auth:two_factor.email_sent');

    $code = null;
    Mail::assertQueued(TwoFactorCodeEmail::class, function (TwoFactorCodeEmail $mail) use (&$code) {
        $code = $mail->code;

        return true;
    });

    $this->post('/two-factor-challenge', ['method' => 'email', 'code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/two-factor-challenge', ['method' => 'email', 'code' => $code])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect(Cache::has("two_factor:email:{$user->id}"))->toBeFalse();
});

test('the email code is not sent to a user without the method', function () {
    Mail::fake();
    $user = userWithTotp();
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->post('/two-factor-challenge/email')->assertRedirect('/login');

    Mail::assertNothingQueued();
});

// ---------------------------------------------------------------------------
// the passkey
// ---------------------------------------------------------------------------

test('the passkey options are only for a pending user with a passkey', function () {
    $this->getJson('/two-factor-challenge/passkey/options')->assertForbidden();

    $user = userWithTotp();
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->getJson('/two-factor-challenge/passkey/options')->assertForbidden();

    passkeyFor($user);
    $this->getJson('/two-factor-challenge/passkey/options')
        ->assertOk()
        ->assertJsonPath('options.allowCredentials.0.type', 'public-key')
        ->assertJsonPath('options.userVerification', 'required');
});

test('a verified passkey signs in', function () {
    $user = User::factory()->create();
    $passkey = passkeyFor($user);
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->partialMock(Passkeys::class)
        ->shouldReceive('verify')
        ->once()
        ->withArgs(fn ($request, User $pending, array $credential) => $pending->is($user) && $credential['id'] === 'abc')
        ->andReturn($passkey);

    $this->postJson('/two-factor-challenge/passkey', credentialPayload())
        ->assertOk()
        ->assertJsonPath('redirect', route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

test('a passkey that does not verify keeps the guest out', function () {
    $user = User::factory()->create();
    passkeyFor($user);
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->partialMock(Passkeys::class)
        ->shouldReceive('verify')
        ->once()
        ->andThrow(ValidationException::withMessages(['credential' => 'nope']));

    $this->postJson('/two-factor-challenge/passkey', credentialPayload())->assertUnprocessable();
    $this->postJson('/two-factor-challenge/passkey', ['credential' => ['id' => 'abc']])->assertUnprocessable();

    $this->assertGuest();
});

test('a credential without the options of a started ceremony is refused', function () {
    $user = User::factory()->create();
    passkeyFor($user);
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->postJson('/two-factor-challenge/passkey', credentialPayload())
        ->assertUnprocessable()
        ->assertJsonPath('errors.credential.0', 'auth:two_factor.passkey_expired');

    $this->assertGuest();
});

// ---------------------------------------------------------------------------
// google
// ---------------------------------------------------------------------------

test('a google sign-in also stops at the challenge', function () {
    $socialiteUser = (new SocialiteUser)
        ->setRaw(['email_verified' => true])
        ->map(['id' => 'google-1', 'name' => 'Gina Google', 'email' => 'gina@gmail.com']);
    $provider = Mockery::mock(GoogleProvider::class);
    $provider->shouldReceive('user')->andReturn($socialiteUser);
    app(SocialiteFactory::class)->extend('google', fn () => $provider);

    $user = userWithTotp(['email' => 'gina@gmail.com', 'provider' => 'google', 'provider_id' => 'google-1']);

    $this->get('/auth/google/callback')->assertRedirect('/two-factor-challenge');
    $this->assertGuest();

    $this->post('/two-factor-challenge', ['method' => 'totp', 'code' => totpCode($user)])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});
