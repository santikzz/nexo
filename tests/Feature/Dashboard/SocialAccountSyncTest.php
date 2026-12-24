<?php

use App\Jobs\Marketing\BackfillSocialAccount;
use App\Jobs\Marketing\SyncAllSocialAccounts;
use App\Jobs\Marketing\SyncSocialAccount;
use App\Models\MetaConnection;
use App\Models\Project;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Meta\SocialAccountSyncer;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->member = User::factory()->create();
    $this->member->assignRole('member');
    $this->guest = User::factory()->create();
    $this->guest->assignRole('guest');

    $this->project = Project::factory()->create();
    $this->project->users()->sync([$this->member->id, $this->guest->id]);

    config(['services.meta.graph_version' => 'v27.0']);

    $connection = MetaConnection::create(['meta_user_id' => 'meta-1', 'access_token' => 'user-token']);

    $this->instagram = SocialAccount::create([
        'meta_connection_id' => $connection->id,
        'project_id' => $this->project->id,
        'provider' => 'instagram',
        'external_id' => 'ig-1',
        'page_id' => 'page-1',
        'access_token' => 'page-token',
    ]);

    $this->facebook = SocialAccount::create([
        'meta_connection_id' => $connection->id,
        'project_id' => $this->project->id,
        'provider' => 'facebook',
        'external_id' => 'page-1',
        'page_id' => 'page-1',
        'access_token' => 'page-token',
    ]);
});

// fake graph api: answers by path; $rejectBatch makes a multi-metric insights call fail
function fakeInstagramGraph(bool $rejectBatch = false, bool $paged = false): void
{
    Http::fake(function (Request $request) use ($rejectBatch, $paged) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return match (true) {
            $path === '/v27.0/ig-1' => Http::response(['id' => 'ig-1', 'followers_count' => 339, 'follows_count' => 281, 'media_count' => 35]),
            $path === '/v27.0/ig-1/insights' && $rejectBatch && str_contains($query['metric'], ',') => Http::response(['error' => ['message' => 'invalid metric', 'code' => 100]], 400),
            $path === '/v27.0/ig-1/insights' && $rejectBatch && $query['metric'] === 'website_clicks' => Http::response(['error' => ['message' => 'invalid metric', 'code' => 100]], 400),
            $path === '/v27.0/ig-1/insights' && $query['metric'] === 'follower_count' => Http::response(['data' => [
                ['name' => 'follower_count', 'values' => graphSeries($query, 2)],
            ]]),
            $path === '/v27.0/ig-1/insights' => Http::response(['data' => array_map(
                fn ($metric) => ['name' => $metric, 'total_value' => ['value' => 5]],
                explode(',', $query['metric']),
            )]),
            $path === '/v27.0/ig-1/media' && ($query['after'] ?? null) === null && $paged => Http::response([
                'data' => [['id' => 'm-0', 'media_type' => 'IMAGE', 'timestamp' => now()->subYear()->toIso8601String(), 'like_count' => 4]],
                'paging' => ['cursors' => ['after' => 'page-2'], 'next' => 'https://graph.facebook.com/next'],
            ]),
            $path === '/v27.0/ig-1/media' => Http::response(['data' => [
                ['id' => 'm-1', 'caption' => 'Hola', 'media_type' => 'VIDEO', 'media_product_type' => 'REELS', 'permalink' => 'https://instagram.com/p/1', 'timestamp' => now()->subDays(2)->toIso8601String(), 'like_count' => 17, 'comments_count' => 2],
            ]]),
            // the reel (m-1) serves its watch metrics; the image (m-0) rejects the feed extras
            $path === '/v27.0/m-1/insights' && str_contains($query['metric'], 'reels_skip_rate') => Http::response(['data' => [
                ['name' => 'reach', 'values' => [['value' => 141]]],
                ['name' => 'views', 'values' => [['value' => 322]]],
                ['name' => 'ig_reels_avg_watch_time', 'values' => [['value' => 7449]]],
                ['name' => 'reels_skip_rate', 'values' => [['value' => 51.5]]],
            ]]),
            $path === '/v27.0/m-0/insights' && str_contains($query['metric'], 'profile_visits') => Http::response(['error' => ['message' => 'unsupported metric', 'code' => 100]], 400),
            in_array($path, ['/v27.0/m-0/insights', '/v27.0/m-1/insights'], true) => Http::response(['data' => [
                ['name' => 'reach', 'values' => [['value' => 141]]],
                ['name' => 'views', 'values' => [['value' => 322]]],
            ]]),
            $path === '/v27.0/page-1' => Http::response(['id' => 'page-1', 'followers_count' => 18, 'fan_count' => 18]),
            $path === '/v27.0/page-1/insights' => Http::response(['data' => array_map(
                fn ($metric) => ['name' => $metric, 'values' => graphSeries($query, $metric === 'page_follows' ? 18 : 3)],
                explode(',', $query['metric']),
            )]),
            default => Http::response(['error' => ['message' => 'unexpected '.$path]], 404),
        };
    });
}

