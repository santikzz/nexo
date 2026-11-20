<?php

namespace App\Console\Commands;

use App\Jobs\GenerateMonthlySnapshots;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Manual trigger for the monthly timesheet snapshot. Thin wrapper over the job:
 * no business logic of its own. Used for backfill, regeneration, and tests.
 */
class SnapshotTimesheet extends Command
{
    protected $signature = 'timesheet:snapshot {month? : Month to snapshot as YYYY-MM (defaults to last month)}';

    protected $description = 'Freeze a month of worked time into timesheet_snapshots';

    public function handle(): int
    {
        $month = $this->resolveMonth();

        if (! $month) {
            $this->error('Invalid month. Use the format YYYY-MM.');

            return self::FAILURE;
        }

        GenerateMonthlySnapshots::dispatchSync($month);
        $this->info("Snapshot generated for {$month->format('Y-m')}.");

        return self::SUCCESS;
    }

    private function resolveMonth(): ?Carbon
    {
        $arg = $this->argument('month');

        if (! $arg) {
            return Carbon::now()->subMonthNoOverflow()->startOfMonth();
        }

        try {
            return Carbon::createFromFormat('Y-m', $arg)->startOfMonth();
        } catch (\Throwable) {
            return null;
        }
    }
}
