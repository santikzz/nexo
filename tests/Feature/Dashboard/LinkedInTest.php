<?php

use App\Jobs\Marketing\PublishSocialPublication;
use App\Jobs\Marketing\SyncSocialAccount;
use App\Jobs\Marketing\WarnExpiringLinkedInAccounts;
use App\Models\MetaConnection;
use App\Models\Project;
use App\Models\SocialAccount;
use App\Models\SocialPublication;
use App\Models\User;
use App\Notifications\LinkedInExpiringNotification;
use App\Services\LinkedIn\LinkedInPublisher;
use App\Services\Meta\MetaPublisher;
use App\Services\Meta\SocialAccountSyncer;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'member']);
    Role::create(['name' => 'guest']);

    $this->member = User::factory()->create();
    $this->member->assignRole('member');
    $this->client = User::factory()->create();
    $this->client->assignRole('guest');

    $this->project = Project::factory()->create();
    $this->project->users()->sync([$this->member->id, $this->client->id]);

    Storage::fake(mediaDisk());
    Sleep::fake();
    config([
        'services.linkedin.client_id' => 'li-client',
        'services.linkedin.client_secret' => 'li-secret',
        'services.linkedin.redirect' => 'http://localhost/auth/linkedin/callback',
        'services.linkedin.version' => '202511',
    ]);

    $this->linkedin = SocialAccount::create([
        'project_id' => $this->project->id,
        'provider' => 'linkedin',
        'external_id' => 'urn:li:person:abc',
        'name' => 'Oli',
        'access_token' => 'li-token',
        'token_expires_at' => now()->addDays(50),
    ]);
});

function linkedinFile(Project $project, string $extension = 'jpg', string $bytes = 'bytes'): array
{
    $path = SocialPublication::mediaDirFor($project).'/'.Str::random(40).'.'.$extension;
    Storage::disk(mediaDisk())->put($path, $bytes);

    return ['path' => $path, 'type' => $extension === 'jpg' ? 'image' : 'video'];
}

function linkedinPublication(array $media = [], string $caption = 'Hola'): SocialPublication
{
    $publication = test()->project->socialPublications()->create([
        'created_by' => test()->member->id,
        'type' => 'post',
        'caption' => $caption,
        'media' => $media,
        'requires_approval' => false,
        'status' => SocialPublication::STATUS_PUBLISHING,
    ]);
    $publication->targets()->create(['social_account_id' => test()->linkedin->id, 'status' => 'pending']);

    return $publication;
}

function runPublish(SocialPublication $publication): void
{
    (new PublishSocialPublication($publication->id))->handle(app(MetaPublisher::class), app(LinkedInPublisher::class));
}

// ---------------------------------------------------------------------------
// connection
// ---------------------------------------------------------------------------

test('a manager is sent to linkedin with a state', function () {
    $response = $this->actingAs($this->member)->get("/dashboard/projects/{$this->project->uuid}/marketing/linkedin/connect");

    $response->assertRedirectContains('https://www.linkedin.com/oauth/v2/authorization');
    expect(session('linkedin_oauth.project'))->toBe($this->project->uuid)
        ->and(session('linkedin_oauth.state'))->toHaveLength(40);
});

test('clients cannot connect linkedin and a missing setup is reported', function () {
    $url = "/dashboard/projects/{$this->project->uuid}/marketing/linkedin/connect";

    $this->actingAs($this->client)->get($url)->assertForbidden();

    config(['services.linkedin.client_id' => null]);
    $this->actingAs($this->member)->get($url)->assertSessionHas('error', 'marketing.linkedin_not_configured');
});

test('the callback stores the profile on the project with its expiry', function () {
    $this->linkedin->delete();
    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response(['access_token' => 'new-token', 'expires_in' => 5184000]),
        'api.linkedin.com/v2/userinfo' => Http::response(['sub' => 'xyz', 'name' => 'Alex', 'picture' => 'https://pic']),
    ]);

    $this->actingAs($this->member)
        ->withSession(['linkedin_oauth' => ['state' => 'state-1', 'project' => $this->project->uuid]])
        ->get('/auth/linkedin/callback?state=state-1&code=code-1')
        ->assertSessionHas('success', 'marketing.linkedin_connected');

    $account = SocialAccount::where('external_id', 'urn:li:person:xyz')->firstOrFail();
    expect($account->project_id)->toBe($this->project->id)
        ->and($account->provider)->toBe('linkedin')
        ->and($account->access_token)->toBe('new-token')
        ->and($account->token_expires_at->isFuture())->toBeTrue()
        ->and($account->isLinked())->toBeTrue();
});

