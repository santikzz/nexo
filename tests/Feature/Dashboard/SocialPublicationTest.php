<?php

use App\Jobs\Marketing\PublishDueSocialPublications;
use App\Jobs\Marketing\PublishSocialPublication;
use App\Mail\NoticeEmail;
use App\Models\MetaConnection;
use App\Models\Project;
use App\Models\SocialAccount;
use App\Models\SocialPublication;
use App\Models\User;
use App\Notifications\SocialPublicationNotification;
use App\Services\LinkedIn\LinkedInPublisher;
use App\Services\Meta\MetaPublisher;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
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
    $this->outsider = User::factory()->create();
    $this->outsider->assignRole('member');

    $this->project = Project::factory()->create();
    $this->project->users()->sync([$this->member->id, $this->client->id]);

    Storage::fake(mediaDisk());
    config(['services.meta.graph_version' => 'v27.0']);

    $connection = MetaConnection::create(['meta_user_id' => 'meta-1', 'access_token' => 'user-token']);
    $this->instagram = SocialAccount::create([
        'meta_connection_id' => $connection->id, 'project_id' => $this->project->id,
        'provider' => 'instagram', 'external_id' => 'ig-1', 'page_id' => 'page-1', 'username' => 'brand', 'access_token' => 'page-token',
    ]);
    $this->facebook = SocialAccount::create([
        'meta_connection_id' => $connection->id, 'project_id' => $this->project->id,
        'provider' => 'facebook', 'external_id' => 'page-1', 'page_id' => 'page-1', 'name' => 'Brand', 'access_token' => 'page-token',
    ]);
});

function publicationsUrl(Project $project, string $path = ''): string
{
    return "/dashboard/projects/{$project->uuid}/marketing/publications{$path}";
}

// a stored upload of the project, as the composer references it
function storedMedia(Project $project, string $extension = 'jpg'): array
{
    $path = SocialPublication::mediaDirFor($project).'/'.Str::random(40).'.'.$extension;
    Storage::disk(mediaDisk())->put($path, 'bytes');

    return ['path' => $path, 'type' => $extension === 'jpg' ? 'image' : 'video'];
}

function publicationPayload(array $overrides = []): array
{
    return [
        'type' => 'post',
        'accounts' => [test()->instagram->id],
        'media' => [storedMedia(test()->project)],
        'caption' => 'Hola mundo',
        'scheduled_at' => null,
        'requires_approval' => false,
        ...$overrides,
    ];
}

function makePublication(array $attributes = [], array $accounts = []): SocialPublication
{
    $publication = test()->project->socialPublications()->create([
        'created_by' => test()->member->id,
        'type' => 'post',
        'caption' => 'Hola',
        'media' => [storedMedia(test()->project)],
        'requires_approval' => false,
        'status' => SocialPublication::STATUS_SCHEDULED,
        ...$attributes,
    ]);

    foreach ($accounts ?: [test()->instagram] as $account) {
        $publication->targets()->create(['social_account_id' => $account->id, 'status' => 'pending']);
    }

    return $publication;
}

test('unauthenticated users are redirected to login', function () {
    $this->get(publicationsUrl($this->project, '/create'))->assertRedirect('/login');
    $this->post(publicationsUrl($this->project), [])->assertRedirect('/login');
});

test('a member schedules a publication for several accounts', function () {
    $when = now()->addDay()->startOfMinute();

    $this->actingAs($this->member)
        ->post(publicationsUrl($this->project), publicationPayload([
            'accounts' => [$this->instagram->id, $this->facebook->id],
            'scheduled_at' => $when->toIso8601String(),
        ]))
        ->assertRedirect(route('projects.marketing.index', ['project' => $this->project, 'tab' => 'publish']))
        ->assertSessionHas('success', 'marketing.publication_scheduled');

    $publication = SocialPublication::firstOrFail();
    expect($publication->status)->toBe('scheduled')
        ->and($publication->scheduled_at->equalTo($when))->toBeTrue()
        ->and($publication->created_by)->toBe($this->member->id)
        ->and($publication->targets()->count())->toBe(2);
});

