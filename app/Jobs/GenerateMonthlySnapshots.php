<?php

namespace App\Jobs;

use App\Models\TimesheetSnapshot;
use App\Models\User;
use App\Services\TimesheetCalculator;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Freezes one month of worked time into timesheet_snapshots, one row per
 * admin/member. Idempotent: re-running the same month overwrites its rows.
 * Pricing and the per-task breakdown are frozen so later edits never change
 * history.
 */
class GenerateMonthlySnapshots implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 300;

    public function __construct(
        public Carbon $month
    ) {}

    public function handle(TimesheetCalculator $calculator): void
    {
        $month = $this->month->copy()->startOfMonth();
        $period = $month->toDateString();

        User::role(['admin', 'member'])->each(function (User $user) use ($calculator, $month, $period) {
            $summary = $calculator->summary($user, $month, null, true);

            // never freeze a user with no worked time; drop any stale row from a prior run
            if ($summary['actual_minutes'] === 0) {
                TimesheetSnapshot::where('user_id', $user->id)->where('period', $period)->delete();

                return;
            }

            $details = $calculator->detail($user, $month, null, true);

            $rate = $user->price_per_hour !== null ? (float) $user->price_per_hour : null;
            $hours = $summary['actual_minutes'] / 60;

            TimesheetSnapshot::updateOrCreate(
                ['user_id' => $user->id, 'period' => $period],
                [
                    'user_name' => $user->name,
                    'user_avatar' => $user->getRawOriginal('avatar'),
                    'estimated_hours' => $summary['estimated_hours'],
                    'actual_minutes' => $summary['actual_minutes'],
                    'price_per_hour' => $rate,
                    'currency' => $user->currency,
                    'total_cost' => $rate !== null ? round($rate * $hours, 2) : null,
                    'details' => $details,
                ]
            );
        });
    }
}
