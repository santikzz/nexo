<?php

namespace App\Jobs;

use App\Models\Document;
use App\Models\Folder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Permanently deletes documents and folders that have been in the trash for
 * more than the retention window. Documents go first so their media is purged
 * (forceDeleting event) before the folders they belonged to disappear.
 */
class PurgeTrashedDocuments implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 120;

    public function __construct(public int $days = 7) {}

    public function handle(): void
    {
        $cutoff = now()->subDays($this->days);

        $documents = Document::onlyTrashed()->where('deleted_at', '<', $cutoff)->get();

        foreach ($documents as $document) {
            $document->forceDelete();
        }

        $folders = Folder::onlyTrashed()->where('deleted_at', '<', $cutoff)->get();

        foreach ($folders as $folder) {
            $folder->forceDelete();
        }
    }
}
