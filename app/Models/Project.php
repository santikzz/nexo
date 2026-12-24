<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\ProjectPermission;
use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Models\Concerns\HasMediaAssets;
use App\Support\NavCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Project extends Model
{
    use HasFactory;
    use HasMediaAssets;

    protected $fillable = [
        'uuid',
        'slug',
        'name',
        'description',
        'status',
        'color',
        'currency',
        'logo_path',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Project $project) {
            $project->uuid ??= (string) Str::uuid();
            $project->slug ??= Str::slug($project->name);
        });

        // a new board starts with one column per status
        static::created(function (Project $project) {
            foreach (TaskStatus::cases() as $position => $status) {
                $project->taskColumns()->create(['status' => $status, 'position' => $position]);
            }
        });

        static::updating(function (Project $project) {
            if ($project->isDirty('name')) {
                $project->slug = Str::slug($project->name);
            }
        });

        static::deleting(function (Project $project) {
            foreach ($project->users()->pluck('users.id') as $userId) {
                self::forgetAccess($userId);
            }
            $project->deleteAllMedia();
            // one by one, so each form removes its files
            $project->clientForms()->get()->each->delete();
            // publications go with the project by cascade, their files do not
            Storage::disk(mediaDisk())->deleteDirectory(SocialPublication::mediaDirFor($project));
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // ------------------------------------------------------------------------------
    // RELATIONS
    // ------------------------------------------------------------------------------

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('position', 'archived', 'permissions')->withTimestamps();
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function taskColumns(): HasMany
    {
        return $this->hasMany(TaskColumn::class)->orderBy('position')->orderBy('id');
    }

    public function timeEntries(): HasManyThrough
    {
        return $this->hasManyThrough(TimeEntry::class, Task::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    public function goals(): HasMany
    {
        return $this->hasMany(Goal::class);
    }

    public function brandProfile(): HasOne
    {
        return $this->hasOne(BrandProfile::class);
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function clientForms(): HasMany
    {
        return $this->hasMany(ClientForm::class);
    }

    public function socialPublications(): HasMany
    {
        return $this->hasMany(SocialPublication::class);
    }

    // members who approve publications but are not part of the team (the clients)
    public function marketingClients(): Collection
    {
        return $this->clientsOutside(ProjectPermission::MarketingManage, ProjectPermission::MarketingApprove);
    }

    // members outside the team of an area: they cannot manage it (and hold $needs when given)
    public function clientsOutside(ProjectPermission $manage, ?ProjectPermission $needs = null): Collection
    {
        return $this->users()->get()->filter(
            fn (User $user) => ! $this->allows($user, $manage)
                && ($needs === null || $this->allows($user, $needs))
        )->values();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    // ------------------------------------------------------------------------------
    // SCOPES
    // ------------------------------------------------------------------------------

    // admin.projects sees every project; everyone else only projects they are assigned to.
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->allows(Permission::AdminProjects)) {
            return $query;
        }

        return $query->whereHas('users', fn (Builder $q) => $q->whereKey($user->id));
    }

    // ------------------------------------------------------------------------------
    // METHODS
    // ------------------------------------------------------------------------------

    // single entry point for project abilities; see App\Enums\ProjectPermission.
    public function allows(User $user, ProjectPermission $permission): bool
    {
        return $user->canInProject($this, $permission);
    }

    // true when the user is assigned to the project (admin.projects always is).
    public function hasMember(User $user): bool
    {
        return $user->allows(Permission::AdminProjects) || $this->users()->whereKey($user->id)->exists();
    }

    // store a per-member permission override; null falls back to the role defaults.
    public function setMemberPermissions(User $user, ?array $permissions): void
    {
        $this->users()->updateExistingPivot($user->id, [
            'permissions' => $permissions === null ? null : json_encode(array_values($permissions)),
        ]);

        self::forgetAccess($user->id);
    }

    // nav tree and permission map are both derived from project_user rows.
    public static function forgetAccess(int $userId): void
    {
        NavCache::forget($userId);
        User::forgetProjectAccess($userId);
    }

    // sync project members, always keeping every admin attached so they show up
    // as assignable users and can manage the project's tasks.
    public function syncUsers(array $userIds): void
    {
        $adminIds = User::role('admin')->pluck('id')->all();
        $ids = array_unique([...$userIds, ...$adminIds]);

        // members who were attached before but are being removed also need their
        // sidebar cache cleared, so collect the union of old and new member ids.
        $previousIds = $this->users()->pluck('users.id')->all();

        $this->users()->sync($ids);

        foreach (array_unique([...$ids, ...$previousIds]) as $userId) {
            self::forgetAccess($userId);
        }

        $added = array_values(array_diff($ids, $previousIds));
        $removed = array_values(array_diff($previousIds, $ids));

        if ($added !== [] || $removed !== []) {
            $names = fn (array $userIds) => User::query()->whereKey($userIds)->orderBy('name')->pluck('name')->all();
            AuditLog::record('project.members_changed', $this, $this->name, ['added' => $names($added), 'removed' => $names($removed)]);
        }
    }

    public function mediaDir(): string
    {
        return "projects/{$this->id}";
    }

    // fit, not cover: a wide logo keeps its edges
    public function mediaSizes(): array
    {
        return ['logo_path' => ['fit', 512, 512]];
    }

    public function setLogo(UploadedFile $file): void
    {
        $this->replaceMedia('logo_path', $file);
    }

    public function deleteLogo(): void
    {
        $this->deleteMedia('logo_path');
    }

    // ------------------------------------------------------------------------------
    // ATTRIBUTES
    // ------------------------------------------------------------------------------

    protected function logoPath(): Attribute
    {
        return Attribute::make(get: fn ($value) => mediaUrl($value));
    }
}
