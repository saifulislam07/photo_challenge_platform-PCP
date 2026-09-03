<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ExhibitionStatus;
use App\Models\Exhibition;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/**
 * Moves published exhibitions between `upcoming` and `active` and on to
 * `closed` as their windows come and go.
 *
 * Only touches exhibitions whose status follows the clock. A draft stays a
 * draft until somebody publishes it, and an exhibition an admin closed early
 * stays closed -- automating either would override a decision made on purpose.
 *
 * Nothing depends on this being timely: Exhibition::isOpenForSubmissions()
 * reads the dates, not the status, so a run that is late makes a badge look
 * wrong and nothing else. That is the whole reason the split exists.
 */
class SyncExhibitionStatuses extends Command
{
    protected $signature = 'exhibitions:sync-statuses';

    protected $description = 'Move published exhibitions between upcoming, active and closed as their windows change';

    public function handle(): int
    {
        $changed = 0;

        Exhibition::query()
            ->whereIn('status', [ExhibitionStatus::Upcoming, ExhibitionStatus::Active])
            ->chunkById(200, function (Collection $exhibitions) use (&$changed): void {
                foreach ($exhibitions as $exhibition) {
                    $should = $exhibition->statusForClock();

                    if ($should === $exhibition->status) {
                        continue;
                    }

                    $exhibition->update(['status' => $should]);
                    $changed++;
                }
            });

        $this->components->info(
            $changed === 0
                ? 'Every published exhibition already matches its window.'
                : "Updated {$changed} exhibition(s).",
        );

        return self::SUCCESS;
    }
}