test('a publication that needs approval waits and notifies the client', function () {
    Notification::fake();

    $this->actingAs($this->member)
        ->post(publicationsUrl($this->project), publicationPayload(['requires_approval' => true]))
        ->assertSessionHas('success', 'marketing.publication_sent_for_approval');

    expect(SocialPublication::firstOrFail()->status)->toBe('pending_approval');

    Notification::assertSentTo($this->client, SocialPublicationNotification::class);
    Notification::assertNotSentTo($this->member, SocialPublicationNotification::class);
});

test('what each network accepts is validated', function (array $overrides, string $error) {
    $this->actingAs($this->member)
        ->post(publicationsUrl($this->project), publicationPayload($overrides))
        ->assertSessionHasErrors(['media' => $error]);
})->with([
    'reel without video' => [['type' => 'reel'], 'marketing:publication_reel_one_video'],
    'instagram without media' => [['media' => []], 'marketing:publication_instagram_needs_media'],
]);

test('a story cannot go to facebook', function () {
    $this->actingAs($this->member)
        ->post(publicationsUrl($this->project), publicationPayload(['type' => 'story', 'accounts' => [$this->facebook->id]]))
        ->assertSessionHasErrors(['media' => 'marketing:publication_story_instagram_only']);
});

test('facebook does not take photos and a video together', function () {
    $this->actingAs($this->member)
        ->post(publicationsUrl($this->project), publicationPayload([
            'accounts' => [$this->facebook->id],
            'media' => [storedMedia($this->project), storedMedia($this->project, 'mp4')],
        ]))
        ->assertSessionHasErrors(['media' => 'marketing:publication_facebook_mixed']);
});

test('files and accounts of another project are rejected', function () {
    $other = Project::factory()->create();
    $foreignAccount = SocialAccount::create(['provider' => 'instagram', 'external_id' => 'ig-x', 'project_id' => $other->id, 'access_token' => 't']);

    $this->actingAs($this->member)
        ->post(publicationsUrl($this->project), publicationPayload(['media' => [storedMedia($other)]]))
        ->assertSessionHasErrors('media.0.path');

    $this->actingAs($this->member)
        ->post(publicationsUrl($this->project), publicationPayload(['accounts' => [$foreignAccount->id]]))
        ->assertSessionHasErrors('accounts');

    expect(SocialPublication::count())->toBe(0);
});

test('a scheduled date in the past is rejected', function () {
    $this->actingAs($this->member)
        ->post(publicationsUrl($this->project), publicationPayload(['scheduled_at' => now()->subHour()->toIso8601String()]))
        ->assertSessionHasErrors('scheduled_at');
});

test('clients and outsiders cannot compose publications', function () {
    $this->actingAs($this->client)->get(publicationsUrl($this->project, '/create'))->assertForbidden();
    $this->actingAs($this->client)->post(publicationsUrl($this->project), publicationPayload())->assertForbidden();
    $this->actingAs($this->outsider)->post(publicationsUrl($this->project), publicationPayload())->assertForbidden();
});

test('a client sees the publications but not the analytics', function () {
    makePublication(['status' => 'pending_approval', 'requires_approval' => true]);

    $this->actingAs($this->client)
        ->get("/dashboard/projects/{$this->project->uuid}/marketing")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canView', false)
            ->where('canApprove', true)
            ->where('canManage', false)
            ->has('publications', 1)
            ->where('posts', [])
            ->where('summary', null)
            ->where('profile', null));
});

