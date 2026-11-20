<?php

use App\Enums\TaskStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Board columns per project. Each column has a status (its kind), so a task's
 * status keeps meaning pending or done whatever the column is called. Every
 * existing project gets one column per status and every task joins the column
 * of its status.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_columns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // null shows the translated status label
            $table->string('name')->nullable();
            $table->string('status');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['project_id', 'position']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('column_id')->nullable()->after('status')->constrained('task_columns')->nullOnDelete();
            $table->index('column_id');
        });

        $now = now();

        foreach (DB::table('projects')->pluck('id') as $projectId) {
            DB::table('task_columns')->insert(array_map(fn (string $status, int $position) => [
                'project_id' => $projectId,
                'name' => null,
                'status' => $status,
                'position' => $position,
                'created_at' => $now,
                'updated_at' => $now,
            ], TaskStatus::values(), array_keys(TaskStatus::values())));
        }

        DB::statement('update tasks set column_id = (
            select task_columns.id from task_columns
            where task_columns.project_id = tasks.project_id and task_columns.status = tasks.status
        )');
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('column_id');
        });

        Schema::dropIfExists('task_columns');
    }
};
