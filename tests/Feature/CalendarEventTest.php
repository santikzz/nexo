<?php

use App\Models\CalendarEvent;
use App\Models\User;
use Spatie\Permission\Models\Role;

function calendarUser(): User
{
    $user = User::factory()->create();
    $user->assignRole('member');

    return $user;
}

beforeEach(function () {
    Role::findOrCreate('member');
});

it('redirects guests to login', function () {
    $this->get('/dashboard/calendar')->assertRedirect('/login');
    $this->getJson('/dashboard/calendar/events?start=2026-06-01&end=2026-06-30')->assertUnauthorized();
});

it('renders the calendar page', function () {
    $this->actingAs(calendarUser())
        ->get('/dashboard/calendar')
        ->assertOk();
});

it('lists only own events within the range', function () {
    $user = calendarUser();
    $other = calendarUser();

    CalendarEvent::factory()->for($user)->create([
        'title' => 'Mine',
        'starts_at' => '2026-06-10 10:00:00',
        'ends_at' => '2026-06-10 11:00:00',
    ]);
    CalendarEvent::factory()->for($other)->create([
        'starts_at' => '2026-06-10 10:00:00',
        'ends_at' => '2026-06-10 11:00:00',
    ]);
    CalendarEvent::factory()->for($user)->create([
        'title' => 'Out of range',
        'starts_at' => '2026-08-10 10:00:00',
        'ends_at' => '2026-08-10 11:00:00',
    ]);

    $this->actingAs($user)
        ->getJson('/dashboard/calendar/events?start=2026-06-01&end=2026-06-30')
        ->assertOk()
        ->assertJsonCount(1, 'events')
        ->assertJsonPath('events.0.title', 'Mine');
});

it('expands recurring events into instances', function () {
    $user = calendarUser();

    CalendarEvent::factory()->for($user)->create([
        'starts_at' => '2026-06-01 10:00:00',
        'ends_at' => '2026-06-01 11:00:00',
        'rrule' => 'FREQ=DAILY;COUNT=4',
        'exdates' => ['2026-06-02T10:00:00Z'],
    ]);

    $this->actingAs($user)
        ->getJson('/dashboard/calendar/events?start=2026-06-01&end=2026-06-30')
        ->assertOk()
        ->assertJsonCount(3, 'events')
        ->assertJsonPath('events.0.is_recurring', true);
});

it('creates an event', function () {
    $user = calendarUser();

    $this->actingAs($user)
        ->postJson('/dashboard/calendar/events', [
            'title' => 'Standup',
            'starts_at' => '2026-06-15T09:00:00Z',
            'ends_at' => '2026-06-15T09:15:00Z',
            'rrule' => 'FREQ=WEEKLY;BYDAY=MO,WE,FR',
            'reminders' => [10],
        ])
        ->assertCreated()
        ->assertJsonPath('event.title', 'Standup');

    expect(CalendarEvent::where('user_id', $user->id)->count())->toBe(1);
});

it('rejects invalid payloads', function (array $payload) {
    $this->actingAs(calendarUser())
        ->postJson('/dashboard/calendar/events', $payload)
        ->assertUnprocessable();
})->with([
    'missing title' => [['starts_at' => '2026-06-15T09:00:00Z', 'ends_at' => '2026-06-15T10:00:00Z']],
    'ends before starts' => [['title' => 'X', 'starts_at' => '2026-06-15T10:00:00Z', 'ends_at' => '2026-06-15T09:00:00Z']],
    'bad rrule' => [['title' => 'X', 'starts_at' => '2026-06-15T09:00:00Z', 'ends_at' => '2026-06-15T10:00:00Z', 'rrule' => 'FREQ=SECONDLY']],
    'too many reminders' => [['title' => 'X', 'starts_at' => '2026-06-15T09:00:00Z', 'ends_at' => '2026-06-15T10:00:00Z', 'reminders' => [1, 2, 3, 4, 5, 6]]],
]);

it('updates an own event', function () {
    $user = calendarUser();
    $event = CalendarEvent::factory()->for($user)->create();

    $this->actingAs($user)
        ->putJson("/dashboard/calendar/events/{$event->uuid}", [
            'title' => 'Renamed',
            'starts_at' => '2026-06-15T09:00:00Z',
            'ends_at' => '2026-06-15T10:00:00Z',
        ])
        ->assertOk()
        ->assertJsonPath('event.title', 'Renamed');
});

it('forbids touching another users event', function () {
    $event = CalendarEvent::factory()->for(calendarUser())->create();

    $this->actingAs(calendarUser())
        ->putJson("/dashboard/calendar/events/{$event->uuid}", [
            'title' => 'Hijack',
            'starts_at' => '2026-06-15T09:00:00Z',
            'ends_at' => '2026-06-15T10:00:00Z',
        ])
        ->assertForbidden();

    $this->actingAs(calendarUser())
        ->deleteJson("/dashboard/calendar/events/{$event->uuid}")
        ->assertForbidden();
});

it('deletes an event', function () {
    $user = calendarUser();
    $event = CalendarEvent::factory()->for($user)->create();

    $this->actingAs($user)
        ->deleteJson("/dashboard/calendar/events/{$event->uuid}")
        ->assertOk();

    expect(CalendarEvent::count())->toBe(0);
});

it('deletes a single occurrence of a recurring event via exdate', function () {
    $user = calendarUser();
    $event = CalendarEvent::factory()->for($user)->create([
        'starts_at' => '2026-06-01 10:00:00',
        'ends_at' => '2026-06-01 11:00:00',
        'rrule' => 'FREQ=DAILY;COUNT=5',
    ]);

    $this->actingAs($user)
        ->deleteJson("/dashboard/calendar/events/{$event->uuid}?occurrence=2026-06-03T10:00:00Z")
        ->assertOk();

    expect($event->fresh()->exdates)->toBe(['2026-06-03T10:00:00+00:00'])
        ->and(CalendarEvent::count())->toBe(1);
});
