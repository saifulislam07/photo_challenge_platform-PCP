<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\Admin\UserStatus;
use App\Models\PhotoUpload;
use App\Models\UploadCalendar;
use App\Models\User;
use App\Services\PointCalculationService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;

/**
 * Settles one day: everyone who could have uploaded and did not loses points.
 *
 * Chunked, because this walks the whole membership. At the scale this platform
 * is aimed at, loading every member into memory to find the ones who missed a
 * day is the difference between a job that finishes and a worker that dies.
 *
 * Safe to run twice. PointCalculationService::record() deduplicates on
 * (user, reason, related record), and the related record here is the calendar
 * window -- so a retry after a partial failure fines nobody a second time.
 *
 * Note what that dedup key means: a member is fined at most once per window,
 * not once per missed day. That is deliberate for now -- see the daily
 * scheduling in routes/console.php, which settles each day as it ends, so in
 * normal operation there is one run per day per window. A backfill across
 * several days of the same window will therefore fine each member once.
 */
class DeductMissedUploadsForDate implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public readonly CarbonImmutable $date,
        public readonly int $calendarId,
    ) {
        $this->onQueue('low');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        // A retry racing the scheduler's next run would walk the same
        // membership twice for no benefit.
        return [(new WithoutOverlapping("missed-uploads:{$this->calendarId}:{$this->date->toDateString()}"))->dontRelease()];
    }

    public function handle(PointCalculationService $points): void
    {
        $calendar = UploadCalendar::query()->find($this->calendarId);

        if ($calendar === null || ! $calendar->covers($this->date)) {
            // The window was deleted, deactivated or moved between scheduling
            // and running. Fining people against a rule that no longer applies
            // would be worse than skipping.
            Log::info('Skipped missed-upload settlement: window no longer covers the date', [
                'calendar_id' => $this->calendarId,
                'date' => $this->date->toDateString(),
            ]);

            return;
        }

        $uploaderIds = PhotoUpload::query()
            ->counting()
            ->forDate($this->date)
            ->select('user_id');

        $this->eligible()
            ->whereNotIn('id', $uploaderIds)
            ->chunkById(500, function (Collection $members) use ($points, $calendar): void {
                foreach ($members as $member) {
                    $points->deductMissedUpload($member, $calendar);
                }
            });
    }

    /**
     * Who is expected to upload.
     *
     * Verified members only: an account that never confirmed its e-mail has
     * not really joined, and fining it every day would bury the ledger in
     * entries for people who are not participating. Suspended accounts are
     * excluded for the same reason -- they are not allowed to upload, so they
     * cannot be said to have missed anything.
     *
     * @return Builder<User>
     */
    private function eligible(): Builder
    {
        return User::query()
            ->whereNotNull('email_verified_at')
            ->where('status', UserStatus::Active);
    }
}
