<?php

namespace App\Models;

use App\Observers\CalendarEventObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Recurr\Rule;
use Recurr\Transformer\ArrayTransformer;
use Recurr\Transformer\ArrayTransformerConfig;
use Recurr\Transformer\Constraint\BetweenConstraint;

#[ObservedBy(CalendarEventObserver::class)]
class CalendarEvent extends Model
{
    use HasFactory;

    public const MAX_OCCURRENCES = 500;

    protected $fillable = [
        'uuid',
        'user_id',
        'title',
        'description',
        'starts_at',
        'ends_at',
        'is_all_day',
        'timezone',
        'color',
        'rrule',
        'exdates',
        'reminders',
        'google_event_id',
        'google_etag',
        'google_updated_at',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_all_day' => 'boolean',
            'exdates' => 'array',
            'reminders' => 'array',
            'google_updated_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (CalendarEvent $event) {
            $event->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reminderDispatches(): HasMany
    {
        return $this->hasMany(CalendarReminderDispatch::class);
    }

    public function isRecurring(): bool
    {
        return ! empty($this->rrule);
    }

    public function isSynced(): bool
    {
        return $this->google_event_id !== null;
    }

    // ------------------------------------------------------------------------------
    // RECURRENCE
    // ------------------------------------------------------------------------------

    /**
     * Expand this event into concrete occurrences within [$start, $end] (UTC).
     * Non-recurring events yield themselves when they overlap the window.
     * Recurring events are expanded from the RRULE in the event's timezone,
     * minus excluded dates. Each occurrence is [starts_at, ends_at] in UTC.
     *
     * @return Collection<int, array{starts_at: Carbon, ends_at: Carbon}>
     */
    public function occurrencesBetween(Carbon $start, Carbon $end): Collection
    {
        if (! $this->isRecurring()) {
            if ($this->ends_at->lt($start) || $this->starts_at->gt($end)) {
                return collect();
            }

            return collect([['starts_at' => $this->starts_at->copy(), 'ends_at' => $this->ends_at->copy()]]);
        }

        $duration = $this->starts_at->diffInSeconds($this->ends_at);
        $timezone = $this->timezone ?: 'UTC';

        try {
            $rule = new Rule(
                $this->rrule,
                $this->starts_at->copy()->setTimezone($timezone)->toDateTime(),
                null,
                $timezone,
            );

            $config = new ArrayTransformerConfig;
            $config->setVirtualLimit(self::MAX_OCCURRENCES);
            $config->enableLastDayOfMonthFix();

            $constraint = new BetweenConstraint(
                // widen the lower bound so occurrences that started before the
                // window but still overlap it (long events) are included
                $start->copy()->subSeconds($duration)->setTimezone($timezone)->toDateTime(),
                $end->copy()->setTimezone($timezone)->toDateTime(),
                true,
            );

            $occurrences = (new ArrayTransformer($config))->transform($rule, $constraint);
        } catch (\Exception) {
            return collect();
        }

        $excluded = collect($this->exdates ?? [])
            ->map(fn (string $date) => Carbon::parse($date)->utc()->toIso8601String());

        return collect($occurrences)
            ->map(function ($occurrence) use ($duration) {
                $startsAt = Carbon::instance($occurrence->getStart())->utc();

                return ['starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addSeconds($duration)];
            })
            ->reject(fn (array $o) => $excluded->contains($o['starts_at']->toIso8601String()))
            ->take(self::MAX_OCCURRENCES)
            ->values();
    }

    /**
     * Concrete (occurrence_start, minutes_before) reminder pairs due within
     * [$start, $end], derived from the reminders offsets and the recurrence.
     *
     * @return Collection<int, array{occurrence_starts_at: Carbon, minutes_before: int}>
     */
    public function reminderTimesBetween(Carbon $start, Carbon $end): Collection
    {
        $offsets = collect($this->reminders ?? [])->filter(fn ($m) => is_int($m) && $m >= 0);

        if ($offsets->isEmpty()) {
            return collect();
        }

        $maxOffset = $offsets->max();

        // occurrences whose reminders could fire inside the window
        $occurrences = $this->occurrencesBetween($start->copy(), $end->copy()->addMinutes($maxOffset));

        return $occurrences->flatMap(
            fn (array $occurrence) => $offsets->map(fn (int $minutes) => [
                'occurrence_starts_at' => $occurrence['starts_at'],
                'minutes_before' => $minutes,
                'remind_at' => $occurrence['starts_at']->copy()->subMinutes($minutes),
            ])
        )
            ->filter(fn (array $r) => $r['remind_at']->between($start, $end))
            ->values();
    }
}
