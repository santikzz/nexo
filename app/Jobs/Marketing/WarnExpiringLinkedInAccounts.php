<?php

namespace App\Jobs\Marketing;

use App\Enums\ProjectPermission;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\LinkedInExpiringNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Daily: warns once about each linkedin profile whose access runs out within a
 * week. The person who connected it is told; if they are gone, the project's
 * marketing managers. Reconnecting clears expiry_notified_at for the next round.
 */
class WarnExpiringLinkedInAccounts implements ShouldQueue
{
    use Queueable;

    public const DAYS_BEFORE = 7;

    public function handle(): void
    {
        SocialAccount::with('project', 'connector')
            ->where('provider', SocialAccount::PROVIDER_LINKEDIN)
            ->whereNotNull('project_id')
            ->whereNotNull('access_token')
            ->whereNull('expiry_notified_at')
            ->whereBetween('token_expires_at', [now(), now()->addDays(self::DAYS_BEFORE)])
            ->get()
            ->each(function (SocialAccount $account) {
                $recipients = $account->connector
                    ? collect([$account->connector])
                    : $account->project->users()->get()->filter(
                        fn (User $user) => $account->project->allows($user, ProjectPermission::MarketingManage)
                    );

                Notification::send($recipients, new LinkedInExpiringNotification($account));
                $account->update(['expiry_notified_at' => now()]);
            });
    }
}
