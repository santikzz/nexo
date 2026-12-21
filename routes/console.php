<?php

use App\Jobs\ArchiveCompletedTasks;
use App\Jobs\Calendar\SyncAllGoogleCalendars;
use App\Jobs\CreateRecurringTasks;
use App\Jobs\GenerateMonthlySnapshots;
use App\Jobs\Marketing\PublishDueSocialPublications;
use App\Jobs\Marketing\SyncAllSocialAccounts;
use App\Jobs\Marketing\WarnExpiringLinkedInAccounts;
use App\Jobs\PurgeTrashedDocuments;
use App\Jobs\SendCalendarReminders;
use Illuminate\Support\Facades\Schedule;

// freeze the previous month of worked time on the 1st at 00:00
Schedule::job(new GenerateMonthlySnapshots(now()->subMonthNoOverflow()->startOfMonth()))->monthlyOn(1, '00:00');

// archive long-completed tasks every day at 00:00
Schedule::job(new ArchiveCompletedTasks)->dailyAt('00:00');

// permanently delete documents/folders trashed more than 7 days ago
Schedule::job(new PurgeTrashedDocuments)->dailyAt('00:30');

// spawn due occurrences of recurring tasks (hourly so day-of-month spawns land early)
Schedule::job(new CreateRecurringTasks)->hourly();

// notify users of due calendar event reminders (deduped via dispatch log)
Schedule::job(new SendCalendarReminders)->everyMinute();

// pull google calendar changes for every connected user (incremental sync)
Schedule::job(new SyncAllGoogleCalendars)->everyFiveMinutes();

// store yesterday's instagram/facebook metrics of every project account
Schedule::job(new SyncAllSocialAccounts)->dailyAt('06:00');

// publish the social publications whose scheduled time has come
Schedule::job(new PublishDueSocialPublications)->everyMinute();

// warn a week before a linkedin profile's access runs out
Schedule::job(new WarnExpiringLinkedInAccounts)->dailyAt('09:00');

// delete api tokens that expired more than a day ago
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('04:00');
