<?php

use App\Jobs\Calendar\DeleteGoogleEvent;
use App\Jobs\Calendar\PushEventToGoogle;
use App\Jobs\Calendar\SyncGoogleCalendar;
use App\Models\CalendarEvent;
use App\Models\GoogleCalendarConnection;
use App\Models\User;
use App\Services\Google\GoogleCalendarService;
use App\Services\Google\GoogleEventMapper;
use Google\Service\Calendar\Event as GoogleEvent;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;

function mockCalendarService(): MockInterface
{
    $mock = Mockery::mock(GoogleCalendarService::class);
    app()->bind(GoogleCalendarService::class, fn () => $mock);

    return $mock;
}

function changedEvents(array $events): Closure
{
    return function () use ($events): Generator {
        yield from $events;
    };
}

function connectedUser(): User
{
    $user = User::factory()->create();
    GoogleCalendarConnection::factory()->for($user)->create();

    return $user;
}

// queue is faked in every test so the observer's sync-driver jobs never run
// against the real google client; jobs under test are invoked directly.
beforeEach(function () {
    Queue::fake();
});

it('queues a push when a connected user creates an event', function () {
    CalendarEvent::factory()->for(connectedUser())->create();

    Queue::assertPushed(PushEventToGoogle::class);
});

it('does not queue a push for users without a connection', function () {
    CalendarEvent::factory()->create();

    Queue::assertNotPushed(PushEventToGoogle::class);
});

it('queues a google delete when a synced event is deleted', function () {
    $event = CalendarEvent::factory()->for(connectedUser())->create(['google_event_id' => 'gid-9']);

    $event->delete();

    Queue::assertPushed(DeleteGoogleEvent::class);
});

it('pushes a new event and stores the returned google ids quietly', function () {
    $event = CalendarEvent::factory()->for(connectedUser())->create(['title' => 'Push me']);

    $service = mockCalendarService();
    $service->shouldReceive('insertEvent')
        ->once()
        ->andReturn(new GoogleEvent(['id' => 'gid-new', 'etag' => '"e-new"', 'updated' => '2026-06-11T10:00:00Z']));

    (new PushEventToGoogle($event))->handle(app(GoogleEventMapper::class));

    expect($event->fresh()->google_event_id)->toBe('gid-new');
    // quiet save: only the original create was pushed, not the id stamping
    Queue::assertPushedTimes(PushEventToGoogle::class, 1);
});

it('updates google when the event already has a google id', function () {
    $event = CalendarEvent::factory()->for(connectedUser())->create(['google_event_id' => 'gid-1']);

    $service = mockCalendarService();
    $service->shouldReceive('updateEvent')
        ->once()
        ->with('gid-1', Mockery::type('array'))
        ->andReturn(new GoogleEvent(['id' => 'gid-1', 'etag' => '"e2"']));

    (new PushEventToGoogle($event))->handle(app(GoogleEventMapper::class));

    expect($event->fresh()->google_etag)->toBe('"e2"');
});

it('pulls new google events into the local calendar', function () {
    $user = connectedUser();

    mockCalendarService()->shouldReceive('listChangedEvents')->once()->andReturnUsing(changedEvents([
        new GoogleEvent([
            'id' => 'gid-remote',
            'etag' => '"e1"',
            'summary' => 'Remote event',
            'updated' => '2026-06-11T10:00:00Z',
            'start' => ['dateTime' => '2026-06-20T10:00:00Z'],
            'end' => ['dateTime' => '2026-06-20T11:00:00Z'],
        ]),
    ]));

    (new SyncGoogleCalendar($user->id))->handle(app(GoogleEventMapper::class));

    $event = CalendarEvent::where('user_id', $user->id)->first();

    expect($event)->not->toBeNull()
        ->and($event->title)->toBe('Remote event')
        ->and($event->google_event_id)->toBe('gid-remote');
    // pull writes are quiet: nothing pushed back
    Queue::assertNotPushed(PushEventToGoogle::class);
});

