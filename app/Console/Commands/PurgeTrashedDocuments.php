<?php

namespace App\Console\Commands;

use App\Jobs\PurgeTrashedDocuments as PurgeTrashedDocumentsJob;
use Illuminate\Console\Command;

/**
 * Manual trigger for the trash purge job. The scheduler dispatches the job
 * directly (routes/console.php); this command exists for ad-hoc runs.
 */
class PurgeTrashedDocuments extends Command
{
    protected $signature = 'documents:purge-trash {--days=7}';

    protected $description = 'Permanently delete documents and folders trashed beyond the retention window';

    public function handle(): int
    {
        PurgeTrashedDocumentsJob::dispatchSync((int) $this->option('days'));

        $this->info('Trash purge complete.');

        return self::SUCCESS;
    }
}
