<?php

namespace App\Services;

use RuntimeException;
use SensitiveParameter;

/**
 * Envelope encryption for the vault feature, built on libsodium.
 *
 * Layers:
 *  - Each user has an X25519 keypair. The private key is wrapped (secretbox) under
 *    a KEK derived from the user's passkey via Argon2id, and again under a KEK
 *    derived from a one-time recovery code. The public key is stored in the clear.
 *  - Each vault has a random 256-bit DEK. Item content is encrypted with the DEK
 *    (secretbox, fresh nonce per item).
 *  - The DEK is sealed to each member's public key (sealed box / crypto_box_seal),
 *    so any member can unwrap it with their own private key - no shared password,
 *    and sharing needs nothing from the new member except their public key.
 *
 * Nothing here persists; callers store the returned binary blobs and pass them
 * back. Passkeys, recovery codes, and plaintext never touch the database.
 */
class VaultCrypto
{
    // moderate Argon2id cost - interactive limits keep server-side unlock fast
    // while staying resistant to offline brute force if the DB leaks.
    private const OPSLIMIT = SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE;

    private const MEMLIMIT = SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE;

    /**
     * Build a brand new vault identity for a user from their chosen passkey.
     * Returns every column needed by add_vault_keys_to_users_table plus the
     * one-time recovery code (shown to the user once, never stored).
     *
     * @return array{public_key:string,private_key:string,kdf_salt:string,kdf_nonce:string,recovery_key:string,recovery_salt:string,recovery_nonce:string,recovery_code:string}
     */
    public function createIdentity(#[SensitiveParameter] string $passkey): array
    {
        $keypair = sodium_crypto_box_keypair();
        $publicKey = sodium_crypto_box_publickey($keypair);
        $privateKey = sodium_crypto_box_secretkey($keypair);

        $recoveryCode = $this->generateRecoveryCode();

        $passkeyWrap = $this->wrapSecret($privateKey, $passkey);
        $recoveryWrap = $this->wrapSecret($privateKey, $recoveryCode);

        sodium_memzero($privateKey);
        sodium_memzero($keypair);

        return [
            'public_key' => $publicKey,
            'private_key' => $passkeyWrap['ciphertext'],
            'kdf_salt' => $passkeyWrap['salt'],
            'kdf_nonce' => $passkeyWrap['nonce'],
            'recovery_key' => $recoveryWrap['ciphertext'],
            'recovery_salt' => $recoveryWrap['salt'],
            'recovery_nonce' => $recoveryWrap['nonce'],
            'recovery_code' => $recoveryCode,
        ];
    }

    /**
     * Unwrap a user's private key using their passkey. Throws on a wrong passkey
     * (secretbox authentication fails), which is how we verify the passkey without
     * ever storing its hash.
     */
    public function unlockPrivateKey(
        #[SensitiveParameter] string $passkey,
        string $wrappedKey,
        string $salt,
        string $nonce,
    ): string {
        return $this->unwrapSecret($wrappedKey, $passkey, $salt, $nonce);
    }

    /**
     * Unwrap a user's private key using their recovery code. Same as the passkey
     * path but against the recovery-wrapped copy.
     */
    public function unlockWithRecovery(
        #[SensitiveParameter] string $recoveryCode,
        string $wrappedKey,
        string $salt,
        string $nonce,
    ): string {
        return $this->unwrapSecret($wrappedKey, $recoveryCode, $salt, $nonce);
    }

    /**
     * Re-wrap an already-recovered private key under a new passkey. Used by the
     * recovery flow and by "change passkey": the keypair is preserved (so every
     * existing wrapped DEK keeps working), only the passkey wrapper changes.
     *
     * @return array{private_key:string,kdf_salt:string,kdf_nonce:string}
     */
    public function rewrapPrivateKey(string $privateKey, #[SensitiveParameter] string $newPasskey): array
    {
        $wrap = $this->wrapSecret($privateKey, $newPasskey);

        return [
            'private_key' => $wrap['ciphertext'],
            'kdf_salt' => $wrap['salt'],
            'kdf_nonce' => $wrap['nonce'],
        ];
    }

    /** Fresh random data-encryption key for a new vault. */
    public function generateDek(): string
    {
        return sodium_crypto_secretbox_keygen();
    }

    /** Seal a vault DEK to a member's public key. Only their private key opens it. */
    public function wrapDekForPublicKey(string $dek, string $publicKey): string
    {
        return sodium_crypto_box_seal($dek, $publicKey);
    }

    /** Recover a vault DEK from a sealed box using the member's keypair. */
    public function unwrapDek(string $wrappedDek, string $publicKey, string $privateKey): string
    {
        $keypair = sodium_crypto_box_keypair_from_secretkey_and_publickey($privateKey, $publicKey);
        $dek = sodium_crypto_box_seal_open($wrappedDek, $keypair);

        sodium_memzero($keypair);

        if ($dek === false) {
            throw new RuntimeException('Unable to unwrap vault key.');
        }

        return $dek;
    }

    /**
     * Encrypt item content with the vault DEK.
     *
     * @return array{ciphertext:string,nonce:string}
     */
    public function encryptContent(string $plaintext, string $dek): array
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return [
            'ciphertext' => sodium_crypto_secretbox($plaintext, $nonce, $dek),
            'nonce' => $nonce,
        ];
    }

    /** Decrypt item content with the vault DEK. Throws if the data was tampered. */
    public function decryptContent(string $ciphertext, string $nonce, string $dek): string
    {
        $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, $dek);

        if ($plaintext === false) {
            throw new RuntimeException('Unable to decrypt vault item.');
        }

        return $plaintext;
    }

    // ------------------------------------------------------------------------------

    /**
     * Derive a KEK from a secret + salt (Argon2id) and secretbox-wrap a payload
     * under it. Returns the ciphertext together with the salt and nonce needed to
     * reverse it.
     *
     * @return array{ciphertext:string,salt:string,nonce:string}
     */
    private function wrapSecret(string $payload, #[SensitiveParameter] string $secret): array
    {
        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $kek = $this->deriveKek($secret, $salt);

        $ciphertext = sodium_crypto_secretbox($payload, $nonce, $kek);
        sodium_memzero($kek);

        return ['ciphertext' => $ciphertext, 'salt' => $salt, 'nonce' => $nonce];
    }

    private function unwrapSecret(
        string $ciphertext,
        #[SensitiveParameter] string $secret,
        string $salt,
        string $nonce,
    ): string {
        $kek = $this->deriveKek($secret, $salt);
        $payload = sodium_crypto_secretbox_open($ciphertext, $nonce, $kek);
        sodium_memzero($kek);

        if ($payload === false) {
            throw new RuntimeException('Invalid passkey or recovery code.');
        }

        return $payload;
    }

    private function deriveKek(#[SensitiveParameter] string $secret, string $salt): string
    {
        return sodium_crypto_pwhash(
            SODIUM_CRYPTO_SECRETBOX_KEYBYTES,
            $secret,
            $salt,
            self::OPSLIMIT,
            self::MEMLIMIT,
        );
    }

    // 20 hex bytes formatted as five dash-separated groups, github recovery style.
    private function generateRecoveryCode(): string
    {
        return implode('-', str_split(strtoupper(bin2hex(random_bytes(10))), 4));
    }
}
