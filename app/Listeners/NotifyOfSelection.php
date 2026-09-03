<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\SubmissionSelected;
use App\Notifications\Member\ExhibitionSelectionResult;

/**
 * Tells a photographer their entry made the wall.
 *
 * Separate from AwardSelectionBadge rather than folded into it: the badge is
 * earned once, ever, and the notification is due every time. One listener
 * doing both would have to choose, and either members stop being told after
 * their first selection or the badge stops being an achievement.
 */
class NotifyOfSelection
{
    public function handle(SubmissionSelected $event): void
    {
        $submission = $event->submission;
        $exhibition = $submission->exhibition;

        if ($exhibition === null) {
            return;
        }

        $submission->user?->notify(
            new ExhibitionSelectionResult($exhibition, $submission->caption),
        );
    }
}
