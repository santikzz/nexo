<?php

namespace App\Models;

use App\Enums\Permission;
use App\Support\FormSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A form sent to one client: a copy of the template's questions plus the answers.
 * The client opens it without an account through /f/{token}, so the token is the
 * only key. The project is optional: a form often goes out before there is one.
 * Uploaded files live on the private media disk, listed inside answers.
 */
class ClientForm extends Model
{
    public const STATUS_SENT = 'sent';

    public const STATUS_STARTED = 'started';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUSES = [self::STATUS_SENT, self::STATUS_STARTED, self::STATUS_SUBMITTED];

    public const FILES_PER_QUESTION = 10;

    protected $fillable = [
        'form_template_id',
        'project_id',
        'created_by',
        'name',
        'client_name',
        'title',
        'description',
        'sections',
        'success_message',
        'answers',
        'is_open',
        'started_at',
        'submitted_at',
    ];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'sections' => 'array',
            'answers' => 'array',
            'is_open' => 'boolean',
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ClientForm $form) {
            $form->uuid ??= (string) Str::uuid();
            $form->token ??= Str::random(40);
        });

        static::deleting(function (ClientForm $form) {
            Storage::disk(mediaPrivateDisk())->deleteDirectory($form->mediaDir());
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // forms without a project are the team's; the rest follow project membership
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->allows(Permission::AdminProjects)) {
            return $query;
        }

        return $query->where(fn (Builder $visible) => $visible
            ->whereNull('project_id')
            ->orWhereHas('project.users', fn (Builder $users) => $users->whereKey($user->id)));
    }

    public function scopeWithStatus(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            self::STATUS_SUBMITTED => $query->whereNotNull('submitted_at'),
            self::STATUS_STARTED => $query->whereNull('submitted_at')->whereNotNull('started_at'),
            self::STATUS_SENT => $query->whereNull('submitted_at')->whereNull('started_at'),
            default => $query,
        };
    }

    public function status(): string
    {
        return match (true) {
            $this->submitted_at !== null => self::STATUS_SUBMITTED,
            $this->started_at !== null => self::STATUS_STARTED,
            default => self::STATUS_SENT,
        };
    }

    public function publicUrl(): string
    {
        return route('forms.public', $this->token);
    }

    public function mediaDir(): string
    {
        return "forms/{$this->uuid}";
    }

    /** @return array{id: string, name: string, size: int, path: string} */
    public function storeFile(UploadedFile $file): array
    {
        $id = Str::random(24);
        $extension = $file->extension() ?: 'bin';

        return [
            'id' => $id,
            'name' => Str::limit(basename($file->getClientOriginalName()), 200, ''),
            'size' => (int) $file->getSize(),
            'path' => $file->storeAs($this->mediaDir(), "{$id}.{$extension}", mediaPrivateDisk()),
        ];
    }

    public function findFile(string $id): ?array
    {
        return collect(FormSchema::questions($this->sections))
            ->where('type', 'files')
            ->flatMap(fn (array $question) => $this->answers[$question['id']] ?? [])
            ->firstWhere('id', $id);
    }

    // answers without the storage path of the files; an object even when empty
    public function presentAnswers(): object
    {
        $answers = $this->answers ?? [];

        foreach (FormSchema::questions($this->sections) as $id => $question) {
            if (! isset($answers[$id])) {
                continue;
            }

            $answers[$id] = match ($question['type']) {
                'files' => array_map(fn (array $file) => ['id' => $file['id'], 'name' => $file['name'], 'size' => $file['size']], $answers[$id]),
                // rows are keyed by index: as a list it would reach the client as an array
                'grid' => (object) $answers[$id],
                default => $answers[$id],
            };
        }

        return (object) $answers;
    }

    public function summary(): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'client_name' => $this->client_name,
            'title' => $this->title,
            'status' => $this->status(),
            'is_open' => $this->is_open,
            'url' => $this->publicUrl(),
            'answered' => FormSchema::countAnswered($this->sections, $this->answers ?? []),
            'questions_count' => count(FormSchema::questions($this->sections)),
            'project' => $this->project ? ['uuid' => $this->project->uuid, 'name' => $this->project->name] : null,
            'submitted_at' => $this->submitted_at,
            'created_at' => $this->created_at,
        ];
    }
}