test('a wrong state or a profile of another project is refused', function () {
    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response(['access_token' => 'new-token', 'expires_in' => 5184000]),
        'api.linkedin.com/v2/userinfo' => Http::response(['sub' => 'abc', 'name' => 'Oli']),
    ]);

    $this->actingAs($this->member)
        ->withSession(['linkedin_oauth' => ['state' => 'state-1', 'project' => $this->project->uuid]])
        ->get('/auth/linkedin/callback?state=other&code=code-1')
        ->assertSessionHas('error', 'marketing.linkedin_connect_failed');

    $other = Project::factory()->create();
    $other->users()->attach($this->member->id);
    Project::forgetAccess($this->member->id);

    $this->actingAs($this->member)
        ->withSession(['linkedin_oauth' => ['state' => 'state-1', 'project' => $other->uuid]])
        ->get('/auth/linkedin/callback?state=state-1&code=code-1')
        ->assertSessionHas('error', 'marketing.account_taken');

    expect($this->linkedin->fresh()->project_id)->toBe($this->project->id)
        ->and($this->linkedin->fresh()->access_token)->toBe('li-token');
});

test('detaching a linkedin profile drops its token', function () {
    $this->actingAs($this->member)
        ->delete("/dashboard/projects/{$this->project->uuid}/marketing/accounts/{$this->linkedin->id}")
        ->assertSessionHas('success');

    $account = $this->linkedin->fresh();
    expect($account->project_id)->toBeNull()
        ->and($account->access_token)->toBeNull();
});

test('an expired profile is not linked and linkedin is never synced from meta', function () {
    $this->linkedin->update(['token_expires_at' => now()->subDay()]);
    expect($this->linkedin->fresh()->isLinked())->toBeFalse();

    $this->linkedin->update(['token_expires_at' => now()->addDay()]);
    $syncer = Mockery::mock(SocialAccountSyncer::class);
    $syncer->shouldNotReceive('sync');
    (new SyncSocialAccount($this->linkedin->id))->handle($syncer);

    expect($this->linkedin->fresh()->startHistory())->toBeFalse();
});

// ---------------------------------------------------------------------------
// composing
// ---------------------------------------------------------------------------

test('linkedin takes text, photos or one mp4 video', function (array $media, string $type, ?string $error) {
    $files = array_map(fn (string $extension) => linkedinFile($this->project, $extension), $media);

    $response = $this->actingAs($this->member)->post("/dashboard/projects/{$this->project->uuid}/marketing/publications", [
        'type' => $type,
        'accounts' => [$this->linkedin->id],
        'media' => $files,
        'caption' => $type === 'story' ? null : 'Hola',
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'requires_approval' => false,
    ]);

    $error ? $response->assertSessionHasErrors(['media' => "marketing:{$error}"]) : $response->assertSessionHasNoErrors();
})->with([
    'text' => [[], 'post', null],
    'photos' => [['jpg', 'jpg', 'jpg'], 'post', null],
    'video' => [['mp4'], 'reel', null],
    'story' => [['jpg'], 'story', 'publication_story_instagram_only'],
    'photo and video' => [['jpg', 'mp4'], 'post', 'publication_linkedin_one_video'],
    'mov' => [['mov'], 'reel', 'publication_linkedin_mp4'],
]);

test('an expired linkedin profile cannot be picked', function () {
    $this->linkedin->update(['token_expires_at' => now()->subDay()]);

    $this->actingAs($this->member)->post("/dashboard/projects/{$this->project->uuid}/marketing/publications", [
        'type' => 'post',
        'accounts' => [$this->linkedin->id],
        'media' => [],
        'caption' => 'Hola',
        'scheduled_at' => null,
        'requires_approval' => false,
    ])->assertSessionHasErrors(['accounts' => 'marketing:publication_bad_account']);
});

// ---------------------------------------------------------------------------
// publishing
// ---------------------------------------------------------------------------

test('the caption is escaped and hashtags become linkedin hashtags', function () {
    expect(LinkedInPublisher::commentary('Hola (mundo) @acme #Diseño_web *nuevo*'))
        ->toBe('Hola \(mundo\) \@acme {hashtag|\#|Diseño\_web} \*nuevo\*');
});

test('a text post goes out as the member', function () {
    Notification::fake();
    Http::fake([
        'api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:1']),
    ]);

    $publication = linkedinPublication(caption: 'Hola #nexo');
    runPublish($publication);

    $target = $publication->targets()->firstOrFail();
    expect($publication->fresh()->status)->toBe('published')
        ->and($target->external_id)->toBe('urn:li:share:1')
        ->and($target->permalink)->toBe('https://www.linkedin.com/feed/update/urn:li:share:1/');

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.linkedin.com/rest/posts'
        && $request->hasHeader('LinkedIn-Version', '202511')
        && $request['author'] === 'urn:li:person:abc'
        && $request['commentary'] === 'Hola {hashtag|\#|nexo}'
        && ! isset($request['content']));
});

