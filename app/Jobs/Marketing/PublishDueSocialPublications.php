<?php

namespace App\Jobs\Marketing;

use App\Models\SocialPublication;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// every minute: queue the scheduled publications whose time has come. the status
// flip is a conditional update, so two overlapping runs never queue one twice.
class PublishDueSocialPublications implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        $due = SocialPublication::where('status', SocialPublication::STATUS_SCHEDULED)
            ->where(fn ($query) => $query->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', now()))
            ->pluck('id');

        foreach ($due as $id) {
            $claimed = SocialPublication::whereKey($id)
                ->where('status', SocialPublication::STATUS_SCHEDULED)
                ->update(['status' => SocialPublication::STATUS_PUBLISHING]);

            if ($claimed === 1) {
                PublishSocialPublication::dispatch($id);
            }
        }
    }
}
