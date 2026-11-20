<?php

namespace App\Notifications;

// sent when google rejects our refresh token (the user revoked access from
// their google account) so they know syncing stopped and can reconnect.
class GoogleCalendarDisconnectedNotification extends BaseNotification
{
    public function component(): string
    {
        return 'default';
    }

    protected function payload(): array
    {
        return [
            'title' => 'Google Calendar disconnected',
            'message' => 'Google Calendar access was revoked. Reconnect from the calendar page to resume syncing.',
            'url' => route('calendar.index'),
        ];
    }
}
