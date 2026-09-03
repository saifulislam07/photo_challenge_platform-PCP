<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\PhotoUpload;
use App\Models\User;
use App\Notifications\Member\DailyUploadReminder;
use App\Services\DailyUploadService;
use App\Services\PointCalculationService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * The evening nudge, to everybody who has not uploaded today.
 *
 * Scheduled rather than triggered, because "has not done a thing" is not an
 * event -- there is nothing to hook. Runs at 20:00 in the site timezone: late
 * enough that most people who were going to upload already have, early enough
 * that the reminder is still actionable before the window shuts at midnight.
 *
 * Chunked, and the day's uploader ids are fetched once rather than per member:
 * this walks the entire membership, and one existence query each would be one
 * query per member on the largest table in the schema.
 */
class SendDailyUploadReminders extends Command
{
    protected $signature = 'notifications:daily-reminder';

    protected $description = 'Remind members who have not uploaded today';

    /** How many members are loaded at a time. */
    private const BATCH = 200;

    public function handle(DailyUploadService $uploads, PointCalculationService $points): int
    {
        $today = $uploads->today();
        $calendar = $uploads->activeCalendar($today);

        // No open window means nobody can upload, so nobody is behind. A
        // reminder here would be telling people off for a closed door.
        if ($calendar === null) {
            $this->info('No challenge period covers today. Nothing to remind.');

            return self::SUCCESS;
        }

        $done = PhotoUpload::query()
            ->counting()
            ->forDate($today)
            ->pluck('user_id')
            ->all();

        $reminder = new DailyUploadReminder(
            theme: $calendar->theme ?? $calendar->title,
            points: $points->uploadValue($calendar),
        );

        $sent = 0;

        User::query()
            // Unverified accounts cannot upload, so reminding them to would be
            // pointing at a door they are not through yet.
            ->whereNotNull('email_verified_at')
            ->whereNotIn('id', $done)
            ->chunkById(self::BATCH, function (Collection $members) use ($reminder, &$sent): void {
                Notification::send($members, $reminder);
                $sent += $members->count();
            });

        $this->info("Queued {$sent} reminders.");

        return self::SUCCESS;
    }
}
