<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Observers\TaskObserver;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;

#[ObservedBy(TaskObserver::class)]
class Task extends Model
{
    use HasFactory;
    use Searchable;

    protected $fillable = [
        'uuid',
        'ref',
        'project_id',
        'title',
        'description',
        'status',
        'column_id',
        'priority',
        'position',
        'estimated_hours',
        'planned_starts_at',
        'planned_ends_at',
        'is_all_day',
        'is_archived',
        'completed_at',
        'assigned_to',
        'created_by',
        'is_recurring',
        'recurrence_mode',
        'recurrence_interval',
        'recurrence_unit',
        'recurrence_day_of_month',
        'recurrence_limit',
        'recurrence_count',
        'recurrence_next_at',
        'recurring_parent_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'column_id' => 'integer',
            'assigned_to' => 'integer',
            'created_by' => 'integer',
            'estimated_hours' => 'decimal:2',
            'planned_starts_at' => 'datetime',
            'planned_ends_at' => 'datetime',
            'is_all_day' => 'boolean',
            'is_archived' => 'boolean',
            'completed_at' => 'datetime',
            'is_recurring' => 'boolean',
            'recurrence_next_at' => 'datetime',
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Task $task) {
            $task->uuid ??= (string) Str::uuid();
            // 6-digit human reference (#100000, #100001, ...) derived from the
            // current max. unique constraint guards the rare concurrent collision.
            $task->ref ??= (string) ((int) (static::max('ref') ?? 99999) + 1);
            // append to the bottom of its column
            $task->position ??= (int) static::where('project_id', $task->project_id)
                ->where('column_id', $task->column_id)
                ->max('position') + 1;
        });

        // stamp completed_at when a task enters Done, clear it when it leaves.
        // lives in saving so any code path that changes status stays in sync.
        static::saving(function (Task $task) {
            $task->syncColumn();

            if ($task->isDirty('status')) {
                $task->completed_at = $task->status === TaskStatus::Done ? now() : null;
            }
        });

        // keep the recurrence schedule consistent: clear everything when recurrence
        // is turned off, recompute the next spawn date when the rule changes.
        static::saving(function (Task $task) {
            if (! $task->is_recurring) {
                $task->forceFill([
                    'recurrence_mode' => null,
                    'recurrence_interval' => null,
                    'recurrence_unit' => null,
                    'recurrence_day_of_month' => null,
                    'recurrence_limit' => null,
                    'recurrence_next_at' => null,
                ]);

                return;
            }

            // each mode only uses its own fields; null the other mode's leftovers
            if ($task->recurrence_mode === 'interval') {
                $task->recurrence_day_of_month = null;
            } elseif ($task->recurrence_mode === 'monthly_day') {
                $task->recurrence_interval = null;
                $task->recurrence_unit = null;
            }

            $ruleChanged = $task->isDirty([
                'is_recurring',
                'recurrence_mode',
                'recurrence_interval',
                'recurrence_unit',
                'recurrence_day_of_month',
            ]);

            if ($ruleChanged || $task->recurrence_next_at === null) {
                $task->recurrence_next_at = $task->nextRecurrenceDate();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // the column decides the status. a new column wins; a new status (or no
    // column yet) moves the task to the first column of that status.
    private function syncColumn(): void
    {
        if ($this->column_id && $this->isDirty('column_id')) {
            $column = TaskColumn::query()->find($this->column_id);
            if ($column) {
                $this->status = $column->status;

                return;
            }
        }

        if ($this->column_id && ! $this->isDirty('status')) {
            return;
        }

        $column = TaskColumn::firstFor($this->project_id, $this->status ?? TaskStatus::Todo);
        $this->column_id = $column?->id;
        $this->status = $column?->status ?? $this->status ?? TaskStatus::Todo;
    }

    // ------------------------------------------------------------------------------
    // SEARCH
    // ------------------------------------------------------------------------------

    public function toSearchableArray(): array
    {
        // the database engine (tests) LIKE-matches every listed key as a real
        // column, so it only gets the text columns. meilisearch gets the plain
        // text of the description and the project for the access filter.
        if (config('scout.driver') === 'database') {
            return [
                'ref' => $this->ref,
                'title' => $this->title,
                'description' => $this->description,
            ];
        }

        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'title' => $this->title,
            'description' => RichText::text($this->description),
            'project_id' => $this->project_id,
        ];
    }

    // board moves and reorders save tasks often; only a change to indexed data reaches the index
    public function searchIndexShouldBeUpdated(): bool
    {
        return $this->wasRecentlyCreated || $this->wasChanged(['ref', 'title', 'description', 'project_id']);
    }

    // ------------------------------------------------------------------------------
    // RECURRENCE
    // ------------------------------------------------------------------------------

    /**
     * Compute the next date this recurring task should spawn a copy, counting
     * from $from (defaults to now). Interval mode adds N days/weeks/months;
     * monthly_day mode finds the next occurrence of the configured day of the
     * month, clamped to short months (e.g. day 31 -> Feb 28).
     */
    public function nextRecurrenceDate(?Carbon $from = null): ?Carbon
    {
        $from ??= now();

        if ($this->recurrence_mode === 'monthly_day') {
            $day = (int) $this->recurrence_day_of_month;
            $candidate = $from->copy()->startOfMonth()->addDays(min($day, $from->daysInMonth) - 1);

            if ($candidate->lte($from)) {
                $next = $from->copy()->addMonthNoOverflow()->startOfMonth();
                $candidate = $next->addDays(min($day, $next->daysInMonth) - 1);
            }

            return $candidate->startOfDay();
        }

        $interval = max(1, (int) $this->recurrence_interval);

        return match ($this->recurrence_unit) {
            'days' => $from->copy()->addDays($interval),
            'weeks' => $from->copy()->addWeeks($interval),
            'months' => $from->copy()->addMonthsNoOverflow($interval),
            default => null,
        };
    }

    /**
     * Shift this task's planned start/end onto $occurrenceDate, keeping the same
     * time of day and duration. Returns nulls when the task has no planned start.
     */
    private function plannedDatesForOccurrence(?Carbon $occurrenceDate): array
    {
        if (! $this->planned_starts_at || ! $occurrenceDate) {
            return ['planned_starts_at' => null, 'planned_ends_at' => null];
        }

        $start = $occurrenceDate->copy()->setTime(
            $this->is_all_day ? 0 : $this->planned_starts_at->hour,
            $this->is_all_day ? 0 : $this->planned_starts_at->minute,
        );

        $end = null;
        if ($this->planned_ends_at) {
            $duration = $this->planned_starts_at->diffInSeconds($this->planned_ends_at);
            $end = $start->copy()->addSeconds($duration);
        }

        return ['planned_starts_at' => $start, 'planned_ends_at' => $end];
    }

    /**
     * Create the next occurrence of this recurring task as a fresh todo copy,
     * then advance the schedule. Stops recurring once the configured limit of
     * spawned occurrences is reached.
     */
    public function spawnNextOccurrence(): Task
    {
        $copy = static::create([
            'project_id' => $this->project_id,
            'title' => $this->title,
            'description' => $this->description,
            'status' => TaskStatus::Todo,
            'priority' => $this->priority,
            'estimated_hours' => $this->estimated_hours,
            'assigned_to' => $this->assigned_to,
            'created_by' => $this->created_by,
            'recurring_parent_id' => $this->id,
            ...$this->plannedDatesForOccurrence($this->recurrence_next_at),
            'is_all_day' => $this->is_all_day,
        ]);

        $copy->tags()->sync($this->tags()->pluck('tags.id'));

        $count = $this->recurrence_count + 1;
        $finished = $this->recurrence_limit !== null && $count >= $this->recurrence_limit;

        $this->forceFill([
            'recurrence_count' => $count,
            'is_recurring' => ! $finished,
            'recurrence_next_at' => $finished ? null : $this->nextRecurrenceDate(),
        ])->save();

        return $copy;
    }

    // ------------------------------------------------------------------------------
    // RELATIONS
    // ------------------------------------------------------------------------------

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function column(): BelongsTo
    {
        return $this->belongsTo(TaskColumn::class, 'column_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->withTimestamps();
    }

    public function goals(): BelongsToMany
    {
        return $this->belongsToMany(Goal::class)->withTimestamps();
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function recurringParent(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'recurring_parent_id');
    }

    public function recurringChildren(): HasMany
    {
        return $this->hasMany(Task::class, 'recurring_parent_id');
    }
}
