<?php

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

const SITEVERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

beforeEach(function () {
    Queue::fake();
    config([
        'services.turnstile.enabled' => true,
        'services.turnstile.site_key' => 'site-key',
        'services.turnstile.secret' => 'secret-key',
    ]);
});

function registerWith(array $extra = [])
{
    return test()->post('/register', [
        'name' => 'New User',
        'email' => 'newuser@gmail.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        ...$extra,
    ]);
}

test('the register page gets the site key only when the captcha is on', function () {
    $this->get('/register')->assertInertia(fn (Assert $page) => $page->where('turnstileSiteKey', 'site-key'));

    config(['services.turnstile.secret' => null]);
    $this->get('/register')->assertInertia(fn (Assert $page) => $page->where('turnstileSiteKey', null));

    config(['services.turnstile.secret' => 'secret-key', 'services.turnstile.enabled' => false]);
    $this->get('/register')->assertInertia(fn (Assert $page) => $page->where('turnstileSiteKey', null));
});

test('a solved captcha lets the account through', function () {
    Http::fake([SITEVERIFY => Http::response(['success' => true])]);

    registerWith(['turnstile_token' => 'token'])->assertRedirect('/login');

    expect(User::where('email', 'newuser@gmail.com')->exists())->toBeTrue();
    Http::assertSent(fn (Request $request) => $request['secret'] === 'secret-key' && $request['response'] === 'token');
});

test('registration without a captcha token is rejected', function () {
    Http::fake();

    registerWith()->assertSessionHasErrors('turnstile_token');

    expect(User::count())->toBe(0);
    Http::assertNothingSent();
});

test('a token cloudflare rejects blocks the account', function () {
    Http::fake([SITEVERIFY => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);

    registerWith(['turnstile_token' => 'forged'])->assertSessionHasErrors('turnstile_token');

    expect(User::count())->toBe(0);
});

test('an unreachable cloudflare blocks the account', function () {
    Http::fake([SITEVERIFY => fn () => throw new ConnectionException('timeout')]);

    registerWith(['turnstile_token' => 'token'])->assertSessionHasErrors('turnstile_token');

    expect(User::count())->toBe(0);
});

test('with the captcha off no token is needed and cloudflare is never called', function () {
    config(['services.turnstile.enabled' => false]);
    Http::fake();

    registerWith()->assertRedirect('/login');

    expect(User::where('email', 'newuser@gmail.com')->exists())->toBeTrue();
    Http::assertNothingSent();
});
