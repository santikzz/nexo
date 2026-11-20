<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Passkeys;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passkeys\Passkey;
use ParagonIE\ConstantTime\Base64UrlSafe;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;

function enabledUser(array $attributes = []): User
{
    return User::factory()->create([
        'two_factor_secret' => app(Google2FA::class)->generateSecretKey(),
        'two_factor_confirmed_at' => now(),
        'two_factor_recovery_codes' => ['aaaaaaaaaa-bbbbbbbbbb'],
        ...$attributes,
    ]);
}

function addPasskey(User $user, string $name = 'YubiKey'): Passkey
{
    return $user->passkeys()->create(['name' => $name, 'credential_id' => Base64UrlSafe::encodeUnpadded($name.'-'.$user->id), 'credential' => []]);
}

test('guests are redirected to login', function () {
    $this->get('/settings/security')->assertRedirect('/login');
    $this->post('/settings/two-factor/totp')->assertRedirect('/login');
    $this->post('/settings/passkeys')->assertRedirect('/login');
});

test('the security page tells the state of each method and never the secrets', function () {
    $user = enabledUser(['two_factor_email_enabled_at' => now()]);
    addPasskey($user);

    $this->actingAs($user)
        ->get('/settings/security')
        ->assertInertia(fn (Assert $page) => $page
            ->where('twoFactor.totp', true)
            ->where('twoFactor.email', true)
            ->where('twoFactor.hasPassword', true)
            ->where('twoFactor.hasRecoveryCodes', true)
            ->where('twoFactor.setup', null)
            ->where('recoveryCodes', null)
            ->has('twoFactor.passkeys', 1, fn (Assert $passkey) => $passkey->where('name', 'YubiKey')->etc())
            ->missing('auth.user.two_factor_secret')
            ->missing('auth.user.two_factor_recovery_codes'));
});

// ---------------------------------------------------------------------------
// authenticator app
// ---------------------------------------------------------------------------

test('the setup makes a secret and the first confirmed code turns it on with recovery codes', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/settings/two-factor/totp')->assertRedirect();

    $user->refresh();
    expect($user->two_factor_secret)->not->toBeNull()
        ->and($user->two_factor_confirmed_at)->toBeNull()
        ->and($user->hasTwoFactor())->toBeFalse();

    $this->actingAs($user)
        ->get('/settings/security')
        ->assertInertia(fn (Assert $page) => $page->where('twoFactor.setup.secret', $user->two_factor_secret)->has('twoFactor.setup.url'));

    $this->actingAs($user)
        ->post('/settings/two-factor/totp/confirm', ['code' => '000000'])
        ->assertSessionHasErrors('code');

    $this->actingAs($user)
        ->post('/settings/two-factor/totp/confirm', ['code' => app(Google2FA::class)->getCurrentOtp($user->two_factor_secret)])
        ->assertRedirect()
        ->assertSessionHas('success', 'two_factor.totp_on')
        ->assertSessionHas('recovery_codes', fn (array $codes) => count($codes) === 8);

    $user->refresh();
    expect($user->hasTwoFactor())->toBeTrue()
        ->and($user->two_factor_recovery_codes)->toHaveCount(8);
    expect(AuditLog::where('action', 'user.two_factor_enabled')->where('subject_id', $user->id)->exists())->toBeTrue();
});

test('cancelling an unconfirmed setup needs no password', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post('/settings/two-factor/totp');

    $this->actingAs($user)->delete('/settings/two-factor/totp')->assertRedirect();

    expect($user->fresh()->two_factor_secret)->toBeNull();
});

test('turning the app off needs the password and drops the codes with the last method', function () {
    $user = enabledUser();

    $this->actingAs($user)->delete('/settings/two-factor/totp')->assertSessionHasErrors('current_password');
    $this->actingAs($user)->delete('/settings/two-factor/totp', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
    expect($user->fresh()->hasTwoFactor())->toBeTrue();

    $this->actingAs($user)
        ->delete('/settings/two-factor/totp', ['current_password' => 'password'])
        ->assertRedirect()
        ->assertSessionHas('success', 'two_factor.totp_off');

    $user->refresh();
    expect($user->hasTwoFactor())->toBeFalse()
        ->and($user->two_factor_secret)->toBeNull()
        ->and($user->two_factor_recovery_codes)->toBeNull();
});

test('a google-only account turns a method off without a password', function () {
    $user = enabledUser(['provider' => 'google', 'provider_id' => 'g-1']);

    $this->actingAs($user)
        ->get('/settings/security')
        ->assertInertia(fn (Assert $page) => $page->where('twoFactor.hasPassword', false));

    $this->actingAs($user)->delete('/settings/two-factor/totp')->assertRedirect()->assertSessionHasNoErrors();

    expect($user->fresh()->hasTwoFactor())->toBeFalse();
});

// ---------------------------------------------------------------------------
// email code
// ---------------------------------------------------------------------------

test('the email method turns on with recovery codes and off with the password', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/settings/two-factor/email')
        ->assertRedirect()
        ->assertSessionHas('success', 'two_factor.email_on')
        ->assertSessionHas('recovery_codes');

    expect($user->fresh()->twoFactorMethods())->toBe(['email']);

    $this->actingAs($user)->delete('/settings/two-factor/email')->assertSessionHasErrors('current_password');

    $this->actingAs($user)
        ->delete('/settings/two-factor/email', ['current_password' => 'password'])
        ->assertSessionHas('success', 'two_factor.email_off');

    expect($user->fresh()->hasTwoFactor())->toBeFalse();
});

test('a second method keeps the existing recovery codes', function () {
    $user = enabledUser();

    $this->actingAs($user)->post('/settings/two-factor/email')->assertSessionMissing('recovery_codes');

    expect($user->fresh()->two_factor_recovery_codes)->toBe(['aaaaaaaaaa-bbbbbbbbbb']);
});

