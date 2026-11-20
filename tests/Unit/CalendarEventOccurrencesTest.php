<?php

use App\Models\CalendarEvent;
use App\Rules\ValidRrule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

function makeEvent(array $attributes = []): CalendarEvent
{
    return new CalendarEvent(array_merge([
        'title' => 'Test',
        'starts_at' => '2026-06-01 10:00:00',
        'ends_at' => '2026-06-01 11:00:00',
        'timezone' => 'UTC',
    ], $attributes));
}

it('returns the event itself when not recurring and inside the window', function () {
    $event = makeEvent();

    $occurrences = $event->occurrencesBetween(
        Carbon::parse('2026-06-01 00:00:00'),
        Carbon::parse('2026-06-30 23:59:59'),
    );

    expect($occurrences)->toHaveCount(1)
        ->and($occurrences[0]['starts_at']->toDateTimeString())->toBe('2026-06-01 10:00:00');
});

it('returns nothing when a non-recurring event is outside the window', function () {
    $event = makeEvent();

    $occurrences = $event->occurrencesBetween(
        Carbon::parse('2026-07-01 00:00:00'),
        Carbon::parse('2026-07-31 23:59:59'),
    );

    expect($occurrences)->toBeEmpty();
});

it('expands a daily rrule within the window', function () {
    $event = makeEvent(['rrule' => 'FREQ=DAILY;INTERVAL=1']);

    $occurrences = $event->occurrencesBetween(
        Carbon::parse('2026-06-01 00:00:00'),
        Carbon::parse('2026-06-05 23:59:59'),
    );

    expect($occurrences)->toHaveCount(5)
        ->and($occurrences[4]['starts_at']->toDateTimeString())->toBe('2026-06-05 10:00:00')
        ->and($occurrences[4]['ends_at']->toDateTimeString())->toBe('2026-06-05 11:00:00');
});

it('honors COUNT in the rrule', function () {
    $event = makeEvent(['rrule' => 'FREQ=DAILY;COUNT=3']);

    $occurrences = $event->occurrencesBetween(
        Carbon::parse('2026-06-01 00:00:00'),
        Carbon::parse('2026-06-30 23:59:59'),
    );

    expect($occurrences)->toHaveCount(3);
});

it('honors UNTIL in the rrule', function () {
    $event = makeEvent(['rrule' => 'FREQ=DAILY;UNTIL=20260603T235959Z']);

    $occurrences = $event->occurrencesBetween(
        Carbon::parse('2026-06-01 00:00:00'),
        Carbon::parse('2026-06-30 23:59:59'),
    );

    expect($occurrences)->toHaveCount(3);
});

it('skips excluded dates', function () {
    $event = makeEvent([
        'rrule' => 'FREQ=DAILY;COUNT=5',
        'exdates' => ['2026-06-02T10:00:00Z', '2026-06-04T10:00:00Z'],
    ]);

    $occurrences = $event->occurrencesBetween(
        Carbon::parse('2026-06-01 00:00:00'),
        Carbon::parse('2026-06-30 23:59:59'),
    );

    expect($occurrences)->toHaveCount(3)
        ->and($occurrences->pluck('starts_at')->map->toDateString()->all())
        ->toBe(['2026-06-01', '2026-06-03', '2026-06-05']);
});

it('expands weekly BYDAY rules', function () {
    // june 1 2026 is a monday
    $event = makeEvent(['rrule' => 'FREQ=WEEKLY;BYDAY=MO,WE']);

    $occurrences = $event->occurrencesBetween(
        Carbon::parse('2026-06-01 00:00:00'),
        Carbon::parse('2026-06-07 23:59:59'),
    );

    expect($occurrences)->toHaveCount(2)
        ->and($occurrences->pluck('starts_at')->map->toDateString()->all())
        ->toBe(['2026-06-01', '2026-06-03']);
});

it('returns an empty collection for an invalid rrule', function () {
    $event = makeEvent(['rrule' => 'NOT-A-RULE']);

    $occurrences = $event->occurrencesBetween(
        Carbon::parse('2026-06-01 00:00:00'),
        Carbon::parse('2026-06-30 23:59:59'),
    );

    expect($occurrences)->toBeEmpty();
});

it('computes reminder times for recurring events', function () {
    $event = makeEvent([
        'rrule' => 'FREQ=DAILY;COUNT=3',
        'reminders' => [10, 60],
    ]);

    $reminders = $event->reminderTimesBetween(
        Carbon::parse('2026-06-02 00:00:00'),
        Carbon::parse('2026-06-02 23:59:59'),
    );

    expect($reminders)->toHaveCount(2)
        ->and($reminders->pluck('minutes_before')->all())->toBe([10, 60]);
});

it('validates rrules with the ValidRrule rule', function (string $rrule, bool $passes) {
    $validator = Validator::make(['rrule' => $rrule], ['rrule' => [new ValidRrule]]);

    expect($validator->passes())->toBe($passes);
})->with([
    ['FREQ=DAILY', true],
    ['FREQ=WEEKLY;INTERVAL=2;BYDAY=MO,FR', true],
    ['FREQ=MONTHLY;COUNT=12', true],
    ['FREQ=YEARLY', true],
    ['FREQ=MINUTELY', false],
    ['FREQ=DAILY;COUNT=99999', false],
    ['garbage', false],
]);
