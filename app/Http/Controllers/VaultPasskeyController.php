<?php

namespace App\Http\Controllers;

use App\Services\VaultCrypto;
use App\Services\VaultSession;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Manages the user's vault identity and the unlocked session window.
 *
 *  - setup/store: first-time passkey creation. Generates the keypair and returns
 *    the one-time recovery code, shown to the user exactly once.
 *  - unlock/open: verify the passkey by unwrapping the private key, then stash it
 *    in the session for the unlocked window.
 *  - lock: clear the unlocked private key.
 */
class VaultPasskeyController extends Controller
{
    public function __construct(
        private VaultCrypto $crypto,
        private VaultSession $session,
    ) {}

    // first-time setup screen; if keys already exist, send them to unlock instead.
    public function setup(Request $request)
    {
        if ($request->user()->hasVaultKeys()) {
            return redirect()->route('vault.index');
        }

        return Inertia::render('dashboard/vault/setup');
    }

    public function store(Request $request)
    {
        $user = $request->user();

        if ($user->hasVaultKeys()) {
            return redirect()->route('vault.index');
        }

        $validated = $request->validate([
            'passkey' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $identity = $this->crypto->createIdentity($validated['passkey']);

        $user->forceFill([
            'vault_public_key' => $identity['public_key'],
            'vault_private_key' => $identity['private_key'],
            'vault_kdf_salt' => $identity['kdf_salt'],
            'vault_kdf_nonce' => $identity['kdf_nonce'],
            'vault_recovery_key' => $identity['recovery_key'],
            'vault_recovery_salt' => $identity['recovery_salt'],
            'vault_recovery_nonce' => $identity['recovery_nonce'],
        ])->save();

        // unlock immediately so the user lands straight in their (empty) vault list.
        $privateKey = $this->crypto->unlockPrivateKey(
            $validated['passkey'],
            $identity['private_key'],
            $identity['kdf_salt'],
            $identity['kdf_nonce'],
        );
        $this->session->unlock($privateKey);

        // recovery code is shown once on the next screen, then forgotten by the server.
        return Inertia::render('dashboard/vault/recovery-code', [
            'recoveryCode' => $identity['recovery_code'],
        ]);
    }

    public function unlock(Request $request)
    {
        if (! $request->user()->hasVaultKeys()) {
            return redirect()->route('vault.setup');
        }

        return Inertia::render('dashboard/vault/unlock');
    }

    public function open(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'passkey' => ['required', 'string'],
        ]);

        try {
            $privateKey = $this->crypto->unlockPrivateKey(
                $validated['passkey'],
                $user->vault_private_key,
                $user->vault_kdf_salt,
                $user->vault_kdf_nonce,
            );
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'passkey' => 'vault:wrong_passkey',
            ]);
        }

        $this->session->unlock($privateKey);

        return redirect()->route('vault.index');
    }

    public function lock(Request $request)
    {
        $this->session->lock();
        // a back button must not show the decrypted secrets again
        Inertia::clearHistory();

        return redirect()->route('vault.unlock');
    }
}
