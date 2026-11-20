<?php

namespace App\Jobs\Calendar;

use App\Models\GoogleCalendarConnection;
use App\Services\Google\GoogleCalendarService;
use App\Services\Google\GoogleTokenRevokedException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// removes the google copy of a locally deleted event. the google id is captured
// before the local row dies, so this job only needs the connection + id.
class DeleteGoogleEvent implements ShouldQueue
{
    use Queueable;

    public array $backoff = [30, 120, 600];

    public int $tries = 3;

    public function __construct(
        private int $connectionId,
        private string $googleEventId,
    ) {}

    public function handle(): void
    {
        $connection = GoogleCalendarConnection::find($this->connectionId);

        if (! $connection?->isActive()) {
            return;
        }

        $service = app()->makeWith(GoogleCalendarService::class, ['connection' => $connection]);

        try {
            $service->deleteEvent($this->googleEventId);
        } catch (GoogleTokenRevokedException) {
            // connection marked revoked; nothing left to do
        }
    }
}
