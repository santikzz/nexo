<?php

namespace App\Models;

use App\Enums\DocumentPermission;
use App\Enums\DocumentType;
use App\Enums\Permission;
use App\Enums\ProjectPermission;
use App\Jobs\ExtractDocumentText;
use App\Models\Concerns\HasMediaAssets;
use App\Support\BlockNoteText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;

class Document extends Model
{
    use HasFactory;
    use HasMediaAssets;
    use Searchable;
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'project_id',
        'folder_id',
        'created_by',
        'type',
        'title',
        'content',
        'file_path',
        'file_name',
        'mime_type',
        'size',
        'member_read',
        'member_write',
        'guest_read',
        'guest_write',
        'is_public',
    ];

    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
            'content' => 'array',
            'size' => 'integer',
            'member_read' => 'boolean',
            'member_write' => 'boolean',
            'guest_read' => 'boolean',
            'guest_write' => 'boolean',
            'is_public' => 'boolean',
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Document $document) {
            $document->uuid ??= (string) Str::uuid();
        });

        // keep the searchable plain text in sync with the content. file text is
        // filled asynchronously by ExtractDocumentText; the name is an immediate
        // placeholder so new uploads are findable right away.
        static::saving(function (Document $document) {
            if ($document->type === DocumentType::Rich && $document->isDirty('content')) {
                $document->search_text = BlockNoteText::extract($document->content ?? []);
            }

            if ($document->type === DocumentType::File && $document->isDirty('file_name')) {
                $document->search_text = $document->file_name;
            }
        });

        static::saved(function (Document $document) {
            if ($document->type === DocumentType::File && $document->wasChanged('file_path')) {
                ExtractDocumentText::dispatch($document);
            }
        });

        // media survives the trash; it is only purged when the document is
        // permanently removed.
        static::forceDeleting(function (Document $document) {
            $document->deleteAllMedia();
            $document->invitees()->detach();
        });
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
        // column, so it only gets the text columns. meilisearch gets the full
        // record including the filterable access metadata.
        if (config('scout.driver') === 'database') {
            return [
                'title' => $this->title,
                'search_text' => $this->search_text,
            ];
        }

        return [
            'id' => $this->id,
            'title' => $this->title,
            'search_text' => $this->search_text,
            'type' => $this->type->value,
            'project_id' => $this->project_id,
            'folder_id' => $this->folder_id,
            'created_by' => $this->created_by,
            // users with a non-none share entry; feeds the coarse meilisearch
            // access filter (see DocumentSearch). re-synced when shares change.
            'shared_with' => $this->invitees()
                ->where('permission', '!=', DocumentPermission::None->value)
                ->pluck('users.id')
                ->all(),
            'created_at' => $this->created_at?->timestamp,
            'updated_at' => $this->updated_at?->timestamp,
        ];
    }

    public function shouldBeSearchable(): bool
    {
        return ! $this->trashed();
    }

    // ------------------------------------------------------------------------------
    // RELATIONS
    // ------------------------------------------------------------------------------

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // per-user access entries (shares table). personal documents: invites that
    // grant read or write. project documents: overrides on top of the general
    // access, including 'none' to hide the document from a specific member.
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

    // documents the user may see. SQL mirror of accessFor(): keep both in sync
    // (DocumentSharingTest asserts parity). personal documents: the creator, a
    // user granted read/write, or anyone who can open a folder above it (owner
    // or share, see Folder::personalAccess). project documents: admin.projects sees all;
    // otherwise the user must be assigned to the project and either created it,
    // have a non-none override, or fall under their tier of the matrix: the
    // client tier (guest_*) for clients, the team tier (member_*) for everyone
    // else (write implies read).
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $outer) use ($user) {
            $outer->where(function (Builder $personal) use ($user) {
                $personal->whereNull('project_id')
                    ->where(function (Builder $access) use ($user) {
                        $access->where('created_by', $user->id)
                            ->orWhereHas('invitees', fn (Builder $i) => $i->whereKey($user->id)
                                ->where('permission', '!=', DocumentPermission::None->value))
                            ->orWhereIn('folder_id', array_keys(Folder::personalAccess($user)));
                    });
            });

            $outer->orWhere(function (Builder $project) use ($user) {
                $project->whereNotNull('project_id');

                if ($user->allows(Permission::AdminProjects)) {
                    return;
                }

                $project->whereIn('project_id', $user->projectIdsWith(ProjectPermission::DocumentsView))
                    ->where(function (Builder $vis) use ($user) {
                        $vis->where('created_by', $user->id);

                        $vis->orWhereHas('invitees', fn (Builder $i) => $i->whereKey($user->id)
                            ->where('permission', '!=', DocumentPermission::None->value));

                        $vis->orWhere(function (Builder $tier) use ($user) {
                            $tier->whereDoesntHave('invitees', fn (Builder $i) => $i->whereKey($user->id));

                            $user->isClient()
                                ? $tier->where(fn (Builder $f) => $f->where('guest_read', true)->orWhere('guest_write', true))
                                : $tier->where(fn (Builder $f) => $f->where('member_read', true)->orWhere('member_write', true));
                        });
                    });
            });
        });
    }

    // ------------------------------------------------------------------------------
    // ACCESS
    // ------------------------------------------------------------------------------

    public function isPersonal(): bool
    {
        return $this->project_id === null;
    }

    public function canView(User $user): bool
    {
        return $this->accessFor($user) !== null;
    }

    public function canEdit(User $user): bool
    {
        return $this->accessFor($user) === DocumentPermission::Write;
    }

    /**
     * Single source of truth for a user's effective access. Personal documents:
     * the creator owns them, everyone else needs a per-user grant. Project
     * documents: admins and the creator always have write; assigned users get
     * their per-user override when one exists, otherwise the tier matrix
     * default (write implies read). Returns null when the user has no access.
     */
    public function accessFor(User $user): ?DocumentPermission
    {
        if ($this->isPersonal()) {
            if ($this->created_by === $user->id) {
                return DocumentPermission::Write;
            }

            $override = $this->overrideFor($user);
            $viaFolder = $this->folder_id ? (Folder::personalAccess($user)[$this->folder_id] ?? null) : null;

            return DocumentPermission::strongest($override === DocumentPermission::None ? null : $override, $viaFolder);
        }

        if ($user->allows(Permission::AdminProjects) || $this->created_by === $user->id) {
            return DocumentPermission::Write;
        }

        if (! $user->canInProject($this->project_id, ProjectPermission::DocumentsView)) {
            return null;
        }

        $override = $this->overrideFor($user);

        if ($override !== null) {
            return $override === DocumentPermission::None ? null : $override;
        }

        // the client tier (guest_*) for clients, the team tier (member_*) for everyone else
        return $user->isClient()
            ? $this->tierDefault($this->guest_read, $this->guest_write)
            : $this->tierDefault($this->member_read, $this->member_write);
    }

    // general access in plain terms: what the project team and the client get
    // from the tier matrix, before per-user overrides. none / read / write.
    /** @return array{team: string, client: string} */
    public function generalAccess(): array
    {
        $level = fn (bool $read, bool $write) => ($this->tierDefault($read, $write) ?? DocumentPermission::None)->value;

        return [
            'team' => $level($this->member_read, $this->member_write),
            'client' => $level($this->guest_read, $this->guest_write),
        ];
    }

    /** @param array{team: string, client: string} $access */
    public function setGeneralAccess(array $access): void
    {
        $this->member_read = $access['team'] !== DocumentPermission::None->value;
        $this->member_write = $access['team'] === DocumentPermission::Write->value;
        $this->guest_read = $access['client'] !== DocumentPermission::None->value;
        $this->guest_write = $access['client'] === DocumentPermission::Write->value;
    }

    private function tierDefault(bool $read, bool $write): ?DocumentPermission
    {
        if ($write) {
            return DocumentPermission::Write;
        }

        return $read ? DocumentPermission::Read : null;
    }

    // uses the eager-loaded relation when present so list presenters resolve
    // access without extra queries.
    private function overrideFor(User $user): ?DocumentPermission
    {
        if ($this->relationLoaded('invitees')) {
            $entry = $this->invitees->firstWhere('id', $user->id);

            return $entry ? DocumentPermission::from($entry->pivot->permission) : null;
        }

        $permission = $this->invitees()->whereKey($user->id)->first()?->pivot->permission;

        return $permission ? DocumentPermission::from($permission) : null;
    }

    // ------------------------------------------------------------------------------
    // MEDIA
    // ------------------------------------------------------------------------------

    // documents are sensitive: they live on the private disk and are only ever
    // served through short-lived signed URLs, never a public URL.
    public function mediaDiskName(): string
    {
        return mediaPrivateDisk();
    }

    public function mediaDir(): string
    {
        return $this->project_id
            ? "projects/{$this->project->uuid}/documents/{$this->uuid}"
            : "documents/{$this->uuid}";
    }

    public function setFile(UploadedFile $file): void
    {
        $this->replaceMedia('file_path', $file);
        $this->file_name = $file->getClientOriginalName();
        $this->mime_type = $file->getClientMimeType();
        $this->size = $file->getSize();
    }

    // signed URL to preview / open the file in a new tab (30 min).
    public function previewUrl(): ?string
    {
        return mediaTemporaryUrl($this->getRawOriginal('file_path'), 30, 'inline');
    }

    // signed URL that forces a download with the original filename (1 min).
    public function downloadUrl(): ?string
    {
        return mediaTemporaryUrl($this->getRawOriginal('file_path'), 1, 'attachment', $this->file_name);
    }
}
