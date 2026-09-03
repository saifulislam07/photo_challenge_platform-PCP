<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\ExhibitionStatus;
use App\Models\Exhibition;
use App\Models\User;
use App\Notifications\Member\ExhibitionOpened;
use Illuminate\Support\Facades\Notification;

/**
 * Announces an exhibition when it opens.
 *
 * On the status transition rather than on create: an exhibition is drafted,
 * edited and scheduled long before anybody should hear about it, and
 * exhibitions:sync-statuses is what eventually flips it to active.
 *
 * wasChanged() rather than isDirty(): this runs after the save, and the
 * question is what actually changed, not what was about to.
 */
class ExhibitionObserver
{
    /**
     * How many members are loaded per notification batch.
     *
     * The whole membership will not fit in memory at any interesting size, and
     * Notification::send() on a chunk still queues one job per member -- the
     * chunking is about this process, not about the queue.
     */
    private const BATCH = 200;

    public function updated(Exhibition $exhibition): void
    {
        if (! $exhibition->wasChanged('status')) {
            return;
        }

        if ($exhibition->status !== ExhibitionStatus::Active) {
            return;
        }

        User::query()
            ->whereNotNull('email_verified_at')
            ->chunkById(self::BATCH, function ($members) use ($exhibition): void {
                Notification::send($members, new ExhibitionOpened($exhibition));
            });
    }
}
