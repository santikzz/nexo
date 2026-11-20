<?php

use App\Models\Project;
use App\Models\User;
use App\Models\Vault;
use App\Services\VaultCrypto;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->user = User::factory()->create();
    $this->user->assignRole('member');

    $this->crypto = app(VaultCrypto::class);
});

// give a user a vault identity built from a known passkey, returning that passkey.
function setUpVault(User $user, string $passkey = 'super-secret'): string
{
    $identity = app(VaultCrypto::class)->createIdentity($passkey);

    $user->forceFill([
        'vault_public_key' => $identity['public_key'],
        'vault_private_key' => $identity['private_key'],
        'vault_kdf_salt' => $identity['kdf_salt'],
        'vault_kdf_nonce' => $identity['kdf_nonce'],
        'vault_recovery_key' => $identity['recovery_key'],
        'vault_recovery_salt' => $identity['recovery_salt'],
        'vault_recovery_nonce' => $identity['recovery_nonce'],
    ])->save();

    return $identity['recovery_code'];
}

// ---------------------------------------------------------------------------
// access control
// ---------------------------------------------------------------------------

test('guests are redirected to login', function () {
    $this->get('/dashboard/vault')->assertRedirect('/login');
});

test('a user without keys is sent to setup', function () {
    $this->actingAs($this->user)->get('/dashboard/vault')->assertRedirect(route('vault.setup'));
});

test('a user with keys but locked is sent to unlock', function () {
    setUpVault($this->user);

    $this->actingAs($this->user)->get('/dashboard/vault')->assertRedirect(route('vault.unlock'));
});

// ---------------------------------------------------------------------------
// setup / unlock
// ---------------------------------------------------------------------------

test('setup creates the keypair and returns a recovery code once', function () {
    $this->actingAs($this->user)
        ->post('/dashboard/vault/setup', [
            'passkey' => 'my-passkey',
            'passkey_confirmation' => 'my-passkey',
        ])
        ->assertInertia(fn ($page) => $page
            ->component('dashboard/vault/recovery-code')
            ->has('recoveryCode')
        );

    expect($this->user->fresh()->hasVaultKeys())->toBeTrue();
});

test('setup requires a matching confirmation', function () {
    $this->actingAs($this->user)
        ->post('/dashboard/vault/setup', [
            'passkey' => 'my-passkey',
            'passkey_confirmation' => 'different',
        ])
        ->assertSessionHasErrors('passkey');

    expect($this->user->fresh()->hasVaultKeys())->toBeFalse();
});

test('a correct passkey unlocks the vault', function () {
    setUpVault($this->user, 'open-sesame');

    $this->actingAs($this->user)
        ->post('/dashboard/vault/unlock', ['passkey' => 'open-sesame'])
        ->assertRedirect(route('vault.index'));

    $this->actingAs($this->user)->get('/dashboard/vault')->assertOk();
});

test('a wrong passkey is rejected', function () {
    setUpVault($this->user, 'open-sesame');

    $this->actingAs($this->user)
        ->post('/dashboard/vault/unlock', ['passkey' => 'wrong'])
        ->assertSessionHasErrors('passkey');
});

// ---------------------------------------------------------------------------
// vault crud + items
// ---------------------------------------------------------------------------

test('a user creates a vault and stores an encrypted secret', function () {
    setUpVault($this->user, 'pk');
    $this->actingAs($this->user)->post('/dashboard/vault/unlock', ['passkey' => 'pk']);

    $this->post('/dashboard/vault', ['name' => 'Production'])
        ->assertRedirect();

    $vault = Vault::firstWhere('name', 'Production');
    expect($vault)->not->toBeNull();
    expect($vault->isOwner($this->user))->toBeTrue();

    $this->post("/dashboard/vault/{$vault->uuid}/items", [
        'name' => 'DB password',
        'content' => 'hunter2',
    ])->assertSessionHasNoErrors();

    $item = $vault->items()->first();
    expect($item->name)->toBe('DB password');
    // content is stored encrypted, never as plaintext
    expect($item->encrypted_content)->not->toContain('hunter2');
});

test('the show page decrypts items for a member', function () {
    setUpVault($this->user, 'pk');
    $this->actingAs($this->user)->post('/dashboard/vault/unlock', ['passkey' => 'pk']);

    $this->post('/dashboard/vault', ['name' => 'V']);
    $vault = Vault::firstWhere('name', 'V');
    $this->post("/dashboard/vault/{$vault->uuid}/items", [
        'name' => 'Stripe',
        'content' => 'sk_live_123',
    ]);

    $this->get("/dashboard/vault/{$vault->uuid}")
        ->assertInertia(fn ($page) => $page
            ->component('dashboard/vault/show')
            ->where('items.0.content', 'sk_live_123')
        );
});

