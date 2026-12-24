<?php

namespace App\Jobs\Marketing;

use App\Models\SocialAccount;
use App\Models\SocialPublication;
use App\Models\SocialPublicationTarget;
use App\Notifications\SocialPublicationNotification;
use App\Services\LinkedIn\LinkedInPublisher;
use App\Services\Meta\MetaPublisher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Publishes one publication to each of its pending targets. A target that fails
 * keeps its error and the others still go out; the publication ends published or
 * failed (a manager can retry the failed targets). Never retried by the queue:
 * a retry could post twice.
 */
class PublishSocialPublication implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    // videos can take minutes to process on meta's and linkedin's side
    public int $timeout = 1800;

    public function __construct(private int $publicationId) {}

    public function handle(MetaPublisher $meta, LinkedInPublisher $linkedin): void
    {
        $publication = SocialPublication::with('targets.account')->find($this->publicationId);

        if ($publication?->status !== SocialPublication::STATUS_PUBLISHING) {
            return;
        }

        foreach ($publication->targets->where('status', SocialPublicationTarget::STATUS_PENDING) as $target) {
            try {
                $publisher = $target->account->provider === SocialAccount::PROVIDER_LINKEDIN ? $linkedin : $meta;
                $result = $publisher->publish($publication, $target->account);
                $target->update([
                    'status' => SocialPublicationTarget::STATUS_PUBLISHED,
                    'external_id' => $result['external_id'],
                    'permalink' => $result['permalink'],
                    'error' => null,
                    'published_at' => now(),
                ]);
            } catch (Throwable $e) {
                Log::warning("Publication {$publication->id} to account {$target->social_account_id} failed: {$e->getMessage()}");
                $target->update(['status' => SocialPublicationTarget::STATUS_FAILED, 'error' => mb_substr($e->getMessage(), 0, 1000)]);
            }
        }

        $failed = $publication->targets()->where('status', SocialPublicationTarget::STATUS_FAILED)->exists();
        $publication->update(['status' => $failed ? SocialPublication::STATUS_FAILED : SocialPublication::STATUS_PUBLISHED]);

        $event = $failed ? SocialPublicationNotification::FAILED : SocialPublicationNotification::PUBLISHED;
        $publication->creator?->notify(new SocialPublicationNotification($publication, $event));
    }
}
