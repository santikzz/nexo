<?php

namespace App\Jobs\Marketing;

use App\Models\SocialAccount;
use App\Services\Meta\MetaApiException;
use App\Services\Meta\SocialAccountSyncer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Pulls the history meta still holds (two years) of one social account, in
 * chunks so the per-account rate limit is never hit at once: each run stores
 * CHUNK_DAYS older days (or one page of posts) and queues the next run. The
 * position travels in the job, so a throttled run just retries an hour later.
 */
class BackfillSocialAccount implements ShouldQueue
{
    use Queueable;

    public const CHUNK_DAYS = 30;

    // pause between chunks; instagram costs one call per day of history
    private const PAUSE_SECONDS = 60;

    private const THROTTLED_SECONDS = 3600;

    public int $tries = 1;

    public int $timeout = 600;

    // $daysAgo: newest day of the next chunk (1 = yesterday). $postsCursor: next page of posts once days are done.
    // $marksHistory: false for a posts-only refresh, so it never flags the history as done
    public function __construct(
        private int $accountId,
        private int $daysAgo = 1,
        private bool $posts = false,
        private ?string $postsCursor = null,
        private bool $marksHistory = true,
    ) {}

    public function handle(SocialAccountSyncer $syncer): void
    {
        $account = SocialAccount::find($this->accountId);

        if (! $account?->isLinked() || $account->project_id === null) {
            return;
        }

        try {
            $this->posts ? $this->postsChunk($account, $syncer) : $this->daysChunk($account, $syncer);
        } catch (MetaApiException $e) {
            if ($e->rateLimited()) {
                self::dispatch($this->accountId, $this->daysAgo, $this->posts, $this->postsCursor, $this->marksHistory)->delay(self::THROTTLED_SECONDS);

                return;
            }

            Log::warning("Social account {$account->id} history failed: {$e->getMessage()}");
            $account->update(['sync_error' => $e->tokenInvalid() ? 'token_invalid' : 'failed']);
        }
    }

    private function daysChunk(SocialAccount $account, SocialAccountSyncer $syncer): void
    {
        $oldest = min($this->daysAgo + self::CHUNK_DAYS - 1, SocialAccountSyncer::HISTORY_DAYS);

        $syncer->backfillMetrics($account, now()->subDays($oldest), now()->subDays($this->daysAgo));

        if ($oldest < SocialAccountSyncer::HISTORY_DAYS) {
            self::dispatch($this->accountId, $oldest + 1)->delay(self::PAUSE_SECONDS);

            return;
        }

        if ($account->provider === SocialAccount::PROVIDER_INSTAGRAM) {
            self::dispatch($this->accountId, posts: true)->delay(self::PAUSE_SECONDS);

            return;
        }

        $account->update(['history_synced_at' => now()]);
    }

    private function postsChunk(SocialAccount $account, SocialAccountSyncer $syncer): void
    {
        $next = $syncer->syncInstagramPosts($account, $this->postsCursor, refreshAll: true);

        if ($next !== null) {
            self::dispatch($this->accountId, posts: true, postsCursor: $next, marksHistory: $this->marksHistory)->delay(self::PAUSE_SECONDS);

            return;
        }

        if ($this->marksHistory) {
            $account->update(['history_synced_at' => now()]);
        }
    }
}
