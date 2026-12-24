<?php

use App\Models\MetaConnection;
use App\Models\Project;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->member = User::factory()->create();
    $this->member->assignRole('member');
    $this->guest = User::factory()->create();
    $this->guest->assignRole('guest');

    $this->project = Project::factory()->create();
    $this->otherProject = Project::factory()->create();
    $this->project->users()->sync([$this->member->id, $this->guest->id]);

    config([
        'services.meta.client_id' => 'app-id',
        'services.meta.client_secret' => 'app-secret',
        'services.meta.config_id' => 'config-id',
        'services.meta.redirect' => 'http://localhost/auth/meta/callback',
        'services.meta.graph_version' => 'v23.0',
    ]);
});

function fakeMetaGraph(): void
{
    Http::fake([
        'graph.facebook.com/v23.0/oauth/access_token*' => Http::response(['access_token' => 'user-token', 'expires_in' => 5184000]),
        'graph.facebook.com/v23.0/me/accounts*' => Http::response(['data' => [
            [
                'id' => 'page-1',
                'name' => 'Acme Studio',
                'access_token' => 'page-token',
                'picture' => ['data' => ['url' => 'https://example.com/page.jpg']],
                'instagram_business_account' => ['id' => 'ig-1', 'username' => 'acme.studio', 'name' => 'Acme'],
            ],
            ['id' => 'page-2', 'name' => 'No instagram', 'access_token' => 'page-token-2'],
        ]]),
        'graph.facebook.com/v23.0/me*' => Http::response(['id' => 'meta-user-1', 'name' => 'Alex']),
    ]);
}

function metaCallback($test, User $user, ?string $projectUuid = null, string $state = 'state-1')
{
    return $test->actingAs($user)
        ->withSession(['meta_oauth' => ['state' => 'state-1', 'project' => $projectUuid]])
        ->get("/auth/meta/callback?code=abc&state={$state}");
}

function makeSocialAccount(array $attributes = []): SocialAccount
{
    $connection = MetaConnection::firstOrCreate(
        ['meta_user_id' => 'meta-user-1'],
        ['name' => 'Alex', 'access_token' => 'user-token', 'status' => 'active'],
    );

    return SocialAccount::create([
        'meta_connection_id' => $connection->id,
        'provider' => 'instagram',
        'external_id' => 'ig-'.fake()->unique()->numberBetween(1, 99999),
        'name' => 'Some brand',
        'access_token' => 'page-token',
        ...$attributes,
    ]);
}

test('unauthenticated users are redirected to login', function () {
    $this->get('/dashboard/marketing/meta/connect')->assertRedirect('/login');
    $this->get('/auth/meta/callback')->assertRedirect('/login');
});

test('only admin.settings holders can connect or disconnect meta', function () {
    $connection = makeSocialAccount()->connection;

    $this->actingAs($this->member)->get('/dashboard/marketing/meta/connect')->assertForbidden();
    metaCallback($this, $this->member)->assertForbidden();
    $this->actingAs($this->member)->delete("/dashboard/marketing/meta/{$connection->id}")->assertForbidden();
});

test('connect redirects to the meta dialog with the login config and a state', function () {
    $response = $this->actingAs($this->admin)
        ->get("/dashboard/marketing/meta/connect?project={$this->project->uuid}");

    $location = $response->headers->get('Location');
    expect($location)->toStartWith('https://www.facebook.com/v23.0/dialog/oauth?')
        ->and($location)->toContain('config_id=config-id')
        ->and($location)->toContain('client_id=app-id');

    $pending = session('meta_oauth');
    expect($pending['project'])->toBe($this->project->uuid)
        ->and($location)->toContain('state='.$pending['state']);
});

test('connect refuses when the meta app is not configured', function () {
    config(['services.meta.client_secret' => null]);

    $this->actingAs($this->admin)
        ->from('/dashboard')
        ->get('/dashboard/marketing/meta/connect')
        ->assertRedirect('/dashboard')
        ->assertSessionHas('error', 'marketing.meta_not_configured');
});

test('the callback stores the connection and every page and instagram account', function () {
    fakeMetaGraph();

    metaCallback($this, $this->admin, $this->project->uuid)
        ->assertRedirect(route('projects.marketing.index', $this->project))
        ->assertSessionHas('success', 'marketing.meta_connected');

    $connection = MetaConnection::firstOrFail();
    expect($connection->meta_user_id)->toBe('meta-user-1')
        ->and($connection->access_token)->toBe('user-token')
        ->and($connection->user_id)->toBe($this->admin->id)
        ->and($connection->token_expires_at)->not->toBeNull();

    expect(SocialAccount::count())->toBe(3);

    $instagram = SocialAccount::where('provider', 'instagram')->firstOrFail();
    expect($instagram->external_id)->toBe('ig-1')
        ->and($instagram->username)->toBe('acme.studio')
        ->and($instagram->page_id)->toBe('page-1')
        ->and($instagram->access_token)->toBe('page-token')
        ->and($instagram->project_id)->toBeNull();

    // tokens must be encrypted at rest
    expect(DB::table('meta_connections')->value('access_token'))->not->toBe('user-token')
        ->and(DB::table('social_accounts')->where('external_id', 'ig-1')->value('access_token'))->not->toBe('page-token');
});

