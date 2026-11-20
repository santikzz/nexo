<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->timestamp('planned_starts_at')->nullable()->after('estimated_hours');
            $table->timestamp('planned_ends_at')->nullable()->after('planned_starts_at');
            $table->boolean('is_all_day')->default(false)->after('planned_ends_at');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn(['planned_starts_at', 'planned_ends_at', 'is_all_day']);
        });
    }
};
