<?php

namespace App\Models;

use App\Enums\DocumentPermission;
use App\Enums\Permission;
use App\Enums\ProjectPermission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Folders organize documents into a tree per scope: project folders (project_id
 * set) or personal folders (project_id null, owned by created_by). They are
 * organizational only, never a permission boundary - documents keep their own
 * access rules. Trashing a folder trashes its whole subtree; restoring brings
 * it back (see FolderController / DocumentTrashController).
 */
class Folder extends Model
{
    use HasFactory;
    use SoftDeletes;

    // hard cap on nesting depth; also bounds every ancestor/descendant walk so
    // corrupted parent links can never loop.
    public const MAX_DEPTH = 10;

    protected $fillable = [
        'uuid',
        'name',
        'parent_id',
        'project_id',
        'created_by',
    ];

    // bumped by every folder or share change; personalAccess() memoizes per version,
    // so a later request (or a later step of a test) never reads stale access.
    public static int $accessVersion = 0;

    /** @var array<int, array{0: int, 1: array<int, DocumentPermission>}> */
    private static array $accessMemo = [];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Folder $folder) {
            $folder->uuid ??= (string) Str::uuid();
        });

        static::saved(fn () => self::$accessVersion++);
        static::deleted(fn () => self::$accessVersion++);
        static::restored(fn () => self::$accessVersion++);
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // ------------------------------------------------------------------------------
    // RELATIONS
    // ------------------------------------------------------------------------------

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // people a personal folder is shared with (shares table), read or write; the
    // level applies to every document and folder inside it.
    public function invitees(): MorphToMany
    {
        return $this->morphToMany(User::class, 'shareable', 'shares')
            ->using(Share::class)
            ->withPivot('permission')
            ->withTimestamps();
    }

    // ------------------------------------------------------------------------------
    // SCOPES
    // ------------------------------------------------------------------------------

    // folders the user may see: their own personal folders and the ones shared with
    // them (and everything below), and project folders of projects they are
    // assigned to (admin.projects sees all project folders). a client only sees
    // the project folders on the path to something of theirs.
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $outer) use ($user) {
            $outer->where(fn (Builder $personal) => $personal
                ->whereNull('project_id')
                ->whereIn('id', array_keys(self::personalAccess($user))));

            $outer->orWhere(function (Builder $project) use ($user) {
                $project->whereNotNull('project_id');

                if ($user->allows(Permission::AdminProjects)) {
                    return;
                }

                $project->whereIn('project_id', $user->projectIdsWith(ProjectPermission::DocumentsView));

                if ($user->isClient()) {
                    $project->whereIn('id', self::idsVisibleToClient($user));
                }
            });
        });
    }

    /**
     * What the user may do with the personal documents filed in each folder: write
     * in folders they own and everything below (subfolders a guest editor added
     * included), the share level in folders shared with them and everything below.
     * The strongest grant wins. Memoized until the next folder or share change.
     *
     * @return array<int, DocumentPermission> folder id => level
     */
    public static function personalAccess(User $user): array
    {
        $memo = self::$accessMemo[$user->id] ?? null;

        if ($memo !== null && $memo[0] === self::$accessVersion) {
            return $memo[1];
        }

        $shares = Share::query()
            ->where('shareable_type', 'folder')
            ->where('user_id', $user->id)
            ->get(['shareable_id', 'permission']);

        $owned = self::query()->whereNull('project_id')->where('created_by', $user->id)->pluck('id')->all();

        $access = [];
        $grant = function (array $roots, DocumentPermission $level) use (&$access) {
            foreach (self::subtreeOf($roots) as $id) {
                $access[$id] = DocumentPermission::strongest($access[$id] ?? null, $level);
            }
        };

        $grant($shares->where('permission', DocumentPermission::Read->value)->pluck('shareable_id')->all(), DocumentPermission::Read);
        $grant($shares->where('permission', DocumentPermission::Write->value)->pluck('shareable_id')->all(), DocumentPermission::Write);
        $grant($owned, DocumentPermission::Write);

        self::$accessMemo[$user->id] = [self::$accessVersion, $access];

        return $access;
    }

    // ids of the given folders and every folder below them, breadth-first,
    // bounded by MAX_DEPTH levels.
    /** @return list<int> */
    private static function subtreeOf(array $roots, bool $withTrashed = false): array
    {
        $ids = array_map('intval', $roots);
        $frontier = $ids;

        for ($i = 0; $frontier !== [] && $i < self::MAX_DEPTH; $i++) {
            $frontier = self::query()
                ->when($withTrashed, fn ($query) => $query->withTrashed())
                ->whereIn('parent_id', $frontier)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->diff($ids)
                ->values()
                ->all();
            $ids = [...$ids, ...$frontier];
        }

        return $ids;
    }

    // project folders a client may see: the ones they created and every folder on
    // the path to a document they can open. team-only folder names never leak.
    /** @return list<int> */
    public static function idsVisibleToClient(User $user): array
    {
        $ids = [];
        $frontier = self::query()
            ->whereNotNull('project_id')
            ->where('created_by', $user->id)
            ->pluck('id')
            ->merge(Document::query()->accessibleBy($user)->whereNotNull('project_id')->whereNotNull('folder_id')->pluck('folder_id'))
            ->unique()
            ->all();

        for ($i = 0; $frontier !== [] && $i <= self::MAX_DEPTH; $i++) {
            $ids = array_merge($ids, $frontier);
            $frontier = self::query()
                ->whereIn('id', $frontier)
                ->whereNotNull('parent_id')
                ->pluck('parent_id')
                ->diff($ids)
                ->unique()
                ->all();
        }

        return array_values(array_map('intval', array_unique($ids)));
    }

    // ------------------------------------------------------------------------------
    // METHODS
    // ------------------------------------------------------------------------------

    public function isPersonal(): bool
    {
        return $this->project_id === null;
    }

    // true when assigning $newParent would create a cycle: it is this folder
    // itself or one of its descendants (i.e. this folder appears in the new
    // parent's ancestor chain).
    public function wouldCycle(?Folder $newParent): bool
    {
        $current = $newParent;

        for ($i = 0; $current !== null && $i < self::MAX_DEPTH; $i++) {
            if ($current->id === $this->id) {
                return true;
            }

            $current = $current->parent;
        }

        return false;
    }

    // number of ancestors above this folder, bounded by MAX_DEPTH.
    public function depth(): int
    {
        $depth = 0;
        $current = $this->parent;

        while ($current !== null && $depth < self::MAX_DEPTH) {
            $depth++;
            $current = $current->parent;
        }

        return $depth;
    }

    // ids of this folder and every descendant, breadth-first, bounded by
    // MAX_DEPTH levels. $withTrashed includes trashed folders (subtree restore).
    public function subtreeIds(bool $withTrashed = false): array
    {
        return self::subtreeOf([$this->id], $withTrashed);
    }
}
