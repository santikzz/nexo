<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One table for every per-person share: documents, folders and prompts. Moves the
 * rows of document_user (read / write / none) and prompt_members (always read)
 * into it, then drops the two old pivots. down() restores them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shares', function (Blueprint $table) {
            $table->id();
            $table->morphs('shareable');                // document | folder | prompt (morph map aliases)
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('permission')->default('read'); // read | write | none (project documents only)
            $table->timestamps();

            $table->unique(['shareable_type', 'shareable_id', 'user_id']);
            $table->index(['user_id', 'shareable_type']);
        });

        DB::table('document_user')->orderBy('id')->chunk(500, function ($rows) {
            DB::table('shares')->insert($rows->map(fn ($row) => [
                'shareable_type' => 'document',
                'shareable_id' => $row->document_id,
                'user_id' => $row->user_id,
                'permission' => $row->permission,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ])->all());
        });

        DB::table('prompt_members')->orderBy('id')->chunk(500, function ($rows) {
            DB::table('shares')->insert($rows->map(fn ($row) => [
                'shareable_type' => 'prompt',
                'shareable_id' => $row->prompt_id,
                'user_id' => $row->user_id,
                'permission' => 'read',
                'created_at' => $row->created_at,
                'updated_at' => $row->created_at,
            ])->all());
        });

        Schema::drop('document_user');
        Schema::drop('prompt_members');
    }

    public function down(): void
    {
        Schema::create('document_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('permission')->default('read');
            $table->timestamps();

            $table->unique(['document_id', 'user_id']);
        });

        Schema::create('prompt_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prompt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['prompt_id', 'user_id']);
        });

        DB::table('shares')->where('shareable_type', 'document')->orderBy('id')->chunk(500, function ($rows) {
            DB::table('document_user')->insert($rows->map(fn ($row) => [
                'document_id' => $row->shareable_id,
                'user_id' => $row->user_id,
                'permission' => $row->permission,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ])->all());
        });

        DB::table('shares')->where('shareable_type', 'prompt')->orderBy('id')->chunk(500, function ($rows) {
            DB::table('prompt_members')->insert($rows->map(fn ($row) => [
                'prompt_id' => $row->shareable_id,
                'user_id' => $row->user_id,
                'created_at' => $row->created_at,
            ])->all());
        });

        // folder shares have no old home; they are dropped with the table
        Schema::drop('shares');
    }
};