// ---------------------------------------------------------------------------
// recovery codes
// ---------------------------------------------------------------------------

test('showing and regenerating the codes need the password', function () {
    $user = enabledUser();

    $this->actingAs($user)->post('/settings/two-factor/recovery-codes/show')->assertSessionHasErrors('current_password');
    $this->actingAs($user)
        ->post('/settings/two-factor/recovery-codes/show', ['current_password' => 'password'])
        ->assertSessionHas('recovery_codes', ['aaaaaaaaaa-bbbbbbbbbb']);

    $this->actingAs($user)->post('/settings/two-factor/recovery-codes')->assertSessionHasErrors('current_password');
    $this->actingAs($user)
        ->post('/settings/two-factor/recovery-codes', ['current_password' => 'password'])
        ->assertSessionHas('success', 'two_factor.codes_regenerated')
        ->assertSessionHas('recovery_codes', fn (array $codes) => count($codes) === 8 && ! in_array('aaaaaaaaaa-bbbbbbbbbb', $codes, true));

    expect($user->fresh()->two_factor_recovery_codes)->toHaveCount(8);
});

test('a user without a method has no codes to show or make', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/settings/two-factor/recovery-codes/show', ['current_password' => 'password'])->assertSessionMissing('recovery_codes');
    $this->actingAs($user)->post('/settings/two-factor/recovery-codes', ['current_password' => 'password'])->assertSessionMissing('recovery_codes');

    expect($user->fresh()->two_factor_recovery_codes)->toBeNull();
});

// ---------------------------------------------------------------------------
// passkeys
// ---------------------------------------------------------------------------

test('the registration options name the user and exclude their passkeys', function () {
    $user = User::factory()->create();
    addPasskey($user);

    $this->actingAs($user)
        ->getJson('/settings/passkeys/options')
        ->assertOk()
        ->assertJsonPath('options.user.name', $user->email)
        ->assertJsonPath('options.rp.id', parse_url(config('app.url'), PHP_URL_HOST))
        ->assertJsonCount(1, 'options.excludeCredentials');

    expect(session('passkey.registration_options'))->toBeString();
});

test('a stored passkey turns the method on with recovery codes', function () {
    $user = User::factory()->create();
    $credential = ['id' => 'a', 'rawId' => 'a', 'type' => 'public-key', 'response' => ['clientDataJSON' => 'x']];

    $this->partialMock(Passkeys::class)
        ->shouldReceive('register')
        ->once()
        ->withArgs(fn ($request, User $owner, string $name, array $sent) => $owner->is($user) && $name === 'MacBook' && $sent === $credential)
        ->andReturnUsing(fn () => addPasskey($user, 'MacBook'));

    $this->actingAs($user)
        ->postJson('/settings/passkeys', ['name' => 'MacBook', 'credential' => $credential])
        ->assertOk()
        ->assertJsonPath('name', 'MacBook')
        ->assertSessionHas('success', 'two_factor.passkey_added')
        ->assertSessionHas('recovery_codes');

    expect($user->fresh()->twoFactorMethods())->toBe(['passkey']);
});

test('a credential with the wrong shape never reaches the ceremony', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/settings/passkeys', ['name' => 'MacBook', 'credential' => ['id' => 'a', 'type' => 'other']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['credential.rawId', 'credential.type', 'credential.response']);

    expect($user->passkeys()->count())->toBe(0);
});

test('a passkey is removed with the password, and only by its owner', function () {
    $user = User::factory()->create();
    $passkey = addPasskey($user);
    $other = User::factory()->create();

    $this->actingAs($other)->delete("/settings/passkeys/{$passkey->id}", ['current_password' => 'password'])->assertNotFound();
    $this->actingAs($user)->delete("/settings/passkeys/{$passkey->id}")->assertSessionHasErrors('current_password');
    expect($passkey->fresh())->not->toBeNull();

    $this->actingAs($user)
        ->delete("/settings/passkeys/{$passkey->id}", ['current_password' => 'password'])
        ->assertRedirect()
        ->assertSessionHas('success', 'two_factor.passkey_removed');

    expect($passkey->fresh())->toBeNull()
        ->and($user->fresh()->hasTwoFactor())->toBeFalse();
});

// ---------------------------------------------------------------------------
// admin reset
// ---------------------------------------------------------------------------

test('an admin resets the second factor of a locked-out user', function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $member = User::factory()->create();
    $member->assignRole('member');
    $user = enabledUser(['two_factor_email_enabled_at' => now()]);
    addPasskey($user);

    $this->actingAs($member)->post("/dashboard/users/{$user->uuid}/two-factor-reset")->assertForbidden();
    expect($user->fresh()->hasTwoFactor())->toBeTrue();

    // one's own second factor goes through the settings, with the password
    $this->actingAs($admin)->post("/dashboard/users/{$admin->uuid}/two-factor-reset")->assertForbidden();

    $this->actingAs($admin)
        ->get("/dashboard/users/{$user->uuid}")
        ->assertInertia(fn (Assert $page) => $page->where('user.two_factor_enabled', true));

    $this->actingAs($admin)
        ->post("/dashboard/users/{$user->uuid}/two-factor-reset")
        ->assertRedirect()
        ->assertSessionHas('success', 'user.two_factor_reset');

    $user->refresh();
    expect($user->hasTwoFactor())->toBeFalse()
        ->and($user->two_factor_secret)->toBeNull()
        ->and($user->two_factor_recovery_codes)->toBeNull()
        ->and($user->passkeys()->count())->toBe(0);
    expect(AuditLog::where('action', 'user.two_factor_reset')->where('actor_id', $admin->id)->exists())->toBeTrue();
});
