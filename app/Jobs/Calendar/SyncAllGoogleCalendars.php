<?php

namespace App\Jobs\Calendar;

use App\Models\GoogleCalendarConnection;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// scheduled fan-out: one pull-sync job per active google calendar connection.
class SyncAllGoogleCalendars implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        GoogleCalendarConnection::where('status', GoogleCalendarConnection::STATUS_ACTIVE)
            ->pluck('user_id')
            ->each(fn (int $userId) => SyncGoogleCalendar::dispatch($userId));
    }
}
