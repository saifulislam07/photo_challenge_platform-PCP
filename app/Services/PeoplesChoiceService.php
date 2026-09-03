<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Badge;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\ExhibitionVote;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Settles the public vote once an exhibition is over.
 *
 * This fills the placeholder Phase 7 left: `peoples_choice_at` on the winning
 * submission, and the matching badge for its photographer.
 *
 * Unlike Judges' Choice -- which is derived on the fly from the scores -- this
 * one is written down, because votes can be cast after the fact and a prize
 * that silently changed hands a week after it was announced would be worse than
 * one that is fixed at the moment it was decided.
 */
class PeoplesChoiceService
{
    public function __construct(private readonly BadgeService $badges) {}

    /**
     * Vote counts for an exhibition's selected entries, most votes first.
     *
     * @return array<int, int> submission id => votes
     */
    public function tally(Exhibition $exhibition): array
    {
        return ExhibitionVote::query()
            ->where('exhibition_id', $exhibition->getKey())
            ->selectRaw('exhibition_submission_id, COUNT(*) as votes')
            ->groupBy('exhibition_submission_id')
            ->orderByDesc('votes')
            ->pluck('votes', 'exhibition_submission_id')
            ->map(fn ($votes): int => (int) $votes)
            ->all();
    }

    /**
     * Decide the winner and record it.
     *
     * Re-runnable: a later run moves the flag if the count changed, and clears
     * it from anybody who no longer leads. The badge is not taken back --
     * BadgeService awards once, and un-awarding a badge somebody was told they
     * had is worse than leaving a stale one on a rare recount.
     *
     * Returns the winning submission, or null when nobody voted.
     */
    public function settle(Exhibition $exhibition): ?ExhibitionSubmission
    {
        $tally = $this->tally($exhibition);

        if ($tally === []) {
            return null;
        }

        $top = max($tally);
        $leaders = array_keys($tally, $top, true);

        // A tie is left undecided rather than broken arbitrarily. "Most votes"
        // has no answer here, and picking one on id order would be inventing
        // one -- an admin can add a tiebreak prize instead.
        if (count($leaders) > 1) {
            $this->clear($exhibition, null);

            return null;
        }

        $winner = ExhibitionSubmission::query()->find($leaders[0]);

        if ($winner === null || ! $winner->isSelected()) {
            return null;
        }

        DB::transaction(function () use ($exhibition, $winner): void {
            $this->clear($exhibition, $winner->getKey());

            if ($winner->peoples_choice_at === null) {
                $winner->forceFill(['peoples_choice_at' => CarbonImmutable::now()])->save();
            }
        });

        if ($winner->user !== null) {
            $this->badges->award($winner->user, Badge::PEOPLES_CHOICE);
        }

        return $winner->refresh();
    }

    /**
     * Strip the flag from everything in this exhibition except $keep.
     */
    private function clear(Exhibition $exhibition, ?int $keep): void
    {
        ExhibitionSubmission::query()
            ->where('exhibition_id', $exhibition->getKey())
            ->whereNotNull('peoples_choice_at')
            ->when($keep !== null, fn ($query) => $query->whereKeyNot($keep))
            ->update(['peoples_choice_at' => null]);
    }
}
