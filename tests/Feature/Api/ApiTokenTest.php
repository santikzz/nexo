<?php

use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->member = User::factory()->create();
    $this->member->assignRole('member');

    $this->guest = User::factory()->create();
    $this->guest->assignRole('guest');
});

// ---------------------------------------------------------------------------
// the api.use permission
// ---------------------------------------------------------------------------

test('members hold api.use by default and guests do not', function () {
    expect($this->member->allows(Permission::ApiUse))->toBeTrue();
    expect($this->guest->allows(Permission::ApiUse))->toBeFalse();
});

test('a client never holds api.use, not through a role nor through the override', function () {
    $clientRole = Role::create(['name' => 'Client plus', 'is_client' => true, 'feature_permissions' => ['api.use', 'documents.use']]);
    $client = User::factory()->create(['permissions' => ['api.use']]);
    $client->assignRole($clientRole);

    expect($clientRole->featurePermissions())->toBe(['documents.use']);
    expect($client->allows(Permission::ApiUse))->toBeFalse();
});

test('a client role cannot be saved with api.use', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)
        ->post('/dashboard/admin/roles', [
            'name' => 'Client agent',
            'is_client' => true,
            'feature_permissions' => ['api.use'],
            'project_permissions' => [],
        ])
        ->assertSessionHasErrors('feature_permissions');
});

// ---------------------------------------------------------------------------
// the settings page
// ---------------------------------------------------------------------------

test('guests are redirected to login', function () {
    $this->get('/settings/api-tokens')->assertRedirect('/login');
});

test('a member sees only their own tokens', function () {
    $this->member->createToken('Laptop');
    User::factory()->create()->createToken('Someone else');

    $this->actingAs($this->member)
        ->get('/settings/api-tokens')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/api-tokens')
            ->has('tokens', 1)
            ->where('tokens.0.name', 'Laptop')
            ->missing('tokens.0.token'));
});

test('a client cannot open the page or make a token', function () {
    $this->actingAs($this->guest)->get('/settings/api-tokens')->assertForbidden();

    $this->actingAs($this->guest)
        ->post('/settings/api-tokens', ['name' => 'Agent', 'expires_in' => '30'])
        ->assertForbidden();

    expect(PersonalAccessToken::count())->toBe(0);
});

test('a new token is read-only by default, expires and is shown once', function () {
    $this->actingAs($this->member)
        ->post('/settings/api-tokens', ['name' => 'Claude Code', 'expires_in' => '30'])
        ->assertRedirect()
        ->assertSessionHas('api_token');

    $token = PersonalAccessToken::sole();
    expect($token->abilities)->toBe(['read']);
    expect($token->expires_at->isSameDay(now()->addDays(30)))->toBeTrue();

    $plain = session('api_token')['token'];
    expect(PersonalAccessToken::findToken($plain)?->is($token))->toBeTrue();
    expect($token->token)->not->toBe($plain);

    expect(AuditLog::where('action', 'api_token.created')->first())
        ->subject_label->toBe('Claude Code')
        ->changes->toBe(['write' => false, 'expires_on' => now()->addDays(30)->toDateString()]);
});

test('a token can have write access and no expiry', function () {
    $this->actingAs($this->member)
        ->post('/settings/api-tokens', ['name' => 'Server', 'write' => true, 'expires_in' => 'never'])
        ->assertRedirect();

    $token = PersonalAccessToken::sole();
    expect($token->abilities)->toBe(['read', 'write']);
    expect($token->expires_at)->toBeNull();
});

test('token input is validated', function () {
    $this->actingAs($this->member)
        ->post('/settings/api-tokens', ['name' => str_repeat('a', 101), 'expires_in' => '12'])
        ->assertSessionHasErrors(['name', 'expires_in']);

    $this->actingAs($this->member)
        ->post('/settings/api-tokens', ['name' => '', 'expires_in' => 'never', 'write' => 'yes'])
        ->assertSessionHasErrors(['name', 'write']);
});

test('a member revokes their own token but not the token of someone else', function () {
    $own = $this->member->createToken('Mine')->accessToken;
    $other = User::factory()->create()->createToken('Theirs')->accessToken;

    $this->actingAs($this->member)->delete("/settings/api-tokens/{$other->id}")->assertNotFound();
    $this->actingAs($this->member)->delete("/settings/api-tokens/{$own->id}")->assertRedirect();

    expect(PersonalAccessToken::pluck('id')->all())->toBe([$other->id]);
    expect(AuditLog::where('action', 'api_token.revoked')->value('subject_label'))->toBe('Mine');
});

test('deleting a user deletes their tokens', function () {
    $this->member->createToken('Mine');

    $this->member->delete();

    expect(PersonalAccessToken::count())->toBe(0);
});

test('the skill downloads with the urls of this server', function () {
    $this->actingAs($this->member)
        ->get('/settings/api-tokens/skill')
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="SKILL.md"')
        ->assertSee('name: nexo', false)
        ->assertSee(url('/mcp'), false);

    $this->actingAs($this->guest)->get('/settings/api-tokens/skill')->assertForbidden();
});

// ---------------------------------------------------------------------------
// the gate of the api and the mcp server
// ---------------------------------------------------------------------------

test('the api refuses a request without a token', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized();
    $this->get('/api/v1/me')->assertUnauthorized();
    $this->postJson('/mcp', [])->assertUnauthorized();
});

test('the api refuses a web session without a token', function () {
    $this->actingAs($this->member)->getJson('/api/v1/me')->assertUnauthorized();
});

test('a valid token reaches the api', function () {
    $token = $this->member->createToken('Agent', ['read'])->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('user.id', $this->member->id)
        ->assertJsonPath('token.write', false);

    expect($this->member->tokens()->value('last_used_at'))->not->toBeNull();
});

test('an expired token is refused', function () {
    $token = $this->member->createToken('Old', ['read'], now()->subMinute())->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
});

test('a token stops working when its owner becomes a client or loses api.use', function () {
    $token = $this->member->createToken('Agent', ['read'])->plainTextToken;

    $this->member->syncRoles(['member', 'guest']);
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/me')->assertForbidden();

    $this->member->syncRoles(['member']);
    $this->member->update(['permissions' => ['todo.use']]);
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/me')->assertForbidden();
});

test('a read-only token cannot write through the rest api', function () {
    $token = $this->member->createToken('Agent', ['read'])->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/tasks', ['title' => 'x'])
        ->assertForbidden()
        ->assertJsonPath('message', 'This token is read-only. Create a token with write access to make changes.');
});

test('the api docs open for people who may use the api', function () {
    $this->actingAs($this->member)->get('/docs/api.json')->assertOk()->assertJsonPath('info.title', config('app.name'));
    $this->actingAs($this->guest)->get('/docs/api.json')->assertForbidden();
});
