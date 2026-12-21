<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_templates', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('title');
            $table->text('description')->nullable();
            $table->json('sections');
            $table->text('success_message')->nullable();
            $table->timestamps();
        });

        // one form sent to one client: a copy of the template plus the answers
        Schema::create('client_forms', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('token', 64)->unique();
            $table->foreignId('form_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('client_name');
            $table->string('title');
            $table->text('description')->nullable();
            $table->json('sections');
            $table->text('success_message')->nullable();
            $table->json('answers')->nullable();
            $table->boolean('is_open')->default(true);
            $table->dateTime('started_at')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_forms');
        Schema::dropIfExists('form_templates');
    }
};