test('the team emails the project clients that content is ready to review', function () {
    Mail::fake();
    $url = "/dashboard/projects/{$this->project->uuid}/marketing/notify-clients";

    $this->actingAs($this->member)
        ->post($url, ['message' => 'Ya está subido el contenido'])
        ->assertSessionHas('success', 'marketing.client_notified');

    Mail::assertQueued(NoticeEmail::class, 1);
    Mail::assertQueued(NoticeEmail::class, fn (NoticeEmail $mail) => $mail->hasTo($this->client->email)
        && $mail->body === 'Ya está subido el contenido');
    $this->actingAs($this->member)
        ->get("/dashboard/projects/{$this->project->uuid}/marketing")
        ->assertInertia(fn ($page) => $page->where('clients', [['id' => $this->client->id, 'name' => $this->client->name]]));
});

test('notifying clients needs a message, a client and the manage permission', function () {
    Mail::fake();
    $url = "/dashboard/projects/{$this->project->uuid}/marketing/notify-clients";

    $this->actingAs($this->member)->post($url, ['message' => ''])->assertSessionHasErrors('message');
    $this->actingAs($this->member)->post($url, ['message' => str_repeat('a', 2001)])->assertSessionHasErrors('message');
    $this->actingAs($this->client)->post($url, ['message' => 'hola'])->assertForbidden();
    $this->actingAs($this->outsider)->post($url, ['message' => 'hola'])->assertForbidden();

    $this->project->users()->detach($this->client->id);
    $this->actingAs($this->member)->post($url, ['message' => 'hola'])->assertSessionHas('error', 'marketing.client_none');

    Mail::assertNothingQueued();
});

test('the client approves a publication and the creator is told', function () {
    Notification::fake();
    $publication = makePublication(['status' => 'pending_approval', 'requires_approval' => true]);

    $this->actingAs($this->client)->post(publicationsUrl($this->project, "/{$publication->uuid}/approve"))->assertRedirect();

    $publication->refresh();
    expect($publication->status)->toBe('scheduled')
        ->and($publication->reviewed_by)->toBe($this->client->id);
    Notification::assertSentTo($this->member, SocialPublicationNotification::class);
});

test('rejecting needs a note and keeps it', function () {
    Notification::fake();
    $publication = makePublication(['status' => 'pending_approval', 'requires_approval' => true]);
    $url = publicationsUrl($this->project, "/{$publication->uuid}/reject");

    $this->actingAs($this->client)->post($url, ['note' => ''])->assertSessionHasErrors('note');
    $this->actingAs($this->client)->post($url, ['note' => 'Cambiar la foto'])->assertRedirect();

    expect($publication->fresh()->status)->toBe('rejected')
        ->and($publication->fresh()->review_note)->toBe('Cambiar la foto');
});

test('only pending publications of the project can be approved, and only by its approvers', function () {
    $scheduled = makePublication();
    $pending = makePublication(['status' => 'pending_approval', 'requires_approval' => true]);

    $this->actingAs($this->client)->post(publicationsUrl($this->project, "/{$scheduled->uuid}/approve"))->assertForbidden();
    $this->actingAs($this->outsider)->post(publicationsUrl($this->project, "/{$pending->uuid}/approve"))->assertForbidden();

    $other = Project::factory()->create();
    $this->actingAs($this->client)->post("/dashboard/projects/{$other->uuid}/marketing/publications/{$pending->uuid}/approve")->assertNotFound();
});

test('editing a publication starts a new review and drops removed files', function () {
    Notification::fake();
    $publication = makePublication(['status' => 'rejected', 'requires_approval' => true, 'review_note' => 'no']);
    $oldPath = $publication->media[0]['path'];
    $newMedia = storedMedia($this->project);

    $this->actingAs($this->member)
        ->put(publicationsUrl($this->project, "/{$publication->uuid}"), publicationPayload(['media' => [$newMedia], 'requires_approval' => true]))
        ->assertRedirect();

    $publication->refresh();
    expect($publication->status)->toBe('pending_approval')
        ->and($publication->review_note)->toBeNull()
        ->and($publication->media[0]['path'])->toBe($newMedia['path']);
    Storage::disk(mediaDisk())->assertMissing($oldPath);
    Notification::assertSentTo($this->client, SocialPublicationNotification::class);
});

