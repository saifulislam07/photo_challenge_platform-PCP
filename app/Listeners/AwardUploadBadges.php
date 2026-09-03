<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\PhotoUploaded;
use App\Models\Badge;
use App\Models\PhotoUpload;
use App\Services\BadgeService;
use App\Services\StreakService;

/**
 * The badges an upload can earn: the first one, the hundredth, and the streak
 * milestones.
 *
 * Counted from the uploads rather than incremented from a counter, so a
 * backfill or a deleted upload cannot leave somebody holding a badge the
 * history does not support.
 */
class AwardUploadBadges
{
    public function __construct(
        private readonly BadgeService $badges,
        private readonly StreakService $streaks,
    ) {}

    public function handle(PhotoUploaded $event): void
    {
        $user = $event->upload->user;

        if ($user === null) {
            return;
        }

        $uploads = PhotoUpload::query()
            ->where('user_id', $user->getKey())
            ->counting()
            ->count();

        if ($uploads >= 1) {
            $this->badges->award($user, Badge::FIRST_UPLOAD);
        }

        if ($uploads >= 100) {
            $this->badges->award($user, Badge::HUNDRED_PHOTOS);
        }

        // Read through the service rather than the column: a run that ended
        // days ago still sits in current_streak until something touches it.
        $streak = $this->streaks->currentFor($user->refresh());

        if ($streak >= 7) {
            $this->badges->award($user, Badge::STREAK_SEVEN);
        }

        if ($streak >= 30) {
            $this->badges->award($user, Badge::STREAK_THIRTY);
        }
    }
}
