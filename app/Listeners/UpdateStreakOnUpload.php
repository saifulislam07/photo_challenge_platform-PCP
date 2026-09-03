<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\PhotoUploaded;
use App\Services\StreakService;

/**
 * Extends the member's run when they upload.
 *
 * Synchronous rather than queued: the member is looking at the page that will
 * show their streak, and a worker getting to it a minute later would mean the
 * number is wrong at exactly the moment they care about it. The work is two
 * writes.
 */
class UpdateStreakOnUpload
{
    public function __construct(private readonly StreakService $streaks) {}

    public function handle(PhotoUploaded $event): void
    {
        $user = $event->upload->user;

        if ($user === null) {
            return;
        }

        $this->streaks->recordUpload($user, $event->upload->uploaded_on);
    }
}
