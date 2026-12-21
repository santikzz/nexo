<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The marketing brief of a project: who the brand is, who it talks to and what
 * a conversion means. One row per project, created on the first save. Agents
 * read it to tailor their analysis to each client.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brand_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('industry')->nullable();
            $table->string('location')->nullable();
            $table->text('objective')->nullable();
            $table->text('audience')->nullable();
            $table->string('tone')->nullable();
            $table->text('differentiator')->nullable();
            $table->string('primary_conversion')->nullable();
            $table->text('competitors')->nullable();
            $table->string('posting_frequency')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_profiles');
    }
};
