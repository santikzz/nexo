<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // a post composed in nexo, published to one or more social accounts
        Schema::create('social_publications', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type');
            $table->text('caption')->nullable();
            $table->jsonb('media');
            $table->dateTime('scheduled_at')->nullable();
            $table->boolean('requires_approval')->default(false);
            $table->string('status');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
            $table->index(['project_id', 'scheduled_at']);
        });

        // one row per account the publication goes to, with its own outcome
        Schema::create('social_publication_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('social_publication_id')->constrained()->cascadeOnDelete();
            $table->foreignId('social_account_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('pending');
            $table->string('external_id')->nullable();
            $table->text('permalink')->nullable();
            $table->text('error')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->timestamps();

            $table->unique(['social_publication_id', 'social_account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_publication_targets');
        Schema::dropIfExists('social_publications');
    }
};
