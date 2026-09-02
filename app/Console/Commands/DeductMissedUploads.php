<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\DeductMissedUploadsForDate;
use App\Services\DailyUploadService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Takes points off everyone who was open to upload today and did not.
 *
 * Scheduled at 23:59 in the site timezone (see routes/console.php) and pushed
 * onto the queue rather than run inline: with a large membership this walks
 * every active member, and the scheduler must not be sitting on it while the
 * next minute's tasks come due.
 */
class DeductMissedUploads extends Command
{
    protected $signature = 'points:deduct-missed-uploads
                            {--date= : The day to settle, in the site timezone. Defaults to today.}
                            {--sync : Run now instead of queueing. For manual backfills.}';

    protected $description = 'Deduct points from members who did not upload on a day the challenge was open';

    public function handle(DailyUploadService $uploads): int
    {
        $date = $this->option('date') !== null
            ? CarbonImmutable::parse((string) $this->option('date'))->startOfDay()
            : $uploads->today();

        $calendar = $uploads->activeCalendar($date);

        if ($calendar === null) {
            // Nobody can miss a day they were never allowed to upload on.
            // Not an error -- most days of the year will look like this.
            $this->components->info("No active upload window on {$date->toDateString()}; nothing to settle.");

            return self::SUCCESS;
        }

        $job = new DeductMissedUploadsForDate($date, $calendar->getKey());

        if ($this->option('sync')) {
            dispatch_sync($job);
            $this->components->info("Settled {$date->toDateString()} inline.");

            return self::SUCCESS;
        }

        dispatch($job);

        $this->components->info("Queued settlement for {$date->toDateString()} ({$calendar->title}).");

        return self::SUCCESS;
    }
}