// one point per day between since and until, as meta returns them
function graphSeries(array $query, int $value): array
{
    $points = [];
    for ($end = Carbon::createFromTimestamp($query['since'])->addDay(); $end->timestamp <= $query['until']; $end->addDay()) {
        $points[] = ['value' => $value, 'end_time' => $end->copy()->setTime(8, 0)->toIso8601String()];
    }

    return $points;
}

test('an instagram sync stores yesterday metrics and recent posts', function () {
    fakeInstagramGraph();

    SyncSocialAccount::dispatchSync($this->instagram->id);

    $snapshot = $this->instagram->snapshots()->firstOrFail();
    expect($snapshot->date->toDateString())->toBe(now()->subDay()->toDateString())
        ->and($snapshot->metrics['followers_count'])->toBe(339)
        ->and($snapshot->metrics['reach'])->toBe(5)
        ->and($snapshot->metrics['website_clicks'])->toBe(5)
        ->and($snapshot->metrics['new_followers'])->toBe(2);

    $post = $this->instagram->posts()->firstOrFail();
    expect($post->type)->toBe('reel')
        ->and($post->metrics)->toMatchArray(['likes' => 17, 'comments' => 2, 'reach' => 141, 'views' => 322]);

    $this->instagram->refresh();
    expect($this->instagram->last_synced_at)->not->toBeNull()
        ->and($this->instagram->sync_error)->toBeNull();
});

test('syncing the same day twice keeps one snapshot and one row per post', function () {
    fakeInstagramGraph();

    SyncSocialAccount::dispatchSync($this->instagram->id);
    SyncSocialAccount::dispatchSync($this->instagram->id);

    expect($this->instagram->snapshots()->count())->toBe(1)
        ->and($this->instagram->posts()->count())->toBe(1);
});

test('a metric meta rejects is skipped and the others are kept', function () {
    fakeInstagramGraph(rejectBatch: true);

    SyncSocialAccount::dispatchSync($this->instagram->id);

    $metrics = $this->instagram->snapshots()->firstOrFail()->metrics;
    expect($metrics['reach'])->toBe(5)
        ->and($metrics)->not->toHaveKey('website_clicks')
        ->and($this->instagram->fresh()->sync_error)->toBeNull();
});

test('a facebook sync stores the page metrics of yesterday', function () {
    fakeInstagramGraph();

    SyncSocialAccount::dispatchSync($this->facebook->id);

    $metrics = $this->facebook->snapshots()->firstOrFail()->metrics;
    expect($metrics['followers_count'])->toBe(18)
        ->and($metrics['page_post_engagements'])->toBe(3)
        ->and($metrics['page_follows'])->toBe(18)
        ->and($this->facebook->posts()->count())->toBe(0);
});

test('an invalid token is stored on the account without a snapshot', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Session expired', 'code' => 190]], 400)]);

    SyncSocialAccount::dispatchSync($this->instagram->id);

    expect($this->instagram->fresh()->sync_error)->toBe('token_invalid')
        ->and($this->instagram->snapshots()->count())->toBe(0);
});

test('accounts without a project or without a token are not synced', function () {
    Http::fake();

    $this->instagram->update(['project_id' => null]);
    $this->facebook->update(['access_token' => null]);

    SyncSocialAccount::dispatchSync($this->instagram->id);
    SyncSocialAccount::dispatchSync($this->facebook->id);

    Http::assertNothingSent();
});

test('the daily fan-out queues only linked accounts that belong to a project', function () {
    Queue::fake();

    $this->facebook->update(['project_id' => null]);

    (new SyncAllSocialAccounts)->handle();

    Queue::assertPushed(SyncSocialAccount::class, 1);
});