// ---------------------------------------------------------------------------
// sharing
// ---------------------------------------------------------------------------

// vaults are shared with people you work with: put both users on one project.
function shareProject(User ...$users): Project
{
    $project = Project::factory()->create();
    $project->users()->sync(array_map(fn (User $user) => $user->id, $users));

    return $project;
}

test('a shared member can decrypt the vault with their own passkey', function () {
    $other = User::factory()->create();
    $other->assignRole('member');
    setUpVault($other, 'other-pk');
    shareProject($this->user, $other);

    setUpVault($this->user, 'owner-pk');
    $this->actingAs($this->user)->post('/dashboard/vault/unlock', ['passkey' => 'owner-pk']);

    $this->post('/dashboard/vault', ['name' => 'Shared', 'user_ids' => [$other->id]]);
    $vault = Vault::firstWhere('name', 'Shared');
    $this->post("/dashboard/vault/{$vault->uuid}/items", [
        'name' => 'secret',
        'content' => 'top-secret-value',
    ]);

    // the other user unlocks with their own passkey and reads the same secret
    $this->actingAs($other)->post('/dashboard/vault/unlock', ['passkey' => 'other-pk']);

    $this->get("/dashboard/vault/{$vault->uuid}")
        ->assertInertia(fn ($page) => $page->where('items.0.content', 'top-secret-value'));
});

test('a non-member cannot view a vault', function () {
    $other = User::factory()->create();
    $other->assignRole('member');
    setUpVault($other, 'other-pk');

    setUpVault($this->user, 'owner-pk');
    $this->actingAs($this->user)->post('/dashboard/vault/unlock', ['passkey' => 'owner-pk']);
    $this->post('/dashboard/vault', ['name' => 'Private']);
    $vault = Vault::firstWhere('name', 'Private');

    $this->actingAs($other)->post('/dashboard/vault/unlock', ['passkey' => 'other-pk']);
    $this->get("/dashboard/vault/{$vault->uuid}")->assertForbidden();
});

test('only the owner can delete a vault', function () {
    $other = User::factory()->create();
    $other->assignRole('member');
    setUpVault($other, 'other-pk');
    shareProject($this->user, $other);

    setUpVault($this->user, 'owner-pk');
    $this->actingAs($this->user)->post('/dashboard/vault/unlock', ['passkey' => 'owner-pk']);
    $this->post('/dashboard/vault', ['name' => 'Owned', 'user_ids' => [$other->id]]);
    $vault = Vault::firstWhere('name', 'Owned');

    // shared member is not the owner → cannot delete
    $this->actingAs($other)->post('/dashboard/vault/unlock', ['passkey' => 'other-pk']);
    $this->delete("/dashboard/vault/{$vault->uuid}")->assertForbidden();

    expect(Vault::whereKey($vault->id)->exists())->toBeTrue();
});

test('a vault is only shared with people you work with', function () {
    $stranger = User::factory()->create();
    $stranger->assignRole('member');
    setUpVault($stranger, 'stranger-pk');

    setUpVault($this->user, 'owner-pk');
    $this->actingAs($this->user)->post('/dashboard/vault/unlock', ['passkey' => 'owner-pk']);

    $this->post('/dashboard/vault', ['name' => 'Nope', 'user_ids' => [$stranger->id]])
        ->assertSessionHasErrors('user_ids.0');

    expect(Vault::where('name', 'Nope')->exists())->toBeFalse();
});

test('a client shares a vault with the team, and team shortcuts never include clients', function () {
    $client = User::factory()->create();
    $client->assignRole('guest');
    setUpVault($client, 'client-pk');

    $otherClient = User::factory()->create();
    $otherClient->assignRole('guest');
    setUpVault($otherClient, 'other-client-pk');

    $notReady = User::factory()->create();
    $notReady->assignRole('member');

    setUpVault($this->user, 'owner-pk');
    $project = shareProject($this->user, $client, $otherClient, $notReady);

    $this->actingAs($client)->post('/dashboard/vault/unlock', ['passkey' => 'client-pk']);

    $this->get('/dashboard/vault/create')
        ->assertInertia(fn (Assert $page) => $page
            ->where('assignableUsers', fn ($people) => collect($people)->firstWhere('id', $notReady->id)['ready'] === false
                && collect($people)->firstWhere('id', $otherClient->id)['is_client'] === true)
            ->where('projectTeams.0.uuid', $project->uuid)
            ->where('projectTeams.0.user_ids', [$this->user->id]));

    // the client puts the credentials in, the team member reads them
    $this->post('/dashboard/vault', ['name' => 'Hosting access', 'user_ids' => [$this->user->id]]);
    $vault = Vault::firstWhere('name', 'Hosting access');
    $this->post("/dashboard/vault/{$vault->uuid}/items", ['name' => 'cPanel', 'content' => 'pa55']);

    $this->actingAs($this->user)->post('/dashboard/vault/unlock', ['passkey' => 'owner-pk']);
    $this->get("/dashboard/vault/{$vault->uuid}")
        ->assertInertia(fn (Assert $page) => $page->where('items.0.content', 'pa55'));

    // people who have not set up their vault cannot be picked yet
    $this->actingAs($client)->post('/dashboard/vault/unlock', ['passkey' => 'client-pk']);
    $this->put("/dashboard/vault/{$vault->uuid}", ['name' => 'Hosting access', 'user_ids' => [$notReady->id]])
        ->assertSessionHasErrors('user_ids.0');
});

