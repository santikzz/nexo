<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Immutable monthly history of worked time. One row per user per month, frozen
     * by the GenerateMonthlySnapshots job. User name/avatar and the per-task
     * breakdown are denormalized so the history survives later edits or deletions.
     */
    public function up(): void
    {
        Schema::create('timesheet_snapshots', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name');
            $table->string('user_avatar')->nullable();
            $table->date('period');                                  // first day of the month
            $table->decimal('estimated_hours', 10, 2)->default(0);
            $table->unsignedInteger('actual_minutes')->default(0);
            $table->decimal('price_per_hour', 10, 2)->nullable();    // frozen from the user
            $table->char('currency', 3)->nullable();
            $table->decimal('total_cost', 12, 2)->nullable();
            $table->jsonb('details')->nullable();                    // { projects: [], tasks: [] }
            $table->timestamps();

            $table->unique(['user_id', 'period']);
            $table->index('period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timesheet_snapshots');
    }
};
