<?php

namespace App\Notifications;

use App\Models\CalendarEvent;
use Illuminate\Support\Carbon;

// fires N minutes before a calendar event occurrence starts. dispatched by the
// SendCalendarReminders job; deduped via calendar_reminder_dispatches.
class CalendarEventReminderNotification extends BaseNotification
{
    public function __construct(
        private CalendarEvent $event,
        private Carbon $occurrenceStartsAt,
        private int $minutesBefore,
    ) {}

    public function component(): string
    {
        return 'event-reminder';
    }

    protected function kind(): ?string
    {
        return 'calendar';
    }

    protected function payload(): array
    {
        return [
            'event_uuid' => $this->event->uuid,
            'title' => $this->event->title,
            'starts_at' => $this->occurrenceStartsAt->toIso8601String(),
            'minutes_before' => $this->minutesBefore,
            'url' => route('calendar.index'),
        ];
    }

    public function toTelegram(): string
    {
        $when = $this->occurrenceStartsAt->locale('es')->diffForHumans();

        return "Recordatorio: {$this->event->title}, {$when}\n".route('calendar.index');
    }
}
