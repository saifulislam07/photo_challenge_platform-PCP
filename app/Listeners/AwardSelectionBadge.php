<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\SubmissionSelected;
use App\Models\Badge;
use App\Services\BadgeService;

class AwardSelectionBadge
{
    public function __construct(private readonly BadgeService $badges) {}

    public function handle(SubmissionSelected $event): void
    {
        $user = $event->submission->user;

        if ($user === null) {
            return;
        }

        // "First" needs no count: BadgeService awards once and ignores the
        // rest, so the second selection is a no-op rather than a duplicate.
        $this->badges->award($user, Badge::FIRST_SELECTION);
    }
}
