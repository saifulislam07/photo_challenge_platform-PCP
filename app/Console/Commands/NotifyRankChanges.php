<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\Member\RankChanged;
use App\Services\LeaderboardService;
use Illuminate\Console\Command;

/**
 * Tells members whose all-time standing crossed a milestone.
 *
 * @phpstan-import-type LeaderboardRow from LeaderboardService
 *
 * Daily rather than on every ledger write, because a rank is relative: it
 * moves when *other people* upload, and notifying on every such shift would
 * mean telling somebody they dropped a place several times a night while they
 * slept.
 *
 * And only on a milestone crossing, not on every change. Going from #41 to #40
 * is not news; entering the top ten is. Without that filter the notification
 * would fire for most of the membership most days and stop meaning anything.
 */
class NotifyRankChanges extends Command
{
    protected $signature = 'notifications:rank-changes';

    protected $description = 'Notify members whose leaderboard standing crossed a milestone';

    /**
     * The bands worth crossing. Ordered, and read as "top N".
     *
     * @var list<int>
     */
    private const MILESTONES = [1, 3, 10, 25, 100];

    public function handle(LeaderboardService $leaderboard): int
    {
        $notified = 0;
        $page = 1;

        do {
            $rows = $leaderboard->allTime($page);

            foreach ($rows->items() as $row) {
                $user = User::query()->whereKey($row['user_id'])->first();

                if ($user === null) {
                    continue;
                }

                $rank = $row['rank'];
                $previous = $user->last_seen_rank;

                if ($this->isNews($rank, $previous)) {
                    $user->notify(new RankChanged($rank, $previous));
                    $notified++;
                }

                // Written every run, whether or not anything was sent: the
                // column is where they stood last time we looked, and letting
                // it go stale would make the next comparison meaningless.
                $user->forceFill(['last_seen_rank' => $rank])->saveQuietly();
            }

            $page++;
        } while ($rows->hasMorePages());

        $this->info("Queued {$notified} rank notifications.");

        return self::SUCCESS;
    }

    private function isNews(int $rank, ?int $previous): bool
    {
        // First time ranked at all: worth saying once, but only if they landed
        // somewhere worth mentioning rather than at #4,312.
        if ($previous === null) {
            return $this->band($rank) !== null;
        }

        return $this->band($rank) !== $this->band($previous);
    }

    /**
     * The tightest milestone this rank is inside, or null past the last one.
     */
    private function band(int $rank): ?int
    {
        foreach (self::MILESTONES as $milestone) {
            if ($rank <= $milestone) {
                return $milestone;
            }
        }

        return null;
    }
}
