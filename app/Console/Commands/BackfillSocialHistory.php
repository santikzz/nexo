<?php

namespace App\Console\Commands;

use App\Jobs\Marketing\BackfillSocialAccount;
use App\Models\SocialAccount;
use Illuminate\Console\Command;

/**
 * Queues the two-year metrics history for social accounts that belong to a
 * project. Accounts added from the marketing tab start it on their own; this is
 * for the ones added before the backfill existed, or to run it again (--force).
 */
class BackfillSocialHistory extends Command
{
    protected $signature = 'marketing:backfill-history {account? : social account id} {--force : run again for accounts that already have it} {--posts : only refresh every instagram post}';

    protected $description = 'Queue the Instagram/Facebook metrics history of project social accounts';

    public function handle(): int
    {
        $accounts = SocialAccount::whereNotNull('project_id')
            ->when($this->argument('account'), fn ($query, $id) => $query->whereKey($id))
            ->get();

        if ($accounts->isEmpty()) {
            $this->warn('No social accounts assigned to a project.');

            return self::FAILURE;
        }

        if ($this->option('posts')) {
            $instagram = $accounts->where('provider', SocialAccount::PROVIDER_INSTAGRAM)->filter->isLinked();
            $instagram->each(fn (SocialAccount $account) => BackfillSocialAccount::dispatch($account->id, posts: true, marksHistory: false));
            $this->info("{$instagram->count()} instagram account(s) queued to refresh their posts.");

            return self::SUCCESS;
        }

        $queued = 0;
        foreach ($accounts as $account) {
            if ($this->option('force')) {
                $account->update(['history_started_at' => null, 'history_synced_at' => null]);
            }

            if ($account->startHistory()) {
                $queued++;
                $this->line("Queued {$account->provider} {$account->name}");
            }
        }

        $this->info("{$queued} account(s) queued. The history arrives in chunks over the next hours.");

        return self::SUCCESS;
    }
}
