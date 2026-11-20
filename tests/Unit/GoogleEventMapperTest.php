<?php

use App\Models\CalendarEvent;
use App\Services\Google\GoogleEventMapper;
use Google\Service\Calendar\Event as GoogleEvent;

function mapper(): GoogleEventMapper
{
    return new GoogleEventMapper;
}

it('maps a timed event to a google payload', function () {
    $event = new CalendarEvent([
        'title' => 'Meeting',
        'description' => 'Notes',
        'starts_at' => '2026-06-15 14:00:00',
        'ends_at' => '2026-06-15 15:00:00',
        'is_all_day' => false,
        'timezone' => 'America/Argentina/Buenos_Aires',
        'reminders' => [10, 60],
    ]);

    $payload = mapper()->toGooglePayload($event);

    expect($payload['summary'])->toBe('Meeting')
        ->and($payload['start']['dateTime'])->toBe('2026-06-15T11:00:00-03:00')
        ->and($payload['start']['timeZone'])->toBe('America/Argentina/Buenos_Aires')
        ->and($payload['reminders']['useDefault'])->toBeFalse()
        ->and($payload['reminders']['overrides'])->toBe([
            ['method' => 'popup', 'minutes' => 10],
            ['method' => 'popup', 'minutes' => 60],
        ]);
});

it('maps an all-day event with an exclusive end date', function () {
    $event = new CalendarEvent([
        'title' => 'Conference',
        'starts_at' => '2026-06-15 00:00:00',
        'ends_at' => '2026-06-16 23:59:59',
        'is_all_day' => true,
        'timezone' => 'UTC',
    ]);

    $payload = mapper()->toGooglePayload($event);

    expect($payload['start']['date'])->toBe('2026-06-15')
        ->and($payload['end']['date'])->toBe('2026-06-17');
});

it('maps rrule and exdates to recurrence lines', function () {
    $event = new CalendarEvent([
        'title' => 'Standup',
        'starts_at' => '2026-06-15 09:00:00',
        'ends_at' => '2026-06-15 09:15:00',
        'timezone' => 'UTC',
        'rrule' => 'FREQ=WEEKLY;BYDAY=MO,WE',
        'exdates' => ['2026-06-17T09:00:00+00:00'],
    ]);

    $payload = mapper()->toGooglePayload($event);

    expect($payload['recurrence'])->toBe([
        'RRULE:FREQ=WEEKLY;BYDAY=MO,WE',
        'EXDATE:20260617T090000Z',
    ]);
});

it('applies a timed google event onto a local event', function () {
    $googleEvent = new GoogleEvent([
        'id' => 'gid-123',
        'etag' => '"etag-1"',
        'summary' => 'From Google',
        'description' => 'Imported',
        'updated' => '2026-06-10T12:00:00Z',
        'start' => ['dateTime' => '2026-06-20T10:00:00+02:00', 'timeZone' => 'Europe/Madrid'],
        'end' => ['dateTime' => '2026-06-20T11:00:00+02:00', 'timeZone' => 'Europe/Madrid'],
        'recurrence' => ['RRULE:FREQ=DAILY;COUNT=5', 'EXDATE:20260622T080000Z'],
        'reminders' => ['useDefault' => false, 'overrides' => [['method' => 'popup', 'minutes' => 30]]],
    ]);

    $event = mapper()->applyGoogleEvent($googleEvent, new CalendarEvent);

    expect($event->title)->toBe('From Google')
        ->and($event->starts_at->toIso8601String())->toBe('2026-06-20T08:00:00+00:00')
        ->and($event->is_all_day)->toBeFalse()
        ->and($event->timezone)->toBe('Europe/Madrid')
        ->and($event->rrule)->toBe('FREQ=DAILY;COUNT=5')
        ->and($event->exdates)->toBe(['2026-06-22T08:00:00+00:00'])
        ->and($event->reminders)->toBe([30])
        ->and($event->google_event_id)->toBe('gid-123')
        ->and($event->google_etag)->toBe('"etag-1"');
});

it('round-trips an all-day google event back to inclusive dates', function () {
    $googleEvent = new GoogleEvent([
        'id' => 'gid-456',
        'summary' => 'Holiday',
        'start' => ['date' => '2026-07-01'],
        'end' => ['date' => '2026-07-03'],
    ]);

    $event = mapper()->applyGoogleEvent($googleEvent, new CalendarEvent);

    expect($event->is_all_day)->toBeTrue()
        ->and($event->starts_at->toDateString())->toBe('2026-07-01')
        ->and($event->ends_at->toDateString())->toBe('2026-07-02');
});
