<?php

namespace App\Services\Google;

use App\Models\GoogleCalendarConnection;
use Generator;
use Google\Client;
use Google\Service\Calendar;
use Google\Service\Calendar\Event as GoogleEvent;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Support\Facades\Log;

/**
 * Thin wrapper around the Google Calendar API for one user's connection.
 * Handles token refresh, incremental sync tokens, and the 410 GONE full-resync
 * dance. Anything that smells like a revoked grant marks the connection
 * revoked and raises GoogleTokenRevokedException so jobs stop retrying.
 */
class GoogleCalendarService
{
    private ?Calendar $calendar = null;

    public function __construct(private GoogleCalendarConnection $connection) {}

    public function insertEvent(array $payload): GoogleEvent
    {
        return $this->call(fn (Calendar $calendar) => $calendar->events->insert(
            $this->connection->calendar_id,
            new GoogleEvent($payload),
        ));
    }

    public function updateEvent(string $googleEventId, array $payload): GoogleEvent
    {
        return $this->call(fn (Calendar $calendar) => $calendar->events->update(
            $this->connection->calendar_id,
            $googleEventId,
            new GoogleEvent($payload),
        ));
    }

    public function getEvent(string $googleEventId): ?GoogleEvent
    {
        try {
            return $this->call(fn (Calendar $calendar) => $calendar->events->get(
                $this->connection->calendar_id,
                $googleEventId,
            ));
        } catch (GoogleServiceException $e) {
            if (in_array($e->getCode(), [404, 410], true)) {
                return null;
            }

            throw $e;
        }
    }

    public function deleteEvent(string $googleEventId): void
    {
        try {
            $this->call(fn (Calendar $calendar) => $calendar->events->delete(
                $this->connection->calendar_id,
                $googleEventId,
            ));
        } catch (GoogleServiceException $e) {
            // already gone remotely - nothing to do
            if (! in_array($e->getCode(), [404, 410], true)) {
                throw $e;
            }
        }
    }

    /**
     * Yields every event changed since the stored sync token (or everything
     * from a year back on first run), then persists the next sync token.
     *
     * @return Generator<int, GoogleEvent>
     */
    public function listChangedEvents(): Generator
    {
        $params = $this->connection->sync_token
            ? ['syncToken' => $this->connection->sync_token]
            : ['timeMin' => now()->subYear()->toRfc3339String(), 'singleEvents' => false];

        $params['maxResults'] = 250;
        $pageToken = null;

        do {
            if ($pageToken) {
                $params['pageToken'] = $pageToken;
            }

            try {
                $list = $this->call(fn (Calendar $calendar) => $calendar->events->listEvents(
                    $this->connection->calendar_id,
                    $params,
                ));
            } catch (GoogleServiceException $e) {
                // expired sync token: clear it and restart as a full sync
                if ($e->getCode() === 410) {
                    Log::info("Google sync token expired for connection {$this->connection->id}, full resync");
                    $this->connection->update(['sync_token' => null]);
                    yield from $this->listChangedEvents();

                    return;
                }

                throw $e;
            }

            foreach ($list->getItems() as $event) {
                yield $event;
            }

            $pageToken = $list->getNextPageToken();

            if (! $pageToken && $list->getNextSyncToken()) {
                $this->connection->update([
                    'sync_token' => $list->getNextSyncToken(),
                    'last_synced_at' => now(),
                ]);
            }
        } while ($pageToken);
    }

    // ------------------------------------------------------------------------------

    private function call(callable $request)
    {
        try {
            return $request($this->calendar());
        } catch (GoogleServiceException $e) {
            if (in_array($e->getCode(), [401, 403], true) && $this->looksRevoked($e)) {
                $this->markRevoked();
            }

            throw $e;
        }
    }

    private function calendar(): Calendar
    {
        if ($this->calendar !== null) {
            $this->refreshTokenIfNeeded();

            return $this->calendar;
        }

        $client = new Client;
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $client->setAccessToken(['access_token' => $this->connection->access_token]);

        $this->calendar = new Calendar($client);
        $this->refreshTokenIfNeeded();

        return $this->calendar;
    }

    private function refreshTokenIfNeeded(): void
    {
        $expiresAt = $this->connection->token_expires_at;

        if ($expiresAt !== null && $expiresAt->subMinute()->isFuture()) {
            return;
        }

        if (! $this->connection->refresh_token) {
            $this->markRevoked();
        }

        $client = $this->calendar->getClient();
        $token = $client->fetchAccessTokenWithRefreshToken($this->connection->refresh_token);

        if (isset($token['error'])) {
            // invalid_grant = the user revoked access from their google account
            $this->markRevoked();
        }

        $this->connection->update([
            'access_token' => $token['access_token'],
            'token_expires_at' => now()->addSeconds($token['expires_in'] ?? 3600),
        ]);
    }

    private function looksRevoked(GoogleServiceException $e): bool
    {
        return str_contains($e->getMessage(), 'invalid_grant')
            || str_contains($e->getMessage(), 'authError');
    }

    private function markRevoked(): never
    {
        $this->connection->markRevoked();

        throw new GoogleTokenRevokedException("Google Calendar access revoked for user {$this->connection->user_id}");
    }
}
