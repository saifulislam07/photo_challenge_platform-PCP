<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\User;
use App\Notifications\Member\ExhibitionClosingSoon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Warns members with an unfinished entry that submissions close tomorrow.
 *
 * Only members holding a draft. Warning everybody would make this an
 * advertisement for the exhibition, and a deadline warning is only worth
 * sending to somebody who has something to lose by missing it -- a draft is
 * not an entry until it is submitted, and that is the trap this exists for.
 */
class SendExhibitionClosingReminders extends Command
{
    protected $signature = 'notifications:exhibition-closing';

    protected $description = 'Warn members with drafts in an exhibition closing tomorrow';

    public function handle(): int
    {
        $tomorrow = CarbonImmutable::now();

        $closing = Exhibition::query()
            ->open()
            ->whereBetween('submission_end_at', [$tomorrow, $tomorrow->addDay()])
            ->get();

        $sent = 0;

        foreach ($closing as $exhibition) {
            // Counted in the database rather than in PHP: this asks "who has
            // drafts here, and how many", and loading every draft row to count
            // them by hand would pull whole records to produce one integer
            // each. groupBy on the query builder keeps it to user_id => count.
            $counts = ExhibitionSubmission::query()
                ->where('exhibition_id', $exhibition->getKey())
                ->drafts()
                ->groupBy('user_id')
                ->selectRaw('user_id, COUNT(*) as aggregate')
                ->pluck('aggregate', 'user_id');

            if ($counts->isEmpty()) {
                continue;
            }

            User::query()
                ->whereIn('id', $counts->keys())
                ->each(function (User $member) use ($exhibition, $counts, &$sent): void {
                    $member->notify(new ExhibitionClosingSoon(
                        $exhibition,
                        (int) $counts[$member->getKey()],
                    ));
                    $sent++;
                });
        }

        $this->info("Queued {$sent} closing reminders.");

        return self::SUCCESS;
    }
}