test('reconnecting updates the same rows and keeps project assignments', function () {
    fakeMetaGraph();

    metaCallback($this, $this->admin);
    SocialAccount::where('external_id', 'ig-1')->update(['project_id' => $this->project->id]);
    metaCallback($this, $this->admin);

    expect(MetaConnection::count())->toBe(1)
        ->and(SocialAccount::count())->toBe(3)
        ->and(SocialAccount::where('external_id', 'ig-1')->value('project_id'))->toBe($this->project->id);
});

test('the callback rejects a wrong state or a cancelled dialog', function () {
    fakeMetaGraph();

    metaCallback($this, $this->admin, null, 'forged')
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('error', 'marketing.meta_connect_failed');

    $this->actingAs($this->admin)
        ->withSession(['meta_oauth' => ['state' => 'state-1', 'project' => null]])
        ->get('/auth/meta/callback?error=access_denied&state=state-1')
        ->assertSessionHas('error', 'marketing.meta_connect_failed');

    $this->actingAs($this->admin)
        ->get('/auth/meta/callback?code=abc&state=state-1')
        ->assertSessionHas('error', 'marketing.meta_connect_failed');

    expect(MetaConnection::count())->toBe(0);
});

test('the callback reports a meta api error without storing anything', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid code']], 400)]);

    metaCallback($this, $this->admin)->assertSessionHas('error', 'marketing.meta_connect_failed');

    expect(MetaConnection::count())->toBe(0);
});

test('disconnecting drops the tokens but keeps accounts in their projects', function () {
    $account = makeSocialAccount(['project_id' => $this->project->id]);

    $this->actingAs($this->admin)
        ->delete("/dashboard/marketing/meta/{$account->meta_connection_id}")
        ->assertRedirect();

    $account->refresh();
    expect(MetaConnection::count())->toBe(0)
        ->and($account->project_id)->toBe($this->project->id)
        ->and($account->access_token)->toBeNull()
        ->and($account->isLinked())->toBeFalse();
});

test('the marketing tab lists project accounts and the ones it can add', function () {
    $mine = makeSocialAccount(['project_id' => $this->project->id]);
    $free = makeSocialAccount();
    makeSocialAccount(['project_id' => $this->otherProject->id]);

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->project->uuid}/marketing")
        ->assertInertia(fn ($page) => $page
            ->has('accounts', 1)
            ->where('accounts.0.id', $mine->id)
            ->has('availableAccounts', 1)
            ->where('availableAccounts.0.id', $free->id)
            ->where('meta.canConnect', false)
            ->has('meta.connections', 0));

    $this->actingAs($this->admin)
        ->get("/dashboard/projects/{$this->project->uuid}/marketing")
        ->assertInertia(fn ($page) => $page
            ->where('meta.canConnect', true)
            ->has('meta.connections', 1));
});

test('a member adds a free account to the project and removes it', function () {
    $account = makeSocialAccount();
    $url = "/dashboard/projects/{$this->project->uuid}/marketing/accounts";

    $this->actingAs($this->member)->post($url, ['social_account_id' => $account->id])->assertRedirect();
    expect($account->fresh()->project_id)->toBe($this->project->id);

    $this->actingAs($this->member)->delete("{$url}/{$account->id}")->assertRedirect();
    expect($account->fresh()->project_id)->toBeNull();
});

test('an account of another project cannot be taken or removed from here', function () {
    $account = makeSocialAccount(['project_id' => $this->otherProject->id]);
    $url = "/dashboard/projects/{$this->project->uuid}/marketing/accounts";

    $this->actingAs($this->member)
        ->post($url, ['social_account_id' => $account->id])
        ->assertSessionHas('error', 'marketing.account_taken');

    $this->actingAs($this->member)->delete("{$url}/{$account->id}")->assertNotFound();

    expect($account->fresh()->project_id)->toBe($this->otherProject->id);
});

test('guests and unassigned members cannot manage project accounts', function () {
    $account = makeSocialAccount();

    $this->actingAs($this->guest)
        ->post("/dashboard/projects/{$this->project->uuid}/marketing/accounts", ['social_account_id' => $account->id])
        ->assertForbidden();

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->otherProject->uuid}/marketing/accounts", ['social_account_id' => $account->id])
        ->assertForbidden();

    expect($account->fresh()->project_id)->toBeNull();
});

test('attaching validates the account id', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/marketing/accounts", ['social_account_id' => 999])
        ->assertSessionHasErrors('social_account_id');
});

test('deleting a project frees its accounts', function () {
    $account = makeSocialAccount(['project_id' => $this->project->id]);

    $this->project->forceDelete();

    expect($account->fresh()->project_id)->toBeNull();
});
