<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // one row per account and day; metrics as jsonb because meta renames them often
        Schema::create('social_account_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('social_account_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->jsonb('metrics');
            $table->timestamps();

            $table->unique(['social_account_id', 'date']);
        });

        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('social_account_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->string('type')->nullable();
            $table->text('caption')->nullable();
            $table->text('permalink')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->jsonb('metrics')->nullable();
            $table->dateTime('metrics_updated_at')->nullable();
            $table->timestamps();

            $table->unique(['social_account_id', 'external_id']);
            $table->index(['social_account_id', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_posts');
        Schema::dropIfExists('social_account_snapshots');
    }
};