test('a member can start a sync of the project accounts', function () {
    Queue::fake();

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/marketing/sync")
        ->assertSessionHas('success', 'marketing.sync_started');

    Queue::assertPushed(SyncSocialAccount::class, 2);
});

test('sync now reports when the project has no connected accounts', function () {
    Queue::fake();

    SocialAccount::query()->update(['access_token' => null]);

    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/marketing/sync")
        ->assertSessionHas('error', 'marketing.sync_nothing');

    Queue::assertNothingPushed();
});

test('guests cannot start a sync', function () {
    Queue::fake();

    $this->actingAs($this->guest)
        ->post("/dashboard/projects/{$this->project->uuid}/marketing/sync")
        ->assertForbidden();

    Queue::assertNothingPushed();
});

test('the instagram history stores one snapshot per day without overwriting the daily sync', function () {
    fakeInstagramGraph();

    SyncSocialAccount::dispatchSync($this->instagram->id);
    app(SocialAccountSyncer::class)
        ->backfillMetrics($this->instagram, now()->subDays(40), now()->subDay());

    expect($this->instagram->snapshots()->count())->toBe(40);

    $yesterday = $this->instagram->snapshots()->whereDate('date', now()->subDay())->firstOrFail();
    expect($yesterday->metrics['followers_count'])->toBe(339);

    // new followers only exist for the last 30 days
    $old = $this->instagram->snapshots()->whereDate('date', now()->subDays(40))->firstOrFail();
    expect($old->metrics['reach'])->toBe(5)
        ->and($old->metrics)->not->toHaveKey('new_followers');
});

test('the facebook history reads a range and keeps the follower total of each day', function () {
    fakeInstagramGraph();

    app(SocialAccountSyncer::class)
        ->backfillMetrics($this->facebook, now()->subDays(30), now()->subDay());

    expect($this->facebook->snapshots()->count())->toBe(30)
        ->and($this->facebook->snapshots()->first()->metrics['followers_count'])->toBe(18);
});

test('a history chunk queues the next older chunk', function () {
    fakeInstagramGraph();
    Queue::fake();

    (new BackfillSocialAccount($this->facebook->id))->handle(app(SocialAccountSyncer::class));

    expect($this->facebook->snapshots()->count())->toBe(BackfillSocialAccount::CHUNK_DAYS);
    Queue::assertPushed(BackfillSocialAccount::class, 1);
});

test('the last history chunk of a page marks the history done', function () {
    fakeInstagramGraph();
    Queue::fake();

    (new BackfillSocialAccount($this->facebook->id, 720))->handle(app(SocialAccountSyncer::class));

    Queue::assertNothingPushed();
    expect($this->facebook->fresh()->history_synced_at)->not->toBeNull();
});

test('the instagram history walks every page of posts', function () {
    fakeInstagramGraph(paged: true);
    Queue::fake();

    $syncer = app(SocialAccountSyncer::class);
    (new BackfillSocialAccount($this->instagram->id, posts: true))->handle($syncer);
    Queue::assertPushed(BackfillSocialAccount::class, 1);

    (new BackfillSocialAccount($this->instagram->id, posts: true, postsCursor: 'page-2'))->handle($syncer);

    expect($this->instagram->posts()->count())->toBe(2)
        ->and($this->instagram->posts()->where('external_id', 'm-0')->first()->metrics['reach'])->toBe(141)
        ->and($this->instagram->fresh()->history_synced_at)->not->toBeNull();
});

test('a throttled history chunk retries later from the same position', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Too many calls', 'code' => 80002]], 400)]);
    Queue::fake();

    (new BackfillSocialAccount($this->instagram->id, 31))->handle(app(SocialAccountSyncer::class));

    Queue::assertPushed(BackfillSocialAccount::class, 1);
    expect($this->instagram->fresh()->sync_error)->toBeNull();
});

test('adding an account to a project starts its history once', function () {
    Queue::fake();

    $account = SocialAccount::create([
        'meta_connection_id' => $this->instagram->meta_connection_id,
        'provider' => 'instagram',
        'external_id' => 'ig-2',
        'access_token' => 'page-token',
    ]);
    $url = "/dashboard/projects/{$this->project->uuid}/marketing/accounts";

    $this->actingAs($this->member)->post($url, ['social_account_id' => $account->id]);
    $this->actingAs($this->member)->delete("{$url}/{$account->id}");
    $this->actingAs($this->member)->post($url, ['social_account_id' => $account->id]);

    Queue::assertPushed(BackfillSocialAccount::class, 1);
    expect($account->fresh()->history_started_at)->not->toBeNull();
});