test('a client never sees a team vault unless they are added to it', function () {
    $client = User::factory()->create();
    $client->assignRole('guest');
    setUpVault($client, 'client-pk');
    shareProject($this->user, $client);

    setUpVault($this->user, 'owner-pk');
    $this->actingAs($this->user)->post('/dashboard/vault/unlock', ['passkey' => 'owner-pk']);
    $this->post('/dashboard/vault', ['name' => 'Internal']);
    $vault = Vault::firstWhere('name', 'Internal');

    $this->actingAs($client)->post('/dashboard/vault/unlock', ['passkey' => 'client-pk']);
    $this->get('/dashboard/vault')->assertInertia(fn (Assert $page) => $page->has('vaults', 0));
    $this->get("/dashboard/vault/{$vault->uuid}")->assertForbidden();
});

// ---------------------------------------------------------------------------
// recovery
// ---------------------------------------------------------------------------

test('a recovery code resets the passkey and keeps vault access', function () {
    $recoveryCode = setUpVault($this->user, 'forgotten');

    // create a vault under the old passkey
    $this->actingAs($this->user)->post('/dashboard/vault/unlock', ['passkey' => 'forgotten']);
    $this->post('/dashboard/vault', ['name' => 'Survives']);
    $vault = Vault::firstWhere('name', 'Survives');
    $this->post("/dashboard/vault/{$vault->uuid}/items", [
        'name' => 'x',
        'content' => 'still-here',
    ]);
    $this->post('/dashboard/vault/lock');

    // recover with the code, set a new passkey
    $this->post('/dashboard/vault/recover', [
        'recovery_code' => $recoveryCode,
        'passkey' => 'brand-new',
        'passkey_confirmation' => 'brand-new',
    ])->assertRedirect(route('vault.index'));

    // the new passkey unlocks and the old secret still decrypts
    $this->post('/dashboard/vault/lock');
    $this->post('/dashboard/vault/unlock', ['passkey' => 'brand-new'])->assertRedirect(route('vault.index'));
    $this->get("/dashboard/vault/{$vault->uuid}")
        ->assertInertia(fn ($page) => $page->where('items.0.content', 'still-here'));
});

test('a wrong recovery code is rejected', function () {
    setUpVault($this->user, 'forgotten');

    $this->actingAs($this->user)
        ->post('/dashboard/vault/recover', [
            'recovery_code' => 'AAAA-BBBB-CCCC-DDDD-EEEE',
            'passkey' => 'brand-new',
            'passkey_confirmation' => 'brand-new',
        ])
        ->assertSessionHasErrors('recovery_code');
});

// ---------------------------------------------------------------------------
// browser history
// ---------------------------------------------------------------------------

test('vault pages encrypt the browser history', function () {
    // setup shows the recovery code once
    expect($this->actingAs($this->user)->get('/dashboard/vault/setup')->viewData('page')['encryptHistory'])->toBeTrue();

    setUpVault($this->user, 'open-sesame');
    $this->actingAs($this->user)->post('/dashboard/vault/unlock', ['passkey' => 'open-sesame']);

    expect($this->actingAs($this->user)->get('/dashboard/vault')->viewData('page')['encryptHistory'])->toBeTrue();
});

test('locking the vault and signing out clear the browser history', function () {
    setUpVault($this->user, 'open-sesame');
    $this->actingAs($this->user)->post('/dashboard/vault/unlock', ['passkey' => 'open-sesame']);

    $this->actingAs($this->user)->post('/dashboard/vault/lock')->assertRedirect(route('vault.unlock'));
    expect($this->actingAs($this->user)->get('/dashboard/vault/unlock')->viewData('page')['clearHistory'])->toBeTrue();

    $this->actingAs($this->user)->post('/logout');
    expect($this->get('/login')->viewData('page')['clearHistory'])->toBeTrue();
});
