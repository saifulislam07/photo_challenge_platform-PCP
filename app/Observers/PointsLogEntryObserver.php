<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\PointsLogEntry;
use App\Services\LeaderboardService;

/**
 * Keeps the leaderboard honest the moment the ledger changes.
 *
 * Event-driven rather than waiting for a TTL to lapse: a member who uploads
 * and then looks at the board expects to see the points they were just told
 * they earned. Five minutes of "your upload did nothing" is the kind of thing
 * that gets reported as a bug, repeatedly.
 *
 * Only the two boards an entry can affect are dropped -- its own month, and
 * all-time -- so an entry written in September does not throw away August's
 * cached pages, which cannot have changed.
 */
class PointsLogEntryObserver
{
    public function __construct(private readonly LeaderboardService $leaderboard) {}

    public function created(PointsLogEntry $entry): void
    {
        $this->invalidate($entry);
    }

    /**
     * The ledger is append-only by convention, not by constraint. If something
     * does edit or remove a row, the board must not keep serving a total that
     * no longer adds up.
     */
    public function updated(PointsLogEntry $entry): void
    {
        $this->invalidate($entry);
    }

    public function deleted(PointsLogEntry $entry): void
    {
        $this->invalidate($entry);
    }

    private function invalidate(PointsLogEntry $entry): void
    {
        $this->leaderboard->flush('all-time');
        $this->leaderboard->flush('monthly:'.($entry->created_at ?? now())->format('Y-m'));
    }
}
