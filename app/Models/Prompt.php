<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;

class Prompt extends Model
{
    use HasFactory;
    use Searchable;

    protected $fillable = [
        'uuid',
        'user_id',
        'title',
        'description',
        'content',
        'tags',
        'is_context',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'is_context' => 'boolean',
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Prompt $prompt) {
            $prompt->uuid ??= (string) Str::uuid();
        });

        static::deleting(fn (Prompt $prompt) => $prompt->members()->detach());
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // ------------------------------------------------------------------------------
    // SEARCH
    // ------------------------------------------------------------------------------

    public function toSearchableArray(): array
    {
        // the database engine (tests) LIKE-matches every listed key as a real
        // column, so it only gets the text columns. meilisearch also gets the
        // filterable access metadata (owner + members).
        if (config('scout.driver') === 'database') {
            return [
                'title' => $this->title,
                'description' => $this->description,
                'content' => $this->content,
            ];
        }

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'content' => $this->content,
            'user_id' => $this->user_id,
            'shared_with' => $this->members()->pluck('users.id')->all(),
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // people the prompt is shared with (shares table): read = use it, write = edit it too
    public function members(): MorphToMany
    {
        return $this->morphToMany(User::class, 'shareable', 'shares')
            ->using(Share::class)
            ->withPivot('permission')
            ->withTimestamps();
    }

    // prompts are private: the owner sees their own, members see what is shared with
    // them. nobody else, administrators included.
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user) {
            $q->where('user_id', $user->id)
                ->orWhereHas('members', fn (Builder $m) => $m->whereKey($user->id));
        });
    }
}
