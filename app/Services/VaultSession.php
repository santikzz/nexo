<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * Holds an unlocked vault private key in the user's session for the duration of an
 * unlocked window, with idle auto-lock. The private key only lives in the encrypted
 * session, never in the database in unwrapped form, and is cleared on lock/logout.
 */
class VaultSession
{
    private const KEY = 'vault.private_key';

    private const LAST_ACTIVE = 'vault.last_active';

    // auto-lock after this many seconds of inactivity.
    public const IDLE_TIMEOUT = 900;

    public function __construct(private Session $session) {}

    public function unlock(string $privateKey): void
    {
        $this->session->put(self::KEY, base64_encode($privateKey));
        $this->touch();
    }

    public function lock(): void
    {
        $this->session->forget([self::KEY, self::LAST_ACTIVE]);
    }

    public function isUnlocked(): bool
    {
        if (! $this->session->has(self::KEY)) {
            return false;
        }

        $last = $this->session->get(self::LAST_ACTIVE, 0);

        if (time() - $last > self::IDLE_TIMEOUT) {
            $this->lock();

            return false;
        }

        return true;
    }

    // the unlocked private key, or null if locked / timed out.
    public function privateKey(): ?string
    {
        if (! $this->isUnlocked()) {
            return null;
        }

        $this->touch();

        return base64_decode($this->session->get(self::KEY));
    }

    private function touch(): void
    {
        $this->session->put(self::LAST_ACTIVE, time());
    }
}
