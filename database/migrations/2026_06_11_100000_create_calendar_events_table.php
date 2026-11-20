<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('is_all_day')->default(false);
            $table->string('timezone')->default('UTC');
            $table->string('color')->nullable();
            $table->string('rrule')->nullable();
            $table->json('exdates')->nullable();
            $table->json('reminders')->nullable();
            $table->string('google_event_id')->nullable()->index();
            $table->string('google_etag')->nullable();
            $table->dateTime('google_updated_at')->nullable();
            $table->dateTime('synced_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_events');
    }
};
