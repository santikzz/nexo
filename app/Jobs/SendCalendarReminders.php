<?php

namespace App\Jobs;

use App\Models\CalendarEvent;
use App\Models\CalendarReminderDispatch;
use App\Notifications\CalendarEventReminderNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

/**
 * Runs every minute: finds event occurrences whose reminder offset is due and
 * notifies the owner. The unique index on calendar_reminder_dispatches makes
 * dispatching idempotent, so overlapping runs never double-send.
 */
class SendCalendarReminders implements ShouldQueue
{
    use Queueable;

    // ignore reminders whose occurrence started more than this long ago
    private const MISSED_WINDOW_MINUTES = 5;

    public function handle(): void
    {
        $now = now();
        $windowStart = $now->copy()->subMinutes(self::MISSED_WINDOW_MINUTES);

        CalendarEvent::query()
            ->whereNotNull('reminders')
            ->with('user')
            ->where(fn ($q) => $q
                ->whereNotNull('rrule')
                // 40320 = max reminder offset (28 days), so any non-recurring
                // event outside this window cannot have a due reminder now
                ->orWhereBetween('starts_at', [$windowStart, $now->copy()->addMinutes(40320)]))
            ->each(function (CalendarEvent $event) use ($windowStart, $now) {
                $event->reminderTimesBetween($windowStart, $now)
                    ->each(fn (array $reminder) => $this->send($event, $reminder));
            });
    }

    private function send(CalendarEvent $event, array $reminder): void
    {
        /** @var Carbon $occurrenceStartsAt */
        $occurrenceStartsAt = $reminder['occurrence_starts_at'];

        $fresh = CalendarReminderDispatch::query()->insertOrIgnore([
            'calendar_event_id' => $event->id,
            'occurrence_starts_at' => $occurrenceStartsAt->toDateTimeString(),
            'minutes_before' => $reminder['minutes_before'],
            'sent_at' => now()->toDateTimeString(),
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);

        if ($fresh === 0 || $event->user === null) {
            return;
        }

        $event->user->notify(new CalendarEventReminderNotification(
            $event,
            $occurrenceStartsAt,
            $reminder['minutes_before'],
        ));
    }
}