test('a published publication cannot be edited or deleted', function () {
    $publication = makePublication(['status' => 'published']);

    $this->actingAs($this->member)->get(publicationsUrl($this->project, "/{$publication->uuid}/edit"))->assertForbidden();
    $this->actingAs($this->member)->delete(publicationsUrl($this->project, "/{$publication->uuid}"))->assertForbidden();
});

test('deleting a publication removes its files', function () {
    $publication = makePublication();
    $path = $publication->media[0]['path'];

    $this->actingAs($this->member)->delete(publicationsUrl($this->project, "/{$publication->uuid}"))->assertRedirect();

    expect(SocialPublication::count())->toBe(0);
    Storage::disk(mediaDisk())->assertMissing($path);
});

test('retry sends only the failed targets again', function () {
    $publication = makePublication(['status' => 'failed'], [$this->instagram, $this->facebook]);
    $publication->targets()->where('social_account_id', $this->instagram->id)->update(['status' => 'published']);
    $publication->targets()->where('social_account_id', $this->facebook->id)->update(['status' => 'failed', 'error' => 'boom']);

    $this->actingAs($this->member)->post(publicationsUrl($this->project, "/{$publication->uuid}/retry"))->assertRedirect();

    expect($publication->fresh()->status)->toBe('scheduled')
        ->and($publication->targets()->where('status', 'pending')->pluck('social_account_id')->all())->toBe([$this->facebook->id]);
});

test('uploaded photos are stored as jpeg', function () {
    $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/marketing/media", ['file' => UploadedFile::fake()->image('photo.png', 800, 600)])
        ->assertOk()
        ->assertJson(['type' => 'image'])
        ->assertJsonPath('path', fn ($path) => str_ends_with($path, '.jpg') && str_starts_with($path, SocialPublication::mediaDirFor($this->project)));
})->skip(! function_exists('imagecreatetruecolor'), 'GD is not installed');

test('uploaded videos are stored as they come', function () {
    $response = $this->actingAs($this->member)
        ->post("/dashboard/projects/{$this->project->uuid}/marketing/media", ['file' => UploadedFile::fake()->create('clip.mp4', 500, 'video/mp4')])
        ->assertOk()
        ->assertJson(['type' => 'video']);

    Storage::disk(mediaDisk())->assertExists($response->json('path'));
});

