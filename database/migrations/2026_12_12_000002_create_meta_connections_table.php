<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meta_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('meta_user_id')->unique();
            $table->string('name')->nullable();
            $table->text('access_token');
            $table->dateTime('token_expires_at')->nullable();
            $table->string('status')->default('active');
            $table->dateTime('connected_at')->nullable();
            $table->timestamps();
        });

        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meta_connection_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider');
            $table->string('external_id');
            $table->string('page_id')->nullable();
            $table->string('name')->nullable();
            $table->string('username')->nullable();
            $table->text('picture_url')->nullable();
            $table->text('access_token')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
        Schema::dropIfExists('meta_connections');
    }
};
