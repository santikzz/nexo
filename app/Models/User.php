<?php

namespace App\Models;

use App\Casts\Base64Binary;
use App\Enums\Permission;
use App\Mail\PasswordResetEmail;
use App\Models\Concerns\HasMediaAssets;
use App\Models\Concerns\HasProjectAccess;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements PasskeyUser
{
    use HasApiTokens;
    use HasFactory;
    use HasMediaAssets;
    use HasProjectAccess;
    use HasRoles;
    use Notifiable;
    use PasskeyAuthenticatable;

    protected $fillable = [
        'uuid',
        'name',
        'email',
        'password',
        'avatar',
        'price_per_hour',
        'currency',
        'provider',
        'provider_id',
        'accepted_at',
        'preferences',
        'permissions',
        'title',
        'pronouns',
        'bio',
        'timezone',
        'links',
        'banner_color',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'provider',
        'provider_id',
        'vault_public_key',
        'vault_private_key',
        'vault_kdf_salt',
        'vault_kdf_nonce',
        'vault_recovery_key',
        'vault_recovery_salt',
        'vault_recovery_nonce',
        // the second factor: the settings page shows only whether each method is on
        'two_factor_secret',
        'two_factor_confirmed_at',
        'two_factor_email_enabled_at',
        'two_factor_recovery_codes',
        // private: only the person and admin.users see it, through explicit payloads
        'last_active_at',
        // the settings page shows only whether a chat is linked
        'telegram_chat_id',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'accepted_at' => 'datetime',
            'last_active_at' => 'datetime',
            'password' => 'hashed',
            'price_per_hour' => 'decimal:2',
            'preferences' => 'array',
            'permissions' => 'array',
            'links' => 'array',
            'vault_public_key' => Base64Binary::class,
            'vault_private_key' => Base64Binary::class,
            'vault_kdf_salt' => Base64Binary::class,
            'vault_kdf_nonce' => Base64Binary::class,
            'vault_recovery_key' => Base64Binary::class,
            'vault_recovery_salt' => Base64Binary::class,
            'vault_recovery_nonce' => Base64Binary::class,
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_email_enabled_at' => 'datetime',
            'two_factor_recovery_codes' => 'encrypted:array',
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (User $user) {
            $user->uuid ??= (string) Str::uuid();
        });

        static::deleting(function ($user) {
            $user->deleteAllMedia();
            // tokens are a morph relation, so no foreign key removes them
            $user->tokens()->delete();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // ------------------------------------------------------------------------------
    // RELATIONS
    // ------------------------------------------------------------------------------

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)->withPivot('position', 'archived', 'permissions')->withTimestamps();
    }

    // ------------------------------------------------------------------------------
    // DIRECTORY
    // ------------------------------------------------------------------------------

    /**
     * The people this user can find (profiles, share pickers), the user included:
     * everyone who shares a project with them; team members also see the whole
     * team; admin.users sees everyone. A client never gets the full directory.
     *
     * @return Collection<int, User>
     */
    public function visiblePeople(): Collection
    {
        $people = self::query()->whereNotNull('accepted_at')->with('roles')->orderBy('name')->get();

        if ($this->allows(Permission::AdminUsers)) {
            return $people;
        }

        $coworkers = DB::table('project_user')
            ->whereIn('project_id', $this->projects()->pluck('projects.id'))
            ->pluck('user_id')
            ->all();
        $team = ! $this->isClient();

        return $people
            ->filter(fn (User $person) => $person->id === $this->id
                || in_array($person->id, $coworkers, false)
                || ($team && $person->roles->isNotEmpty() && ! $person->isClient()))
            ->values();
    }

    public function canSee(User $person): bool
    {
        return $this->visiblePeople()->contains('id', $person->id);
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function manualTimeEntries(): HasMany
    {
        return $this->hasMany(ManualTimeEntry::class);
    }

    public function calendarEvents(): HasMany
    {
        return $this->hasMany(CalendarEvent::class);
    }

    public function googleCalendarConnection(): HasOne
    {
        return $this->hasOne(GoogleCalendarConnection::class);
    }

    public function vaults(): BelongsToMany
    {
        return $this->belongsToMany(Vault::class, 'vault_user')
            ->withPivot(['wrapped_dek', 'role'])
            ->withTimestamps();
    }

    // ------------------------------------------------------------------------------
    // METHODS (vault)
    // ------------------------------------------------------------------------------

    // a user has set up their vault identity once they have a public key.
    public function hasVaultKeys(): bool
    {
        return ! is_null($this->vault_public_key);
    }

    // ------------------------------------------------------------------------------
    // METHODS (two-factor)
    // ------------------------------------------------------------------------------

    /**
     * The second factors the person turned on. The login stops at the challenge
     * when the list is not empty (App\Services\TwoFactor).
     *
     * @return list<string> of totp, email, passkey
     */
    public function twoFactorMethods(): array
    {
        return array_values(array_filter([
            $this->two_factor_confirmed_at ? 'totp' : null,
            $this->two_factor_email_enabled_at ? 'email' : null,
            $this->hasPasskeysEnabled() ? 'passkey' : null,
        ]));
    }

    public function hasTwoFactor(): bool
    {
        return $this->twoFactorMethods() !== [];
    }

    // ------------------------------------------------------------------------------
    // ATTRIBUTES
    // ------------------------------------------------------------------------------

    // column stores the raw path; expose the resolved URL on read via the media disk.
    protected function avatar(): Attribute
    {
        return Attribute::make(get: fn ($value) => mediaUrl($value));
    }

    protected function banner(): Attribute
    {
        return Attribute::make(get: fn ($value) => mediaUrl($value));
    }

    // ------------------------------------------------------------------------------
    // METHODS
    // ------------------------------------------------------------------------------

    public function mediaDir(): string
    {
        return "users/{$this->id}";
    }

    public function mediaSizes(): array
    {
        return [
            'avatar' => ['cover', 512, 512],
            'banner' => ['cover', 1500, 500],
        ];
    }

    public function setAvatar(UploadedFile $file): void
    {
        $this->replaceMedia('avatar', $file);
    }

    // download a remote avatar (e.g. google profile picture) onto the media disk,
    // through the same optimizer as an upload. failures are swallowed: a missing
    // avatar must never block sign-in.
    public function setAvatarFromUrl(string $url): void
    {
        $source = tempnam(sys_get_temp_dir(), 'avatar');

        try {
            $response = Http::timeout(10)->get($url);

            if (! $response->successful()) {
                return;
            }

            file_put_contents($source, $response->body());
            $path = $this->storeMedia($this->optimizeMedia('avatar', $source));

            $this->deleteAvatar();
            $this->avatar = $path;
        } catch (\Throwable $e) {
            // ignore, avatar is non-critical
        } finally {
            @unlink($source);
        }
    }

    public function deleteAvatar(): void
    {
        $this->deleteMedia('avatar');
    }

    public function isAccepted(): bool
    {
        return ! is_null($this->accepted_at);
    }

    // checked on every api and mcp request, so a token stops the moment its
    // owner loses api.use or becomes a client
    public function canUseApi(): bool
    {
        return $this->allows(Permission::ApiUse);
    }

    // the password broker calls this. queued, so the forgot password form answers
    // as fast for a known email as for an unknown one.
    public function sendPasswordResetNotification($token): void
    {
        Mail::to($this->email)->queue(new PasswordResetEmail($this, $token));
    }
}