test('uploads reject other file types and non managers', function () {
    $url = "/dashboard/projects/{$this->project->uuid}/marketing/media";

    $this->actingAs($this->member)->post($url, ['file' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain')])->assertSessionHasErrors('file');
    $this->actingAs($this->client)->post($url, ['file' => UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4')])->assertForbidden();
});

test('the minute job queues only scheduled publications that are due', function () {
    Queue::fake();

    $due = makePublication(['scheduled_at' => now()->subMinute()]);
    $now = makePublication(['scheduled_at' => null]);
    makePublication(['scheduled_at' => now()->addHour()]);
    makePublication(['status' => 'pending_approval', 'scheduled_at' => now()->subMinute()]);

    (new PublishDueSocialPublications)->handle();
    (new PublishDueSocialPublications)->handle();

    Queue::assertPushed(PublishSocialPublication::class, 2);
    expect($due->fresh()->status)->toBe('publishing')
        ->and($now->fresh()->status)->toBe('publishing');
});

test('an instagram photo is published through a container', function () {
    Notification::fake();
    Http::fake([
        'graph.facebook.com/v27.0/ig-1/media_publish' => Http::response(['id' => 'media-9']),
        'graph.facebook.com/v27.0/ig-1/media' => Http::response(['id' => 'container-1']),
        'graph.facebook.com/v27.0/container-1*' => Http::response(['status_code' => 'FINISHED']),
        'graph.facebook.com/v27.0/media-9*' => Http::response(['permalink' => 'https://instagram.com/p/abc']),
    ]);

    $publication = makePublication(['status' => 'publishing']);
    (new PublishSocialPublication($publication->id))->handle(app(MetaPublisher::class), app(LinkedInPublisher::class));

    $target = $publication->targets()->firstOrFail();
    expect($publication->fresh()->status)->toBe('published')
        ->and($target->external_id)->toBe('media-9')
        ->and($target->permalink)->toBe('https://instagram.com/p/abc');

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/ig-1/media')
        && $request['image_url'] === mediaUrl($publication->media[0]['path'])
        && $request['caption'] === 'Hola');
    Notification::assertSentTo($this->member, SocialPublicationNotification::class);
});

test('a reel waits until meta finishes processing the video', function () {
    Sleep::fake();
    Http::fakeSequence('graph.facebook.com/v27.0/container-1*')
        ->push(['status_code' => 'IN_PROGRESS'])
        ->push(['status_code' => 'FINISHED']);
    Http::fake([
        'graph.facebook.com/v27.0/ig-1/media_publish' => Http::response(['id' => 'media-9']),
        'graph.facebook.com/v27.0/ig-1/media' => Http::response(['id' => 'container-1']),
        'graph.facebook.com/v27.0/media-9*' => Http::response(['permalink' => null]),
    ]);

    $publication = makePublication(['status' => 'publishing', 'type' => 'reel', 'media' => [storedMedia($this->project, 'mp4')]]);
    (new PublishSocialPublication($publication->id))->handle(app(MetaPublisher::class), app(LinkedInPublisher::class));

    expect($publication->fresh()->status)->toBe('published');
    Sleep::assertSleptTimes(1);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/ig-1/media') && $request['media_type'] === 'REELS');
});

test('a facebook post with several photos attaches them to one post', function () {
    Http::fake([
        'graph.facebook.com/v27.0/page-1/photos' => Http::sequence()->push(['id' => 'photo-1'])->push(['id' => 'photo-2']),
        'graph.facebook.com/v27.0/page-1/feed' => Http::response(['id' => 'page-1_post-1']),
        'graph.facebook.com/v27.0/page-1_post-1*' => Http::response(['permalink_url' => 'https://facebook.com/post']),
    ]);

    $publication = makePublication(['status' => 'publishing', 'media' => [storedMedia($this->project), storedMedia($this->project)]], [$this->facebook]);
    (new PublishSocialPublication($publication->id))->handle(app(MetaPublisher::class), app(LinkedInPublisher::class));

    expect($publication->targets()->first()->external_id)->toBe('page-1_post-1');
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/page-1/feed')
        && $request['attached_media[1]'] === json_encode(['media_fbid' => 'photo-2']));
});

test('a failing account is marked failed and the others still publish', function () {
    Notification::fake();
    Http::fake([
        'graph.facebook.com/v27.0/ig-1/*' => Http::response(['error' => ['message' => 'Media download failed', 'code' => 9004]], 400),
        'graph.facebook.com/v27.0/page-1/photos' => Http::response(['id' => 'photo-1', 'post_id' => 'page-1_post-1']),
        'graph.facebook.com/v27.0/page-1_post-1*' => Http::response(['permalink_url' => 'https://facebook.com/post']),
    ]);

    $publication = makePublication(['status' => 'publishing'], [$this->instagram, $this->facebook]);
    (new PublishSocialPublication($publication->id))->handle(app(MetaPublisher::class), app(LinkedInPublisher::class));

    expect($publication->fresh()->status)->toBe('failed')
        ->and($publication->targets()->where('social_account_id', $this->instagram->id)->first()->error)->toContain('Media download failed')
        ->and($publication->targets()->where('social_account_id', $this->facebook->id)->first()->status)->toBe('published');
    Notification::assertSentTo($this->member, SocialPublicationNotification::class);
});

test('a publication that is not publishing is left alone', function () {
    Http::fake();

    $publication = makePublication(['status' => 'scheduled']);
    (new PublishSocialPublication($publication->id))->handle(app(MetaPublisher::class), app(LinkedInPublisher::class));

    Http::assertNothingSent();
});
