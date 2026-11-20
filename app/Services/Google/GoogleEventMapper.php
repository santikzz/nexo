<?php

namespace App\Services\Google;

use App\Models\CalendarEvent;
use Google\Service\Calendar\Event as GoogleEvent;
use Illuminate\Support\Carbon;

/**
 * Pure two-way mapping between CalendarEvent attributes and the Google Calendar
 * event payload. Google's all-day end date is exclusive, so it gains a day on
 * the way out and loses one on the way in.
 */
class GoogleEventMapper
{
    public function toGooglePayload(CalendarEvent $event): array
    {
        $timezone = $event->timezone ?: 'UTC';

        $payload = [
            'summary' => $event->title,
            'description' => $event->description,
            'reminders' => [
                'useDefault' => false,
                'overrides' => collect($event->reminders ?? [])
                    ->map(fn (int $minutes) => ['method' => 'popup', 'minutes' => $minutes])
                    ->values()
                    ->all(),
            ],
        ];

        if ($event->is_all_day) {
            $payload['start'] = ['date' => $event->starts_at->copy()->setTimezone($timezone)->toDateString()];
            $payload['end'] = ['date' => $event->ends_at->copy()->setTimezone($timezone)->addDay()->toDateString()];
        } else {
            $payload['start'] = [
                'dateTime' => $event->starts_at->copy()->setTimezone($timezone)->toRfc3339String(),
                'timeZone' => $timezone,
            ];
            $payload['end'] = [
                'dateTime' => $event->ends_at->copy()->setTimezone($timezone)->toRfc3339String(),
                'timeZone' => $timezone,
            ];
        }

        if ($event->rrule) {
            $recurrence = ['RRULE:'.$event->rrule];

            if (! empty($event->exdates)) {
                $recurrence[] = 'EXDATE:'.collect($event->exdates)
                    ->map(fn (string $date) => Carbon::parse($date)->utc()->format('Ymd\THis\Z'))
                    ->implode(',');
            }

            $payload['recurrence'] = $recurrence;
        }

        return $payload;
    }

    /**
     * Apply a Google event onto a local one (existing or fresh). Does not save.
     */
    public function applyGoogleEvent(GoogleEvent $googleEvent, CalendarEvent $event): CalendarEvent
    {
        $start = $googleEvent->getStart();
        $end = $googleEvent->getEnd();
        $isAllDay = ! empty($start?->getDate());
        $timezone = $start?->getTimeZone() ?: $event->timezone ?: 'UTC';

        if ($isAllDay) {
            $startsAt = Carbon::parse($start->getDate(), $timezone)->startOfDay()->utc();
            $endsAt = Carbon::parse($end->getDate(), $timezone)->subDay()->endOfDay()->utc();
        } else {
            $startsAt = Carbon::parse($start?->getDateTime())->utc();
            $endsAt = Carbon::parse($end?->getDateTime())->utc();
        }

        [$rrule, $exdates] = $this->parseRecurrence($googleEvent->getRecurrence() ?? []);

        $event->fill([
            'title' => $googleEvent->getSummary() ?: '(untitled)',
            'description' => $googleEvent->getDescription(),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'is_all_day' => $isAllDay,
            'timezone' => $timezone,
            'rrule' => $rrule,
            'exdates' => $exdates,
            'reminders' => $this->parseReminders($googleEvent),
            'google_event_id' => $googleEvent->getId(),
            'google_etag' => $googleEvent->getEtag(),
            'google_updated_at' => $googleEvent->getUpdated() ? Carbon::parse($googleEvent->getUpdated()) : null,
            'synced_at' => now(),
        ]);

        return $event;
    }

    /**
     * @return array{0: string|null, 1: array|null}
     */
    private function parseRecurrence(array $recurrence): array
    {
        $rrule = null;
        $exdates = [];

        foreach ($recurrence as $line) {
            if (str_starts_with($line, 'RRULE:')) {
                $rrule = substr($line, 6);
            } elseif (str_starts_with($line, 'EXDATE')) {
                // EXDATE[;TZID=...][;VALUE=...]:date1,date2
                [$prefix, $dates] = explode(':', $line, 2);
                $tzid = preg_match('/TZID=([^;]+)/', $prefix, $m) ? $m[1] : 'UTC';

                foreach (explode(',', $dates) as $date) {
                    $exdates[] = Carbon::parse($date, $tzid)->utc()->toIso8601String();
                }
            }
        }

        return [$rrule, $exdates ?: null];
    }

    private function parseReminders(GoogleEvent $googleEvent): ?array
    {
        $overrides = $googleEvent->getReminders()?->getOverrides() ?? [];

        $minutes = collect($overrides)
            ->map(fn ($override) => (int) $override->getMinutes())
            ->unique()
            ->sort()
            ->values()
            ->all();

        return $minutes ?: null;
    }
}
