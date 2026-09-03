<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ExhibitionStatus;
use App\Models\Exhibition;
use App\Services\PeoplesChoiceService;
use Illuminate\Console\Command;

/**
 * Settles the public vote for every closed exhibition.
 *
 * Runs daily rather than being triggered by the close itself: an exhibition
 * closes on the clock (SyncExhibitionStatuses), and votes cast in the final
 * minutes should still be counted. A pass the following day catches those
 * without needing to guess how long "the final minutes" is.
 */
class SettlePeoplesChoice extends Command
{
    protected $signature = 'exhibitions:settle-peoples-choice
                            {--exhibition= : Settle one exhibition by slug.}';

    protected $description = "Decide People's Choice for closed exhibitions and award the badge";

    public function handle(PeoplesChoiceService $peoplesChoice): int
    {
        $query = Exhibition::query()->where('status', ExhibitionStatus::Closed);

        if ($slug = $this->option('exhibition')) {
            $query->where('slug', $slug);
        }

        $settled = 0;

        foreach ($query->cursor() as $exhibition) {
            if ($peoplesChoice->settle($exhibition) !== null) {
                $settled++;
            }
        }

        $this->components->info(
            $settled === 0
                ? 'No exhibition had a clear winner to settle.'
                : "Settled {$settled} exhibition(s).",
        );

        return self::SUCCESS;
    }
}
