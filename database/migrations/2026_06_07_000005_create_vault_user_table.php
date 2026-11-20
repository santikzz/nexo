<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// vault membership pivot. each member row carries the vault's DEK sealed to that
// member's public key (sodium sealed box), so the member can unwrap it with their
// own private key - no shared password. role is owner|member.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vault_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vault_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('wrapped_dek');
            $table->string('role')->default('member');
            $table->timestamps();

            $table->unique(['vault_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vault_user');
    }
};