test('the backfill command queues accounts that never loaded their history', function () {
    Queue::fake();

    $this->facebook->update(['history_started_at' => now()]);

    $this->artisan('marketing:backfill-history')->assertSuccessful();
    Queue::assertPushed(BackfillSocialAccount::class, 1);

    $this->artisan('marketing:backfill-history', ['account' => $this->facebook->id, '--force' => true])->assertSuccessful();
    Queue::assertPushed(BackfillSocialAccount::class, 2);
});

test('the marketing tab sums the last 30 days of every project account', function () {
    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->project->uuid}/marketing")
        ->assertInertia(fn ($page) => $page->where('summary', null));

    $this->instagram->snapshots()->create(['date' => now()->subDay(), 'metrics' => ['followers_count' => 339, 'reach' => 10, 'views' => 20, 'total_interactions' => 3]]);
    $this->instagram->snapshots()->create(['date' => now()->subDays(5), 'metrics' => ['reach' => 5, 'views' => 5]]);
    $this->instagram->snapshots()->create(['date' => now()->subDays(45), 'metrics' => ['reach' => 30, 'views' => 50]]);
    $this->facebook->snapshots()->create(['date' => now()->subDay(), 'metrics' => ['followers_count' => 18, 'page_media_view' => 100, 'page_post_engagements' => 7]]);
    // older than 60 days: outside both windows
    $this->facebook->snapshots()->create(['date' => now()->subDays(90), 'metrics' => ['page_media_view' => 999]]);

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->project->uuid}/marketing")
        ->assertInertia(fn ($page) => $page
            ->where('summary.followers.value', 357)
            ->where('summary.reach.value', 15)
            ->where('summary.reach.previous', 30)
            ->where('summary.views.value', 125)
            ->where('summary.views.previous', 50)
            ->where('summary.interactions.value', 10)
            ->where('summary.profile_visits.value', null));
});

test('reels keep their watch metrics and other posts fall back to the common set', function () {
    fakeInstagramGraph(paged: true);
    Queue::fake();

    $syncer = app(SocialAccountSyncer::class);
    $syncer->syncInstagramPosts($this->instagram, null, refreshAll: true);
    $syncer->syncInstagramPosts($this->instagram, 'page-2', refreshAll: true);

    $reel = $this->instagram->posts()->where('external_id', 'm-1')->firstOrFail();
    expect($reel->metrics)->toMatchArray(['ig_reels_avg_watch_time' => 7449, 'reels_skip_rate' => 51.5]);

    $image = $this->instagram->posts()->where('external_id', 'm-0')->firstOrFail();
    expect($image->metrics['reach'])->toBe(141)
        ->and($image->metrics)->not->toHaveKey('profile_visits');
});

test('the marketing tab lists the project posts newest first', function () {
    $this->instagram->posts()->create(['external_id' => 'old', 'type' => 'image', 'published_at' => now()->subMonth(), 'metrics' => ['reach' => 1]]);
    $this->instagram->posts()->create(['external_id' => 'new', 'type' => 'reel', 'caption' => str_repeat('a', 300), 'published_at' => now()->subDay(), 'metrics' => ['reach' => 2]]);

    $other = SocialAccount::create(['provider' => 'instagram', 'external_id' => 'ig-other', 'project_id' => Project::factory()->create()->id]);
    $other->posts()->create(['external_id' => 'foreign', 'type' => 'image', 'published_at' => now()]);

    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->project->uuid}/marketing")
        ->assertInertia(fn ($page) => $page
            ->has('posts', 2)
            ->where('posts.0.type', 'reel')
            ->where('posts.0.metrics.reach', 2)
            ->where('posts.0.caption', fn ($caption) => mb_strlen($caption) <= 143));
});

test('the backfill command can refresh only the posts without touching the history flag', function () {
    Queue::fake();

    $this->artisan('marketing:backfill-history', ['--posts' => true])->assertSuccessful();

    Queue::assertPushed(BackfillSocialAccount::class, 1);
    expect($this->instagram->fresh()->history_started_at)->toBeNull();
});
