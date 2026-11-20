<?php

use App\Services\VaultCrypto;

beforeEach(function () {
    $this->crypto = new VaultCrypto;
});

test('item content round-trips through a vault DEK', function () {
    $dek = $this->crypto->generateDek();

    $enc = $this->crypto->encryptContent('super-secret-token', $dek);
    $plain = $this->crypto->decryptContent($enc['ciphertext'], $enc['nonce'], $dek);

    expect($plain)->toBe('super-secret-token');
    expect($enc['ciphertext'])->not->toContain('super-secret-token');
});

test('a user can unlock their private key with the right passkey', function () {
    $identity = $this->crypto->createIdentity('correct horse');

    $privateKey = $this->crypto->unlockPrivateKey(
        'correct horse',
        $identity['private_key'],
        $identity['kdf_salt'],
        $identity['kdf_nonce'],
    );

    expect(strlen($privateKey))->toBe(SODIUM_CRYPTO_BOX_SECRETKEYBYTES);
});

test('a wrong passkey is rejected', function () {
    $identity = $this->crypto->createIdentity('correct horse');

    $this->crypto->unlockPrivateKey(
        'wrong horse',
        $identity['private_key'],
        $identity['kdf_salt'],
        $identity['kdf_nonce'],
    );
})->throws(RuntimeException::class);

test('an owner shares a vault DEK and a second user decrypts it with their own passkey', function () {
    // owner creates a vault DEK and encrypts a secret with it
    $dek = $this->crypto->generateDek();
    $enc = $this->crypto->encryptContent('shared-api-key', $dek);

    // a second, independent user with a different passkey
    $member = $this->crypto->createIdentity('member-pass');

    // owner seals the DEK to the member's public key
    $wrapped = $this->crypto->wrapDekForPublicKey($dek, $member['public_key']);

    // member unlocks their own private key and unwraps the DEK
    $memberPrivate = $this->crypto->unlockPrivateKey(
        'member-pass',
        $member['private_key'],
        $member['kdf_salt'],
        $member['kdf_nonce'],
    );
    $memberDek = $this->crypto->unwrapDek($wrapped, $member['public_key'], $memberPrivate);

    expect($this->crypto->decryptContent($enc['ciphertext'], $enc['nonce'], $memberDek))
        ->toBe('shared-api-key');
});

test('the recovery code unlocks the private key and a new passkey can be set', function () {
    $identity = $this->crypto->createIdentity('forgotten-pass');

    // recover the private key with the one-time code
    $privateKey = $this->crypto->unlockWithRecovery(
        $identity['recovery_code'],
        $identity['recovery_key'],
        $identity['recovery_salt'],
        $identity['recovery_nonce'],
    );

    // re-wrap under a fresh passkey, keeping the same keypair
    $rewrapped = $this->crypto->rewrapPrivateKey($privateKey, 'brand-new-pass');

    $unlocked = $this->crypto->unlockPrivateKey(
        'brand-new-pass',
        $rewrapped['private_key'],
        $rewrapped['kdf_salt'],
        $rewrapped['kdf_nonce'],
    );

    expect($unlocked)->toBe($privateKey);
});

test('a previously sealed DEK still opens after the passkey is changed', function () {
    $identity = $this->crypto->createIdentity('old-pass');
    $dek = $this->crypto->generateDek();
    $wrapped = $this->crypto->wrapDekForPublicKey($dek, $identity['public_key']);

    // simulate a passkey change via recovery (keypair preserved)
    $privateKey = $this->crypto->unlockWithRecovery(
        $identity['recovery_code'],
        $identity['recovery_key'],
        $identity['recovery_salt'],
        $identity['recovery_nonce'],
    );
    $rewrapped = $this->crypto->rewrapPrivateKey($privateKey, 'new-pass');

    $newPrivate = $this->crypto->unlockPrivateKey(
        'new-pass',
        $rewrapped['private_key'],
        $rewrapped['kdf_salt'],
        $rewrapped['kdf_nonce'],
    );

    expect($this->crypto->unwrapDek($wrapped, $identity['public_key'], $newPrivate))->toBe($dek);
});

test('tampered ciphertext fails to decrypt', function () {
    $dek = $this->crypto->generateDek();
    $enc = $this->crypto->encryptContent('secret', $dek);

    $tampered = $enc['ciphertext'];
    $tampered[0] = $tampered[0] === 'a' ? 'b' : 'a';

    $this->crypto->decryptContent($tampered, $enc['nonce'], $dek);
})->throws(RuntimeException::class);
