<?php

use App\Jobs\SendCalendarReminders;
use App\Models\CalendarEvent;
use App\Models\CalendarReminderDispatch;
use App\Models\User;
use App\Notifications\CalendarEventReminderNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
});

it('sends a reminder when its offset is due', function () {
    $user = User::factory()->create();
    CalendarEvent::factory()->for($user)->create([
        'starts_at' => now()->addMinutes(10),
        'ends_at' => now()->addMinutes(70),
        'reminders' => [10],
    ]);

    (new SendCalendarReminders)->handle();

    Notification::assertSentTo($user, CalendarEventReminderNotification::class);
    expect(CalendarReminderDispatch::count())->toBe(1);
});

it('does not send the same reminder twice', function () {
    $user = User::factory()->create();
    CalendarEvent::factory()->for($user)->create([
        'starts_at' => now()->addMinutes(10),
        'ends_at' => now()->addMinutes(70),
        'reminders' => [10],
    ]);

    (new SendCalendarReminders)->handle();
    (new SendCalendarReminders)->handle();

    Notification::assertSentToTimes($user, CalendarEventReminderNotification::class, 1);
    expect(CalendarReminderDispatch::count())->toBe(1);
});

it('does not send reminders that are not due yet', function () {
    $user = User::factory()->create();
    CalendarEvent::factory()->for($user)->create([
        'starts_at' => now()->addHours(2),
        'ends_at' => now()->addHours(3),
        'reminders' => [10],
    ]);

    (new SendCalendarReminders)->handle();

    Notification::assertNothingSent();
});

it('skips reminders for occurrences long past', function () {
    $user = User::factory()->create();
    CalendarEvent::factory()->for($user)->create([
        'starts_at' => now()->subHours(2),
        'ends_at' => now()->subHour(),
        'reminders' => [10],
    ]);

    (new SendCalendarReminders)->handle();

    Notification::assertNothingSent();
});

it('fires reminders for later occurrences of a recurring event', function () {
    $user = User::factory()->create();
    $event = CalendarEvent::factory()->for($user)->create([
        'starts_at' => now()->subDays(2)->addMinutes(5),
        'ends_at' => now()->subDays(2)->addMinutes(65),
        'rrule' => 'FREQ=DAILY',
        'reminders' => [5],
    ]);

    // today's occurrence starts in 5 minutes -> reminder due now
    (new SendCalendarReminders)->handle();

    Notification::assertSentTo($user, CalendarEventReminderNotification::class);
    expect(CalendarReminderDispatch::where('calendar_event_id', $event->id)->count())->toBe(1);
});
