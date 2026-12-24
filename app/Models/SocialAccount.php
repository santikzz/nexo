<?php

namespace App\Models;

use App\Jobs\Marketing\BackfillSocialAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A facebook page or instagram professional account reached through a Meta
 * connection, or a linkedin profile connected straight to a project. Assigned to
 * at most one project. access_token is the page token (instagram accounts use the
 * token of their linked page) or the linkedin member token, which expires.
 * Linkedin accounts keep the author urn in external_id.
 */
class SocialAccount extends Model
{
    public const PROVIDER_FACEBOOK = 'facebook';

    public const PROVIDER_INSTAGRAM = 'instagram';

    public const PROVIDER_LINKEDIN = 'linkedin';

    protected $fillable = [
        'meta_connection_id',
        'project_id',
        'connected_by',
        'provider',
        'external_id',
        'page_id',
        'name',
        'username',
        'picture_url',
        'access_token',
        'token_expires_at',
        'expiry_notified_at',
        'last_synced_at',
        'sync_error',
        'history_started_at',
        'history_synced_at',
    ];

    protected $hidden = ['access_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'expiry_notified_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'history_started_at' => 'datetime',
            'history_synced_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(MetaConnection::class, 'meta_connection_id');
    }

    // who connected a linkedin profile (meta accounts come from an agency-wide connection)
    public function connector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(SocialAccountSnapshot::class);
    }

    public function latestSnapshot(): HasOne
    {
        return $this->hasOne(SocialAccountSnapshot::class)->latestOfMany('date');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(SocialPost::class);
    }

    // read through meta: only these have metrics and history to sync
    public function isMeta(): bool
    {
        return $this->provider !== self::PROVIDER_LINKEDIN;
    }

    // reachable means the grant behind it is still live
    public function isLinked(): bool
    {
        if ($this->access_token === null) {
            return false;
        }

        return $this->isMeta()
            ? $this->meta_connection_id !== null
            : $this->token_expires_at === null || $this->token_expires_at->isFuture();
    }

    public function present(): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'name' => $this->name,
            'username' => $this->username,
            'picture_url' => $this->picture_url,
            'linked' => $this->isLinked(),
            'token_expires_at' => $this->token_expires_at?->toIso8601String(),
            'followers' => $this->latestSnapshot?->metrics['followers_count'] ?? null,
            'last_synced_at' => $this->last_synced_at?->toIso8601String(),
            'sync_error' => $this->sync_error,
            // the two-year backfill is queued and not finished yet
            'history_pending' => $this->history_started_at !== null && $this->history_synced_at === null,
        ];
    }

    // queues the two-year history once per account; true when it was queued now
    public function startHistory(): bool
    {
        if (! $this->isMeta() || $this->history_started_at !== null || ! $this->isLinked() || $this->project_id === null) {
            return false;
        }

        $this->update(['history_started_at' => now()]);
        BackfillSocialAccount::dispatch($this->id);

        return true;
    }
}
