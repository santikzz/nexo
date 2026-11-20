<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// per-user keypair for the vault envelope-encryption scheme. the private key is
// stored wrapped twice: once under a KEK derived from the user's passkey, once
// under a KEK derived from a one-time recovery code. the public key is plaintext
// and used to wrap each shared vault's DEK (sealed box) without the member's
// passkey. all columns are nullable: a user has no keys until they set a passkey.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // base64 text (see App\Casts\Base64Binary) so the raw crypto bytes stay
            // portable across sqlite and postgres.
            $table->text('vault_public_key')->nullable();

            $table->text('vault_private_key')->nullable();
            $table->text('vault_kdf_salt')->nullable();
            $table->text('vault_kdf_nonce')->nullable();

            $table->text('vault_recovery_key')->nullable();
            $table->text('vault_recovery_salt')->nullable();
            $table->text('vault_recovery_nonce')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'vault_public_key',
                'vault_private_key',
                'vault_kdf_salt',
                'vault_kdf_nonce',
                'vault_recovery_key',
                'vault_recovery_salt',
                'vault_recovery_nonce',
            ]);
        });
    }
};