test('several photos are uploaded and posted together', function () {
    Notification::fake();
    $counter = 0;
    Http::fake([
        'api.linkedin.com/rest/images?action=initializeUpload' => function () use (&$counter) {
            $counter++;

            return Http::response(['value' => ['uploadUrl' => "https://upload.linkedin.test/{$counter}", 'image' => "urn:li:image:{$counter}"]]);
        },
        'upload.linkedin.test/*' => Http::response('', 201),
        'api.linkedin.com/rest/images/*' => Http::response(['status' => 'AVAILABLE']),
        'api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:2']),
    ]);

    $publication = linkedinPublication([linkedinFile($this->project), linkedinFile($this->project)]);
    runPublish($publication);

    expect($publication->fresh()->status)->toBe('published');
    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://upload.linkedin.test/') && $request->body() === 'bytes');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.linkedin.com/rest/posts'
        && $request['content'] === ['multiImage' => ['images' => [['id' => 'urn:li:image:1'], ['id' => 'urn:li:image:2']]]]);
});

test('a video is uploaded in the parts linkedin asks for', function () {
    Notification::fake();
    Http::fake([
        'api.linkedin.com/rest/videos?action=initializeUpload' => Http::response(['value' => [
            'video' => 'urn:li:video:9',
            'uploadToken' => 'token-9',
            'uploadInstructions' => [
                ['uploadUrl' => 'https://upload.linkedin.test/part-1', 'firstByte' => 0, 'lastByte' => 3],
                ['uploadUrl' => 'https://upload.linkedin.test/part-2', 'firstByte' => 4, 'lastByte' => 7],
            ],
        ]]),
        'upload.linkedin.test/part-1' => Http::response('', 200, ['ETag' => 'etag-1']),
        'upload.linkedin.test/part-2' => Http::response('', 200, ['ETag' => 'etag-2']),
        'api.linkedin.com/rest/videos?action=finalizeUpload' => Http::response('', 200),
        'api.linkedin.com/rest/videos/*' => Http::sequence()->push(['status' => 'PROCESSING'])->push(['status' => 'AVAILABLE']),
        'api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:3']),
    ]);

    $publication = linkedinPublication([linkedinFile($this->project, 'mp4', 'abcdefgh')]);
    runPublish($publication);

    expect($publication->fresh()->status)->toBe('published');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://upload.linkedin.test/part-1' && $request->body() === 'abcd');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://upload.linkedin.test/part-2' && $request->body() === 'efgh');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'finalizeUpload')
        && $request['finalizeUploadRequest']['uploadedPartIds'] === ['etag-1', 'etag-2']);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.linkedin.com/rest/posts'
        && $request['content'] === ['media' => ['id' => 'urn:li:video:9']]);
});

test('an expired profile fails its target without calling linkedin', function () {
    Notification::fake();
    Http::fake();
    $this->linkedin->update(['token_expires_at' => now()->subDay()]);

    $publication = linkedinPublication();
    runPublish($publication);

    expect($publication->fresh()->status)->toBe('failed')
        ->and($publication->targets()->first()->error)->toContain('Connect it again');
    Http::assertNothingSent();
});

// ---------------------------------------------------------------------------
// pdf carousels
// ---------------------------------------------------------------------------

test('a pdf is uploaded with its name as the default title', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/marketing/media", [
            'file' => UploadedFile::fake()->create('Guía de marca.pdf', 200, 'application/pdf'),
        ])
        ->assertOk()
        ->assertJson(['type' => 'document', 'title' => 'Guía de marca']);
});

test('a pdf carousel goes only to linkedin, alone and with a title', function (string $type, array $media, array $providers, ?string $error) {
    $instagram = SocialAccount::create([
        'project_id' => $this->project->id, 'provider' => 'instagram', 'external_id' => 'ig-1',
        'meta_connection_id' => MetaConnection::create(['meta_user_id' => 'm-1', 'access_token' => 't'])->id, 'access_token' => 'page-token',
    ]);
    $accounts = array_map(fn (string $provider) => $provider === 'linkedin' ? $this->linkedin->id : $instagram->id, $providers);
    $files = array_map(fn (array $item) => [...linkedinFile($this->project, $item[0]), 'title' => $item[1]], $media);

    $response = $this->actingAs($this->member)->post("/dashboard/projects/{$this->project->uuid}/marketing/publications", [
        'type' => $type,
        'accounts' => $accounts,
        'media' => $files,
        'caption' => 'Hola',
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'requires_approval' => false,
    ]);

    $error ? $response->assertSessionHasErrors(['media' => "marketing:{$error}"]) : $response->assertSessionHasNoErrors();
})->with([
    'linkedin pdf' => ['document', [['pdf', 'Guía']], ['linkedin'], null],
    'to instagram' => ['document', [['pdf', 'Guía']], ['linkedin', 'instagram'], 'publication_document_linkedin_only'],
    'no title' => ['document', [['pdf', ' ']], ['linkedin'], 'publication_document_title'],
    'two files' => ['document', [['pdf', 'A'], ['jpg', null]], ['linkedin'], 'publication_document_one_pdf'],
    'pdf in a post' => ['post', [['pdf', 'A']], ['linkedin'], 'publication_document_one_pdf'],
]);

