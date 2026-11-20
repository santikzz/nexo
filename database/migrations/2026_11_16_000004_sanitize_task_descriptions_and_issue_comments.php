<?php

use App\Support\RichText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The audit of 2026-11-05 found two write paths that stored raw HTML: task
 * descriptions and the reason of a rejected issue resolution. Both now go
 * through RichText::sanitize(). This cleans what they stored before. It uses
 * the query builder, so no model event (task notifications) fires.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->sanitize('tasks', 'description');
        $this->sanitize('issue_comments', 'body');
    }

    // the removed markup was unsafe, so there is nothing to restore
    public function down(): void {}

    private function sanitize(string $table, string $column): void
    {
        DB::table($table)
            ->whereNotNull($column)
            ->select(['id', $column])
            ->chunkById(200, function ($rows) use ($table, $column) {
                foreach ($rows as $row) {
                    $clean = RichText::sanitize($row->{$column});

                    if ($clean !== $row->{$column}) {
                        DB::table($table)->where('id', $row->id)->update([$column => $clean]);
                    }
                }
            });
    }
};
