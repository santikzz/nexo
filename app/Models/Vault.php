<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Vault extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'owner_id',
        'name',
        'description',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Vault $vault) {
            $vault->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // ------------------------------------------------------------------------------
    // RELATIONS
    // ------------------------------------------------------------------------------

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    // members carry the vault DEK sealed to their own public key, plus a role.
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'vault_user')
            ->withPivot(['wrapped_dek', 'role'])
            ->withTimestamps();
    }

    public function items(): HasMany
    {
        return $this->hasMany(VaultItem::class);
    }

    // ------------------------------------------------------------------------------
    // SCOPES
    // ------------------------------------------------------------------------------

    // vaults are private: a user only sees vaults they are a member of. there is no
    // admin override - admins cannot read other people's secrets.
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        return $query->whereHas('members', fn (Builder $q) => $q->whereKey($user->id));
    }

    // ------------------------------------------------------------------------------
    // METHODS
    // ------------------------------------------------------------------------------

    public function isOwner(User $user): bool
    {
        return $this->owner_id === $user->id;
    }

    public function hasMember(User $user): bool
    {
        return $this->members()->whereKey($user->id)->exists();
    }

    // the DEK sealed to a given member, or null if they are not a member. the pivot
    // stores it base64-encoded (raw bytes are not portable across db drivers).
    public function wrappedDekFor(User $user): ?string
    {
        $wrapped = $this->members()->whereKey($user->id)->first()?->pivot->wrapped_dek;

        return $wrapped === null ? null : base64_decode($wrapped);
    }
}