test('the document keeps its title', function () {
    $this->actingAs($this->member)->post("/dashboard/projects/{$this->project->uuid}/marketing/publications", [
        'type' => 'document',
        'accounts' => [$this->linkedin->id],
        'media' => [[...linkedinFile($this->project, 'pdf'), 'title' => '  Guía de marca ']],
        'caption' => 'Hola',
        'scheduled_at' => null,
        'requires_approval' => false,
    ])->assertSessionHasNoErrors();

    expect(SocialPublication::firstOrFail()->media[0])->toMatchArray(['type' => 'document', 'title' => 'Guía de marca']);
});

test('a pdf carousel is uploaded as a linkedin document', function () {
    Notification::fake();
    Http::fake([
        'api.linkedin.com/rest/documents?action=initializeUpload' => Http::response(['value' => ['uploadUrl' => 'https://upload.linkedin.test/doc', 'document' => 'urn:li:document:5']]),
        'upload.linkedin.test/doc' => Http::response('', 201),
        'api.linkedin.com/rest/documents/*' => Http::response(['status' => 'AVAILABLE']),
        'api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:4']),
    ]);

    $publication = linkedinPublication([[...linkedinFile($this->project, 'pdf', '%PDF'), 'type' => 'document', 'title' => 'Guía']]);
    runPublish($publication);

    expect($publication->fresh()->status)->toBe('published');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://upload.linkedin.test/doc' && $request->body() === '%PDF');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.linkedin.com/rest/posts'
        && $request['content'] === ['media' => ['id' => 'urn:li:document:5', 'title' => 'Guía']]);
});

// ---------------------------------------------------------------------------
// expiry warning
// ---------------------------------------------------------------------------

test('whoever connected a profile is warned once, a week before it expires', function () {
    Notification::fake();
    $this->linkedin->update(['connected_by' => $this->member->id, 'token_expires_at' => now()->addDays(5)]);
    $later = SocialAccount::create([
        'project_id' => $this->project->id, 'provider' => 'linkedin', 'external_id' => 'urn:li:person:later',
        'access_token' => 't', 'token_expires_at' => now()->addDays(30), 'connected_by' => $this->member->id,
    ]);

    (new WarnExpiringLinkedInAccounts)->handle();
    (new WarnExpiringLinkedInAccounts)->handle();

    Notification::assertSentToTimes($this->member, LinkedInExpiringNotification::class, 1);
    Notification::assertNotSentTo($this->client, LinkedInExpiringNotification::class);
    expect($this->linkedin->fresh()->expiry_notified_at)->not->toBeNull()
        ->and($later->fresh()->expiry_notified_at)->toBeNull();
});

test('without the person who connected it the marketing managers are warned', function () {
    Notification::fake();
    $this->linkedin->update(['connected_by' => null, 'token_expires_at' => now()->addDays(2)]);

    (new WarnExpiringLinkedInAccounts)->handle();

    Notification::assertSentTo($this->member, LinkedInExpiringNotification::class);
    Notification::assertNotSentTo($this->client, LinkedInExpiringNotification::class);
});

test('the warning also goes by email', function () {
    $this->linkedin->update(['token_expires_at' => now()->addDays(3)]);
    $notification = new LinkedInExpiringNotification($this->linkedin->fresh());

    expect($notification->via($this->member))->toContain('mail', 'database')
        ->and($notification->toMail($this->member)->hasTo($this->member->email))->toBeTrue();
});

test('reconnecting a profile records who connected it and resets the warning', function () {
    $this->linkedin->update(['expiry_notified_at' => now()]);
    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response(['access_token' => 'renewed', 'expires_in' => 5184000]),
        'api.linkedin.com/v2/userinfo' => Http::response(['sub' => 'abc', 'name' => 'Oli']),
    ]);

    $this->actingAs($this->member)
        ->withSession(['linkedin_oauth' => ['state' => 'state-1', 'project' => $this->project->uuid]])
        ->get('/auth/linkedin/callback?state=state-1&code=code-1');

    $account = $this->linkedin->fresh();
    expect($account->connected_by)->toBe($this->member->id)
        ->and($account->expiry_notified_at)->toBeNull()
        ->and($account->access_token)->toBe('renewed');
});
