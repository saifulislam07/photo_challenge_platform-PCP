<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Keeps public/sitemap.xml in step with published/newly-due-scheduled
// Pages -- see App\Console\Commands\Admin\GenerateSitemap.
Schedule::command('sitemap:generate')->daily();

// Activity Log retention (Phase 18) -- see App\Console\Commands\Admin\
// PruneActivityLog, a no-op until an admin sets a retention period on the
// System settings tab.
Schedule::command('admin:prune-activity-log')->daily();

// Backups (Phase 19) -- 'backup_schedule' (System settings tab) is
// disabled/daily/weekly; this always fires the check at the same daily
// tick and lets ->when() decide whether today is actually a backup day, so
// changing the setting takes effect without touching the server's cron.
// BackupEventSubscriber notifies every admin of the outcome either way.
Schedule::command('backup:run')->daily()->when(function (): bool {
    return match (setting('backup_schedule', 'daily')) {
        'daily' => true,
        'weekly' => now()->isMonday(),
        default => false,
    };
});

// Applies config('backup.cleanup.*')'s own retention strategy -- unrelated
// to (and unaffected by) 'backup_schedule' above, so old backups still get
// pruned even if automatic backups are switched off and an admin is only
// running them manually.
Schedule::command('backup:clean')->daily();

// Settles the day's challenge (Phase 3): everyone who was open to upload and
// did not loses points. At 23:59 rather than midnight so it lands on the day
// it is settling, and in the site timezone so "today" means what an admin
// configured in Settings, not what the server's clock happens to say.
//
// The command itself only queues -- DeductMissedUploadsForDate walks the whole
// membership, and the scheduler must not be holding the minute while it does.
// withoutOverlapping() guards the rare case of a run that has not finished
// before the next night's tick.
Schedule::command('points:deduct-missed-uploads')
    ->dailyAt('23:59')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

// Exhibition lifecycle (Phase 5): moves published exhibitions between
// upcoming, active and closed as their windows open and pass. Hourly rather
// than daily so a window that opens at 09:00 is not shown as "upcoming" until
// midnight -- and cheap to run that often because it only looks at
// exhibitions whose status follows the clock at all.
//
// Nothing depends on it being timely: the gate on submitting reads the dates,
// not this status, so a missed run is cosmetic.
Schedule::command('exhibitions:sync-statuses')
    ->hourly()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

// People's Choice (Phase 8): counts the public vote for closed exhibitions and
// awards the badge. Daily rather than triggered by the close itself, so votes
// cast in an exhibition's final minutes are still counted -- and re-runnable,
// so a late recount moves the flag rather than needing a manual fix.
Schedule::command('exhibitions:settle-peoples-choice')
    ->dailyAt('01:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

// Notifications (Phase 9). All three only queue -- they walk the whole
// membership or the whole leaderboard, and the scheduler must not be holding
// the minute while they do.

// The evening nudge: late enough that most people who were going to upload
// already have, early enough to still be actionable before midnight.
Schedule::command('notifications:daily-reminder')
    ->dailyAt('20:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

// A day before an exhibition's window shuts, to members still holding a draft.
Schedule::command('notifications:exhibition-closing')
    ->dailyAt('10:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

// Rank is relative -- it moves when other people upload -- so this is a daily
// comparison rather than something hooked to the ledger. Early, so the
// standing it reports is yesterday's settled one rather than a board still
// moving under it.
Schedule::command('notifications:rank-changes')
    ->dailyAt('02:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

// Membership (Phase 10). Housekeeping only -- isCurrent() already checks the
// clock, so a lapsed membership stops granting benefits when it lapses rather
// than when this runs. This keeps the admin panel and the member's own page
// from showing a stale "active".
Schedule::command('subscriptions:expire')
    ->dailyAt('03:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

// Advertising (Phase 10). Counting happens in the cache on the request; this
// moves it into the database. Every five minutes rather than hourly so the
// numbers an admin reads are roughly current, and cheap because it touches one
// row per slot that had any activity at all.
Schedule::command('ads:flush-stats')->everyFiveMinutes()->withoutOverlapping();
