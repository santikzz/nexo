<?php

namespace App\Models;

use App\Enums\IssueCommentType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One row on an issue's timeline: a public message, an internal note, or a
 * system event (status/priority/assignee change) with its details in meta.
 */
class IssueComment extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'issue_id',
        'user_id',
        'type',
        'is_internal',
        'body',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'type' => IssueCommentType::class,
            'is_internal' => 'boolean',
            'meta' => 'array',
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (IssueComment $comment) {
            $comment->uuid ??= (string) Str::uuid();
            $comment->type ??= IssueCommentType::Message;
            $comment->is_internal ??= $comment->type === IssueCommentType::Note;
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
