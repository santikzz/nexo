<?php

namespace App\Jobs\Marketing;

use App\Models\SocialAccount;
use App\Services\Meta\MetaApiException;
use App\Services\Meta\SocialAccountSyncer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Pulls yesterday's metrics and the recent posts of one social account. A meta
 * error is stored on the account (sync_error) instead of failing the job, so the
 * marketing tab can show it; the next daily run tries again.
 */
class SyncSocialAccount implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(private int $accountId) {}

    public function uniqueId(): string
    {
        return (string) $this->accountId;
    }

    public function handle(SocialAccountSyncer $syncer): void
    {
        $account = SocialAccount::find($this->accountId);

        if (! $account?->isMeta() || ! $account->isLinked() || $account->project_id === null) {
            return;
        }

        try {
            $syncer->sync($account, now()->subDay()->startOfDay());
        } catch (MetaApiException $e) {
            Log::warning("Social account {$account->id} sync failed: {$e->getMessage()}");
            $account->update(['sync_error' => $e->tokenInvalid() ? 'token_invalid' : 'failed']);

            return;
        }

        $account->update(['last_synced_at' => now(), 'sync_error' => null]);
    }
}
