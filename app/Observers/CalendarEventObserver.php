<?php

namespace App\Observers;

use App\Jobs\Calendar\DeleteGoogleEvent;
use App\Jobs\Calendar\PushEventToGoogle;
use App\Models\CalendarEvent;

/**
 * Mirrors local event changes to google for connected users. Pull-sync writes
 * use saveQuietly/deleteQuietly, so these hooks only fire for app-originated
 * changes - that is what keeps the push/pull loop from feeding itself.
 */
class CalendarEventObserver
{
    public function created(CalendarEvent $event): void
    {
        $this->push($event);
    }

    public function updated(CalendarEvent $event): void
    {
        $this->push($event);
    }

    public function deleting(CalendarEvent $event): void
    {
        $connection = $event->user?->googleCalendarConnection;

        if ($event->google_event_id && $connection?->isActive()) {
            DeleteGoogleEvent::dispatch($connection->id, $event->google_event_id);
        }
    }

    private function push(CalendarEvent $event): void
    {
        if ($event->user?->googleCalendarConnection?->isActive()) {
            PushEventToGoogle::dispatch($event);
        }
    }
}
