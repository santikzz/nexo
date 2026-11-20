<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// a secret inside a vault. content is encrypted with the vault DEK (secretbox)
// and stored as ciphertext + nonce; name/type stay in plaintext for listing.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vault_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('vault_id')->constrained()->cascadeOnDelete();
            $table->string('type')->default('password');
            $table->string('name');
            $table->text('encrypted_content');
            $table->text('content_nonce');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vault_items');
    }
};
