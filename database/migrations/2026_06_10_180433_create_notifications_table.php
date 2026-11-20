<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            // jsonb on postgres (the production driver); fall back to json elsewhere (sqlite tests).
            if (Schema::getConnection()->getDriverName() === 'pgsql') {
                $table->jsonb('data');
            } else {
                $table->json('data');
            }
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            // fast unread lookups per notifiable
            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
