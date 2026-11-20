<?php

namespace App\Models;

use App\Enums\IssueCommentType;
use App\Enums\IssueStatus;
use App\Enums\ProjectPermission;
use App\Enums\TaskPriority;
use App\Notifications\IssueCommentNotification;
use App\Observers\IssueObserver;
use App\Support\RichText;
use BackedEnum;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

#[ObservedBy(IssueObserver::class)]
class Issue extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'ref',
        'project_id',
        'title',
        'description',
        'status',
        'priority',
        'resolved_at',
        'assigned_to',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => IssueStatus::class,
            'priority' => TaskPriority::class,
            'resolved_at' => 'datetime',
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Issue $issue) {
            $issue->uuid ??= (string) Str::uuid();
            // 6-digit human reference (#100000, ...) derived from the current max.
            // unique constraint guards the rare concurrent collision.
            $issue->ref ??= (string) ((int) (static::max('ref') ?? 99999) + 1);
        });

        // stamp resolved_at when an issue enters Resolved, clear it when it leaves.
        // lives in saving so any code path that changes status stays in sync.
        static::saving(function (Issue $issue) {
            if ($issue->isDirty('status')) {
                $issue->resolved_at = $issue->status === IssueStatus::Resolved ? now() : null;
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // ------------------------------------------------------------------------------
    // RELATIONS
    // ------------------------------------------------------------------------------

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->withTimestamps();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(IssueComment::class);
    }

    // ------------------------------------------------------------------------------
    // TIMELINE
    // ------------------------------------------------------------------------------

    // writes a post on the timeline and notifies the people following the issue.
    // the body is sanitized here, so no caller can store raw html
    public function postComment(User $author, IssueCommentType $type, ?string $body): IssueComment
    {
        $comment = $this->comments()->create([
            'type' => $type,
            'is_internal' => $type === IssueCommentType::Note,
            'body' => RichText::sanitize($body),
            'user_id' => $author->id,
        ]);

        Notification::send($this->followers($author, $comment->is_internal), new IssueCommentNotification($comment));

        return $comment;
    }

    // one history row per triage field that changed since $before
    /** @param array<string, mixed> $before */
    public function recordChanges(array $before, User $actor): void
    {
        $changes = [
            'status' => IssueCommentType::StatusChanged,
            'priority' => IssueCommentType::PriorityChanged,
            'assigned_to' => IssueCommentType::Assigned,
        ];

        foreach ($changes as $field => $type) {
            $from = $before[$field] instanceof BackedEnum ? $before[$field]->value : $before[$field];
            $to = $this->{$field} instanceof BackedEnum ? $this->{$field}->value : $this->{$field};

            if ($from === $to) {
                continue;
            }

            $meta = ['from' => $from, 'to' => $to];

            if ($field === 'assigned_to') {
                $meta = ['to' => $to ? User::find($to)?->name : null];
            }

            $this->comments()->create([
                'type' => $type,
                'is_internal' => false,
                'user_id' => $actor->id,
                'meta' => $meta,
            ]);
        }
    }

    // reporter + assignee minus the actor; internal notes only reach staff
    /** @return Collection<int, User> */
    private function followers(User $actor, bool $internal): Collection
    {
        return User::query()
            ->whereIn('id', array_filter([$this->created_by, $this->assigned_to]))
            ->whereKeyNot($actor->id)
            ->get()
            ->filter(fn (User $user) => $user->canInProject($this->project_id, $internal ? ProjectPermission::IssuesInternal : ProjectPermission::IssuesView));
    }
}
