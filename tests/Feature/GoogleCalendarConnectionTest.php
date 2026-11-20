<?php

use App\Jobs\Calendar\SyncGoogleCalendar;
use App\Models\CalendarEvent;
use App\Models\GoogleCalendarConnection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Contracts\Factory as SocialiteFactory;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;

it('requires auth for the connect flow', function () {
    $this->get('/dashboard/calendar/google/connect')->assertRedirect('/login');
    $this->get('/auth/google/calendar/callback')->assertRedirect('/login');
});

it('stores tokens on callback and dispatches an initial sync', function () {
    Queue::fake();
    config(['services.google.calendar_redirect' => 'http://localhost/auth/google/calendar/callback']);

    $user = User::factory()->create(['permissions' => ['calendar.use']]);

    $socialiteUser = (new SocialiteUser)->map([
        'id' => 'google-account-1',
        'email' => 'me@gmail.com',
    ]);
    $socialiteUser->token = 'access-123';
    $socialiteUser->refreshToken = 'refresh-456';
    $socialiteUser->expiresIn = 3600;

    $provider = Mockery::mock(GoogleProvider::class);
    $provider->shouldReceive('redirectUrl')->andReturnSelf();
    $provider->shouldReceive('user')->andReturn($socialiteUser);
    app(SocialiteFactory::class)->extend('google', fn () => $provider);

    $this->actingAs($user)
        ->get('/auth/google/calendar/callback?code=fake')
        ->assertRedirect(route('calendar.index'));

    $connection = GoogleCalendarConnection::where('user_id', $user->id)->first();

    expect($connection)->not->toBeNull()
        ->and($connection->access_token)->toBe('access-123')
        ->and($connection->refresh_token)->toBe('refresh-456')
        ->and($connection->google_email)->toBe('me@gmail.com')
        ->and($connection->status)->toBe('active');

    // tokens must be encrypted at rest
    $raw = DB::table('google_calendar_connections')->first();
    expect($raw->access_token)->not->toBe('access-123');

    Queue::assertPushed(SyncGoogleCalendar::class);
});

it('disconnects and unlinks synced events', function () {
    Http::fake();

    $user = User::factory()->create(['permissions' => ['calendar.use']]);
    GoogleCalendarConnection::factory()->for($user)->create();
    $event = CalendarEvent::factory()->for($user)->create([
        'google_event_id' => 'gid-1',
        'google_etag' => '"e1"',
        'synced_at' => now(),
    ]);

    $this->actingAs($user)
        ->delete('/dashboard/calendar/google')
        ->assertRedirect();

    expect(GoogleCalendarConnection::count())->toBe(0)
        ->and($event->fresh()->google_event_id)->toBeNull()
        ->and($event->fresh()->synced_at)->toBeNull();
});

it('refuses sync-now without an active connection', function () {
    $user = User::factory()->create(['permissions' => ['calendar.use']]);

    $this->actingAs($user)
        ->post('/dashboard/calendar/google/sync')
        ->assertNotFound();
});

it('dispatches a sync for an active connection', function () {
    Queue::fake();

    $user = User::factory()->create(['permissions' => ['calendar.use']]);
    GoogleCalendarConnection::factory()->for($user)->create();

    $this->actingAs($user)
        ->post('/dashboard/calendar/google/sync')
        ->assertRedirect();

    Queue::assertPushed(SyncGoogleCalendar::class);
});
