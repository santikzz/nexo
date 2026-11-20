<?php

namespace App\Models;

use App\Enums\Permission;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A single-use registration link that an admin made. The account it creates
 * skips the approval and gets the role of the link. Only the sha256 of the
 * token is stored: the plain token exists only in the link.
 */
class UserInvitation extends Model
{
    public const DAYS = 7;

    protected $fillable = ['token', 'role_id', 'invited_by', 'expires_at'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /** @return array{0: self, 1: string} the invitation and its plain token */
    public static function issue(User $inviter, Role $role): array
    {
        $token = Str::random(48);

        $invitation = self::create([
            'token' => hash('sha256', $token),
            'role_id' => $role->id,
            'invited_by' => $inviter->id,
            'expires_at' => now()->addDays(self::DAYS),
        ]);

        return [$invitation, $token];
    }

    // an unused, unexpired link whose inviter can still hand out the role today.
    // a role edited to hold more than the inviter holds closes the link.
    public static function findOpen(string $token): ?self
    {
        $invitation = self::query()
            ->with(['role', 'inviter'])
            ->where('token', hash('sha256', $token))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        $inviter = $invitation?->inviter;

        if (! $inviter || ! $inviter->isAccepted()) {
            return null;
        }

        if (! $inviter->allows(Permission::AdminUsers) || ! $inviter->canGrantRole($invitation->role)) {
            return null;
        }

        return $invitation;
    }

    // marks the link used. false when a parallel sign-up took it first.
    public function claim(): bool
    {
        return self::query()->whereKey($this->id)->whereNull('used_at')->update(['used_at' => now()]) === 1;
    }
}
