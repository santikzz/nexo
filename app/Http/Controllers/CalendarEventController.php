<?php

namespace App\Http\Controllers;

use App\Models\CalendarEvent;
use App\Rules\ValidRrule;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Personal calendar events, fetched as JSON by visible date range so the
 * calendar views can refetch on navigation. Recurring events are expanded
 * server-side into concrete instances; ownership enforced in CalendarEventPolicy.
 */
class CalendarEventController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after:start'],
        ]);

        $start = Carbon::parse($validated['start'])->utc();
        $end = Carbon::parse($validated['end'])->utc();

        $instances = CalendarEvent::where('user_id', $request->user()->id)
            ->where('starts_at', '<=', $end)
            ->where(fn ($q) => $q->whereNotNull('rrule')->orWhere('ends_at', '>=', $start))
            ->get()
            ->flatMap(fn (CalendarEvent $event) => $event
                ->occurrencesBetween($start, $end)
                ->map(fn (array $occurrence) => $this->present($event, $occurrence))
            )
            ->sortBy('starts_at')
            ->values();

        return response()->json(['events' => $instances]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateData($request);

        $event = CalendarEvent::create([
            ...$validated,
            'user_id' => $request->user()->id,
        ]);

        return response()->json(['event' => $this->present($event)], 201);
    }

    public function update(Request $request, CalendarEvent $event)
    {
        $this->authorize('update', $event);

        $event->update($this->validateData($request));

        return response()->json(['event' => $this->present($event)]);
    }

    /**
     * Delete the whole event, or — for recurring events with ?occurrence= — just
     * exclude that single occurrence from the series.
     */
    public function destroy(Request $request, CalendarEvent $event)
    {
        $this->authorize('delete', $event);

        $occurrence = $request->query('occurrence');

        if ($occurrence !== null && $event->isRecurring()) {
            $exdate = Carbon::parse($occurrence)->utc()->toIso8601String();
            $event->update(['exdates' => array_values(array_unique([...($event->exdates ?? []), $exdate]))]);

            return response()->json(['event' => $this->present($event)]);
        }

        $event->delete();

        return response()->json(['deleted' => true]);
    }

    // ------------------------------------------------------------------------------

    private function validateData(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:50000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after_or_equal:starts_at'],
            'is_all_day' => ['boolean'],
            'timezone' => ['nullable', 'string', 'timezone:all_with_bc'],
            'color' => ['nullable', 'string', 'max:32'],
            'rrule' => ['nullable', new ValidRrule],
            'reminders' => ['nullable', 'array', 'max:5'],
            'reminders.*' => ['integer', 'min:0', 'max:40320'],
        ]);
    }

    /**
     * Shape an event (or one expanded occurrence of it) for the client.
     */
    private function present(CalendarEvent $event, ?array $occurrence = null): array
    {
        $startsAt = $occurrence['starts_at'] ?? $event->starts_at;
        $endsAt = $occurrence['ends_at'] ?? $event->ends_at;

        // all-day events are date-based, not instants: emit plain dates so the
        // client renders them on the same calendar day regardless of timezone.
        if ($event->is_all_day) {
            $startsAt = $startsAt->toDateString();
            $endsAt = $endsAt->toDateString();
        } else {
            $startsAt = $startsAt->toIso8601String();
            $endsAt = $endsAt->toIso8601String();
        }

        return [
            'uuid' => $event->uuid,
            'title' => $event->title,
            'description' => $event->description,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'is_all_day' => $event->is_all_day,
            'timezone' => $event->timezone,
            'color' => $event->color,
            'rrule' => $event->rrule,
            'reminders' => $event->reminders ?? [],
            'is_recurring' => $event->isRecurring(),
            'is_synced' => $event->isSynced(),
            // the series' own start, needed to edit/delete a single occurrence
            'event_starts_at' => $event->starts_at->toIso8601String(),
            'event_ends_at' => $event->ends_at->toIso8601String(),
        ];
    }
}
