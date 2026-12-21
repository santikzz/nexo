<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A post composed in nexo for one or more social accounts of a project. media is
 * an ordered list of {path, type} on the media disk (images are jpeg, videos and
 * pdf documents as uploaded; a document also carries its title). The minute scheduler publishes it once it is scheduled and due; with
 * requires_approval it first waits for a marketing.approve holder.
 */
class SocialPublication extends Model
{
    public const TYPE_POST = 'post';

    public const TYPE_REEL = 'reel';

    public const TYPE_STORY = 'story';

    // a pdf shown as a swipeable carousel; linkedin only
    public const TYPE_DOCUMENT = 'document';

    public const TYPES = [self::TYPE_POST, self::TYPE_REEL, self::TYPE_STORY, self::TYPE_DOCUMENT];

    public const STATUS_PENDING_APPROVAL = 'pending_approval';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_PUBLISHING = 'publishing';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_FAILED = 'failed';

    // states a manager can still edit or delete; publishing/published are final
    public const EDITABLE = [self::STATUS_PENDING_APPROVAL, self::STATUS_REJECTED, self::STATUS_SCHEDULED, self::STATUS_FAILED];

    protected $fillable = [
        'project_id',
        'created_by',
        'type',
        'caption',
        'media',
        'scheduled_at',
        'requires_approval',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_note',
    ];

    protected function casts(): array
    {
        return [
            'media' => 'array',
            'scheduled_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'requires_approval' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SocialPublication $publication) {
            $publication->uuid ??= (string) Str::uuid();
        });

        static::deleting(function (SocialPublication $publication) {
            $publication->deleteMediaFiles($publication->media ?? []);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // uploads of a project live here until a publication uses them
    public static function mediaDirFor(Project $project): string
    {
        return "social-publications/{$project->uuid}";
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(SocialPublicationTarget::class);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true);
    }

    /** @param  list<array{path: string, type: string}>  $media */
    public function deleteMediaFiles(array $media): void
    {
        $paths = array_values(array_filter(array_column($media, 'path')));

        if ($paths !== []) {
            Storage::disk(mediaDisk())->delete($paths);
        }
    }

    public function present(): array
    {
        return [
            'uuid' => $this->uuid,
            'type' => $this->type,
            'caption' => $this->caption,
            'media' => array_map(fn (array $item) => [...$item, 'url' => mediaUrl($item['path'])], $this->media ?? []),
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'requires_approval' => $this->requires_approval,
            'status' => $this->status,
            'review_note' => $this->review_note,
            'reviewed_by' => $this->reviewer?->name,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'created_by' => $this->creator?->name,
            'created_at' => $this->created_at?->toIso8601String(),
            'targets' => $this->targets->map(fn (SocialPublicationTarget $target) => [
                'account_id' => $target->social_account_id,
                'provider' => $target->account?->provider,
                'name' => $target->account?->username ? '@'.$target->account->username : $target->account?->name,
                'status' => $target->status,
                'permalink' => $target->permalink,
                'error' => $target->error,
            ])->values(),
        ];
    }
}
