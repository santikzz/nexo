<?php

use App\Enums\GoalStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goals', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('platform')->nullable();
            $table->string('metric');
            $table->string('custom_metric')->nullable();
            $table->string('unit');
            $table->decimal('initial_value', 16, 2);
            $table->decimal('target_value', 16, 2);
            $table->decimal('current_value', 16, 2);
            $table->date('starts_at');
            $table->date('due_at');
            $table->string('status')->default(GoalStatus::Draft->value);
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'status']);
            $table->index(['project_id', 'due_at']);
            $table->index('assigned_to');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goals');
    }
};
