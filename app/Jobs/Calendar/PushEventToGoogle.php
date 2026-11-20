<?php

namespace App\Jobs\Calendar;

use App\Models\CalendarEvent;
use App\Services\Google\GoogleCalendarService;
use App\Services\Google\GoogleEventMapper;
use App\Services\Google\GoogleTokenRevokedException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// mirrors a locally created/updated event to the owner's google calendar.
// saveQuietly keeps the observer from re-dispatching this job in a loop.
class PushEventToGoogle implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public array $backoff = [30, 120, 600];

    public int $tries = 3;

    public function __construct(private CalendarEvent $event) {}

    public function uniqueId(): string
    {
        return (string) $this->event->id;
    }

    public function handle(GoogleEventMapper $mapper): void
    {
        $event = $this->event->fresh();
        $connection = $event?->user?->googleCalendarConnection;

        if (! $event || ! $connection?->isActive()) {
            return;
        }

        $service = app()->makeWith(GoogleCalendarService::class, ['connection' => $connection]);
        $payload = $mapper->toGooglePayload($event);

        try {
            $googleEvent = $event->google_event_id
                ? $service->updateEvent($event->google_event_id, $payload)
                : $service->insertEvent($payload);
        } catch (GoogleTokenRevokedException) {
            return;
        }

        $event->forceFill([
            'google_event_id' => $googleEvent->getId(),
            'google_etag' => $googleEvent->getEtag(),
            'google_updated_at' => $googleEvent->getUpdated(),
            'synced_at' => now(),
        ])->saveQuietly();
    }
}
