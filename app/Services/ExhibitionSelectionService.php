<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\AwardExhibitionSelectionBonus;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Chooses the entries an exhibition takes, and pays the people whose work was
 * chosen.
 *
 * Re-runnable on purpose. A judge finishing late, a criterion fixed after the
 * fact, an admin changing the intake -- all of those should be answerable by
 * running the selection again rather than by editing rows. What re-running must
 * *not* do is pay anybody twice, which is why the bonus goes through
 * PointCalculationService's deduplication rather than being written here.
 */
class ExhibitionSelectionService
{
    public function __construct(private readonly JudgingService $judging) {}

    /**
     * How many entries this exhibition will take, given what has been judged.
     */
    public function intakeFor(Exhibition $exhibition): int
    {
        return $exhibition->selection_mode->countFor(
            $exhibition->selection_value,
            $this->judging->rank($exhibition)->count(),
        );
    }

    /**
     * Run the selection.
     *
     * Returns the submissions that ended up selected, best first.
     *
     * @return array<int, ExhibitionSubmission>
     */
    public function run(Exhibition $exhibition): array
    {
        $ranked = $this->judging->rank($exhibition);
        $take = $exhibition->selection_mode->countFor($exhibition->selection_value, $ranked->count());

        $winners = $ranked->take($take)->pluck('submission');
        $winnerIds = $winners->map(fn (ExhibitionSubmission $s): int => $s->getKey())->all();

        DB::transaction(function () use ($exhibition, $winnerIds): void {
            // Anything selected by a previous run that no longer makes the cut
            // is unselected. Leaving it would mean a second run could only ever
            // grow the set, and an exhibition whose intake was reduced would
            // still be showing the entries it dropped.
            //
            // The points already awarded are deliberately not clawed back: a
            // member was told they had been selected, and taking that away
            // silently is worse than an occasional over-payment an admin can
            // correct by hand.
            ExhibitionSubmission::query()
                ->where('exhibition_id', $exhibition->getKey())
                ->whereNotNull('selected_at')
                ->whereNotIn('id', $winnerIds)
                ->update(['selected_at' => null]);

            if ($winnerIds !== []) {
                ExhibitionSubmission::query()
                    ->whereIn('id', $winnerIds)
                    // Only stamp entries that were not already selected, so a
                    // re-run does not rewrite the moment somebody was chosen.
                    ->whereNull('selected_at')
                    ->update(['selected_at' => CarbonImmutable::now()]);
            }
        });

        // Dispatched after the transaction commits, or a worker could pick the
        // job up before the rows it reads exist.
        foreach ($winnerIds as $id) {
            AwardExhibitionSelectionBonus::dispatch($id);
        }

        return $winners->all();
    }
}
