<?php

namespace App\Console\Commands;

use App\Enums\DocumentType;
use App\Jobs\ExtractDocumentText;
use App\Models\Document;
use App\Support\BlockNoteText;
use Illuminate\Console\Command;

/**
 * One-off backfill of documents.search_text for rows created before content
 * search existed. Rich documents are extracted inline; file documents get the
 * file name immediately and a queued extraction job for the file contents.
 * Run once post-deploy, then `php artisan scout:import "App\Models\Document"`.
 */
class BackfillDocumentSearchText extends Command
{
    protected $signature = 'documents:backfill-search-text {--chunk=100}';

    protected $description = 'Fill documents.search_text from rich content and uploaded files';

    public function handle(): int
    {
        $count = 0;

        Document::withTrashed()
            ->whereNull('search_text')
            ->chunkById((int) $this->option('chunk'), function ($documents) use (&$count) {
                foreach ($documents as $document) {
                    if ($document->type === DocumentType::Rich) {
                        $document->search_text = BlockNoteText::extract($document->content ?? []);
                    } else {
                        $document->search_text = $document->file_name;
                    }

                    $document->timestamps = false;
                    $document->saveQuietly();

                    if ($document->type === DocumentType::File && ! $document->trashed()) {
                        ExtractDocumentText::dispatch($document);
                    }

                    $count++;
                }
            });

        $this->info("Backfilled {$count} documents.");

        return self::SUCCESS;
    }
}
