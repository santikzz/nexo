<?php

namespace App\Http\Controllers;

use App\Services\VaultCrypto;
use App\Services\VaultSession;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Recovery flow for a forgotten passkey. The user enters their one-time recovery
 * code, which unwraps the same private key; we then re-wrap that key under a new
 * passkey (the keypair is preserved, so every shared vault keeps working) and
 * unlock the session.
 */
class VaultRecoveryController extends Controller
{
    public function __construct(
        private VaultCrypto $crypto,
        private VaultSession $session,
    ) {}

    public function show(Request $request)
    {
        if (! $request->user()->hasVaultKeys()) {
            return redirect()->route('vault.setup');
        }

        return Inertia::render('dashboard/vault/recover');
    }

    public function recover(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'recovery_code' => ['required', 'string'],
            'passkey' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        try {
            $privateKey = $this->crypto->unlockWithRecovery(
                strtoupper(trim($validated['recovery_code'])),
                $user->vault_recovery_key,
                $user->vault_recovery_salt,
                $user->vault_recovery_nonce,
            );
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'recovery_code' => 'vault:wrong_recovery_code',
            ]);
        }

        $rewrapped = $this->crypto->rewrapPrivateKey($privateKey, $validated['passkey']);

        $user->forceFill([
            'vault_private_key' => $rewrapped['private_key'],
            'vault_kdf_salt' => $rewrapped['kdf_salt'],
            'vault_kdf_nonce' => $rewrapped['kdf_nonce'],
        ])->save();

        $this->session->unlock($privateKey);

        return redirect()->route('vault.index')->with('success', 'vault:passkey_reset');
    }
}
