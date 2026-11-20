<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_reminder_dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('calendar_event_id')->constrained()->cascadeOnDelete();
            $table->dateTime('occurrence_starts_at');
            $table->unsignedInteger('minutes_before');
            $table->dateTime('sent_at');
            $table->timestamps();

            $table->unique(
                ['calendar_event_id', 'occurrence_starts_at', 'minutes_before'],
                'calendar_reminder_dispatches_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_reminder_dispatches');
    }
};
