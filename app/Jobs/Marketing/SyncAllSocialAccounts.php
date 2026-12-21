<?php

namespace App\Jobs\Marketing;

use App\Models\SocialAccount;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// scheduled fan-out: one sync job per linked social account that belongs to a project
class SyncAllSocialAccounts implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        SocialAccount::whereNotNull('project_id')
            ->whereNotNull('meta_connection_id')
            ->whereNotNull('access_token')
            ->pluck('id')
            ->each(fn (int $id) => SyncSocialAccount::dispatch($id));
    }
}
