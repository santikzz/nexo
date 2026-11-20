<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Postgres does not auto-index foreign-key columns, so the hot filters on
 * tasks/issues (project_id + status + assignment) were running sequential scans.
 * These composite indexes match the dashboard, sidebar count, and per-project
 * list query shapes; leftmost-prefix covers the single-column project_id lookups
 * too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            // dashboard pending tasks: project_id IN (..) AND assigned_to = ? AND is_archived = ? AND status != ?
            $table->index(['project_id', 'assigned_to', 'is_archived', 'status'], 'tasks_project_assignee_status_idx');
            // sidebar/project withCount: project_id + status
            $table->index(['project_id', 'status'], 'tasks_project_status_idx');
        });

        Schema::table('issues', function (Blueprint $table) {
            // nav counts, global issues, open-issue lists: project_id + status
            $table->index(['project_id', 'status'], 'issues_project_status_idx');
            $table->index('assigned_to', 'issues_assigned_to_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex('tasks_project_assignee_status_idx');
            $table->dropIndex('tasks_project_status_idx');
        });

        Schema::table('issues', function (Blueprint $table) {
            $table->dropIndex('issues_project_status_idx');
            $table->dropIndex('issues_assigned_to_idx');
        });
    }
};
