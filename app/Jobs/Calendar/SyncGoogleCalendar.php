<?php

namespace App\Jobs\Calendar;

use App\Models\CalendarEvent;
use App\Models\GoogleCalendarConnection;
use App\Notifications\GoogleCalendarDisconnectedNotification;
use App\Services\Google\GoogleCalendarService;
use App\Services\Google\GoogleEventMapper;
use App\Services\Google\GoogleTokenRevokedException;
use Google\Service\Calendar\Event as GoogleEvent;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pulls changes from a user's google calendar (incremental via sync token).
 * Every local write here is quiet so the observer never pushes our own pull
 * back to google; events whose etag we already hold are our own push echoes
 * and are skipped. Conflicts resolve last-write-wins by updated timestamps.
 */
class SyncGoogleCalendar implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(private int $userId) {}

    public function uniqueId(): string
    {
        return (string) $this->userId;
    }

    public function handle(GoogleEventMapper $mapper): void
    {
        $connection = GoogleCalendarConnection::where('user_id', $this->userId)->first();

        if (! $connection?->isActive()) {
            return;
        }

        $service = app()->makeWith(GoogleCalendarService::class, ['connection' => $connection]);

        try {
            foreach ($service->listChangedEvents() as $googleEvent) {
                $this->applyChange($googleEvent, $connection, $mapper);
            }
        } catch (GoogleTokenRevokedException) {
            $connection->user?->notify(new GoogleCalendarDisconnectedNotification);
        }
    }

    private function applyChange(GoogleEvent $googleEvent, GoogleCalendarConnection $connection, GoogleEventMapper $mapper): void
    {
        // instance exceptions of recurring series are not supported in v1
        if ($googleEvent->getRecurringEventId()) {
            Log::debug("Skipping google recurring-instance exception {$googleEvent->getId()}");

            return;
        }

        $local = CalendarEvent::where('user_id', $connection->user_id)
            ->where('google_event_id', $googleEvent->getId())
            ->first();

        if ($googleEvent->getStatus() === 'cancelled') {
            $local?->deleteQuietly();

            return;
        }

        if ($local) {
            // our own push echoing back - already up to date
            if ($local->google_etag === $googleEvent->getEtag()) {
                return;
            }

            // last-write-wins: keep the local copy when it changed more recently
            $googleUpdated = $googleEvent->getUpdated() ? Carbon::parse($googleEvent->getUpdated()) : null;
            if ($googleUpdated !== null && $local->updated_at?->gt($googleUpdated)) {
                PushEventToGoogle::dispatch($local);

                return;
            }

            $mapper->applyGoogleEvent($googleEvent, $local)->saveQuietly();

            return;
        }

        $event = $mapper->applyGoogleEvent($googleEvent, new CalendarEvent);
        $event->user_id = $connection->user_id;
        // quiet save skips the creating hook, so stamp the uuid here
        $event->uuid = (string) Str::uuid();
        $event->saveQuietly();
    }
}