it('deletes local events when google reports them cancelled', function () {
    $user = connectedUser();
    CalendarEvent::factory()->for($user)->create(['google_event_id' => 'gid-dead']);

    mockCalendarService()->shouldReceive('listChangedEvents')->once()->andReturnUsing(changedEvents([
        new GoogleEvent(['id' => 'gid-dead', 'status' => 'cancelled']),
    ]));

    (new SyncGoogleCalendar($user->id))->handle(app(GoogleEventMapper::class));

    expect(CalendarEvent::count())->toBe(0);
    Queue::assertNotPushed(DeleteGoogleEvent::class);
});

it('skips events whose etag matches our own push echo', function () {
    $user = connectedUser();
    $event = CalendarEvent::factory()->for($user)->create([
        'title' => 'Local title',
        'google_event_id' => 'gid-1',
        'google_etag' => '"same"',
    ]);

    mockCalendarService()->shouldReceive('listChangedEvents')->once()->andReturnUsing(changedEvents([
        new GoogleEvent(['id' => 'gid-1', 'etag' => '"same"', 'summary' => 'Should not apply']),
    ]));

    (new SyncGoogleCalendar($user->id))->handle(app(GoogleEventMapper::class));

    expect($event->fresh()->title)->toBe('Local title');
});

it('applies remote changes when google is newer', function () {
    $user = connectedUser();
    $event = CalendarEvent::factory()->for($user)->create([
        'title' => 'Old title',
        'google_event_id' => 'gid-1',
        'google_etag' => '"old"',
    ]);
    $event->forceFill(['updated_at' => now()->subHour()])->saveQuietly();

    mockCalendarService()->shouldReceive('listChangedEvents')->once()->andReturnUsing(changedEvents([
        new GoogleEvent([
            'id' => 'gid-1',
            'etag' => '"new"',
            'summary' => 'New title',
            'updated' => now()->toRfc3339String(),
            'start' => ['dateTime' => '2026-06-20T10:00:00Z'],
            'end' => ['dateTime' => '2026-06-20T11:00:00Z'],
        ]),
    ]));

    (new SyncGoogleCalendar($user->id))->handle(app(GoogleEventMapper::class));

    expect($event->fresh()->title)->toBe('New title');
});

it('re-pushes the local copy when it is newer than the google change', function () {
    $user = connectedUser();
    $event = CalendarEvent::factory()->for($user)->create([
        'title' => 'Fresh local edit',
        'google_event_id' => 'gid-1',
        'google_etag' => '"old"',
    ]);

    mockCalendarService()->shouldReceive('listChangedEvents')->once()->andReturnUsing(changedEvents([
        new GoogleEvent([
            'id' => 'gid-1',
            'etag' => '"new"',
            'summary' => 'Stale remote edit',
            'updated' => now()->subHour()->toRfc3339String(),
            'start' => ['dateTime' => '2026-06-20T10:00:00Z'],
            'end' => ['dateTime' => '2026-06-20T11:00:00Z'],
        ]),
    ]));

    (new SyncGoogleCalendar($user->id))->handle(app(GoogleEventMapper::class));

    expect($event->fresh()->title)->toBe('Fresh local edit');
    Queue::assertPushed(PushEventToGoogle::class);
});

it('skips google recurring-instance exceptions', function () {
    $user = connectedUser();

    mockCalendarService()->shouldReceive('listChangedEvents')->once()->andReturnUsing(changedEvents([
        new GoogleEvent([
            'id' => 'gid-instance',
            'recurringEventId' => 'gid-parent',
            'summary' => 'Exception instance',
            'start' => ['dateTime' => '2026-06-20T10:00:00Z'],
            'end' => ['dateTime' => '2026-06-20T11:00:00Z'],
        ]),
    ]));

    (new SyncGoogleCalendar($user->id))->handle(app(GoogleEventMapper::class));

    expect(CalendarEvent::count())->toBe(0);
});
