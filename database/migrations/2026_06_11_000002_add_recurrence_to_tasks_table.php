<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->boolean('is_recurring')->default(false)->after('is_archived');
            $table->string('recurrence_mode')->nullable()->after('is_recurring');
            $table->unsignedInteger('recurrence_interval')->nullable()->after('recurrence_mode');
            $table->string('recurrence_unit')->nullable()->after('recurrence_interval');
            $table->unsignedTinyInteger('recurrence_day_of_month')->nullable()->after('recurrence_unit');
            $table->unsignedInteger('recurrence_limit')->nullable()->after('recurrence_day_of_month');
            $table->unsignedInteger('recurrence_count')->default(0)->after('recurrence_limit');
            $table->timestamp('recurrence_next_at')->nullable()->index()->after('recurrence_count');
            $table->foreignId('recurring_parent_id')->nullable()->after('recurrence_next_at')
                ->constrained('tasks')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recurring_parent_id');
            $table->dropColumn([
                'is_recurring',
                'recurrence_mode',
                'recurrence_interval',
                'recurrence_unit',
                'recurrence_day_of_month',
                'recurrence_limit',
                'recurrence_count',
                'recurrence_next_at',
            ]);
        });
    }
};
